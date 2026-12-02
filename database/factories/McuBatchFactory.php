<?php

namespace Database\Factories;

use App\Enums\McuType;
use App\Models\McuBatch;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<McuBatch>
 */
class McuBatchFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => 'RB-'.fake()->unique()->numerify('####-##'),
            'company_id' => 1,
            'company_name' => 'PT.A',
            'scheduled_date' => today(),
            'mcu_type' => McuType::Annual,
            'pic' => fake()->name(),
        ];
    }
}
