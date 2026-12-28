<?php

namespace App\Http\Controllers\Api;

use App\Enums\QuoteStatus;
use App\Models\Quote;
use App\Models\QuoteItem;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Hanya dibaca: membuat dan mengirim penawaran tetap lewat CRM, supaya persetujuan diskonnya tidak terlewati. */
class QuoteController extends ApiController
{
    public const PATH = 'quotes';

    public const TITLE = 'Penawaran';

    public const NOTE = 'Hanya bisa dibaca. Contoh pemakaian: mengambil penawaran yang disetujui pelanggan untuk dibuatkan invoice di sistem lain.';

    public const METHODS = [];

    public const EXAMPLE = [
        'id' => 21, 'number' => 'PNW/2026/0021', 'status' => 'accepted', 'contact_id' => 15, 'company_id' => 3, 'deal_id' => 40, 'owner_id' => 2,
        'issued_at' => '2026-12-28', 'valid_until' => '2027-01-11',
        'items' => [['description' => 'Mesin kasir', 'quantity' => 2, 'unit' => 'unit', 'unit_price' => 2500000, 'line_total' => 5000000]],
        'subtotal' => 5000000, 'discount' => 0, 'tax_rate' => 11, 'tax' => 550000, 'total' => 5550000, 'notes' => null, 'public_url' => 'https://.../penawaran/...',
        'sent_at' => '2026-12-28T10:00:00+07:00', 'responded_at' => '2026-12-28T10:00:00+07:00', 'created_at' => '2026-12-28T10:00:00+07:00', 'updated_at' => '2026-12-28T10:00:00+07:00',
    ];

    public static function fields(): array
    {
        return [];
    }

    public static function filters(): array
    {
        return [
            'status' => self::enumFilter('status', QuoteStatus::class, 'Status'),
            'number' => ['Nomor penawaran, sama persis', ['string'], fn (Builder $query, string $value) => $query->where('number', $value)],
            'contact_id' => self::idFilter('contact_id', 'Id kontak'),
            'deal_id' => self::idFilter('deal_id', 'Id deal'),
            'owner_id' => self::idFilter('owner_id', 'Id penanggung jawab'),
        ];
    }

    protected function query(): Builder
    {
        return Quote::query()->with('items');
    }

    /** @param Quote $record */
    protected function present(Model $record): array
    {
        return [
            'id' => $record->id,
            'number' => $record->number,
            'status' => $record->status->value,
            'contact_id' => $record->contact_id,
            'company_id' => $record->company_id,
            'deal_id' => $record->deal_id,
            'owner_id' => $record->owner_id,
            'issued_at' => $record->issued_at->toDateString(),
            'valid_until' => $record->valid_until->toDateString(),
            'items' => $record->items->map(fn (QuoteItem $item): array => [
                'description' => $item->description,
                'quantity' => $item->quantity + 0,
                'unit' => $item->unit,
                'unit_price' => $item->unit_price,
                'line_total' => $item->line_total,
            ])->all(),
            'subtotal' => $record->subtotal,
            'discount' => $record->discount,
            'tax_rate' => $record->tax_rate + 0,
            'tax' => $record->tax,
            'total' => $record->total,
            'notes' => $record->notes,
            // Tautan draf belum bisa dibuka pelanggan.
            'public_url' => $record->status === QuoteStatus::Draft ? null : $record->publicUrl(),
            'sent_at' => self::time($record->sent_at),
            'responded_at' => self::time($record->responded_at),
            'created_at' => self::time($record->created_at),
            'updated_at' => self::time($record->updated_at),
        ];
    }
}
