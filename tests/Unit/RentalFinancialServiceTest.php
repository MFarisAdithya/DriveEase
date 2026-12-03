<?php

namespace Tests\Unit;

use App\Models\Rental;
use App\Services\RentalFinancialService;
use App\Services\RentalScheduleService;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class RentalFinancialServiceTest extends TestCase
{
    private RentalFinancialService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new RentalFinancialService;
    }

    public function test_calculate_refund_policy_applies_all_skpl_tiers_and_overpayment_rules(): void
    {
        $pickupAt = CarbonImmutable::parse('2026-12-20 12:00:00', RentalScheduleService::TIMEZONE);
        $rental = new Rental;
        $rental->forceFill([
            'pickup_at' => $pickupAt,
            'total_amount' => 1000000,
            'paid_amount' => 1000000,
            'refund_realized_amount' => 0,
        ]);

        // >= 48 hours -> 100%
        $tier100 = $this->service->calculateRefundPolicy($rental, Rental::CANCEL_CUSTOMER, $pickupAt->subHours(48));
        $this->assertSame(100, $tier100['percentage']);
        $this->assertSame(1000000.0, $tier100['amount']);

        // 24 to < 48 hours -> 75%
        $tier75 = $this->service->calculateRefundPolicy($rental, Rental::CANCEL_CUSTOMER, $pickupAt->subHours(24));
        $this->assertSame(75, $tier75['percentage']);
        $this->assertSame(750000.0, $tier75['amount']);

        // 6 to < 24 hours -> 50%
        $tier50 = $this->service->calculateRefundPolicy($rental, Rental::CANCEL_CUSTOMER, $pickupAt->subHours(6));
        $this->assertSame(50, $tier50['percentage']);
        $this->assertSame(500000.0, $tier50['amount']);

        // < 6 hours -> 0%
        $tier0 = $this->service->calculateRefundPolicy($rental, Rental::CANCEL_CUSTOMER, $pickupAt->subHours(5)->subMinutes(59));
        $this->assertSame(0, $tier0['percentage']);
        $this->assertSame(0.0, $tier0['amount']);

        // Rental fault & no-show
        $fault = $this->service->calculateRefundPolicy($rental, Rental::CANCEL_RENTAL_FAULT, $pickupAt->subHour());
        $this->assertSame(100, $fault['percentage']);
        $this->assertSame(1000000.0, $fault['amount']);

        $noShow = $this->service->calculateRefundPolicy($rental, Rental::CANCEL_NO_SHOW, $pickupAt->addHours(2));
        $this->assertSame(0, $noShow['percentage']);
        $this->assertSame(0.0, $noShow['amount']);

        // Overpayment is always refunded 100% even when base cancellation tier is 0%
        $rental->forceFill(['paid_amount' => 1150000]);
        $overpaidNoShow = $this->service->calculateRefundPolicy($rental, Rental::CANCEL_NO_SHOW, $pickupAt->addHours(2));
        $this->assertSame(0, $overpaidNoShow['percentage']);
        $this->assertSame(150000.0, $overpaidNoShow['amount']);
    }

    public function test_calculate_late_penalty_handles_grace_period_hourly_and_daily_caps(): void
    {
        $agreedReturn = CarbonImmutable::parse('2026-12-20 10:00:00', RentalScheduleService::TIMEZONE);
        $rental = new Rental;
        $rental->forceFill([
            'return_at' => $agreedReturn,
            'daily_price' => 500000,
        ]);

        // Within 30-minute grace period -> 0 fee
        $grace = $this->service->calculateLatePenalty($rental, $agreedReturn->addMinutes(30));
        $this->assertSame(0.0, $grace['late_fee_amount']);
        $this->assertNull($grace['reason']);

        // 31 minutes late -> 1 billable hour (10%)
        $oneHour = $this->service->calculateLatePenalty($rental, $agreedReturn->addMinutes(31));
        $this->assertSame(31, $oneHour['late_minutes']);
        $this->assertSame(1, $oneHour['billable_hours']);
        $this->assertSame(0, $oneHour['full_days']);
        $this->assertSame(50000.0, $oneHour['late_fee_amount']);

        // Exactly 5 hours late -> 5 billable hours (50%)
        $fiveHours = $this->service->calculateLatePenalty($rental, $agreedReturn->addHours(5));
        $this->assertSame(5, $fiveHours['billable_hours']);
        $this->assertSame(0, $fiveHours['full_days']);
        $this->assertSame(250000.0, $fiveHours['late_fee_amount']);

        // 5 hours + 1 second -> 1 full day (100%)
        $overFiveHours = $this->service->calculateLatePenalty($rental, $agreedReturn->addHours(5)->addSecond());
        $this->assertSame(0, $overFiveHours['billable_hours']);
        $this->assertSame(1, $overFiveHours['full_days']);
        $this->assertSame(500000.0, $overFiveHours['late_fee_amount']);

        // 25 hours 15 minutes -> 1 full day + 2 billable hours (120%)
        $overOneDay = $this->service->calculateLatePenalty($rental, $agreedReturn->addHours(25)->addMinutes(15));
        $this->assertSame(1, $overOneDay['full_days']);
        $this->assertSame(2, $overOneDay['billable_hours']);
        $this->assertSame(600000.0, $overOneDay['late_fee_amount']);
    }

    public function test_calculate_additional_charges_total_rejects_negative_amounts(): void
    {
        $this->assertSame(350000.75, $this->service->calculateAdditionalChargesTotal(100000.25, 50000.50, 200000.00));

        $this->expectException(ValidationException::class);
        $this->service->calculateAdditionalChargesTotal(10000, -1, 0);
    }
}
