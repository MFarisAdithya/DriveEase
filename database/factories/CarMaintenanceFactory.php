<?php

namespace Database\Factories;

use App\Models\CarMaintenance;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CarMaintenance>
 */
class CarMaintenanceFactory extends Factory
{
    /**
     * Definisikan nilai bawaan model CarMaintenance untuk kebutuhan pengujian.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'maintenance_type' => CarMaintenance::TYPE_ROUTINE_SERVICE,
            'title' => 'Servis berkala '.fake()->words(2, true),
            'description' => fake()->sentence(8),
            'maintenance_date' => now('Asia/Jakarta')->toDateString(),
            'completed_at' => null,
            'status' => CarMaintenance::STATUS_SCHEDULED,
            'odometer_km' => fake()->numberBetween(5000, 80000),
            'workshop_name' => 'Bengkel Internal DriveEase',
            'result_notes' => null,
        ];
    }
}
