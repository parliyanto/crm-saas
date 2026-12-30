<?php

namespace App\Filament\Resources\Quotes;

use App\Enums\ApprovalStatus;
use App\Enums\QuoteStatus;
use App\Filament\Resources\Invoices\InvoiceResource;
use App\Filament\Support\DocumentForm;
use App\Filament\Support\Fields;
use App\Models\Invoice;
use App\Models\Quote;
use App\Models\QuoteApproval;
use App\Models\QuoteItem;
use App\Models\User;
use App\Models\Workspace;
use App\Support\CurrentWorkspace;
use App\Support\QuoteDocument;
use App\Support\QuoteTotals;
use App\Support\Rupiah;
use BackedEnum;
use Carbon\CarbonInterface;
use Filament\Actions\EditAction;
use Filament\Actions\RestoreAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Textarea;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\RepeatableEntry\TableColumn as EntryColumn;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\Collection;
use UnitEnum;

class QuoteResource extends Resource
{
    protected static ?string $model = Quote::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

    protected static string|UnitEnum|null $navigationGroup = 'Penjualan';

    protected static ?int $navigationSort = 3;

    protected static ?string $modelLabel = 'penawaran';

    protected static ?string $pluralModelLabel = 'penawaran';

    protected static ?string $recordTitleAttribute = 'number';

