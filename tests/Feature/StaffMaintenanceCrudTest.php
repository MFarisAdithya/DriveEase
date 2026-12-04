<?php

namespace Tests\Feature;

use App\Models\Car;
use App\Models\CarMaintenance;
use App\Models\CarType;
use App\Models\Role;
use App\Models\User;
use App\Services\RentalBookingService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class StaffMaintenanceCrudTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        DB::table('rental_settings')->upsert([
            'id' => 1,
            'business_name' => 'DriveEase Uji Perawatan',
            'services' => 'Sewa mobil lepas kunci',
            'address' => 'Jl. Uji Perawatan No. 1',
            'contact' => '081234567890',
            'operating_hours' => '08.00-21.00 WIB',
            'terms' => 'Ketentuan uji perawatan armada.',
            'bank_name' => 'Bank Uji DriveEase',
            'account_number' => '123456789012',
            'account_holder' => 'PT DriveEase Uji',
        ], ['id']);
    }

    public function test_staff_maintenance_routes_enforce_rbac_and_reject_deactivated_staff(): void
    {
        $admin = $this->createUserWithRole('admin');
        $customer = $this->createUserWithRole('customer');
        $deactivatedStaff = $this->createUserWithRole('staff', ['deactivated_at' => now()]);
        $car = $this->createBookableCar();
        $maintenance = CarMaintenance::factory()->create([
            'car_id' => $car->id,
        ]);

        // Tamu harus diarahkan ke halaman login.
        $this->get(route('staff.maintenances.index'))->assertRedirect(route('login'));

        // Pelanggan dan admin tidak boleh mengakses endpoint khusus staf.
        $this->actingAs($customer)->get(route('staff.maintenances.index'))->assertForbidden();
        $this->actingAs($admin)->get(route('staff.maintenances.index'))->assertForbidden();
        $this->actingAs($customer)->post(route('staff.maintenances.store'), [])->assertForbidden();
        $this->actingAs($admin)->delete(route('staff.maintenances.destroy', $maintenance))->assertForbidden();

        // Staf yang sudah dinonaktifkan harus kehilangan akses.
        $this->actingAs($deactivatedStaff)->get(route('staff.maintenances.index'))->assertRedirect(route('login'));
    }

    public function test_staff_can_create_filter_search_update_and_delete_maintenance_logs_with_readiness_sync(): void
    {
        $staff1 = $this->createUserWithRole('staff');
        $staff2 = $this->createUserWithRole('staff');
        $customer = $this->createVerifiedCustomer();
        $car = $this->createBookableCar(['name' => 'Toyota Avanza_100%']);
        $otherCar = $this->createBookableCar(['name' => 'Honda Brio Standar']);

        // Buat pesanan mendatang agar dapat menguji deteksi dampak saat perawatan masuk status Dalam Proses.
        $pickupAt = CarbonImmutable::now('Asia/Jakarta')->addDays(2)->setTime(10, 0);
        $upcomingRental = app(RentalBookingService::class)->createBooking($customer, $car->id, $pickupAt, 1, true);

        // 1. CREATE (dijadwalkan) + uji proteksi mass assignment pada recorded_by & updated_by.
        $this->actingAs($staff1)->post(route('staff.maintenances.store'), [
            'car_id' => $car->id,
            'maintenance_type' => CarMaintenance::TYPE_ROUTINE_SERVICE,
            'title' => 'Servis berkala_50% km 40rb',
            'description' => 'Ganti oli mesin, filter udara, dan cek rem.',
            'maintenance_date' => now('Asia/Jakarta')->toDateString(),
            'status' => CarMaintenance::STATUS_SCHEDULED,
            'odometer_km' => 40200,
            'workshop_name' => 'Bengkel Resmi_100%',
            'recorded_by' => $staff2->id,
            'updated_by' => $staff2->id,
        ])->assertRedirect(route('staff.maintenances.index'));

        $maintenance = CarMaintenance::query()->where('car_id', $car->id)->firstOrFail();
        $this->assertSame($staff1->id, $maintenance->recorded_by);
        $this->assertSame($staff1->id, $maintenance->updated_by);
        $this->assertNull($maintenance->completed_at);

        // Status Dijadwalkan belum menahan unit dari kesiapan operasional saat ini.
        $car->refresh();
        $this->assertSame('available', $car->status);
        $this->assertSame(Car::READINESS_READY, $car->readiness_status);

        // Buat catatan kedua pada mobil lain untuk menguji filter & pencarian literal.
        $otherMaintenance = CarMaintenance::factory()->create([
            'car_id' => $otherCar->id,
            'maintenance_type' => CarMaintenance::TYPE_UNIT_PREPARATION,
            'title' => 'Pembersihan interior standar',
            'status' => CarMaintenance::STATUS_COMPLETED,
            'completed_at' => now('Asia/Jakarta'),
            'recorded_by' => $staff1->id,
            'updated_by' => $staff1->id,
        ]);

        // 2. READ (index + filter + pencarian literal karakter % dan _ + halaman show).
        $this->actingAs($staff1)->get(route('staff.maintenances.index', [
            'search' => '_50%',
            'car_id' => $car->id,
            'maintenance_type' => CarMaintenance::TYPE_ROUTINE_SERVICE,
            'status' => CarMaintenance::STATUS_SCHEDULED,
        ]))
            ->assertOk()
            ->assertSee($maintenance->title)
            ->assertDontSee($otherMaintenance->title);

        $this->actingAs($staff1)->get(route('staff.maintenances.show', $maintenance))
            ->assertOk()
            ->assertSee($maintenance->title)
            ->assertSee($staff1->name)
            ->assertSee('40.200 km');

        // 3. UPDATE ke Dalam Proses -> mobil ditahan ke maintenance & pesanan berikutnya ditandai terdampak.
        $this->actingAs($staff2)->put(route('staff.maintenances.update', $maintenance), [
            'car_id' => $car->id,
            'maintenance_type' => CarMaintenance::TYPE_DAMAGE_REPAIR,
            'title' => 'Perbaikan kampas rem depan',
            'description' => 'Kampas rem menipis dan perlu penggantian segera.',
            'maintenance_date' => now('Asia/Jakarta')->toDateString(),
            'status' => CarMaintenance::STATUS_IN_PROGRESS,
            'odometer_km' => 40250,
            'workshop_name' => 'Bengkel Resmi_100%',
        ])->assertRedirect(route('staff.maintenances.index'));

        $maintenance->refresh();
        $car->refresh();
        $this->assertSame(CarMaintenance::STATUS_IN_PROGRESS, $maintenance->status);
        $this->assertSame($staff1->id, $maintenance->recorded_by);
        $this->assertSame($staff2->id, $maintenance->updated_by);
        $this->assertSame('maintenance', $car->status);
        $this->assertSame(Car::READINESS_NEEDS_MAINTENANCE, $car->readiness_status);
        $this->assertStringContainsString('Perbaikan kampas rem depan', (string) $car->maintenance_reason);

        $this->assertDatabaseHas('rental_histories', [
            'rental_id' => $upcomingRental->id,
            'action' => 'next_booking_impacted',
        ]);

        // Buat catatan Dalam Proses kedua pada unit yang sama untuk menguji guard mark_car_ready.
        $secondInProgress = CarMaintenance::factory()->create([
            'car_id' => $car->id,
            'maintenance_type' => CarMaintenance::TYPE_COMPONENT_REPLACEMENT,
            'title' => 'Ganti aki kendaraan',
            'status' => CarMaintenance::STATUS_IN_PROGRESS,
            'recorded_by' => $staff2->id,
            'updated_by' => $staff2->id,
        ]);

        // Menyelesaikan catatan pertama dengan mark_car_ready = 1 tetap menahan mobil karena catatan kedua masih Dalam Proses.
        $this->actingAs($staff2)->put(route('staff.maintenances.update', $maintenance), [
            'car_id' => $car->id,
            'maintenance_type' => CarMaintenance::TYPE_DAMAGE_REPAIR,
            'title' => 'Perbaikan kampas rem depan',
            'description' => 'Kampas rem menipis dan perlu penggantian segera.',
            'maintenance_date' => now('Asia/Jakarta')->toDateString(),
            'status' => CarMaintenance::STATUS_COMPLETED,
            'odometer_km' => 40250,
            'result_notes' => 'Kampas rem baru sudah terpasang.',
            'mark_car_ready' => 1,
        ])->assertRedirect(route('staff.maintenances.index'));

        $maintenance->refresh();
        $car->refresh();
        $this->assertSame(CarMaintenance::STATUS_COMPLETED, $maintenance->status);
        $this->assertNotNull($maintenance->completed_at);
        $this->assertSame('maintenance', $car->status);

        // Setelah catatan kedua juga diselesaikan dengan mark_car_ready = 1, barulah unit kembali siap sewa.
        $this->actingAs($staff2)->put(route('staff.maintenances.update', $secondInProgress), [
            'car_id' => $car->id,
            'maintenance_type' => CarMaintenance::TYPE_COMPONENT_REPLACEMENT,
            'title' => 'Ganti aki kendaraan',
            'description' => 'Aki melemah dan diganti baru.',
            'maintenance_date' => now('Asia/Jakarta')->toDateString(),
            'status' => CarMaintenance::STATUS_COMPLETED,
            'result_notes' => 'Aki baru terpasang dan kelistrikan normal.',
            'mark_car_ready' => 1,
        ])->assertRedirect(route('staff.maintenances.index'));

        $car->refresh();
        $this->assertSame('available', $car->status);
        $this->assertSame(Car::READINESS_READY, $car->readiness_status);
        $this->assertNull($car->maintenance_reason);

        // 4. DELETE catatan perawatan.
        $this->actingAs($staff1)->delete(route('staff.maintenances.destroy', $maintenance))
            ->assertRedirect(route('staff.maintenances.index'));

        $this->assertDatabaseMissing('car_maintenances', [
            'id' => $maintenance->id,
        ]);
    }

    public function test_staff_maintenance_validation_guards_rented_and_archived_vehicles(): void
    {
        $staff = $this->createUserWithRole('staff');
        $rentedCar = $this->createBookableCar(['status' => 'rented', 'readiness_status' => Car::READINESS_IN_USE]);
        $archivedCar = $this->createBookableCar(['archived_at' => now()]);

        // Validasi input wajib dan odometer negatif menampilkan error per kolom.
        $this->actingAs($staff)->post(route('staff.maintenances.store'), [
            'car_id' => $rentedCar->id,
            'maintenance_type' => CarMaintenance::TYPE_ROUTINE_SERVICE,
            'title' => 'OK',
            'description' => 'Pendek',
            'maintenance_date' => 'bukan-tanggal',
            'status' => CarMaintenance::STATUS_SCHEDULED,
            'odometer_km' => -50,
        ])->assertSessionHasErrors(['title', 'maintenance_date', 'odometer_km']);

        // Mobil yang sedang disewa tidak boleh langsung masuk status Dalam Proses.
        $this->actingAs($staff)->post(route('staff.maintenances.store'), [
            'car_id' => $rentedCar->id,
            'maintenance_type' => CarMaintenance::TYPE_ROUTINE_SERVICE,
            'title' => 'Servis rutin mobil sedang disewa',
            'description' => 'Rencana servis rutin setelah kembali.',
            'maintenance_date' => now('Asia/Jakarta')->addDays(2)->toDateString(),
            'status' => CarMaintenance::STATUS_IN_PROGRESS,
        ])->assertSessionHasErrors('status');

        // Namun rencana perawatan berstatus Dijadwalkan tetap diperbolehkan.
        $this->actingAs($staff)->post(route('staff.maintenances.store'), [
            'car_id' => $rentedCar->id,
            'maintenance_type' => CarMaintenance::TYPE_ROUTINE_SERVICE,
            'title' => 'Servis rutin setelah kembali',
            'description' => 'Jadwalkan ganti oli setelah unit kembali dari penyewa.',
            'maintenance_date' => now('Asia/Jakarta')->addDays(2)->toDateString(),
            'status' => CarMaintenance::STATUS_SCHEDULED,
        ])->assertRedirect(route('staff.maintenances.index'));

        // Mobil yang sudah diarsipkan harus ditolak untuk catatan baru.
        $this->actingAs($staff)->post(route('staff.maintenances.store'), [
            'car_id' => $archivedCar->id,
            'maintenance_type' => CarMaintenance::TYPE_ROUTINE_SERVICE,
            'title' => 'Servis unit arsip',
            'description' => 'Tidak boleh tersimpan pada unit arsip.',
            'maintenance_date' => now('Asia/Jakarta')->toDateString(),
            'status' => CarMaintenance::STATUS_SCHEDULED,
        ])->assertSessionHasErrors('car_id');
    }

    /**
     * Buat pengguna uji dengan peran tertentu.
     *
     * @param  array<string, mixed>  $overrides
     */
    private function createUserWithRole(string $roleName, array $overrides = []): User
    {
        $role = Role::firstOrCreate(['name' => $roleName], ['display_name' => ucfirst($roleName)]);

        $user = User::create([
            'role_id' => $role->id,
            'name' => ucfirst($roleName).' Maint '.uniqid(),
            'email' => $roleName.'_maint_'.uniqid().'@driveease.test',
            'phone' => '081234567890',
            'password' => Hash::make('password123'),
        ]);

        if ($overrides !== []) {
            $user->forceFill($overrides)->saveOrFail();
        }

        return $user;
    }

    private function createVerifiedCustomer(): User
    {
        return $this->createUserWithRole('customer', [
            'ktp_number' => '3174012345678901',
            'sim_number' => '12345678901234',
            'verification_status' => 'verified',
            'verified_at' => now(),
        ]);
    }

    /**
     * Buat unit kendaraan uji.
     *
     * @param  array<string, mixed>  $overrides
     */
    private function createBookableCar(array $overrides = []): Car
    {
        $carType = CarType::firstOrCreate(['name' => 'MPV Perawatan'], ['description' => 'Tipe uji perawatan']);

        $car = Car::create([
            'car_type_id' => $carType->id,
            'name' => $overrides['name'] ?? 'Toyota Innova Maint '.substr(uniqid(), -5),
            'plate_number' => 'B '.random_int(1000, 9999).' MT',
            'brand' => 'Toyota',
            'model_year' => 2024,
            'transmission' => 'automatic',
            'capacity' => 7,
            'price_per_day' => 500000,
            'status' => $overrides['status'] ?? 'available',
            'readiness_status' => $overrides['readiness_status'] ?? Car::READINESS_READY,
        ]);

        if (isset($overrides['archived_at'])) {
            $car->forceFill(['archived_at' => $overrides['archived_at']])->saveOrFail();
        }

        return $car;
    }
}
