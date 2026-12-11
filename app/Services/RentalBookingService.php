<?php

namespace App\Services;

use App\Models\Car;
use App\Models\Rental;
use App\Models\RentalSetting;
use App\Models\User;
use App\Models\Voucher;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class RentalBookingService
{
    public function __construct(
        private readonly RentalScheduleService $scheduleService,
    ) {}

    /**
     * Create a new online or admin walk-in booking using identical business rules (C-05, A-15).
     *
     * @throws ValidationException
     */
    public function createBooking(
        User $customer,
        int $carId,
        CarbonInterface $pickupAt,
        int $totalDays,
        bool $termsAccepted,
        string $channel = Rental::CHANNEL_ONLINE,
        ?User $createdBy = null,
        ?string $notes = null,
        ?string $idempotencyKey = null,
        ?string $confirmationMethod = null,
        ?string $voucherCode = null
    ): Rental {
        if (! $termsAccepted) {
            throw ValidationException::withMessages([
                'accept_terms' => 'Anda wajib menyetujui ketentuan rental sebelum membuat pesanan.',
            ]);
        }

        if ($totalDays < 1 || $totalDays > RentalScheduleService::MAX_DAYS) {
            throw ValidationException::withMessages([
                'total_days' => 'Jumlah hari sewa harus antara 1 sampai '.RentalScheduleService::MAX_DAYS.' hari.',
            ]);
        }

        $nowWib = CarbonImmutable::now(RentalScheduleService::TIMEZONE);
        $pickupWib = CarbonImmutable::instance($pickupAt)->timezone(RentalScheduleService::TIMEZONE);

        if ($pickupWib->lessThanOrEqualTo($nowWib)) {
            throw ValidationException::withMessages([
                'pickup_at' => 'Waktu pengambilan kendaraan harus berada di masa mendatang (WIB).',
            ]);
        }

        $normalizedChannel = in_array($channel, [Rental::CHANNEL_ONLINE, Rental::CHANNEL_WALK_IN], true)
            ? $channel
            : Rental::CHANNEL_ONLINE;
        $normalizedKey = is_string($idempotencyKey) && trim($idempotencyKey) !== ''
            ? substr(trim($idempotencyKey), 0, 64)
            : null;

        // Tagihan hanya boleh dibuat apabila admin telah mengatur rekening tujuan pembayaran
        // yang valid agar pelanggan selalu memiliki tujuan transfer yang sah dan tercatat (A-13).
        $activeSettings = RentalSetting::current();
        if ($activeSettings === null || ! $activeSettings->hasValidPaymentAccount()) {
            throw ValidationException::withMessages([
                'payment_account' => 'Rekening tujuan pembayaran rental belum dikonfigurasi dengan valid oleh admin. Pemesanan belum dapat dibuat.',
            ]);
        }

        try {
            // DB::transaction() membungkus seluruh pengecekan dan penyimpanan dalam satu transaksi atomik.
            // lockForUpdate() mengunci baris mobil terpilih sehingga permintaan bersamaan dari web
            // maupun admin langsung menunggu giliran dan tidak pernah menghasilkan jadwal bentrok.
            return DB::transaction(function () use (
                $customer,
                $carId,
                $pickupWib,
                $totalDays,
                $normalizedChannel,
                $createdBy,
                $notes,
                $normalizedKey,
                $confirmationMethod,
                $voucherCode,
                $nowWib
            ): Rental {
                // Kunci pelanggan sebelum kendaraan dan pesanan. Pemeriksaan identitas
                // terbaru dan snapshot pesanan tidak dapat tersalip keputusan admin.
                $customer = User::query()->lockForUpdate()->findOrFail($customer->id);
                if (! $customer->isCustomer() || ! $customer->canMakeReservation()) {
                    throw ValidationException::withMessages([
                        'customer_id' => 'Lengkapi dokumen KTP dan SIM yang dapat diperiksa sebelum memesan.',
                    ]);
                }

                $car = Car::query()->lockForUpdate()->findOrFail($carId);

                // Pengecekan idempotency_key dilakukan setelah lockForUpdate() agar permintaan ganda
                // yang masuk bersamaan pada unit yang sama langsung membaca pesanan yang baru dibuat.
                if ($normalizedKey !== null) {
                    $existingRental = Rental::query()
                        ->where('idempotency_key', $normalizedKey)
                        ->where('user_id', $customer->id)
                        ->first();

                    if ($existingRental !== null) {
                        return $existingRental;
                    }
                }

                if ($car->isArchived()) {
                    throw ValidationException::withMessages([
                        'car_id' => 'Kendaraan ini telah diarsipkan dan tidak menerima pesanan baru.',
                    ]);
                }

                if ($car->isInMaintenance()) {
                    throw ValidationException::withMessages([
                        'car_id' => 'Kendaraan sedang dalam perawatan dan belum dapat dipesan.',
                    ]);
                }

                if (! $car->isBookableForSchedule()) {
                    throw ValidationException::withMessages([
                        'car_id' => 'Kendaraan saat ini belum siap untuk menerima pemesanan.',
                    ]);
                }

                // Lepaskan pesanan unpaid yang sudah melewati tenggat pada mobil ini terlebih dahulu
                // sebelum memeriksa bentrokan jadwal.
                $this->scheduleService->releaseExpiredHolds($car->id, $nowWib);

                $pricing = $this->scheduleService->calculatePricing($car, $pickupWib, $totalDays);

                if ($this->scheduleService->hasScheduleConflict($car->id, $pricing['pickup_at'], $pricing['return_at'])) {
                    throw ValidationException::withMessages([
                        'pickup_at' => 'Kendaraan tidak tersedia pada periode tersebut karena bentrok jadwal atau jeda persiapan 1 jam antarpenyewaan.',
                    ]);
                }

                // Cek dan hitung potongan voucher jika pelanggan memasukkan kode
                $discountAmount = 0.0;
                $appliedVoucherCode = null;
                $finalTotal = $pricing['total_amount'];

                if (is_string($voucherCode) && trim($voucherCode) !== '') {
                    $kode = strtoupper(trim($voucherCode));
                    $voucher = Voucher::where('code', $kode)->lockForUpdate()->first();

                    if (! $voucher) {
                        throw ValidationException::withMessages(['voucher_code' => 'Kode voucher tidak ditemukan.']);
                    }
                    if (! $voucher->is_active) {
                        throw ValidationException::withMessages(['voucher_code' => 'Voucher ini sedang tidak aktif.']);
                    }
                    if ($voucher->quota <= 0) {
                        throw ValidationException::withMessages(['voucher_code' => 'Kuota voucher sudah habis.']);
                    }
                    if ($voucher->expires_at && $voucher->expires_at->endOfDay()->lt($nowWib)) {
                        throw ValidationException::withMessages(['voucher_code' => 'Voucher sudah kadaluarsa.']);
                    }

                    $potongan = $voucher->hitungPotongan($pricing['total_amount']);
                    if ($potongan >= $pricing['total_amount']) {
                        throw ValidationException::withMessages(['voucher_code' => 'Potongan voucher melebihi atau sama dengan total biaya sewa.']);
                    }

                    $discountAmount = $potongan;
                    $appliedVoucherCode = $voucher->code;
                    $finalTotal = round($pricing['total_amount'] - $discountAmount, 2);

                    // Kurangi kuota voucher sebanyak 1
                    $voucher->decrement('quota');
                }

                $paymentDeadline = $this->scheduleService->calculatePaymentDeadline($nowWib, $pricing['pickup_at']);
                $settings = RentalSetting::current();
                if ($settings === null || ! $settings->hasValidPaymentAccount()) {
                    throw ValidationException::withMessages([
                        'payment_account' => 'Rekening tujuan pembayaran rental belum dikonfigurasi dengan valid oleh admin. Pemesanan belum dapat dibuat.',
                    ]);
                }

                // Simpan tarif saat pemesanan serta salinan rekening tujuan aktif agar perubahan
                // harga atau rekening di masa depan tidak mengubah rincian tagihan pesanan ini (SYS-03, A-13).
                $rental = new Rental([
                    'rental_code' => $this->generateUniqueRentalCode($nowWib),
                    'user_id' => $customer->id,
                    'car_id' => $car->id,
                    'start_date' => $pricing['start_date'],
                    'end_date' => $pricing['end_date'],
                    'pickup_at' => $pricing['pickup_at'],
                    'return_at' => $pricing['return_at'],
                    'payment_deadline_at' => $paymentDeadline,
                    'total_days' => $pricing['total_days'],
                    'daily_price' => $pricing['daily_price'],
                    'voucher_code' => $appliedVoucherCode,
                    'discount_amount' => $discountAmount,
                    'total_amount' => $finalTotal,
                    'booking_channel' => $normalizedChannel,
                    'created_by' => $createdBy?->id ?? $customer->id,
                    'terms_accepted_at' => $nowWib,
                    'payment_bank_name' => $settings->bank_name,
                    'payment_account_number' => $settings->account_number,
                    'payment_account_holder' => $settings->account_holder,
                    'status_notice' => 'Pesanan berhasil dibuat. Unggah bukti transfer maksimal pada '.$paymentDeadline->format('d M Y H:i').' WIB.',
                    'notes' => is_string($notes) && trim($notes) !== '' ? trim($notes) : null,
                    'idempotency_key' => $normalizedKey,
                ]);

                $rental->identity_status = $customer->isVerified() ? Rental::IDENTITY_VERIFIED : Rental::IDENTITY_PENDING;
                if (! $customer->isVerified() && $customer->identity_rejected_at !== null) {
                    $rental->identity_deadline_at = $customer->identity_rejected_at->copy()->addHours(6)->min($pickupWib);
                }
                $rental->rental_status = Rental::STATUS_PENDING;
                $rental->payment_status = Rental::PAYMENT_UNPAID;
                $rental->saveOrFail();

                $rental->recordHistory(
                    $createdBy ?? $customer,
                    'booking_created',
                    null,
                    Rental::STATUS_PENDING,
                    'Pemesanan dibuat melalui kanal '.$rental->channelLabel().'.',
                    [
                        'channel' => $rental->booking_channel,
                        'terms_accepted_at' => $nowWib->toIso8601String(),
                        'confirmation_method' => $normalizedChannel === Rental::CHANNEL_WALK_IN ? $confirmationMethod : null,
                        'daily_price' => (float) $rental->daily_price,
                        'total_amount' => (float) $rental->total_amount,
                        'payment_deadline_at' => $paymentDeadline->toIso8601String(),
                    ]
                );

                return $rental;
            });
        } catch (UniqueConstraintViolationException|QueryException $exception) {
            // Tangani benturan unique constraint (SQLSTATE 23505) pada idempotency_key ketika dua
            // permintaan identik masuk hampir bersamaan di luar lock mobil yang sama.
            $sqlState = $exception->errorInfo[0] ?? $exception->getCode();
            if ($normalizedKey !== null && (string) $sqlState === '23505') {
                $existingRental = Rental::query()
                    ->where('idempotency_key', $normalizedKey)
                    ->where('user_id', $customer->id)
                    ->first();

                if ($existingRental !== null) {
                    return $existingRental;
                }

                throw ValidationException::withMessages([
                    'idempotency_key' => 'Kunci pengiriman tidak valid. Silakan muat ulang halaman dan coba kembali.',
                ]);
            }

            throw $exception;
        }
    }

    /**
     * Cancel an unpaid pending booking and release the schedule hold without deleting history (SYS-05).
     *
     * @throws ValidationException
     */
    public function cancelUnpaidBooking(Rental $rental, User $actor, ?string $reason = null): Rental
    {
        return DB::transaction(function () use ($rental, $actor, $reason): Rental {
            // Ikuti urutan penguncian global: kunci Car lebih dulu sebelum Rental agar bebas deadlock.
            Car::query()->lockForUpdate()->findOrFail($rental->car_id);
            $lockedRental = Rental::query()->lockForUpdate()->findOrFail($rental->id);

            if (! $lockedRental->canBeCancelledUnpaid() || (float) $lockedRental->paid_amount > 0) {
                throw ValidationException::withMessages([
                    'rental_status' => 'Hanya pesanan berstatus menunggu dan belum menerima pembayaran yang dapat dibatalkan langsung tanpa rekonsiliasi refund.',
                ]);
            }

            $cancelReason = is_string($reason) && trim($reason) !== ''
                ? trim($reason)
                : ($actor->isAdmin() ? 'Dibatalkan oleh admin sebelum pembayaran.' : 'Dibatalkan oleh pelanggan sebelum pembayaran.');

            $previousStatus = $lockedRental->rental_status;
            $lockedRental->transitionRentalStatus(
                Rental::STATUS_CANCELLED,
                'Pesanan dibatalkan sebelum pembayaran. Jadwal kendaraan kini tersedia kembali.'
            );
            $lockedRental->cancelled_at = CarbonImmutable::now(RentalScheduleService::TIMEZONE);
            $lockedRental->cancellation_reason = $cancelReason;
            $lockedRental->saveOrFail();

            $lockedRental->recordHistory(
                $actor,
                'booking_cancelled_unpaid',
                $previousStatus,
                Rental::STATUS_CANCELLED,
                $cancelReason
            );

            return $lockedRental;
        });
    }

    /**
     * Generate a unique transaction code within the 20-character column limit (SYS-14).
     */
    private function generateUniqueRentalCode(CarbonImmutable $nowWib): string
    {
        // Loop do-while membuat kode DRV-YYMMDD-XXXXXX (17 karakter) dan memeriksa
        // tabel rentals hingga dipastikan belum pernah dipakai pesanan lain.
        do {
            $candidate = 'DRV-'.$nowWib->format('ymd').'-'.Str::upper(Str::random(6));
        } while (Rental::query()->where('rental_code', $candidate)->exists());

        return $candidate;
    }
}
