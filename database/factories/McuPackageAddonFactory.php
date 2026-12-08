<?php

namespace Database\Factories;

use App\Models\McuPackageAddon;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<McuPackageAddon>
 */
class McuPackageAddonFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'mcu_package_id' => fake()->unique()->numberBetween(1, 9999),
            'treadmill_enabled' => true,
            'treadmill_price' => 450000,
            'visus_enabled' => true,
            'visus_price' => null,
            'is_general' => false,
        ];
    }
}
