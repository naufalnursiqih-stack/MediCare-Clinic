<?php

namespace Database\Factories;

use App\Enums\PriceChangeType;
use App\Models\PriceChangeLog;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PriceChangeLog>
 */
class PriceChangeLogFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'type' => PriceChangeType::Package,
            'subject' => 'KMU01 · KMU01 CAV MALE',
            'mcu_package_id' => 1,
            'old_price' => 1250000,
            'new_price' => 1300000,
            'reason' => fake()->sentence(3),
            'changed_by' => fake()->name(),
            'changed_by_role' => 'Finance Klinik',
        ];
    }
}
