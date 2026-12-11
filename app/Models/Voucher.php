<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Voucher extends Model
{
    // Kolom yang boleh diisi lewat Voucher::create(...)
    protected $fillable = [
        'code',
        'discount_type',
        'discount_value',
        'quota',
        'expires_at',
        'is_active',
    ];

    // Konversi otomatis tipe data saat dibaca dari database
    protected function casts(): array
    {
        return [
            'discount_value' => 'integer',
            'quota' => 'integer',
            'expires_at' => 'date',
            'is_active' => 'boolean',
        ];
    }

    // Helper sederhana untuk menghitung besar potongan rupiah dari subtotal
    public function hitungPotongan(float $subtotal): float
    {
        if ($this->discount_type === 'percent') {
            return round($subtotal * ($this->discount_value / 100), 2);
        }

        return (float) $this->discount_value;
    }
}