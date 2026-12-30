<?php

namespace Database\Factories;

use App\Models\Contact;
use App\Models\Invoice;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Invoice> */
class InvoiceFactory extends Factory
{
    public function definition(): array
    {
        return ['contact_id' => Contact::factory()];
    }

    public function configure(): static
    {
        return $this->afterCreating(function (Invoice $invoice): void {
            $invoice->items()->create([
                'description' => 'Jasa pemasangan',
                'quantity' => 2,
                'unit' => 'unit',
                'unit_price' => 1_500_000,
            ]);
            $invoice->refresh();
        });
    }
}
