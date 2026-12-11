<?php

namespace Database\Factories;

use App\Models\Voucher;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Voucher>
 */
class VoucherFactory extends Factory
{
    /**
     * Definisikan nilai bawaan model Voucher untuk kebutuhan pengujian.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => 'PROMO'.Str::upper(Str::random(6)),
            'name' => 'Promo Sewa Hemat '.fake()->words(2, true),
            'description' => fake()->sentence(6),
            'discount_type' => Voucher::TYPE_FIXED,
            'discount_value' => 50000,
            'max_discount_amount' => null,
            'min_transaction_amount' => 0,
            'usage_limit' => 20,
            'usage_limit_per_user' => 1,
            'used_count' => 0,
            'starts_at' => null,
            'expires_at' => now('Asia/Jakarta')->addDays(14),
            'is_active' => true,
        ];
    }
}
