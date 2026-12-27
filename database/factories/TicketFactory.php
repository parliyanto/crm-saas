<?php

namespace Database\Factories;

use App\Enums\TicketPriority;
use App\Models\Ticket;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Ticket> */
class TicketFactory extends Factory
{
    public function definition(): array
    {
        return [
            'subject' => fake()->randomElement(['Barang rusak saat diterima', 'Minta faktur pajak', 'Mesin tidak menyala', 'Pesanan belum sampai']),
            'description' => 'Pelanggan minta dikabari hari ini.',
            'priority' => fake()->randomElement(TicketPriority::cases()),
        ];
    }
}
