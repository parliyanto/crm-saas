<?php

namespace App\Enums;

use App\Filament\Resources\Contacts\ContactResource;
use App\Filament\Resources\Deals\DealResource;
use App\Filament\Resources\Invoices\InvoiceResource;
use App\Filament\Resources\Quotes\QuoteResource;
use App\Filament\Resources\Tickets\TicketResource;
use App\Models\Contact;
use App\Models\Deal;
use App\Models\Invoice;
use App\Models\Quote;
use App\Models\Ticket;
use Filament\Support\Contracts\HasLabel;
use Illuminate\Database\Eloquent\Model;

/** Data yang bisa dijadikan laporan. */
enum ReportSource: string implements HasLabel
{
    case Deal = 'deal';
    case Contact = 'contact';
    case Quote = 'quote';
    case Invoice = 'invoice';
    case Ticket = 'ticket';

    public function getLabel(): string
    {
        return match ($this) {
            self::Deal => 'Deal',
            self::Contact => 'Kontak',
            self::Quote => 'Penawaran',
            self::Invoice => 'Tagihan',
            self::Ticket => 'Tiket',
        };
    }

    /** @return class-string<Model> */
    public function model(): string
    {
        return match ($this) {
            self::Deal => Deal::class,
            self::Contact => Contact::class,
            self::Quote => Quote::class,
            self::Invoice => Invoice::class,
            self::Ticket => Ticket::class,
        };
    }

    public function customFields(): ?CustomFieldEntity
    {
        return match ($this) {
            self::Deal => CustomFieldEntity::Deal,
            self::Contact => CustomFieldEntity::Contact,
            self::Quote, self::Invoice => null,
            self::Ticket => CustomFieldEntity::Ticket,
        };
    }

    public function recordUrl(int $id): string
    {
        return match ($this) {
            self::Deal => DealResource::getUrl('edit', ['record' => $id]),
            self::Contact => ContactResource::getUrl('edit', ['record' => $id]),
            self::Quote => QuoteResource::getUrl('view', ['record' => $id]),
            self::Invoice => InvoiceResource::getUrl('view', ['record' => $id]),
            self::Ticket => TicketResource::getUrl('edit', ['record' => $id]),
        };
    }
}
