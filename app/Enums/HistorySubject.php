<?php

namespace App\Enums;

use App\Filament\Resources\Companies\CompanyResource;
use App\Filament\Resources\Contacts\ContactResource;
use App\Filament\Resources\Deals\DealResource;
use App\Filament\Resources\Invoices\InvoiceResource;
use App\Filament\Resources\Quotes\QuoteResource;
use App\Filament\Resources\Tickets\TicketResource;
use App\Models\Company;
use App\Models\Contact;
use App\Models\Deal;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\Quote;
use App\Models\Ticket;
use Filament\Support\Contracts\HasLabel;
use Illuminate\Database\Eloquent\Model;

/** Data yang perubahannya dicatat. */
enum HistorySubject: string implements HasLabel
{
    case Contact = 'contact';
    case Company = 'company';
    case Deal = 'deal';
    case Quote = 'quote';
    case Invoice = 'invoice';
    case Product = 'product';
    case Ticket = 'ticket';

    /** @param class-string<Model> $model */
    public static function of(string $model): self
    {
        return collect(self::cases())->sole(fn (self $case): bool => $case->model() === $model);
    }

    /** @return class-string<Model> */
    public function model(): string
    {
        return match ($this) {
            self::Contact => Contact::class,
            self::Company => Company::class,
            self::Deal => Deal::class,
            self::Quote => Quote::class,
            self::Invoice => Invoice::class,
            self::Product => Product::class,
            self::Ticket => Ticket::class,
        };
    }

    public function getLabel(): string
    {
        return match ($this) {
            self::Contact => 'Kontak',
            self::Company => 'Perusahaan',
            self::Deal => 'Deal',
            self::Quote => 'Penawaran',
            self::Invoice => 'Tagihan',
            self::Product => 'Produk',
            self::Ticket => 'Tiket',
        };
    }

    /** Halaman datanya. Produk tidak punya halaman sendiri. */
    public function url(int $id): ?string
    {
        return match ($this) {
            self::Contact => ContactResource::getUrl('edit', ['record' => $id]),
            self::Company => CompanyResource::getUrl('edit', ['record' => $id]),
            self::Deal => DealResource::getUrl('edit', ['record' => $id]),
            self::Quote => QuoteResource::getUrl('view', ['record' => $id]),
            self::Invoice => InvoiceResource::getUrl('view', ['record' => $id]),
            self::Ticket => TicketResource::getUrl('edit', ['record' => $id]),
            self::Product => null,
        };
    }
}
