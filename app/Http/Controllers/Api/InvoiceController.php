<?php

namespace App\Http\Controllers\Api;

use App\Enums\InvoiceStatus;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\InvoicePayment;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Hanya dibaca: tagihan dan pembayarannya dicatat lewat CRM. */
class InvoiceController extends ApiController
{
    public const PATH = 'invoices';

    public const TITLE = 'Tagihan';

    public const NOTE = 'Hanya bisa dibaca. Contoh pemakaian: mencocokkan tagihan yang sudah lunas dengan pembukuan di sistem lain. Tagihan lewat jatuh tempo kalau `status`-nya `sent` atau `partial` dan `due_date` sudah lewat.';

    public const METHODS = [];

    public const EXAMPLE = [
        'id' => 12, 'number' => 'INV/2026/0012', 'status' => 'partial', 'quote_id' => 21, 'contact_id' => 15, 'company_id' => 3, 'deal_id' => 40, 'owner_id' => 2,
        'issued_at' => '2026-12-28', 'due_date' => '2027-01-11',
        'items' => [['description' => 'Mesin kasir', 'quantity' => 2, 'unit' => 'unit', 'unit_price' => 2500000, 'line_total' => 5000000]],
        'subtotal' => 5000000, 'discount' => 0, 'tax_rate' => 11, 'tax' => 550000, 'total' => 5550000, 'paid' => 2000000, 'remaining' => 3550000,
        'payments' => [['id' => 7, 'amount' => 2000000, 'paid_on' => '2026-12-29', 'method' => 'transfer', 'note' => null]],
        'notes' => null, 'public_url' => 'https://.../tagihan/...',
        'sent_at' => '2026-12-28T10:00:00+07:00', 'paid_at' => null, 'created_at' => '2026-12-28T10:00:00+07:00', 'updated_at' => '2026-12-28T10:00:00+07:00',
    ];

    public static function fields(): array
    {
        return [];
    }

    public static function filters(): array
    {
        return [
            'status' => self::enumFilter('status', InvoiceStatus::class, 'Status'),
            'number' => ['Nomor tagihan, sama persis', ['string'], fn (Builder $query, string $value) => $query->where('number', $value)],
            'quote_id' => self::idFilter('quote_id', 'Id penawaran'),
            'contact_id' => self::idFilter('contact_id', 'Id kontak'),
            'deal_id' => self::idFilter('deal_id', 'Id deal'),
            'owner_id' => self::idFilter('owner_id', 'Id penanggung jawab'),
        ];
    }

    protected function query(): Builder
    {
        return Invoice::query()->with(['items', 'payments']);
    }

    /** @param Invoice $record */
    protected function present(Model $record): array
    {
        return [
            'id' => $record->id,
            'number' => $record->number,
            'status' => $record->status->value,
            'quote_id' => $record->quote_id,
            'contact_id' => $record->contact_id,
            'company_id' => $record->company_id,
            'deal_id' => $record->deal_id,
            'owner_id' => $record->owner_id,
            'issued_at' => $record->issued_at->toDateString(),
            'due_date' => $record->due_date->toDateString(),
            'items' => $record->items->map(fn (InvoiceItem $item): array => [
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
            'paid' => $record->paid,
            'remaining' => $record->remaining(),
            'payments' => $record->payments->map(fn (InvoicePayment $payment): array => [
                'id' => $payment->id,
                'amount' => $payment->amount,
                'paid_on' => $payment->paid_on->toDateString(),
                'method' => $payment->method->value,
                'note' => $payment->note,
            ])->all(),
            'notes' => $record->notes,
            // Tautan draf belum bisa dibuka pelanggan.
            'public_url' => $record->status === InvoiceStatus::Draft ? null : $record->publicUrl(),
            'sent_at' => self::time($record->sent_at),
            'paid_at' => self::time($record->paid_at),
            'created_at' => self::time($record->created_at),
            'updated_at' => self::time($record->updated_at),
        ];
    }
}
