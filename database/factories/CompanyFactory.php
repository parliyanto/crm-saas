<?php

namespace Database\Factories;

use App\Models\Company;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Company> */
class CompanyFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => fake()->company(),
            'industry' => fake()->randomElement(['Retail', 'Manufaktur', 'F&B', 'Konstruksi', 'Pendidikan']),
            'phone' => '021'.fake()->numerify('#######'),
            'email' => fake()->unique()->safeEmail(),
            'city' => fake()->randomElement(['Jakarta', 'Bandung', 'Surabaya', 'Semarang', 'Medan']),
        ];
    }
}