    public static function form(Schema $schema): Schema
    {
        [$catalog, $items] = DocumentForm::items(tracksCatalog: true);
        [$discount, $taxRate, $total] = DocumentForm::totalsFields();

        return $schema->components([
            Section::make('Pelanggan')->columns(2)->columnSpanFull()->components([
                ...DocumentForm::parties(),
                DatePicker::make('issued_at')
                    ->label('Tanggal')
                    ->default(fn (): string => today(config('crm.timezone'))->toDateString())
                    ->required(),
                DatePicker::make('valid_until')
                    ->label('Berlaku sampai')
                    ->default(fn (): string => today(config('crm.timezone'))->addDays(Quote::VALID_DAYS)->toDateString())
                    ->afterOrEqual('issued_at')
                    ->required(),
                DocumentForm::owner(),
            ]),
            Section::make('Item')->columnSpanFull()->components([
                $catalog->helperText(fn (): ?string => ! self::isManager() && self::workspace()?->discount_limit !== null && self::workspace()->approve_off_catalog
                    ? 'Barang di luar katalog perlu disetujui manajer sebelum penawaran dikirim.'
                    : null),
                $items,
            ]),
            Section::make('Ringkasan')->columns(3)->columnSpanFull()->components([
                $discount->helperText(function (Get $get): ?string {
                    $limit = self::workspace()?->discount_limit;
                    $totals = DocumentForm::totals($get);
                    $cut = collect($get('items'))->sum(fn (array $item): int => DocumentForm::priceCut($item['quantity'] ?? 0, $item['unit_price'] ?? 0, $item['list_price'] ?? null));

                    return collect([
                        $cut > 0 ? 'Dengan harga di bawah katalog, total potongannya '.QuoteTotals::discountText($totals->subtotal + $cut, $totals->discount + $cut).'.' : null,
                        $limit === null || self::isManager() ? null : 'Di atas '.QuoteTotals::percentText($limit).' perlu disetujui manajer sebelum dikirim.',
                    ])->filter()->join(' ') ?: null;
                }),
                $taxRate,
                $total,
                Textarea::make('notes')->label('Catatan untuk pelanggan')->rows(3)->maxLength(2000)->columnSpanFull(),
                Textarea::make('terms')
                    ->label('Syarat dan ketentuan')
                    ->default(fn () => app(CurrentWorkspace::class)->get()?->quote_terms)
                    ->helperText('Isi awalnya bisa diatur di Profil perusahaan.')
                    ->rows(4)
                    ->maxLength(5000)
                    ->columnSpanFull(),
            ]),
        ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Persetujuan harga')
                ->columnSpanFull()
                ->visible(fn (Quote $record): bool => self::approvalText($record) !== null || $record->approvals->isNotEmpty())
                ->components([
                    TextEntry::make('approval_text')
                        ->hiddenLabel()
                        ->state(fn (Quote $record): ?string => self::approvalText($record))
                        ->visible(fn (Quote $record): bool => self::approvalText($record) !== null),
                    TextEntry::make('price_details')
                        ->label('Rincian')
                        ->state(fn (Quote $record): array => self::priceDetails($record))
                        ->listWithLineBreaks()
                        ->bulleted()
                        ->visible(fn (Quote $record): bool => self::approvalText($record) !== null && self::priceDetails($record) !== []),
                    RepeatableEntry::make('approvals')
                        ->hiddenLabel()
                        ->visible(fn (Quote $record): bool => $record->approvals->isNotEmpty())
                        ->table([
                            EntryColumn::make('Diminta'),
                            EntryColumn::make('Harga'),
                            EntryColumn::make('Alasan'),
                            EntryColumn::make('Status'),
                            EntryColumn::make('Keputusan'),
                        ])
                        ->schema([
                            TextEntry::make('created_at')
                                ->label('Diminta')
                                ->state(fn (QuoteApproval $record): string => self::signature($record->requester, $record->created_at)),
                            TextEntry::make('discount')->label('Harga')->state(fn (QuoteApproval $record): string => $record->subject()),
                            TextEntry::make('reason')->label('Alasan'),
                            TextEntry::make('status')->label('Status')->badge(),
                            TextEntry::make('note')
                                ->label('Keputusan')
                                ->state(fn (QuoteApproval $record): ?string => $record->decided_at === null ? null : collect([
                                    self::signature($record->decider, $record->decided_at),
                                    $record->note,
                                ])->filter()->join(': '))
                                ->placeholder('–'),
                        ]),
                ]),
            Section::make('Tagihan')
                ->columnSpanFull()
                ->visible(fn (Quote $record): bool => $record->invoices->isNotEmpty())
                ->components([
                    RepeatableEntry::make('invoices')
                        ->hiddenLabel()
                        ->table([
                            EntryColumn::make('Nomor'),
                            EntryColumn::make('Total'),
                            EntryColumn::make('Status'),
                            EntryColumn::make('Jatuh tempo'),
                        ])
                        ->schema([
                            TextEntry::make('number')
                                ->color('primary')
                                ->url(fn (Invoice $record): ?string => auth()->user()->can('view', $record) ? InvoiceResource::getUrl('view', ['record' => $record]) : null),
                            TextEntry::make('total')->formatStateUsing(fn (int $state): string => Rupiah::format($state)),
                            InvoiceResource::statusBadge(TextEntry::make('status')),
                            TextEntry::make('due_date')->date('j M Y'),
                        ]),
                ]),
            Section::make()->columnSpanFull()->components([
                View::make('documents.frame')->viewData(fn (Quote $record): array => [
                    'document' => QuoteDocument::html($record),
                ]),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('number')->label('Nomor')->searchable()->sortable(),
                TextColumn::make('contact.name')
                    ->label('Kontak')
                    ->description(fn (Quote $record): ?string => $record->company?->name)
                    ->searchable()
                    ->placeholder('–'),
                TextColumn::make('total')
                    ->label('Total')
                    ->formatStateUsing(fn (int $state): string => Rupiah::format($state))
                    ->alignEnd()
                    ->sortable(),
                self::statusColumn(),
                TextColumn::make('valid_until')->label('Berlaku sampai')->date('j M Y')->sortable(),
                TextColumn::make('owner.name')->label('Penanggung jawab')->toggleable()->placeholder('–'),
            ])
            ->defaultSort('id', 'desc')
            ->filters([
                SelectFilter::make('status')->label('Status')->options(QuoteStatus::class),
                Filter::make('awaiting_approval')
                    ->label('Harga menunggu persetujuan')
                    ->toggle()
                    ->query(fn (Builder $query): Builder => $query->whereNotNull('approval_requested_at')),
                SelectFilter::make('owner_id')
                    ->label('Penanggung jawab')
                    ->options(fn (): array => Fields::members())
                    ->visible(fn (): bool => (bool) auth()->user()->currentRole()?->managesAllRecords()),
                TrashedFilter::make()->visible(fn (): bool => auth()->user()->can('restoreAny', Quote::class)),
            ])
            ->recordActions([
                ViewAction::make()->label('Buka'),
                EditAction::make(),
                RestoreAction::make(),
            ])
            ->emptyStateHeading('Belum ada penawaran')
            ->emptyStateDescription('Buat dari sini, atau dari halaman deal supaya datanya terisi otomatis.');
    }

    public static function statusColumn(): TextColumn
    {
        return TextColumn::make('status')
            ->label('Status')
            ->badge()
            ->formatStateUsing(fn (Quote $record): string => match (true) {
                $record->isExpired() => 'Kedaluwarsa',
                $record->isAwaitingApproval() => 'Menunggu persetujuan',
                default => $record->status->getLabel(),
            })
            ->color(fn (Quote $record): string => $record->isExpired() || $record->isAwaitingApproval() ? 'warning' : $record->status->getColor());
    }

    /** Penawaran yang menunggu keputusan pengguna ini. Sales tidak memutuskan, jadi tidak diberi angka. */
    public static function getNavigationBadge(): ?string
    {
        $count = self::isManager() ? Quote::whereNotNull('approval_requested_at')->count() : 0;

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): string
    {
        return 'warning';
    }

    public static function getNavigationBadgeTooltip(): string
    {
        return 'Penawaran yang menunggu persetujuan Anda';
    }

    public static function isManager(): bool
    {
        return (bool) auth()->user()?->currentRole()?->managesAllRecords();
    }

    /** Apa yang harus dilakukan pembuka halaman ini, atau null kalau harganya tidak bermasalah. */
    private static function approvalText(Quote $quote): ?string
    {
        if ($quote->status !== QuoteStatus::Draft) {
            return null;
        }

        $subject = self::approvalSubject($quote);

        return match (true) {
            $quote->isAwaitingApproval() && self::isManager() => "{$subject} menunggu keputusan Anda. Isi penawaran terkunci sampai diputuskan.",
            $quote->isAwaitingApproval() => "{$subject} menunggu persetujuan manajer. Isi penawaran terkunci sampai diputuskan. Untuk mengubahnya, batalkan dulu permintaannya.",
            $quote->needsApproval(auth()->user()) => collect([
                $quote->hasUnapprovedDiscount()
                    ? 'Diskon '.QuoteTotals::discountText($quote->listSubtotal(), $quote->reduction()).' melewati batas '.QuoteTotals::percentText($quote->workspace->discount_limit).'.'
                    : null,
                $quote->hasUnapprovedItems() ? 'Ada barang di luar katalog.' : null,
                'Minta persetujuan sebelum mengirim, atau ubah harganya.',
            ])->filter()->join(' '),
            $quote->approvals->first()?->status === ApprovalStatus::Approved && $quote->approvals->first()->covers($quote) => 'Harga sudah disetujui dan penawaran bisa dikirim. Kalau harganya diturunkan lagi atau barangnya diganti, mungkin perlu persetujuan ulang.',
            default => null,
        };
    }

    public static function approvalSubject(Quote $quote): string
    {
        return QuoteApproval::describe($quote->listSubtotal(), $quote->reduction(), $quote->unlistedItems()->count());
    }

    /** @return list<string> barang yang membuat penawaran ini perlu disetujui, supaya manajer tidak perlu membandingkan dengan katalog sendiri */
    private static function priceDetails(Quote $quote): array
    {
        $unlisted = $quote->unlistedItems()->modelKeys();

        return $quote->items
            ->filter(fn (QuoteItem $item): bool => $item->priceCut() > 0 || in_array($item->id, $unlisted, true))
            ->map(fn (QuoteItem $item): string => "{$item->description}: ".Rupiah::format($item->unit_price).($item->priceCut() > 0
                ? ', harga katalog '.Rupiah::format($item->list_price)
                : ', tidak ada di katalog'))
            ->when($quote->price_cut > 0 && $quote->discount > 0, fn (Collection $lines) => $lines->push('Kolom Diskon: '.Rupiah::format($quote->discount)))
            ->values()
            ->all();
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->with(['contact', 'company', 'owner'])
            ->visibleTo(auth()->user());
    }

    public static function getRecordRouteBindingEloquentQuery(): Builder
    {
        return self::getEloquentQuery()->withoutGlobalScope(SoftDeletingScope::class);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListQuotes::route('/'),
            'create' => Pages\CreateQuote::route('/create'),
            'view' => Pages\ViewQuote::route('/{record}'),
            'edit' => Pages\EditQuote::route('/{record}/edit'),
        ];
    }

    private static function signature(?User $user, CarbonInterface $time): string
    {
        return ($user->name ?? 'Mantan anggota').', '.$time->copy()->timezone(config('crm.timezone'))->translatedFormat('j M Y H.i');
    }

    private static function workspace(): ?Workspace
    {
        return app(CurrentWorkspace::class)->get();
    }
}
