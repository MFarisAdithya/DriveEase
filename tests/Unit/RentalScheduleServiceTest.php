<?php

namespace Tests\Unit;

use App\Models\Car;
use App\Services\RentalScheduleService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RentalScheduleServiceTest extends TestCase
{
    use DatabaseTransactions;

    private RentalScheduleService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new RentalScheduleService;
    }

    public function test_parse_pickup_at_and_calculate_return_at_use_wib_24_hour_days(): void
    {
        $pickup = $this->service->parsePickupAt('2026-12-15T10:30');
        $returnAt = $this->service->calculateReturnAt($pickup, 3);

        $this->assertSame(RentalScheduleService::TIMEZONE, $pickup->timezoneName);
        $this->assertSame('2026-12-15 10:30:00', $pickup->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-18 10:30:00', $returnAt->format('Y-m-d H:i:s'));
    }

    public function test_calculate_pricing_computes_daily_snapshot_and_buffer(): void
    {
        $car = new Car(['price_per_day' => '375000.50']);
        $pickup = CarbonImmutable::parse('2026-12-15 09:00:00', RentalScheduleService::TIMEZONE);

        $pricing = $this->service->calculatePricing($car, $pickup, 4);

        $this->assertSame('2026-12-15', $pricing['start_date']);
        $this->assertSame('2026-12-19', $pricing['end_date']);
        $this->assertSame(4, $pricing['total_days']);
        $this->assertSame(375000.50, $pricing['daily_price']);
        $this->assertSame(1500002.00, $pricing['total_amount']);
        $this->assertSame(RentalScheduleService::BUFFER_MINUTES, $pricing['buffer_minutes']);
    }

    public function test_calculate_payment_deadline_caps_two_hour_window_at_pickup_time(): void
    {
        $bookedAt = CarbonImmutable::parse('2026-12-15 10:00:00', RentalScheduleService::TIMEZONE);

        $farPickup = CarbonImmutable::parse('2026-12-16 09:00:00', RentalScheduleService::TIMEZONE);
        $this->assertSame(
            '2026-12-15 12:00:00',
            $this->service->calculatePaymentDeadline($bookedAt, $farPickup)->format('Y-m-d H:i:s')
        );

        $soonPickup = CarbonImmutable::parse('2026-12-15 11:15:00', RentalScheduleService::TIMEZONE);
        $this->assertSame(
            '2026-12-15 11:15:00',
            $this->service->calculatePaymentDeadline($bookedAt, $soonPickup)->format('Y-m-d H:i:s')
        );
    }

    public function test_review_cutoff_counts_only_operating_hours_across_days(): void
    {
        DB::table('rental_settings')->upsert([
            'id' => 1,
            'business_name' => 'DriveEase Test',
            'services' => 'Sewa mobil',
            'address' => 'Jl. Test',
            'contact' => '08123456789',
            'operating_hours' => '08.00-21.00 WIB',
            'terms' => 'Ketentuan',
            'bank_name' => 'Bank Test',
            'account_number' => '1234567890',
            'account_holder' => 'PT Test',
        ], ['id']);

        $midday = CarbonImmutable::parse('2026-12-15 14:00:00', RentalScheduleService::TIMEZONE);
        $this->assertSame(
            '2026-12-15 13:00:00',
            RentalScheduleService::reviewCutoff($midday)->format('Y-m-d H:i:s')
        );

        $morning = CarbonImmutable::parse('2026-12-15 08:30:00', RentalScheduleService::TIMEZONE);
        $this->assertSame(
            '2026-12-14 20:30:00',
            RentalScheduleService::reviewCutoff($morning)->format('Y-m-d H:i:s')
        );

        $submittedAt = CarbonImmutable::parse('2026-12-14 20:30:00', RentalScheduleService::TIMEZONE);
        $this->assertTrue(RentalScheduleService::reviewOverdue($submittedAt, $morning));
        $this->assertFalse(RentalScheduleService::reviewOverdue(null, $morning));
    }
}
