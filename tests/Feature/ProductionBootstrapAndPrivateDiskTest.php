<?php

namespace Tests\Feature;

use App\Models\Car;
use App\Models\CarType;
use App\Models\Rental;
use App\Models\RentalSetting;
use App\Models\Role;
use App\Models\User;
use App\Services\RentalPaymentService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProductionBootstrapAndPrivateDiskTest extends TestCase
{
    use DatabaseTransactions;

    public function test_private_documents_upload_and_stream_using_configured_cloud_disk(): void
    {
        Storage::fake('s3');
        Storage::fake('local');
        config()->set('filesystems.private_disk', 's3');

        $adminRole = Role::firstOrCreate(['name' => 'admin'], ['display_name' => 'Administrator']);
        $customerRole = Role::firstOrCreate(['name' => 'customer'], ['display_name' => 'Pelanggan']);
        $unique = uniqid();

        $admin = User::create([
            'role_id' => $adminRole->id,
            'name' => 'Admin S3 Tester',
            'email' => "admin_s3_{$unique}@driveease.id",
            'password' => Hash::make('Rahasia123!'),
        ]);

        $customer = User::create([
            'role_id' => $customerRole->id,
            'name' => 'Pelanggan S3',
            'email' => "pelanggan_s3_{$unique}@driveease.id",
            'password' => Hash::make('Rahasia123!'),
            'verification_status' => 'pending',
        ]);

        $otherCustomer = User::create([
            'role_id' => $customerRole->id,
            'name' => 'Pelanggan Lain',
            'email' => "other_s3_{$unique}@driveease.id",
            'password' => Hash::make('Rahasia123!'),
            'verification_status' => 'pending',
        ]);

        $this->actingAs($customer)->post(route('customer.verification.store'), [
            'ktp_number' => '3201010101010001',
            'sim_number' => '12345678901234',
            'ktp_image' => UploadedFile::fake()->image('ktp.jpg', 600, 400),
            'sim_image' => UploadedFile::fake()->image('sim.png', 600, 400),
        ])->assertRedirect();

        $customer->refresh();

        $this->assertNotNull($customer->ktp_image);
        $this->assertNotNull($customer->sim_image);
        Storage::disk('s3')->assertExists($customer->ktp_image);
        Storage::disk('s3')->assertExists($customer->sim_image);
        Storage::disk('local')->assertMissing($customer->ktp_image);

        $ownerIdentityResponse = $this->actingAs($customer)
            ->get(route('documents.identity.show', [$customer, 'ktp']));
        $ownerIdentityResponse->assertOk();
        $this->assertStringContainsString('no-store', (string) $ownerIdentityResponse->headers->get('Cache-Control'));
        $this->assertStringContainsString('private', (string) $ownerIdentityResponse->headers->get('Cache-Control'));

        $this->actingAs($admin)
            ->get(route('documents.identity.show', [$customer, 'ktp']))
            ->assertOk();

        $this->actingAs($otherCustomer)
            ->get(route('documents.identity.show', [$customer, 'ktp']))
            ->assertForbidden();

        $carType = CarType::firstOrCreate(['name' => 'Sedan']);
        $car = Car::create([
            'car_type_id' => $carType->id,
            'name' => 'Toyota Corolla LE',
            'brand' => 'Toyota',
            'plate_number' => 'B '.random_int(1000, 9999).' S3',
            'model_year' => 2024,
            'transmission' => 'automatic',
            'capacity' => 5,
            'price_per_day' => 550000,
            'status' => 'available',
        ]);

        $now = CarbonImmutable::now('Asia/Jakarta');
        $rental = Rental::create([
            'rental_code' => 'DRV-S3-'.strtoupper($unique),
            'user_id' => $customer->id,
            'car_id' => $car->id,
            'booking_channel' => Rental::CHANNEL_ONLINE,
            'pickup_at' => $now->addDay(),
            'return_at' => $now->addDays(2),
            'start_date' => $now->addDay()->toDateString(),
            'end_date' => $now->addDays(2)->toDateString(),
            'total_days' => 1,
            'daily_price' => 550000,
            'total_amount' => 550000,
            'paid_amount' => 0,
            'rental_status' => Rental::STATUS_PENDING,
            'payment_status' => Rental::PAYMENT_UNPAID,
            'payment_deadline_at' => $now->addHours(2),
        ]);

        $payment = app(RentalPaymentService::class)->submitProof(
            $rental,
            $customer,
            UploadedFile::fake()->image('bukti-transfer.jpg', 500, 500)
        );

        Storage::disk('s3')->assertExists($payment->proof_path);
        Storage::disk('local')->assertMissing($payment->proof_path);

        $ownerPaymentResponse = $this->actingAs($customer)
            ->get(route('documents.payment.show', $payment));
        $ownerPaymentResponse->assertOk();
        $this->assertStringContainsString('no-store', (string) $ownerPaymentResponse->headers->get('Cache-Control'));

        $this->actingAs($admin)
            ->get(route('documents.payment.show', $payment))
            ->assertOk();
    }

    public function test_bootstrap_production_command_is_idempotent_and_rejects_demo_domain(): void
    {
        $this->app->instance('env', 'production');

        $unique = uniqid();
        $adminEmail = "admin-prod-{$unique}@driveease.id";

        config()->set('deployment.admin', [
            'name' => 'Admin Produksi',
            'email' => $adminEmail,
            'password' => 'SandiKuat123!',
            'phone' => '081234567890',
        ]);
        config()->set('deployment.staff', [
            'name' => 'Staf Produksi',
            'email' => null,
            'password' => null,
            'phone' => '081234567891',
        ]);
        config()->set('deployment.seed_initial_fleet', false);

        $this->artisan('driveease:bootstrap-production')
            ->assertExitCode(0);

        $this->assertDatabaseHas('roles', ['name' => 'admin']);
        $this->assertDatabaseHas('roles', ['name' => 'staff']);
        $this->assertDatabaseHas('roles', ['name' => 'customer']);

        $setting = RentalSetting::current();
        $this->assertNotNull($setting);
        $this->assertFalse($setting->hasValidPaymentAccount());

        $admin = User::query()->where('email', $adminEmail)->first();
        $this->assertNotNull($admin);
        $this->assertTrue(Hash::check('SandiKuat123!', $admin->password));

        // Jalankan ulang dengan kata sandi berbeda: kata sandi admin yang sudah ada tidak boleh tertimpa.
        config()->set('deployment.admin.password', 'SandiBaru999!');
        $this->artisan('driveease:bootstrap-production')
            ->assertExitCode(0);

        $admin->refresh();
        $this->assertTrue(Hash::check('SandiKuat123!', $admin->password));
        $this->assertFalse(Hash::check('SandiBaru999!', $admin->password));

        // Email demo @driveease.test wajib ditolak pada bootstrap produksi.
        config()->set('deployment.admin.email', 'admin@driveease.test');
        $this->artisan('driveease:bootstrap-production')
            ->assertExitCode(1);
    }
}
