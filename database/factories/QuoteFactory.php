<?php

namespace Database\Factories;

use App\Models\Contact;
use App\Models\Quote;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Quote> */
class QuoteFactory extends Factory
{
    public function definition(): array
    {
        return ['contact_id' => Contact::factory()];
    }

    public function configure(): static
    {
        return $this->afterCreating(function (Quote $quote): void {
            $quote->items()->create([
                'description' => 'Jasa pemasangan',
                'quantity' => 2,
                'unit' => 'unit',
                'unit_price' => 1_500_000,
            ]);
            $quote->refresh();
        });
    }
}
