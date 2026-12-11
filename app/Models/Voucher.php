<?php

namespace App\Models;

use App\Services\RentalScheduleService;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Database\Factories\VoucherFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Voucher extends Model
{
    /** @use HasFactory<VoucherFactory> */
    use HasFactory;

    public const TYPE_FIXED = 'fixed';

    public const TYPE_PERCENT = 'percent';

    /**
     * Peta kode jenis potongan ke label Bahasa Indonesia untuk formulir dan tabel admin.
     *
     * @var array<string, string>
     */
    public const TYPE_LABELS = [
        self::TYPE_FIXED => 'Potongan Nominal (Rp)',
        self::TYPE_PERCENT => 'Potongan Persentase (%)',
    ];

    /**
     * Daftar kolom yang boleh diisi melalui mass assignment.
     * Kolom used_count dan created_by dikecualikan agar tidak dapat dimanipulasi dari input formulir.
     *
     * @var list<string>
     */
    protected $fillable = [
        'code',
        'name',
        'description',
        'discount_type',
        'discount_value',
        'max_discount_amount',
        'min_transaction_amount',
        'usage_limit',
        'usage_limit_per_user',
        'starts_at',
        'expires_at',
        'is_active',
    ];

    /**
     * Konversi tipe kolom angka, tanggal, dan boolean secara otomatis oleh Eloquent.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'discount_value' => 'decimal:2',
            'max_discount_amount' => 'decimal:2',
            'min_transaction_amount' => 'decimal:2',
            'usage_limit' => 'integer',
            'usage_limit_per_user' => 'integer',
            'used_count' => 'integer',
            'starts_at' => 'datetime',
            'expires_at' => 'datetime',
            'is_active' => 'boolean',
        ];
    }

    /**
     * Relasi banyak-ke-satu menuju admin pembuat voucher.
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Relasi satu-ke-banyak menuju riwayat pemakaian voucher oleh pelanggan.
     */
    public function redemptions(): HasMany
    {
        return $this->hasMany(VoucherRedemption::class);
    }

    /**
     * Relasi satu-ke-banyak menuju transaksi penyewaan yang memakai voucher ini.
     */
    public function rentals(): HasMany
    {
        return $this->hasMany(Rental::class);
    }

    /**
     * Seragamkan kode voucher ke huruf kapital tanpa spasi tepi sebelum disimpan atau dicari.
     */
    public static function normalizeCode(string $code): string
    {
        return Str::upper(trim($code));
    }

    /**
     * Kembalikan label jenis potongan berbahasa Indonesia.
     */
    public function typeLabel(): string
    {
        return self::TYPE_LABELS[$this->discount_type] ?? ucfirst((string) $this->discount_type);
    }

    /**
     * Ringkas nilai potongan voucher untuk ditampilkan di tabel, detail, dan pratinjau.
     */
    public function discountSummary(): string
    {
        if ($this->discount_type === self::TYPE_PERCENT) {
            $percentText = rtrim(rtrim(number_format((float) $this->discount_value, 2, ',', '.'), '0'), ',').'%';
            if ($this->max_discount_amount !== null && (float) $this->max_discount_amount > 0) {
                return $percentText.' (maks. Rp '.number_format((float) $this->max_discount_amount, 0, ',', '.').')';
            }

            return $percentText;
        }

        return 'Rp '.number_format((float) $this->discount_value, 0, ',', '.');
    }

    /**
     * Hitung sisa kuota global voucher, atau null bila kuota tidak dibatasi.
     */
    public function remainingQuota(): ?int
    {
        if ($this->usage_limit === null) {
            return null;
        }

        return max(0, (int) $this->usage_limit - (int) $this->used_count);
    }

    /**
     * Periksa apakah waktu mulai voucher belum tiba menurut zona waktu WIB.
     */
    public function isNotStarted(?CarbonInterface $at = null): bool
    {
        if ($this->starts_at === null) {
            return false;
        }

        $reference = $at
            ? CarbonImmutable::instance($at)->timezone(RentalScheduleService::TIMEZONE)
            : CarbonImmutable::now(RentalScheduleService::TIMEZONE);

        return $reference->lessThan(CarbonImmutable::instance($this->starts_at)->timezone(RentalScheduleService::TIMEZONE));
    }

    /**
     * Periksa apakah masa berlaku voucher sudah berakhir menurut zona waktu WIB.
     */
    public function isExpired(?CarbonInterface $at = null): bool
    {
        if ($this->expires_at === null) {
            return false;
        }

        $reference = $at
            ? CarbonImmutable::instance($at)->timezone(RentalScheduleService::TIMEZONE)
            : CarbonImmutable::now(RentalScheduleService::TIMEZONE);

        return $reference->greaterThan(CarbonImmutable::instance($this->expires_at)->timezone(RentalScheduleService::TIMEZONE));
    }

    /**
     * Tentukan status ketersediaan voucher saat ini (inactive, upcoming, expired, exhausted, atau active).
     */
    public function availabilityStatus(?CarbonInterface $at = null): string
    {
        if (! $this->is_active) {
            return 'inactive';
        }

        if ($this->isNotStarted($at)) {
            return 'upcoming';
        }

        if ($this->isExpired($at)) {
            return 'expired';
        }

        if ($this->usage_limit !== null && (int) $this->used_count >= (int) $this->usage_limit) {
            return 'exhausted';
        }

        return 'active';
    }

    /**
     * Kembalikan label status ketersediaan voucher berbahasa Indonesia.
     */
    public function availabilityLabel(?CarbonInterface $at = null): string
    {
        return match ($this->availabilityStatus($at)) {
            'inactive' => 'Nonaktif',
            'upcoming' => 'Belum Berlaku',
            'expired' => 'Kedaluwarsa',
            'exhausted' => 'Kuota Habis',
            default => 'Aktif',
        };
    }

    /**
     * Kembalikan kelas badge Tailwind semantik sesuai status ketersediaan voucher.
     */
    public function availabilityBadgeClasses(?CarbonInterface $at = null): string
    {
        return match ($this->availabilityStatus($at)) {
            'active' => 'bg-success-surface text-success border border-success-line',
            'upcoming' => 'bg-info-surface text-info border border-info-line',
            'exhausted' => 'bg-warning-surface text-warning border border-warning-line',
            default => 'bg-danger-surface text-danger border border-danger-line',
        };
    }

    /**
     * Hitung nominal potongan rupiah berdasarkan subtotal sewa sebelum diskon.
     */
    public function calculateDiscount(float $subtotal): float
    {
        if ($subtotal <= 0) {
            return 0.0;
        }

        if ($this->discount_type === self::TYPE_PERCENT) {
            $discount = round($subtotal * ((float) $this->discount_value / 100), 2);
            if ($this->max_discount_amount !== null && (float) $this->max_discount_amount > 0) {
                $discount = min($discount, round((float) $this->max_discount_amount, 2));
            }

            return $discount;
        }

        return round((float) $this->discount_value, 2);
    }
}
