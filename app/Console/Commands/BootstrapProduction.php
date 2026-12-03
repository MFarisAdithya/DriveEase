<?php

namespace App\Console\Commands;

use App\Models\Car;
use App\Models\CarType;
use App\Models\RentalSetting;
use App\Models\Role;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class BootstrapProduction extends Command
{
    protected $signature = 'driveease:bootstrap-production';

    protected $description = 'Inisialisasi idempoten peran, pengaturan awal, akun pengelola produksi, dan katalog awal jika database masih kosong';

    public function handle(): int
    {
        // firstOrCreate() memastikan tiga peran inti selalu tersedia di database baru
        // tanpa menduplikasi baris apabila perintah dijalankan ulang saat redeploy.
        $adminRole = Role::query()->firstOrCreate(
            ['name' => 'admin'],
            ['display_name' => 'Administrator']
        );
        $staffRole = Role::query()->firstOrCreate(
            ['name' => 'staff'],
            ['display_name' => 'Staf Operasional']
        );
        Role::query()->firstOrCreate(
            ['name' => 'customer'],
            ['display_name' => 'Pelanggan']
        );

        // insertOrIgnore() hanya menyisipkan baris pengaturan id = 1 bila belum ada,
        // sehingga perubahan profil bisnis dan rekening bank admin di UI tidak tertimpa.
        // Kolom bank diisi string kosong agar memenuhi constraint NOT NULL sambil tetap
        // membuat hasValidPaymentAccount() bernilai false hingga admin mengisinya.
        $defaultInfo = RentalSetting::defaultPublicInfo();
        DB::table('rental_settings')->insertOrIgnore([
            'id' => 1,
            'business_name' => $defaultInfo->business_name,
            'services' => $defaultInfo->services,
            'address' => $defaultInfo->address,
            'contact' => $defaultInfo->contact,
            'operating_hours' => $defaultInfo->operating_hours,
            'terms' => $defaultInfo->terms,
            'bank_name' => '',
            'account_number' => '',
            'account_holder' => '',
        ]);

        $adminConfig = config('deployment.admin', []);
        if (! $this->provisionAccount(
            $adminRole,
            'Admin',
            $adminConfig['email'] ?? null,
            $adminConfig['password'] ?? null,
            (string) ($adminConfig['name'] ?? 'Admin DriveEase'),
            (string) ($adminConfig['phone'] ?? '081234567890'),
        )) {
            return self::FAILURE;
        }

        $staffConfig = config('deployment.staff', []);
        if (! $this->provisionAccount(
            $staffRole,
            'Staf',
            $staffConfig['email'] ?? null,
            $staffConfig['password'] ?? null,
            (string) ($staffConfig['name'] ?? 'Staf Operasional DriveEase'),
            (string) ($staffConfig['phone'] ?? '081234567891'),
        )) {
            return self::FAILURE;
        }

        if ((bool) config('deployment.seed_initial_fleet', true) && Car::query()->count() === 0) {
            $this->seedInitialFleet();
            $this->info('Katalog armada awal berhasil diinisialisasi.');
        }

        $this->info('Bootstrap produksi DriveEase selesai.');

        return self::SUCCESS;
    }

    /**
     * Buat akun pengelola awal secara idempoten apabila email dan kata sandi valid tersedia.
     */
    private function provisionAccount(
        Role $role,
        string $label,
        mixed $email,
        mixed $password,
        string $name,
        string $phone
    ): bool {
        $normalizedEmail = strtolower(trim((string) $email));
        $rawPassword = (string) $password;

        // Jika salah satu variabel tidak diisi, lewati pembuatan akun tanpa menghentikan startup.
        if ($normalizedEmail === '' || trim($rawPassword) === '') {
            $this->line("Lewati inisialisasi akun {$label} (email/kata sandi belum dikonfigurasi).");

            return true;
        }

        // Tolak domain demo @driveease.test karena AuthController memblokir akun demo di produksi.
        if (str_ends_with($normalizedEmail, '@driveease.test')) {
            $this->error("Email {$label} ({$normalizedEmail}) menggunakan domain @driveease.test yang diblokir pada lingkungan produksi.");

            return false;
        }

        if (strlen($rawPassword) < 8) {
            $this->error("Kata sandi {$label} minimal harus 8 karakter.");

            return false;
        }

        // firstOrCreate() menjaga agar kata sandi admin yang sudah diganti di aplikasi
        // tidak pernah tertimpa kembali saat kontainer melakukan restart atau redeploy.
        User::query()->firstOrCreate(
            ['email' => $normalizedEmail],
            [
                'role_id' => $role->id,
                'name' => trim($name) !== '' ? trim($name) : $label.' DriveEase',
                'password' => Hash::make($rawPassword),
                'phone' => trim($phone) !== '' ? trim($phone) : '081234567890',
                'email_verified_at' => now(),
            ]
        );

        return true;
    }

    /**
     * Isi kategori dan 10 armada awal hanya ketika tabel cars masih kosong.
     */
    private function seedInitialFleet(): void
    {
        $canonicalTypes = [
            'MPV' => 'Multi Purpose Vehicle dan minivan lapang yang nyaman untuk keluarga maupun perjalanan rombongan.',
            'SUV' => 'Sport Utility Vehicle tangguh dengan kabin lega dan ground clearance tinggi.',
            'Sedan' => 'Sedan modern dengan kenyamanan kabin senyap dan pengendalian presisi.',
            'City Car' => 'Mobil kompak lincah, mudah diparkir, dan hemat bahan bakar untuk aktivitas perkotaan.',
            'Electric' => 'Kendaraan listrik modern bebas emisi dengan akselerasi instan dan kabin senyap.',
            'Convertible' => 'Mobil sport atap terbuka berkarakter mewah untuk pengalaman berkendara istimewa.',
        ];

        $initialFleet = [
            [
                'category' => 'Sedan',
                'name' => 'Toyota Corolla LE',
                'brand' => 'Toyota',
                'model_year' => 2023,
                'transmission' => 'automatic',
                'capacity' => 5,
                'price_per_day' => 550000,
                'plate_number' => 'B 1421 TUA',
                'description' => 'Referensi 2023 Toyota Corolla LE. Sedan irit dan stabil dengan transmisi otomatis CVT serta kabin nyaman untuk 5 penumpang.',
            ],
            [
                'category' => 'Sedan',
                'name' => 'Subaru WRX Base',
                'brand' => 'Subaru',
                'model_year' => 2023,
                'transmission' => 'manual',
                'capacity' => 5,
                'price_per_day' => 950000,
                'plate_number' => 'B 2532 TUB',
                'description' => 'Referensi 2023 Subaru WRX Base. Sedan sport bertenaga turbo dengan transmisi manual 6-percepatan dan penggerak semua roda.',
            ],
            [
                'category' => 'SUV',
                'name' => 'Volkswagen Tiguan SE',
                'brand' => 'Volkswagen',
                'model_year' => 2021,
                'transmission' => 'automatic',
                'capacity' => 7,
                'price_per_day' => 750000,
                'plate_number' => 'B 3643 TUC',
                'description' => 'Referensi 2021 Volkswagen Tiguan SE. SUV Eropa serbaguna berkapasitas 7 penumpang dengan suspensi mantap dan interior lega.',
            ],
            [
                'category' => 'SUV',
                'name' => 'Kia Telluride EX X-Line',
                'brand' => 'Kia',
                'model_year' => 2023,
                'transmission' => 'automatic',
                'capacity' => 7,
                'price_per_day' => 1100000,
                'plate_number' => 'B 4754 TUD',
                'description' => 'Referensi 2023 Kia Telluride EX X-Line. SUV premium tiga baris berkapasitas 7 penumpang dengan fitur keselamatan lengkap.',
            ],
            [
                'category' => 'MPV',
                'name' => 'Chrysler Pacifica Touring L',
                'brand' => 'Chrysler',
                'model_year' => 2024,
                'transmission' => 'automatic',
                'capacity' => 7,
                'price_per_day' => 900000,
                'plate_number' => 'B 5865 TUE',
                'description' => 'Referensi 2024 Chrysler Pacifica Touring L. Minivan keluarga mewah berkapasitas 7 penumpang dengan pintu geser elektrik.',
            ],
            [
                'category' => 'MPV',
                'name' => 'Honda Odyssey EX-L',
                'brand' => 'Honda',
                'model_year' => 2018,
                'transmission' => 'automatic',
                'capacity' => 8,
                'price_per_day' => 700000,
                'plate_number' => 'B 6976 TUF',
                'description' => 'Referensi 2018 Honda Odyssey EX-L. MPV berkapasitas hingga 8 penumpang dengan jok kulit nyaman dan bagasi luas.',
            ],
            [
                'category' => 'City Car',
                'name' => 'Kia Soul LX',
                'brand' => 'Kia',
                'model_year' => 2025,
                'transmission' => 'automatic',
                'capacity' => 5,
                'price_per_day' => 475000,
                'plate_number' => 'B 7187 TUG',
                'description' => 'Referensi 2025 Kia Soul LX. Hatchback kompak bergaya unik dengan kabin tinggi yang lega dan mudah bermanuver di kota.',
            ],
            [
                'category' => 'Electric',
                'name' => 'Polestar 4 Base',
                'brand' => 'Polestar',
                'model_year' => 2026,
                'transmission' => 'automatic',
                'capacity' => 5,
                'price_per_day' => 1350000,
                'plate_number' => 'B 8298 TUH',
                'description' => 'Referensi 2026 Polestar 4 Base. SUV coupe listrik modern dengan desain minimalis Skandinavia dan jarak tempuh jauh.',
            ],
            [
                'category' => 'Electric',
                'name' => 'Tesla Model 3 Mid Range',
                'brand' => 'Tesla',
                'model_year' => 2018,
                'transmission' => 'automatic',
                'capacity' => 5,
                'price_per_day' => 1250000,
                'plate_number' => 'B 9319 TUI',
                'description' => 'Referensi 2018 Tesla Model 3 Mid Range. Sedan listrik futuristik dengan layar sentuh terpusat dan akselerasi responsif.',
            ],
            [
                'category' => 'Convertible',
                'name' => 'Porsche 911 Carrera',
                'brand' => 'Porsche',
                'model_year' => 2026,
                'transmission' => 'automatic',
                'capacity' => 4,
                'price_per_day' => 2800000,
                'plate_number' => 'B 9911 TUJ',
                'description' => 'Referensi 2026 Porsche 911 Carrera. Mobil sport ikonik atap terbuka dengan performa tinggi dan handling presisi.',
            ],
        ];

        DB::transaction(function () use ($canonicalTypes, $initialFleet): void {
            $typeMap = [];
            foreach ($canonicalTypes as $typeName => $typeDescription) {
                $type = CarType::query()->firstOrCreate(
                    ['name' => $typeName],
                    ['description' => $typeDescription]
                );
                $typeMap[$typeName] = $type->id;
            }

            foreach ($initialFleet as $vehicle) {
                Car::query()->create([
                    'car_type_id' => $typeMap[$vehicle['category']],
                    'name' => $vehicle['name'],
                    'brand' => $vehicle['brand'],
                    'model_year' => $vehicle['model_year'],
                    'transmission' => $vehicle['transmission'],
                    'capacity' => $vehicle['capacity'],
                    'price_per_day' => $vehicle['price_per_day'],
                    'plate_number' => $vehicle['plate_number'],
                    'status' => 'available',
                    'readiness_status' => Car::READINESS_READY,
                    'image' => null,
                    'description' => $vehicle['description'],
                ]);
            }
        });
    }
}
