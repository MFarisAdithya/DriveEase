<?php

namespace Tests\Unit;

use App\Models\Car;
use App\Models\Rental;
use DomainException;
use Tests\TestCase;

class RentalAndCarModelTest extends TestCase
{
    public function test_rental_state_machine_enforces_allowed_rental_transitions(): void
    {
        $rental = new Rental;
        $rental->forceFill(['rental_status' => Rental::STATUS_PENDING]);

        $this->assertTrue($rental->canTransitionRentalStatusTo(Rental::STATUS_CONFIRMED));
        $this->assertTrue($rental->canTransitionRentalStatusTo(Rental::STATUS_CANCELLED));
        $this->assertTrue($rental->canTransitionRentalStatusTo(Rental::STATUS_EXPIRED));
        $this->assertFalse($rental->canTransitionRentalStatusTo(Rental::STATUS_PICKED_UP));
        $this->assertFalse($rental->canTransitionRentalStatusTo(Rental::STATUS_COMPLETED));

        $rental->transitionRentalStatus(Rental::STATUS_CONFIRMED, 'Terkonfirmasi.');
        $this->assertSame(Rental::STATUS_CONFIRMED, $rental->rental_status);
        $this->assertSame('Terkonfirmasi.', $rental->status_notice);

        $this->expectException(DomainException::class);
        $rental->transitionRentalStatus(Rental::STATUS_COMPLETED);
    }

    public function test_rental_state_machine_enforces_allowed_payment_transitions(): void
    {
        $rental = new Rental;
        $rental->forceFill(['payment_status' => Rental::PAYMENT_UNPAID]);

        $this->assertTrue($rental->canTransitionPaymentStatusTo(Rental::PAYMENT_PENDING_APPROVAL));
        $this->assertFalse($rental->canTransitionPaymentStatusTo(Rental::PAYMENT_PAID));

        $rental->transitionPaymentStatus(Rental::PAYMENT_PENDING_APPROVAL);
        $this->assertSame(Rental::PAYMENT_PENDING_APPROVAL, $rental->payment_status);

        $rental->transitionPaymentStatus(Rental::PAYMENT_PAID);
        $this->assertSame(Rental::PAYMENT_PAID, $rental->payment_status);

        $this->expectException(DomainException::class);
        $rental->transitionPaymentStatus(Rental::PAYMENT_REJECTED);
    }

    public function test_rental_balance_helpers_never_return_negative_values(): void
    {
        $rental = new Rental;
        $rental->forceFill([
            'total_amount' => 1000000,
            'paid_amount' => 1200000,
            'refund_amount' => 200000,
            'refund_realized_amount' => 50000,
            'additional_charges_total' => 150000,
            'additional_charge_paid_amount' => 200000,
        ]);

        $this->assertSame(0.0, $rental->remainingBalance());
        $this->assertSame(150000.0, $rental->pendingRefundBalance());
        $this->assertSame(0.0, $rental->remainingAdditionalChargeBalance());
    }

    public function test_car_labels_and_readiness_helpers_reflect_operational_state(): void
    {
        $readyCar = new Car([
            'status' => 'available',
            'transmission' => 'automatic',
            'readiness_status' => Car::READINESS_READY,
        ]);

        $this->assertSame('Tersedia', $readyCar->statusLabel());
        $this->assertSame('Otomatis', $readyCar->transmissionLabel());
        $this->assertSame('Layak & Siap Serah-Terima', $readyCar->readinessLabel());
        $this->assertTrue($readyCar->isReadyForHandover());
        $this->assertTrue($readyCar->isBookableForSchedule());

        $prepCar = new Car([
            'status' => 'available',
            'transmission' => 'manual',
            'readiness_status' => Car::READINESS_NEEDS_PREPARATION,
        ]);

        $this->assertSame('Manual', $prepCar->transmissionLabel());
        $this->assertFalse($prepCar->isReadyForHandover());
        $this->assertTrue($prepCar->isBookableForSchedule());

        $archivedCar = new Car(['status' => 'available']);
        $archivedCar->forceFill(['archived_at' => now()]);
        $this->assertSame('Diarsipkan', $archivedCar->statusLabel());
        $this->assertFalse($archivedCar->isBookableForSchedule());
        $this->assertFalse($archivedCar->isReadyForHandover());
    }
}
