<?php

namespace App\Services;

use App\Models\Rental;
use App\Models\User;
use App\Models\Voucher;
use App\Models\VoucherRedemption;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Validation\ValidationException;

class VoucherService
{
    /**
     * Periksa kelayakan kode voucher tanpa mengunci baris database untuk pratinjau formulir pemesanan.
     *
     * @return array{voucher: Voucher, subtotal_amount: float, discount_amount: float, total_amount: float}
     *
     * @throws ValidationException
     */
    public function previewForBooking(
        string $rawCode,
        User $customer,
        float $subtotal,
        ?CarbonInterface $at = null
    ): array {
        $nowWib = $at
            ? CarbonImmutable::instance($at)->timezone(RentalScheduleService::TIMEZONE)
            : CarbonImmutable::now(RentalScheduleService::TIMEZONE);

        // Voucher::normalizeCode() menyeragamkan huruf kapital dan membuang spasi tepi
        // supaya pencarian kode di PostgreSQL konsisten dengan aturan unik huruf kapital.
        $normalizedCode = Voucher::normalizeCode($rawCode);
        $voucher = $normalizedCode !== ''
            ? Voucher::query()->where('code', $normalizedCode)->first()
            : null;

        return $this->evaluateEligibility($voucher, $customer, $subtotal, $nowWib);
    }

    /**
     * Kunci baris voucher di dalam transaksi aktif, validasi ulang seluruh syarat, lalu hitung potongan resmi.
     *
     * @return array{voucher: Voucher, subtotal_amount: float, discount_amount: float, total_amount: float}
     *
     * @throws ValidationException
     */
    public function lockAndEvaluateForRedemption(
        string $rawCode,
        User $customer,
        float $subtotal,
        CarbonImmutable $nowWib
    ): array {
        $normalizedCode = Voucher::normalizeCode($rawCode);

        // lockForUpdate() menahan transaksi bersamaan lain yang memakai voucher sama
        // agar kuota global maupun kuota per pelanggan tidak pernah terlampaui saat kondisi balapan.
        $voucher = $normalizedCode !== ''
            ? Voucher::query()->where('code', $normalizedCode)->lockForUpdate()->first()
            : null;

        return $this->evaluateEligibility($voucher, $customer, $subtotal, $nowWib);
    }

    /**
     * Catat penukaran voucher pada pesanan baru dan naikkan penghitung pemakaian voucher secara atomik.
     */
    public function recordRedemption(
        Voucher $lockedVoucher,
        User $customer,
        Rental $rental,
        float $discountAmount,
        CarbonImmutable $nowWib
    ): VoucherRedemption {
        $lockedVoucher->used_count = (int) $lockedVoucher->used_count + 1;
        $lockedVoucher->saveOrFail();

        return VoucherRedemption::create([
            'voucher_id' => $lockedVoucher->id,
            'user_id' => $customer->id,
            'rental_id' => $rental->id,
            'discount_amount' => round($discountAmount, 2),
            'status' => VoucherRedemption::STATUS_APPLIED,
            'redeemed_at' => $nowWib,
        ]);
    }

    /**
     * Kembalikan kuota dan status pemakaian voucher apabila pesanan dibatalkan atau kedaluwarsa sebelum dibayar.
     */
    public function releaseForUnpaidRental(
        Rental $lockedRental,
        string $reason,
        CarbonImmutable $nowWib
    ): bool {
        // Pesanan yang sudah menerima pembayaran tidak mengembalikan kuota voucher secara otomatis.
        if ((float) $lockedRental->paid_amount > 0) {
            return false;
        }

        $redemption = VoucherRedemption::query()
            ->where('rental_id', $lockedRental->id)
            ->where('status', VoucherRedemption::STATUS_APPLIED)
            ->lockForUpdate()
            ->first();

        if ($redemption === null) {
            return false;
        }

        $voucher = Voucher::query()->lockForUpdate()->find($redemption->voucher_id);
        if ($voucher !== null) {
            // max(0, ...) menjaga penghitung kuota tidak pernah turun di bawah nol.
            $voucher->used_count = max(0, (int) $voucher->used_count - 1);
            $voucher->saveOrFail();
        }

        $redemption->forceFill([
            'status' => VoucherRedemption::STATUS_RELEASED,
            'released_at' => $nowWib,
            'release_reason' => mb_substr(trim($reason), 0, 255),
        ])->saveOrFail();

        $lockedRental->recordHistory(
            null,
            'voucher_released',
            $lockedRental->rental_status,
            $lockedRental->rental_status,
            'Kuota voucher '.$lockedRental->voucher_code.' dikembalikan karena pesanan belum dibayar.',
            [
                'voucher_id' => $redemption->voucher_id,
                'voucher_code' => $lockedRental->voucher_code,
                'reason' => $reason,
            ]
        );

        return true;
    }

