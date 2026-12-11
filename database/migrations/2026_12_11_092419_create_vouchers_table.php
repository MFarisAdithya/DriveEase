<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // 1. Tabel master voucher yang dibuat admin
        Schema::create('vouchers', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();            // contoh: HEMAT50K, DISKON10
            $table->string('discount_type', 15);             // 'fixed' (Rp) atau 'percent' (%)
            $table->unsignedInteger('discount_value');       // contoh: 50000 atau 10
            $table->unsignedInteger('quota')->default(10);   // sisa kuota pemakaian
            $table->date('expires_at')->nullable();          // batas tanggal berlaku (boleh kosong)
            $table->boolean('is_active')->default(true);     // aktif / nonaktif
            $table->timestamps();
        });

        // 2. Tambah 2 kolom catatan voucher di tabel rentals
        Schema::table('rentals', function (Blueprint $table) {
            $table->string('voucher_code', 30)->nullable()->after('car_id');
            $table->decimal('discount_amount', 12, 2)->default(0)->after('daily_price');
        });
    }

        public function down(): void
    {
        if (Schema::hasColumns('rentals', ['voucher_code', 'discount_amount'])) {
            Schema::table('rentals', function (Blueprint $table) {
                $table->dropColumn(['voucher_code', 'discount_amount']);
            });
        }

        Schema::dropIfExists('vouchers');
    }
};
