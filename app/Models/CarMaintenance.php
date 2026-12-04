<?php

namespace App\Models;

use Database\Factories\CarMaintenanceFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CarMaintenance extends Model
{
    /** @use HasFactory<CarMaintenanceFactory> */
    use HasFactory;

    public const TYPE_ROUTINE_SERVICE = 'routine_service';

    public const TYPE_DAMAGE_REPAIR = 'damage_repair';

    public const TYPE_COMPONENT_REPLACEMENT = 'component_replacement';

    public const TYPE_UNIT_PREPARATION = 'unit_preparation';

    /**
     * Daftar kode jenis perawatan beserta label Bahasa Indonesia untuk formulir dan tampilan.
     *
     * @var array<string, string>
     */
    public const TYPE_LABELS = [
        self::TYPE_ROUTINE_SERVICE => 'Servis Berkala',
        self::TYPE_DAMAGE_REPAIR => 'Perbaikan Kerusakan',
        self::TYPE_COMPONENT_REPLACEMENT => 'Penggantian Komponen',
        self::TYPE_UNIT_PREPARATION => 'Persiapan & Pembersihan Unit',
    ];

    public const STATUS_SCHEDULED = 'scheduled';

    public const STATUS_IN_PROGRESS = 'in_progress';

    public const STATUS_COMPLETED = 'completed';

    /**
     * Daftar kode status pengerjaan perawatan beserta label Bahasa Indonesia.
     *
     * @var array<string, string>
     */
    public const STATUS_LABELS = [
        self::STATUS_SCHEDULED => 'Dijadwalkan',
        self::STATUS_IN_PROGRESS => 'Dalam Proses',
        self::STATUS_COMPLETED => 'Selesai',
    ];

    /**
     * Daftar kolom yang aman diisi melalui mass assignment (fill/create/update).
     * Kolom recorded_by dan updated_by sengaja tidak dimasukkan agar tidak dapat dimanipulasi dari input formulir.
     *
     * @var list<string>
     */
    protected $fillable = [
        'car_id',
        'maintenance_type',
        'title',
        'description',
        'maintenance_date',
        'completed_at',
        'status',
        'odometer_km',
        'workshop_name',
        'result_notes',
    ];

    /**
     * Konversi otomatis tipe kolom database menjadi objek PHP/Carbon yang tepat.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'maintenance_date' => 'date',
            'completed_at' => 'datetime',
            'odometer_km' => 'integer',
        ];
    }

    /**
     * Relasi banyak-ke-satu menuju unit kendaraan yang dirawat.
     */
    public function car(): BelongsTo
    {
        // belongsTo() menghubungkan kolom car_id pada tabel car_maintenances ke primary key id di tabel cars.
        return $this->belongsTo(Car::class);
    }

    /**
     * Relasi banyak-ke-satu menuju pengguna (staf) yang pertama kali mencatat perawatan.
     */
    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    /**
     * Relasi banyak-ke-satu menuju pengguna (staf) yang terakhir memperbarui catatan.
     */
    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /**
     * Ambil label jenis perawatan berbahasa Indonesia dari konstanta TYPE_LABELS.
     */
    public function typeLabel(): string
    {
        // Operator ?? mengembalikan nilai fallback jika kode jenis tidak ditemukan di array TYPE_LABELS.
        return self::TYPE_LABELS[$this->maintenance_type] ?? ucfirst((string) $this->maintenance_type);
    }

    /**
     * Ambil label status pengerjaan berbahasa Indonesia dari konstanta STATUS_LABELS.
     */
    public function statusLabel(): string
    {
        return self::STATUS_LABELS[$this->status] ?? ucfirst((string) $this->status);
    }

    /**
     * Kembalikan kelas badge warna semantik Tailwind sesuai status perawatan saat ini.
     */
    public function statusBadgeClasses(): string
    {
        // Ekspresi match memetakan tiga status perawatan ke pasangan warna background, teks, dan border tema DriveEase.
        return match ($this->status) {
            self::STATUS_SCHEDULED => 'bg-info-surface text-info border border-info-line',
            self::STATUS_IN_PROGRESS => 'bg-warning-surface text-warning border border-warning-line',
            self::STATUS_COMPLETED => 'bg-success-surface text-success border border-success-line',
            default => 'bg-surface-hover text-ink border border-line',
        };
    }
}
