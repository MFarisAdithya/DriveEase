<?php

namespace Tests\Feature;

use App\Models\Car;
use App\Models\CarType;
use App\Models\Role;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class LiteralSearchEscapingTest extends TestCase
{
    use DatabaseTransactions;

    public function test_public_catalog_and_availability_api_treat_like_wildcards_literally(): void
    {
        $carType = CarType::create([
            'name' => 'Promo_Special_50%',
            'description' => 'Kategori dengan karakter khusus',
        ]);

        $literalCar = Car::create([
            'car_type_id' => $carType->id,
            'name' => 'EV_100% Edition',
            'plate_number' => 'B 9999 TST',
            'brand' => 'Test\\Brand',
            'model_year' => 2025,
            'transmission' => 'automatic',
            'capacity' => 5,
            'price_per_day' => 500000,
            'status' => 'available',
            'readiness_status' => Car::READINESS_READY,
        ]);

        $otherCar = Car::create([
            'car_type_id' => $carType->id,
            'name' => 'EVX1000 Standard',
            'plate_number' => 'B 8888 TST',
            'brand' => 'OtherBrand',
            'model_year' => 2025,
            'transmission' => 'automatic',
            'capacity' => 5,
            'price_per_day' => 450000,
            'status' => 'available',
            'readiness_status' => Car::READINESS_READY,
        ]);

        // '%' must only match cars containing a literal '%'
        $this->get(route('cars.index', ['search' => '100%']))
            ->assertOk()
            ->assertSee($literalCar->name)
            ->assertDontSee($otherCar->name);

        // '_' must only match a literal underscore, not 'X'
        $this->get(route('cars.index', ['search' => 'EV_100']))
            ->assertOk()
            ->assertSee($literalCar->name)
            ->assertDontSee($otherCar->name);

        // '\' must match literally without causing SQL LIKE escape errors
        $this->get(route('cars.index', ['search' => '\\']))
            ->assertOk()
            ->assertSee($literalCar->name)
            ->assertDontSee($otherCar->name);

        $pickupAt = CarbonImmutable::now('Asia/Jakarta')->addDays(3)->setTime(10, 0)->format('Y-m-d\TH:i');

        $apiIds = collect($this->getJson(route('api.v1.availability', [
            'pickup_at' => $pickupAt,
            'total_days' => 2,
            'search' => 'EV_100%',
        ]))->assertOk()->json('data'))->pluck('id')->all();

        $this->assertContains($literalCar->id, $apiIds);
        $this->assertNotContains($otherCar->id, $apiIds);
    }

    public function test_admin_search_endpoints_treat_like_wildcards_literally(): void
    {
        $adminRoleId = Role::query()->where('name', 'admin')->value('id');
        $customerRoleId = Role::query()->where('name', 'customer')->value('id');

        $admin = User::factory()->create(['role_id' => $adminRoleId]);
        $literalCustomer = User::factory()->create([
            'role_id' => $customerRoleId,
            'name' => 'Pelanggan_50%',
            'verification_status' => 'pending',
        ]);
        $otherCustomer = User::factory()->create([
            'role_id' => $customerRoleId,
            'name' => 'PelangganX500',
            'verification_status' => 'pending',
        ]);

        $literalType = CarType::create([
            'name' => 'Sedan_100%',
            'description' => 'Literal % type',
        ]);
        $otherType = CarType::create([
            'name' => 'SedanX1000',
            'description' => 'Plain type',
        ]);

        $literalCar = Car::create([
            'car_type_id' => $literalType->id,
            'name' => 'City_50%',
            'plate_number' => 'B 7777 LIT',
            'brand' => 'Honda',
            'model_year' => 2025,
            'transmission' => 'automatic',
            'capacity' => 5,
            'price_per_day' => 400000,
            'status' => 'available',
            'readiness_status' => Car::READINESS_READY,
        ]);
        $otherCar = Car::create([
            'car_type_id' => $otherType->id,
            'name' => 'CityX500',
            'plate_number' => 'B 6666 PLN',
            'brand' => 'Honda',
            'model_year' => 2025,
            'transmission' => 'automatic',
            'capacity' => 5,
            'price_per_day' => 400000,
            'status' => 'available',
            'readiness_status' => Car::READINESS_READY,
        ]);

        $this->actingAs($admin)
            ->get(route('admin.cars.index', ['search' => 'City_50%']))
            ->assertOk()
            ->assertSee($literalCar->name)
            ->assertDontSee($otherCar->name);

        $this->actingAs($admin)
            ->get(route('admin.car-types.index', ['search' => 'Sedan_100%']))
            ->assertOk()
            ->assertSee($literalType->name)
            ->assertDontSee($otherType->name);

        $this->actingAs($admin)
            ->get(route('admin.verifications.index', ['search' => 'Pelanggan_50%']))
            ->assertOk()
            ->assertSee($literalCustomer->name)
            ->assertDontSee($otherCustomer->name);
    }
}
