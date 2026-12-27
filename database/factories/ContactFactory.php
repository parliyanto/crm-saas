<?php

namespace Database\Factories;

use App\Enums\LeadSource;
use App\Models\Contact;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Contact> */
class ContactFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'job_title' => fake()->randomElement(['Pemilik', 'Manajer Pembelian', 'Direktur', 'Staf Operasional']),
            'phone' => '0812'.fake()->numerify('########'),
            'email' => fake()->unique()->safeEmail(),
            'source' => fake()->randomElement(LeadSource::cases()),
        ];
    }
}
