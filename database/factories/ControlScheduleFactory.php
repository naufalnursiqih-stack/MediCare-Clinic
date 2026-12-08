<?php

namespace Database\Factories;

use App\Models\ControlSchedule;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ControlSchedule>
 */
class ControlScheduleFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'patient_id' => fake()->numberBetween(1, 1000),
            'patient_name' => fake()->name(),
            'phone' => '0812'.fake()->numerify('########'),
            'poli' => 'Poli Umum',
            'control_date' => today(),
            'reason' => 'Kontrol tekanan darah',
            'source' => ControlSchedule::SOURCE_MANUAL,
        ];
    }
}
