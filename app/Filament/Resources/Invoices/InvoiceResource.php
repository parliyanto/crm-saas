<?php

namespace App\Filament\Resources\Invoices;

use App\Enums\InvoiceStatus;
use App\Filament\Support\DocumentForm;
use App\Filament\Support\Fields;
use App\Models\Invoice;
use App\Models\InvoicePayment;
use App\Support\CurrentWorkspace;
use App\Support\InvoiceDocument;
use App\Support\LocalTime;
use App\Support\Rupiah;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Actions\RestoreAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Textarea;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\RepeatableEntry\TableColumn;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use UnitEnum;

class InvoiceResource extends Resource
{
    protected static ?string $model = Invoice::class;

    protected static ?string $slug = 'tagihan';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    protected static string|UnitEnum|null $navigationGroup = 'Penjualan';

    protected static ?int $navigationSort = 4;

    protected static ?string $modelLabel = 'tagihan';

    protected static ?string $pluralModelLabel = 'tagihan';

    protected static ?string $recordTitleAttribute = 'number';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Pelanggan')->columns(2)->columnSpanFull()->components([
                ...DocumentForm::parties(),
                DatePicker::make('issued_at')
                    ->label('Tanggal')
                    ->default(fn (): string => LocalTime::today()->toDateString())
                    ->required(),
                DatePicker::make('due_date')
                    ->label('Jatuh tempo')
                    ->default(fn (): string => LocalTime::today()->addDays(Invoice::DUE_DAYS)->toDateString())
                    ->afterOrEqual('issued_at')
                    ->required(),
                DocumentForm::owner(),
            ]),
            Section::make('Item')->columnSpanFull()->components(DocumentForm::items(tracksCatalog: false)),
            Section::make('Ringkasan')->columns(3)->columnSpanFull()->components([
                ...DocumentForm::totalsFields(),
                Textarea::make('terms')
                    ->label('Cara pembayaran')
                    ->default(fn () => app(CurrentWorkspace::class)->get()?->payment_instructions)
                    ->placeholder('Contoh: Transfer ke BCA 123456 a.n. PT Contoh')
                    ->helperText('Isi awalnya bisa diatur di Profil perusahaan.')
                    ->rows(3)
                    ->maxLength(5000)
                    ->columnSpanFull(),
                Textarea::make('notes')->label('Catatan untuk pelanggan')->rows(3)->maxLength(2000)->columnSpanFull(),
            ]),
        ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Pembayaran')
                ->columnSpanFull()
                ->visible(fn (Invoice $record): bool => $record->payments->isNotEmpty())
                ->components([
                    RepeatableEntry::make('payments')
                        ->hiddenLabel()
                        // Kuncinya id, supaya tombol Hapus tidak mengenai baris lain kalau daftarnya berubah di layar rekan.
                        ->state(fn (Invoice $record): Collection => $record->payments->keyBy('id'))
                        ->table([
                            TableColumn::make('Tanggal'),
                            TableColumn::make('Jumlah'),
                            TableColumn::make('Cara bayar'),
                            TableColumn::make('Catatan'),
                            TableColumn::make('Dicatat oleh'),
                            TableColumn::make('')->width('6rem'),
                        ])
                        ->schema([
                            TextEntry::make('paid_on')->date('j M Y'),
                            TextEntry::make('amount')->formatStateUsing(fn (int $state): string => Rupiah::format($state)),
                            TextEntry::make('method'),
                            TextEntry::make('note')->placeholder('–'),
                            TextEntry::make('recorder.name')->placeholder('–'),
                            Actions::make([
                                Action::make('removePayment')
                                    ->label('Hapus')
                                    ->link()
                                    ->color('danger')
                                    ->visible(fn (InvoicePayment $record): bool => auth()->user()->can('removePayment', $record->invoice))
                                    ->requiresConfirmation()
                                    ->modalHeading('Hapus pembayaran ini?')
                                    ->modalDescription('Untuk pembayaran yang salah catat. Sisa tagihannya bertambah lagi, dan penghapusannya tercatat di Riwayat.')
                                    ->action(function (InvoicePayment $record, Pages\ViewInvoice $livewire): void {
                                        $livewire->getRecord()->removePayment($record->getKey());
                                        Notification::make()->success()->title('Pembayaran dihapus')->send();
                                    }),
                            ]),
                        ]),
                ]),
            Section::make()->columnSpanFull()->components([
                View::make('documents.frame')->viewData(fn (Invoice $record): array => [
                    'document' => InvoiceDocument::html($record),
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
                    ->description(fn (Invoice $record): ?string => $record->company?->name)
                    ->searchable()
                    ->placeholder('–'),
                TextColumn::make('total')
                    ->label('Total')
                    ->formatStateUsing(fn (int $state): string => Rupiah::format($state))
                    ->description(fn (Invoice $record): ?string => $record->status === InvoiceStatus::Partial ? 'Sisa '.Rupiah::format($record->remaining()) : null)
                    ->alignEnd()
                    ->sortable(),
                self::statusColumn(),
                TextColumn::make('due_date')->label('Jatuh tempo')->date('j M Y')->sortable(),
                TextColumn::make('owner.name')->label('Penanggung jawab')->toggleable()->placeholder('–'),
            ])
            ->defaultSort('id', 'desc')
            ->filters([
                SelectFilter::make('status')->label('Status')->options(InvoiceStatus::class),
                Filter::make('overdue')->label('Lewat jatuh tempo')->toggle()->query(fn (Builder $query): Builder => $query->overdue()),
                SelectFilter::make('owner_id')
                    ->label('Penanggung jawab')
                    ->options(fn (): array => Fields::members())
                    ->visible(fn (): bool => (bool) auth()->user()->currentRole()?->managesAllRecords()),
                TrashedFilter::make()->visible(fn (): bool => auth()->user()->can('restoreAny', Invoice::class)),
            ])
            ->recordActions([
                ViewAction::make()->label('Buka'),
                EditAction::make(),
                RestoreAction::make(),
            ])
            ->emptyStateHeading('Belum ada tagihan')
            ->emptyStateDescription('Buat dari penawaran yang sudah disetujui supaya isinya terisi otomatis, atau langsung dari sini.');
    }

    public static function statusColumn(): TextColumn
    {
        return self::statusBadge(TextColumn::make('status')->label('Status'));
    }

    /**
     * @template T of TextColumn|TextEntry
     *
     * @param  T  $component
     * @return T
     */
    public static function statusBadge(TextColumn|TextEntry $component): TextColumn|TextEntry
    {
        return $component
            ->badge()
            ->formatStateUsing(fn (Invoice $record): string => $record->statusLabel())
            ->color(fn (Invoice $record): string => $record->isOverdue() ? 'danger' : $record->status->getColor());
    }

    public static function getNavigationBadge(): ?string
    {
        $count = Invoice::query()->visibleTo(auth()->user())->overdue()->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): string
    {
        return 'danger';
    }

    public static function getNavigationBadgeTooltip(): string
    {
        return 'Tagihan yang lewat jatuh tempo';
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
            'index' => Pages\ListInvoices::route('/'),
            'create' => Pages\CreateInvoice::route('/create'),
            'view' => Pages\ViewInvoice::route('/{record}'),
            'edit' => Pages\EditInvoice::route('/{record}/edit'),
        ];
    }
}
