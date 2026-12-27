<?php

namespace Database\Factories;

use App\Enums\ActivityType;
use App\Models\Activity;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Activity> */
class ActivityFactory extends Factory
{
    public function definition(): array
    {
        return [
            'type' => ActivityType::WhatsApp,
            'title' => fake()->randomElement(['Tanya keputusan', 'Kirim katalog', 'Atur jadwal demo']),
            'due_at' => now()->addDay(),
        ];
    }

    public function done(): static
    {
        return $this->state(['completed_at' => now(), 'due_at' => null, 'result' => 'Sudah dihubungi']);
    }
}
