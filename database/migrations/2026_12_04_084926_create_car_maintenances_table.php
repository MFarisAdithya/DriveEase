<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Buat tabel car_maintenances untuk menyimpan riwayat perawatan dan servis armada oleh staf (S-05).
     */
    public function up(): void
    {
        // Schema::create() membuat tabel baru bernama 'car_maintenances' di PostgreSQL.
        // Closure menerima objek Blueprint $table untuk mendefinisikan kolom, relasi, dan indeks.
        Schema::create('car_maintenances', function (Blueprint $table): void {
            $table->id();

            // foreignId('car_id') membuat kolom BIGINT dan constrained('cars')->cascadeOnDelete()
            // mengikat foreign key ke tabel cars. Jika unit tanpa histori sewa dihapus permanen,
            // log perawatannya ikut terhapus; untuk unit bersejarah yang diarsipkan, log tetap utuh.
            $table->foreignId('car_id')->constrained('cars')->cascadeOnDelete();

            // Kolom recorded_by dan updated_by mencatat ID staf pencatat dan pembaru terakhir.
            // nullOnDelete() menjaga catatan perawatan tetap ada meski akun staf dihapus.
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();

            // Kolom atribut perawatan fisik tanpa kolom nominal/biaya agar peran staf tetap terpisah dari keuangan.
            $table->string('maintenance_type', 32);
            $table->string('title', 150);
            $table->text('description');
            $table->date('maintenance_date');
            $table->timestamp('completed_at')->nullable();
            $table->string('status', 24)->default('scheduled');
            $table->unsignedInteger('odometer_km')->nullable();
            $table->string('workshop_name', 120)->nullable();
            $table->text('result_notes')->nullable();
            $table->timestamps();

            // Indeks gabungan mempercepat filter riwayat perawatan per mobil dan per status pada daftar staf.
            $table->index(['car_id', 'maintenance_date']);
            $table->index(['status', 'maintenance_date']);
        });
    }

    /**
     * Hapus tabel car_maintenances ketika migration di-rollback.
     */
    public function down(): void
    {
        Schema::dropIfExists('car_maintenances');
    }
};
