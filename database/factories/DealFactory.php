<?php

namespace Database\Factories;

use App\Models\Deal;
use App\Models\Stage;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Deal> */
class DealFactory extends Factory
{
    public function definition(): array
    {
        return [
            'title' => fake()->randomElement(['Pengadaan', 'Langganan', 'Kontrak', 'Paket']).' '.fake()->randomElement(['mesin kasir', 'seragam', 'katering', 'perawatan AC', 'software gudang']),
            'value' => fake()->numberBetween(2, 150) * 500_000,
            'expected_close_date' => fake()->dateTimeBetween('now', '+3 months'),
            'stage_id' => fn () => Stage::orderBy('position')->value('id'),
        ];
    }
}
