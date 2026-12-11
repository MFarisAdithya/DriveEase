<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Car;
use App\Models\User;
use App\Models\Voucher;
use App\Models\VoucherRedemption;
use App\Services\RentalScheduleService;
use App\Services\VoucherService;
use App\Support\SqlSearch;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Throwable;

class VoucherController extends Controller
{
    /**
     * Tampilkan daftar voucher promo beserta filter pencarian dan ringkasan pemakaian.
     */
    public function index(Request $request): View
    {
        $nowWib = CarbonImmutable::now(RentalScheduleService::TIMEZONE);
        $nowSql = $nowWib->format('Y-m-d H:i:s');

        // with('creator') dan withCount('redemptions') memuat pembuat voucher serta jumlah
        // riwayat penukaran sekaligus tanpa memicu query berulang (N+1) di dalam tabel Blade.
        $query = Voucher::query()
            ->with('creator:id,name')
            ->withCount('redemptions');

        if ($request->filled('search')) {
            $pattern = SqlSearch::containsPattern((string) $request->input('search'));
            $query->where(function ($builder) use ($pattern): void {
                $builder->where('code', 'ilike', $pattern)
                    ->orWhere('name', 'ilike', $pattern)
                    ->orWhere('description', 'ilike', $pattern);
            });
        }

        if ($request->filled('discount_type') && array_key_exists((string) $request->input('discount_type'), Voucher::TYPE_LABELS)) {
            $query->where('discount_type', (string) $request->input('discount_type'));
        }

        $statusFilter = (string) $request->input('status', '');
        if ($statusFilter === 'inactive') {
            $query->where('is_active', false);
        } elseif ($statusFilter === 'upcoming') {
            $query->where('is_active', true)->whereNotNull('starts_at')->where('starts_at', '>', $nowSql);
        } elseif ($statusFilter === 'expired') {
            $query->where('is_active', true)->whereNotNull('expires_at')->where('expires_at', '<', $nowSql);
        } elseif ($statusFilter === 'exhausted') {
            $query->where('is_active', true)->whereNotNull('usage_limit')->whereColumn('used_count', '>=', 'usage_limit');
        } elseif ($statusFilter === 'active') {
            $query->where('is_active', true)
                ->where(fn ($q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', $nowSql))
                ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>=', $nowSql))
                ->where(fn ($q) => $q->whereNull('usage_limit')->orWhereColumn('used_count', '<', 'usage_limit'));
        }

        $vouchers = $query->latest('id')->paginate(10)->withQueryString();

        $stats = [
            'total' => Voucher::query()->count(),
            'active' => Voucher::query()
                ->where('is_active', true)
                ->where(fn ($q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', $nowSql))
                ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>=', $nowSql))
                ->where(fn ($q) => $q->whereNull('usage_limit')->orWhereColumn('used_count', '<', 'usage_limit'))
                ->count(),
            'total_redemptions' => VoucherRedemption::query()
                ->where('status', VoucherRedemption::STATUS_APPLIED)
                ->count(),
            'inactive' => Voucher::query()->where('is_active', false)->count(),
        ];

        $typeLabels = Voucher::TYPE_LABELS;

        return view('admin.vouchers.index', compact('vouchers', 'stats', 'typeLabels'));
    }

    /**
     * Tampilkan formulir pembuatan voucher promo baru.
     */
    public function create(): View
    {
        $typeLabels = Voucher::TYPE_LABELS;

        return view('admin.vouchers.create', compact('typeLabels'));
    }

    /**
     * Simpan voucher promo baru setelah memvalidasi aturan potongan, kuota, dan masa berlaku.
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $this->validateVoucher($request);

        $voucher = new Voucher;
        $voucher->fill($validated);
        // created_by diisi langsung dari sesi admin yang terautentikasi di server.
        $voucher->created_by = $request->user()?->id;
        $voucher->saveOrFail();

        return redirect()->route('admin.vouchers.index')
            ->with('success', 'Voucher "'.$voucher->code.'" berhasil dibuat.');
    }

    /**
     * Tampilkan detail voucher beserta riwayat penukaran oleh pelanggan.
     */
    public function show(Voucher $voucher): View
    {
        $voucher->load('creator:id,name');
        $redemptions = $voucher->redemptions()
            ->with(['user:id,name,email', 'rental:id,rental_code,rental_status,total_amount'])
            ->latest('redeemed_at')
            ->paginate(10);

        return view('admin.vouchers.show', compact('voucher', 'redemptions'));
    }

    /**
     * Tampilkan formulir pengubahan data voucher promo.
     */
    public function edit(Voucher $voucher): View
    {
        $typeLabels = Voucher::TYPE_LABELS;

        return view('admin.vouchers.edit', compact('voucher', 'typeLabels'));
    }

    /**
     * Perbarui data voucher promo yang sudah ada.
     */
    public function update(Request $request, Voucher $voucher): RedirectResponse
    {
        $validated = $this->validateVoucher($request, $voucher);

        $voucher->fill($validated);
        $voucher->saveOrFail();

        return redirect()->route('admin.vouchers.index')
            ->with('success', 'Voucher "'.$voucher->code.'" berhasil diperbarui.');
    }

    /**
     * Aktifkan atau nonaktifkan voucher secara cepat tanpa menghapus riwayat penukaran.
     */
    public function toggleStatus(Voucher $voucher): RedirectResponse
    {
        $voucher->is_active = ! $voucher->is_active;
        $voucher->saveOrFail();

        $statusLabel = $voucher->is_active ? 'diaktifkan' : 'dinonaktifkan';

        return back()->with('success', 'Voucher "'.$voucher->code.'" berhasil '.$statusLabel.'.');
    }

    /**
     * Hapus voucher jika belum pernah ditukarkan pada transaksi mana pun.
     */
    public function destroy(Voucher $voucher): RedirectResponse
    {
        // Kunci baris voucher sebelum memeriksa riwayat penukaran dan rental terkait
        // agar voucher yang sudah dipakai transaksi tidak pernah terhapus saat bersamaan.
        $deletedCode = DB::transaction(function () use ($voucher): ?string {
            $lockedVoucher = Voucher::query()->lockForUpdate()->findOrFail($voucher->id);
            if ($lockedVoucher->redemptions()->exists() || $lockedVoucher->rentals()->exists()) {
                return null;
            }

            $code = $lockedVoucher->code;
            $lockedVoucher->delete();

            return $code;
        });

        if ($deletedCode === null) {
            return redirect()->route('admin.vouchers.index')
                ->with('error', 'Voucher "'.$voucher->code.'" tidak dapat dihapus karena sudah memiliki riwayat pemakaian. Nonaktifkan voucher apabila tidak lagi berlaku.');
        }

        return redirect()->route('admin.vouchers.index')
            ->with('success', 'Voucher "'.$deletedCode.'" berhasil dihapus.');
    }

    /**
     * Hitung pratinjau potongan voucher untuk formulir pemesanan langsung (walk-in) admin.
     */
    public function preview(
        Request $request,
        RentalScheduleService $scheduleService,
        VoucherService $voucherService
    ): JsonResponse {
        $validator = Validator::make($request->all(), [
            'customer_id' => ['required', 'integer', 'exists:users,id'],
            'car_id' => ['required', 'integer', 'exists:cars,id'],
            'pickup_at' => ['required', 'date'],
            'total_days' => ['required', 'integer', 'min:1', 'max:'.RentalScheduleService::MAX_DAYS],
            'voucher_code' => ['required', 'string', 'max:40'],
        ], [
            'customer_id.required' => 'Pilih pelanggan terlebih dahulu sebelum memeriksa voucher.',
            'car_id.required' => 'Pilih kendaraan terlebih dahulu sebelum memeriksa voucher.',
            'voucher_code.required' => 'Masukkan kode voucher terlebih dahulu.',
        ]);

        if ($validator->fails()) {
            throw new ValidationException($validator);
        }

        $validated = $validator->validated();
        $customer = User::query()->findOrFail((int) $validated['customer_id']);
        $car = Car::query()->findOrFail((int) $validated['car_id']);

        try {
            $pickupAt = $scheduleService->parsePickupAt((string) $validated['pickup_at']);
        } catch (Throwable) {
            throw ValidationException::withMessages([
                'pickup_at' => 'Format waktu pengambilan tidak valid.',
            ]);
        }

        $pricing = $scheduleService->calculatePricing($car, $pickupAt, (int) $validated['total_days']);
        $result = $voucherService->previewForBooking((string) $validated['voucher_code'], $customer, $pricing['total_amount']);

        return response()->json([
            'valid' => true,
            'voucher_code' => $result['voucher']->code,
            'voucher_name' => $result['voucher']->name,
            'discount_summary' => $result['voucher']->discountSummary(),
            'subtotal_amount' => $result['subtotal_amount'],
            'discount_amount' => $result['discount_amount'],
            'total_amount' => $result['total_amount'],
        ]);
    }

    /**
     * Validasi seluruh input master voucher termasuk keunikan kode case-insensitive di PostgreSQL.
     *
     * @return array<string, mixed>
     */
    private function validateVoucher(Request $request, ?Voucher $voucher = null): array
    {
        if (is_string($request->input('code'))) {
            $request->merge(['code' => Voucher::normalizeCode($request->input('code'))]);
        }

        $discountType = (string) $request->input('discount_type', '');

        $rules = [
            'code' => [
                'required',
                'string',
                'min:3',
                'max:40',
                'regex:/^[A-Z0-9_-]+$/',
                Rule::unique('vouchers', 'code')->ignore($voucher?->id),
                function (string $attribute, mixed $value, Closure $fail) use ($voucher): void {
                    if (! is_string($value)) {
                        return;
                    }

                    $exists = Voucher::query()
                        ->whereRaw('LOWER(code) = ?', [strtolower($value)])
                        ->when($voucher !== null, fn ($q) => $q->where('id', '!=', $voucher->id))
                        ->exists();

                    if ($exists) {
                        $fail('Kode voucher sudah terdaftar.');
                    }
                },
            ],
            'name' => ['required', 'string', 'min:3', 'max:120'],
            'description' => ['nullable', 'string', 'max:1000'],
            'discount_type' => ['required', Rule::in(array_keys(Voucher::TYPE_LABELS))],
            'discount_value' => [
                'required',
                'numeric',
                'min:1',
                $discountType === Voucher::TYPE_PERCENT ? 'max:99' : 'max:99999999',
            ],
            'max_discount_amount' => ['nullable', 'numeric', 'min:1', 'max:99999999'],
            'min_transaction_amount' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'usage_limit' => [
                'nullable',
                'integer',
                'min:1',
                function (string $attribute, mixed $value, Closure $fail) use ($voucher): void {
                    if ($voucher !== null && $value !== null && (int) $value < (int) $voucher->used_count) {
                        $fail('Kuota total tidak boleh lebih kecil daripada jumlah pemakaian saat ini ('.$voucher->used_count.').');
                    }
                },
            ],
            'usage_limit_per_user' => ['required', 'integer', 'min:1', 'max:100'],
            'starts_at' => ['nullable', 'date'],
            'expires_at' => ['nullable', 'date', 'after:starts_at'],
            'is_active' => ['nullable', 'boolean'],
        ];

        $messages = [
            'code.required' => 'Kode voucher wajib diisi.',
            'code.min' => 'Kode voucher minimal 3 karakter.',
            'code.max' => 'Kode voucher maksimal 40 karakter.',
            'code.regex' => 'Kode voucher hanya boleh berisi huruf, angka, tanda hubung (-), atau garis bawah (_).',
            'code.unique' => 'Kode voucher sudah terdaftar.',
            'name.required' => 'Nama voucher wajib diisi.',
            'discount_type.required' => 'Jenis potongan wajib dipilih.',
            'discount_value.required' => 'Nilai potongan wajib diisi.',
            'discount_value.min' => 'Nilai potongan minimal 1.',
            'discount_value.max' => $discountType === Voucher::TYPE_PERCENT
                ? 'Potongan persentase maksimal 99%.'
                : 'Nominal potongan melebihi batas maksimum.',
            'max_discount_amount.min' => 'Batas maksimum potongan minimal Rp 1.',
            'min_transaction_amount.min' => 'Minimal transaksi tidak boleh negatif.',
            'usage_limit.min' => 'Kuota total minimal 1.',
            'usage_limit_per_user.required' => 'Batas pemakaian per pelanggan wajib diisi.',
            'usage_limit_per_user.min' => 'Batas pemakaian per pelanggan minimal 1.',
            'expires_at.after' => 'Tanggal berakhir harus lebih lambat daripada tanggal mulai.',
        ];

        $validated = $request->validate($rules, $messages);

        $startsAt = ! empty($validated['starts_at'])
            ? CarbonImmutable::parse((string) $validated['starts_at'], RentalScheduleService::TIMEZONE)
            : null;
        $expiresAt = ! empty($validated['expires_at'])
            ? CarbonImmutable::parse((string) $validated['expires_at'], RentalScheduleService::TIMEZONE)
            : null;

        return [
            'code' => $validated['code'],
            'name' => trim((string) $validated['name']),
            'description' => isset($validated['description']) && trim((string) $validated['description']) !== ''
                ? trim((string) $validated['description'])
                : null,
            'discount_type' => $validated['discount_type'],
            'discount_value' => round((float) $validated['discount_value'], 2),
            'max_discount_amount' => $validated['discount_type'] === Voucher::TYPE_PERCENT && isset($validated['max_discount_amount']) && $validated['max_discount_amount'] !== ''
                ? round((float) $validated['max_discount_amount'], 2)
                : null,
            'min_transaction_amount' => isset($validated['min_transaction_amount']) && $validated['min_transaction_amount'] !== ''
                ? round((float) $validated['min_transaction_amount'], 2)
                : 0.0,
            'usage_limit' => isset($validated['usage_limit']) && $validated['usage_limit'] !== ''
                ? (int) $validated['usage_limit']
                : null,
            'usage_limit_per_user' => (int) $validated['usage_limit_per_user'],
            'starts_at' => $startsAt,
            'expires_at' => $expiresAt,
            'is_active' => $request->boolean('is_active'),
        ];
    }
}