    /**
     * Evaluasi seluruh aturan kelayakan voucher dan hitung potongan serta total akhir yang sah.
     *
     * @return array{voucher: Voucher, subtotal_amount: float, discount_amount: float, total_amount: float}
     *
     * @throws ValidationException
     */
    private function evaluateEligibility(
        ?Voucher $voucher,
        User $customer,
        float $subtotal,
        CarbonImmutable $nowWib
    ): array {
        if ($voucher === null) {
            throw ValidationException::withMessages([
                'voucher_code' => 'Kode voucher tidak ditemukan.',
            ]);
        }

        if (! $voucher->is_active) {
            throw ValidationException::withMessages([
                'voucher_code' => 'Voucher saat ini tidak aktif.',
            ]);
        }

        if ($voucher->isNotStarted($nowWib)) {
            throw ValidationException::withMessages([
                'voucher_code' => 'Voucher belum berlaku (mulai '.$voucher->starts_at?->timezone(RentalScheduleService::TIMEZONE)->format('d M Y H:i').' WIB).',
            ]);
        }

        if ($voucher->isExpired($nowWib)) {
            throw ValidationException::withMessages([
                'voucher_code' => 'Masa berlaku voucher sudah berakhir.',
            ]);
        }

        $normalizedSubtotal = round(max(0.0, $subtotal), 2);
        $minTransaction = round((float) $voucher->min_transaction_amount, 2);
        if ($normalizedSubtotal < $minTransaction) {
            throw ValidationException::withMessages([
                'voucher_code' => 'Minimal total sewa untuk menggunakan voucher ini adalah Rp '.number_format($minTransaction, 0, ',', '.').'.',
            ]);
        }

        if ($voucher->usage_limit !== null && (int) $voucher->used_count >= (int) $voucher->usage_limit) {
            throw ValidationException::withMessages([
                'voucher_code' => 'Kuota penggunaan voucher sudah habis.',
            ]);
        }

        // Hitung hanya redemption berstatus 'applied' sehingga voucher yang pernah dipakai
        // pada pesanan batal/kedaluwarsa sebelum bayar tetap boleh dipakai ulang oleh pelanggan.
        $userUsageCount = VoucherRedemption::query()
            ->where('voucher_id', $voucher->id)
            ->where('user_id', $customer->id)
            ->where('status', VoucherRedemption::STATUS_APPLIED)
            ->count();

        if ($userUsageCount >= (int) $voucher->usage_limit_per_user) {
            throw ValidationException::withMessages([
                'voucher_code' => 'Anda sudah mencapai batas pemakaian untuk voucher ini.',
            ]);
        }

        $discountAmount = $voucher->calculateDiscount($normalizedSubtotal);
        if ($discountAmount <= 0 || $discountAmount >= $normalizedSubtotal) {
            throw ValidationException::withMessages([
                'voucher_code' => 'Nominal potongan voucher tidak boleh melebihi atau sama dengan total biaya sewa.',
            ]);
        }

        $totalAmount = round($normalizedSubtotal - $discountAmount, 2);

        return [
            'voucher' => $voucher,
            'subtotal_amount' => $normalizedSubtotal,
            'discount_amount' => $discountAmount,
            'total_amount' => $totalAmount,
        ];
    }
}
