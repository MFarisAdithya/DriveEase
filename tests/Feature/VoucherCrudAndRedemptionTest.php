<?php

namespace Tests\Feature;

use App\Models\Car;
use App\Models\CarType;
use App\Models\Rental;
use App\Models\Role;
use App\Models\User;
use App\Models\Voucher;
use App\Models\VoucherRedemption;
use App\Services\RentalPaymentService;
use App\Services\RentalScheduleService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class VoucherCrudAndRedemptionTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        DB::table('rental_settings')->upsert([
            'id' => 1,
            'business_name' => 'DriveEase Uji Voucher',
            'services' => 'Sewa mobil lepas kunci',
            'address' => 'Jl. Uji Voucher No. 1',
            'contact' => '081234567890',
            'operating_hours' => '08.00-21.00 WIB',
            'terms' => 'Ketentuan uji voucher resmi.',
            'bank_name' => 'Bank Uji DriveEase',
            'account_number' => '123456789012',
            'account_holder' => 'PT DriveEase Uji',
        ], ['id']);
    }

    public function test_admin_voucher_crud_rbac_validation_and_search(): void
    {
        $admin = $this->createUserWithRole('admin');
        $staff = $this->createUserWithRole('staff');
        $customer = $this->createVerifiedCustomer();
        $voucher = Voucher::factory()->create([
            'code' => 'AWAL_50%',
            'name' => 'Promo Awal_50%',
            'created_by' => $admin->id,
        ]);

        // Tamu, pelanggan, dan staf dilarang mengakses CRUD voucher admin.
        $this->get(route('admin.vouchers.index'))->assertRedirect(route('login'));
        $this->actingAs($customer)->get(route('admin.vouchers.index'))->assertForbidden();
        $this->actingAs($staff)->get(route('admin.vouchers.index'))->assertForbidden();
        $this->actingAs($customer)->post(route('admin.vouchers.store'), [])->assertForbidden();
        $this->actingAs($staff)->delete(route('admin.vouchers.destroy', $voucher))->assertForbidden();

        // Admin membuat voucher persentase dengan batas maksimum potongan.
        $this->actingAs($admin)->post(route('admin.vouchers.store'), [
            'code' => 'weekend15',
            'name' => 'Diskon Akhir Pekan 15%',
            'description' => 'Diskon 15% maksimal Rp 120.000.',
            'discount_type' => Voucher::TYPE_PERCENT,
            'discount_value' => 15,
            'max_discount_amount' => 120000,
            'min_transaction_amount' => 300000,
            'usage_limit' => 50,
            'usage_limit_per_user' => 1,
            'is_active' => 1,
        ])->assertRedirect(route('admin.vouchers.index'));

        $created = Voucher::query()->where('code', 'WEEKEND15')->firstOrFail();
        $this->assertSame($admin->id, $created->created_by);
        $this->assertEquals(15.0, (float) $created->discount_value);
        $this->assertEquals(120000.0, (float) $created->max_discount_amount);

        // Kode duplikat beda kapitalisasi dan persen > 99 wajib ditolak.
        $this->actingAs($admin)->post(route('admin.vouchers.store'), [
            'code' => 'Weekend15',
            'name' => 'Duplikat',
            'discount_type' => Voucher::TYPE_PERCENT,
            'discount_value' => 100,
            'usage_limit_per_user' => 1,
        ])->assertSessionHasErrors(['code', 'discount_value']);

        // Pencarian literal dengan karakter '_' dan '%' harus cocok tepat pada AWAL_50%.
        $this->actingAs($admin)->get(route('admin.vouchers.index', [
            'search' => '_50%',
            'discount_type' => Voucher::TYPE_FIXED,
        ]))
            ->assertOk()
            ->assertSee('AWAL_50%')
            ->assertDontSee('WEEKEND15');

        // Admin melihat detail, mengubah, lalu menonaktifkan voucher.
        $this->actingAs($admin)->get(route('admin.vouchers.show', $created))
            ->assertOk()
            ->assertSee('WEEKEND15');

        $this->actingAs($admin)->put(route('admin.vouchers.update', $created), [
            'code' => 'WEEKEND15',
            'name' => 'Diskon Akhir Pekan Diperbarui',
            'discount_type' => Voucher::TYPE_PERCENT,
            'discount_value' => 20,
            'max_discount_amount' => 150000,
            'min_transaction_amount' => 400000,
            'usage_limit' => 30,
            'usage_limit_per_user' => 2,
            'is_active' => 1,
        ])->assertRedirect(route('admin.vouchers.index'));

        $this->assertSame('Diskon Akhir Pekan Diperbarui', $created->fresh()->name);

        $this->actingAs($admin)->patch(route('admin.vouchers.toggle-status', $created))
            ->assertRedirect();
        $this->assertFalse($created->fresh()->is_active);

        // Voucher yang belum dipakai dapat dihapus permanen.
        $this->actingAs($admin)->delete(route('admin.vouchers.destroy', $voucher))
            ->assertRedirect(route('admin.vouchers.index'));
        $this->assertDatabaseMissing('vouchers', ['id' => $voucher->id]);
    }

    public function test_customer_online_preview_redeem_and_quota_restoration_on_unpaid_cancel_or_expiry(): void
    {
        $admin = $this->createUserWithRole('admin');
        $customer = $this->createVerifiedCustomer();
        $car = $this->createBookableCar(500000);
        $pickupAt = CarbonImmutable::now('Asia/Jakarta')->addDays(3)->setTime(10, 0);

        // Voucher persen 20% maks Rp 150.000, min transaksi Rp 500.000, batas 1x per pelanggan.
        $percentVoucher = Voucher::factory()->create([
            'code' => 'HEMAT20',
            'name' => 'Hemat 20%',
            'discount_type' => Voucher::TYPE_PERCENT,
            'discount_value' => 20,
            'max_discount_amount' => 150000,
            'min_transaction_amount' => 500000,
            'usage_limit' => 10,
            'usage_limit_per_user' => 1,
            'is_active' => true,
            'created_by' => $admin->id,
        ]);

        // Subtotal 2 hari = Rp 1.000.000 -> 20% = 200.000, dibatasi maks Rp 150.000 -> total Rp 850.000.
        $this->actingAs($customer)->postJson(route('customer.vouchers.preview'), [
            'car_id' => $car->id,
            'pickup_at' => $pickupAt->format('Y-m-d\TH:i'),
            'total_days' => 2,
            'voucher_code' => 'hemat20',
        ])
            ->assertOk()
            ->assertJson([
                'valid' => true,
                'voucher_code' => 'HEMAT20',
                'subtotal_amount' => 1000000,
                'discount_amount' => 150000,
                'total_amount' => 850000,
            ]);

        // Subtotal 1 hari = Rp 500.000, jika voucher fixed >= subtotal (500.000) wajib ditolak.
        $tooBigVoucher = Voucher::factory()->create([
            'code' => 'TERBESAR',
            'discount_type' => Voucher::TYPE_FIXED,
            'discount_value' => 500000,
            'is_active' => true,
            'created_by' => $admin->id,
        ]);

        $this->actingAs($customer)->postJson(route('customer.vouchers.preview'), [
            'car_id' => $car->id,
            'pickup_at' => $pickupAt->format('Y-m-d\TH:i'),
            'total_days' => 1,
            'voucher_code' => $tooBigVoucher->code,
        ])->assertStatus(422)->assertJsonValidationErrors('voucher_code');

        // Pelanggan membuat pesanan online dengan kode voucher + mencoba spoof discount_amount/total_amount.
        $this->actingAs($customer)->post(route('customer.bookings.store'), [
            'car_id' => $car->id,
            'pickup_at' => $pickupAt->format('Y-m-d\TH:i'),
            'total_days' => 2,
            'accept_terms' => 1,
            'voucher_code' => 'hemat20',
            'discount_amount' => 999999,
            'total_amount' => 1,
        ])->assertRedirect();

        $rental = Rental::query()->where('user_id', $customer->id)->latest('id')->firstOrFail();
        $this->assertSame($percentVoucher->id, $rental->voucher_id);
        $this->assertSame('HEMAT20', $rental->voucher_code);
        $this->assertEquals(1000000.0, (float) $rental->subtotal_amount);
        $this->assertEquals(150000.0, (float) $rental->discount_amount);
        $this->assertEquals(850000.0, (float) $rental->total_amount);
        $this->assertSame(1, $percentVoucher->fresh()->used_count);

        $this->assertDatabaseHas('voucher_redemptions', [
            'voucher_id' => $percentVoucher->id,
            'rental_id' => $rental->id,
            'status' => VoucherRedemption::STATUS_APPLIED,
        ]);

        // Pemakaian ulang oleh pelanggan yang sama ditolak karena batas per pengguna = 1.
        $this->actingAs($customer)->postJson(route('customer.vouchers.preview'), [
            'car_id' => $car->id,
            'pickup_at' => $pickupAt->addDays(4)->format('Y-m-d\TH:i'),
            'total_days' => 2,
            'voucher_code' => 'HEMAT20',
        ])->assertStatus(422)->assertJsonValidationErrors('voucher_code');

        // Voucher yang sudah memiliki riwayat penukaran tidak boleh dihapus admin.
        $this->actingAs($admin)->delete(route('admin.vouchers.destroy', $percentVoucher))
            ->assertRedirect(route('admin.vouchers.index'))
            ->assertSessionHas('error');

        // Pelanggan membatalkan pesanan yang belum dibayar -> kuota voucher kembali otomatis.
        $this->actingAs($customer)->patch(route('customer.bookings.cancel', $rental))
            ->assertRedirect(route('customer.bookings.show', $rental));

        $this->assertSame(0, $percentVoucher->fresh()->used_count);
        $this->assertDatabaseHas('voucher_redemptions', [
            'rental_id' => $rental->id,
            'status' => VoucherRedemption::STATUS_RELEASED,
        ]);

        // Pelanggan dapat memakai ulang voucher HEMAT20 pada pesanan baru.
        $this->actingAs($customer)->post(route('customer.bookings.store'), [
            'car_id' => $car->id,
            'pickup_at' => $pickupAt->addDays(5)->format('Y-m-d\TH:i'),
            'total_days' => 2,
            'accept_terms' => 1,
            'voucher_code' => 'HEMAT20',
        ])->assertRedirect();

        $expiredRental = Rental::query()->where('user_id', $customer->id)->latest('id')->firstOrFail();
        $this->assertSame(1, $percentVoucher->fresh()->used_count);

        // Simulasikan tenggat pembayaran terlewati lalu lepaskan via releaseExpiredHolds().
        $expiredRental->forceFill([
            'payment_deadline_at' => CarbonImmutable::now('Asia/Jakarta')->subMinute(),
        ])->saveOrFail();

        app(RentalScheduleService::class)->releaseExpiredHolds($car->id);

        $this->assertSame(Rental::STATUS_EXPIRED, $expiredRental->fresh()->rental_status);
        $this->assertSame(0, $percentVoucher->fresh()->used_count);
        $this->assertDatabaseHas('voucher_redemptions', [
            'rental_id' => $expiredRental->id,
            'status' => VoucherRedemption::STATUS_RELEASED,
        ]);
    }

    public function test_walk_in_redeem_paid_cancellation_keeps_quota_and_reschedule_preserves_discount(): void
    {
        $admin = $this->createUserWithRole('admin');
        $walkInCustomer = User::create([
            'role_id' => Role::firstOrCreate(['name' => 'customer'], ['display_name' => 'Pelanggan'])->id,
            'name' => 'WalkIn Voucher '.uniqid(),
            'email' => null,
            'password' => null,
            'phone' => '081234567890',
            'ktp_number' => '3174012345678901',
            'sim_number' => '12345678901234',
            'verification_status' => 'verified',
            'verified_at' => now(),
        ]);
        $car = $this->createBookableCar(400000);
        $pickupAt = CarbonImmutable::now('Asia/Jakarta')->addDays(4)->setTime(9, 0);

        $fixedVoucher = Voucher::factory()->create([
            'code' => 'WALKIN100K',
            'discount_type' => Voucher::TYPE_FIXED,
            'discount_value' => 100000,
            'min_transaction_amount' => 400000,
            'usage_limit' => 5,
            'usage_limit_per_user' => 1,
            'is_active' => true,
            'created_by' => $admin->id,
        ]);

        // Admin memeriksa pratinjau voucher walk-in lalu membuat pemesanan langsung.
        $this->actingAs($admin)->postJson(route('admin.vouchers.preview'), [
            'customer_id' => $walkInCustomer->id,
            'car_id' => $car->id,
            'pickup_at' => $pickupAt->format('Y-m-d\TH:i'),
            'total_days' => 2,
            'voucher_code' => 'walkin100k',
        ])
            ->assertOk()
            ->assertJson([
                'valid' => true,
                'subtotal_amount' => 800000,
                'discount_amount' => 100000,
                'total_amount' => 700000,
            ]);

        $this->actingAs($admin)->post(route('admin.bookings.store'), [
            'customer_id' => $walkInCustomer->id,
            'car_id' => $car->id,
            'pickup_at' => $pickupAt->format('Y-m-d\TH:i'),
            'total_days' => 2,
            'accept_terms' => 1,
            'confirmation_method' => 'in_person',
            'voucher_code' => 'WALKIN100K',
        ])->assertRedirect();

        $rental = Rental::query()->where('user_id', $walkInCustomer->id)->latest('id')->firstOrFail();
        $this->assertEquals(700000.0, (float) $rental->total_amount);

        // Pembayaran lunas Rp 700.000 diverifikasi admin.
        $paymentService = app(RentalPaymentService::class);
        $payment = $paymentService->submitProof($rental, $admin, UploadedFile::fake()->image('walkin-pay.jpg'));
        $paymentService->approvePayment($payment, $admin, 700000, now('Asia/Jakarta'));

        // Detail pesanan menampilkan subtotal dan potongan voucher.
        $this->actingAs($admin)->get(route('admin.bookings.show', $rental))
            ->assertOk()
            ->assertSee('WALKIN100K')
            ->assertSee('800.000')
            ->assertSee('100.000');

        // Admin membatalkan pesanan yang sudah dibayar -> kuota voucher TIDAK dikembalikan.
        $this->actingAs($admin)->patch(route('admin.bookings.cancel-with-refund', $rental), [
            'cancellation_type' => Rental::CANCEL_RENTAL_FAULT,
            'cancellation_reason' => 'Unit mengalami kendala teknis mendadak.',
        ])->assertRedirect();

        $this->assertSame(1, $fixedVoucher->fresh()->used_count);
        $this->assertDatabaseHas('voucher_redemptions', [
            'rental_id' => $rental->id,
            'status' => VoucherRedemption::STATUS_APPLIED,
        ]);
    }

    private function createUserWithRole(string $roleName): User
    {
        $role = Role::firstOrCreate(['name' => $roleName], ['display_name' => ucfirst($roleName)]);

        return User::create([
            'role_id' => $role->id,
            'name' => ucfirst($roleName).' Voucher '.uniqid(),
            'email' => $roleName.'_vch_'.uniqid().'@driveease.test',
            'phone' => '081234567890',
            'password' => Hash::make('password123'),
        ]);
    }

    private function createVerifiedCustomer(): User
    {
        $user = $this->createUserWithRole('customer');
        $user->forceFill([
            'ktp_number' => '3174012345678901',
            'sim_number' => '12345678901234',
            'verification_status' => 'verified',
            'verified_at' => now(),
        ])->saveOrFail();

        return $user;
    }

    private function createBookableCar(int $pricePerDay): Car
    {
        $carType = CarType::firstOrCreate(['name' => 'MPV Voucher'], ['description' => 'Tipe uji voucher']);

        return Car::create([
            'car_type_id' => $carType->id,
            'name' => 'Toyota Avanza Voucher '.substr(uniqid(), -5),
            'plate_number' => 'B '.random_int(1000, 9999).' VC',
            'brand' => 'Toyota',
            'model_year' => 2024,
            'transmission' => 'automatic',
            'capacity' => 7,
            'price_per_day' => $pricePerDay,
            'status' => 'available',
            'readiness_status' => Car::READINESS_READY,
        ]);
    }
}
