<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Buat tabel vouchers serta voucher_redemptions dan tambahkan kolom potongan voucher ke tabel rentals.
     */
    public function up(): void
    {
        // Schema::create() membuat tabel master voucher promo yang dikelola oleh admin.
        Schema::create('vouchers', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('name', 120);
            $table->text('description')->nullable();
            $table->string('discount_type', 16);
            $table->decimal('discount_value', 12, 2);
            $table->decimal('max_discount_amount', 12, 2)->nullable();
            $table->decimal('min_transaction_amount', 12, 2)->default(0);
            $table->unsignedInteger('usage_limit')->nullable();
            $table->unsignedInteger('usage_limit_per_user')->default(1);
            $table->unsignedInteger('used_count')->default(0);
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->boolean('is_active')->default(true);

            // nullOnDelete() mempertahankan data voucher bila akun admin pembuat dihapus.
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            // Indeks mempercepat pemeriksaan voucher aktif sesuai rentang waktu berlaku.
            $table->index(['is_active', 'starts_at', 'expires_at']);
        });

        // Schema::table() menambahkan kolom snapshot voucher pada rentals agar tagihan historis
        // tetap akurat meskipun nominal atau status voucher diubah admin di masa depan.
        Schema::table('rentals', function (Blueprint $table): void {
            $table->foreignId('voucher_id')->nullable()->after('car_id')->constrained('vouchers')->nullOnDelete();
            $table->string('voucher_code', 40)->nullable()->after('voucher_id');
            $table->decimal('subtotal_amount', 12, 2)->nullable()->after('daily_price');
            $table->decimal('discount_amount', 12, 2)->default(0)->after('subtotal_amount');
        });

        // Tabel voucher_redemptions mencatat setiap pemakaian voucher per transaksi agar kuota
        // per pengguna dan pengembalian kuota saat pembatalan belum bayar dapat diaudit.
        Schema::create('voucher_redemptions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('voucher_id')->constrained('vouchers')->restrictOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('rental_id')->unique()->constrained('rentals')->cascadeOnDelete();
            $table->decimal('discount_amount', 12, 2);
            $table->string('status', 20)->default('applied');
            $table->timestamp('redeemed_at');
            $table->timestamp('released_at')->nullable();
            $table->string('release_reason', 255)->nullable();
            $table->timestamps();

            $table->index(['voucher_id', 'user_id', 'status']);
            $table->index(['voucher_id', 'status']);
        });
    }

    /**
     * Hapus tabel voucher_redemptions, kolom voucher pada rentals, dan tabel vouchers saat rollback.
     */
    public function down(): void
    {
        Schema::dropIfExists('voucher_redemptions');

        Schema::table('rentals', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('voucher_id');
            $table->dropColumn(['voucher_code', 'subtotal_amount', 'discount_amount']);
        });

        Schema::dropIfExists('vouchers');
    }
};
