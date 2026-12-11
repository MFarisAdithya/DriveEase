<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VoucherRedemption extends Model
{
    use HasFactory;

    public const STATUS_APPLIED = 'applied';

    public const STATUS_RELEASED = 'released';

    /**
     * Daftar kolom yang boleh diisi melalui mass assignment.
     *
     * @var list<string>
     */
    protected $fillable = [
        'voucher_id',
        'user_id',
        'rental_id',
        'discount_amount',
        'status',
        'redeemed_at',
        'released_at',
        'release_reason',
    ];

    /**
     * Konversi tipe kolom angka dan timestamp pemakaian voucher.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'discount_amount' => 'decimal:2',
            'redeemed_at' => 'datetime',
            'released_at' => 'datetime',
        ];
    }

    /**
     * Relasi banyak-ke-satu menuju voucher yang dipakai.
     */
    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class);
    }

    /**
     * Relasi banyak-ke-satu menuju pelanggan penerima potongan voucher.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Relasi satu-ke-satu terbalik menuju transaksi rental terkait.
     */
    public function rental(): BelongsTo
    {
        return $this->belongsTo(Rental::class);
    }

    /**
     * Kembalikan label status pemakaian voucher berbahasa Indonesia.
     */
    public function statusLabel(): string
    {
        return match ($this->status) {
            self::STATUS_APPLIED => 'Digunakan',
            self::STATUS_RELEASED => 'Dikembalikan',
            default => ucfirst((string) $this->status),
        };
    }
}
