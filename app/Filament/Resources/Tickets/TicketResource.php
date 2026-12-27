<?php

namespace App\Filament\Resources\Tickets;

use App\Enums\CustomFieldEntity;
use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Filament\Support\CustomFields;
use App\Filament\Support\Fields;
use App\Models\Ticket;
use App\Support\Phone;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Actions\RestoreAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use UnitEnum;

class TicketResource extends Resource
{
    protected static ?string $model = Ticket::class;

    protected static ?string $slug = 'tiket';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedLifebuoy;

    protected static string|UnitEnum|null $navigationGroup = 'Pelanggan';

    protected static ?int $navigationSort = 0;

    protected static ?string $modelLabel = 'tiket';

    protected static ?string $pluralModelLabel = 'tiket';

    protected static ?string $recordTitleAttribute = 'subject';

    public static function getNavigationBadge(): ?string
    {
        $count = Ticket::active()->where('owner_id', auth()->id())->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): string
    {
        return Ticket::overdue()->where('owner_id', auth()->id())->exists() ? 'danger' : 'primary';
    }

    public static function getNavigationBadgeTooltip(): string
    {
        return 'Tiket yang harus Anda kerjakan';
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(['lg' => 3])->components([
            Section::make('Masalah')->columnSpan(['lg' => 2])->components([
                TextInput::make('subject')->label('Masalah atau permintaannya')->placeholder('Contoh: Barang rusak saat diterima')->required()->maxLength(255),
                Select::make('contact_id')
                    ->label('Kontak')
                    ->relationship('contact', 'name', fn (Builder $query, ?Ticket $record) => Fields::visibleOrSelected($record?->contact_id)($query))
                    ->default(fn (): ?int => request()->integer('contact') ?: null)
                    ->searchable(['name', 'phone', 'email'])
                    ->preload()
                    ->createOptionForm([
                        TextInput::make('name')->label('Nama')->required()->maxLength(255),
                        Fields::phone(),
                    ])
                    ->required(),
                Textarea::make('description')->label('Penjelasan')->rows(5)->maxLength(5000),
                Textarea::make('resolution')
                    ->label('Penyelesaiannya')
                    ->rows(3)
                    ->maxLength(5000)
                    ->visible(fn (?Ticket $record): bool => $record?->status === TicketStatus::Done),
            ]),
            Section::make('Penanganan')->columnSpan(['lg' => 1])->components([
                TextEntry::make('status')->label('Status')->badge()->visibleOn('edit'),
                self::priorityField()
                    ->live()
                    ->afterStateUpdated(fn (?TicketPriority $state, Set $set) => $state && $set('due_at', Ticket::deadline($state))),
                DateTimePicker::make('due_at')
                    ->label('Batas waktu')
                    ->helperText(fn (?Ticket $record): string => match (true) {
                        $record?->status === TicketStatus::Waiting => 'Sedang berhenti. Mundur otomatis selama menunggu pelanggan.',
                        (bool) $record?->isOverdue() => 'Sudah lewat.',
                        default => 'Mengikuti prioritas, dan boleh diubah.',
                    })
                    ->seconds(false)
                    ->default(fn () => Ticket::deadline(TicketPriority::Normal))
                    ->required(),
                self::ownerField()->default(fn () => auth()->id()),
                TextEntry::make('contact.phone')
                    ->label('Telepon kontak')
                    ->url(fn (?string $state): ?string => Phone::whatsappUrl($state), shouldOpenInNewTab: true)
                    ->placeholder('–')
                    ->visibleOn('edit'),
                TextEntry::make('created_at')->label('Masuk')->dateTime('j M Y H.i')->visibleOn('edit'),
            ]),
            CustomFields::section(CustomFieldEntity::Ticket),
        ]);
    }

    public static function priorityField(): Select
    {
        return Select::make('priority')
            ->label('Prioritas')
            ->options(TicketPriority::class)
            ->default(TicketPriority::Normal)
            ->selectablePlaceholder(false)
            ->required();
    }

    /** Berbeda dari data lain, sales juga boleh menyerahkan tiket ke rekannya. */
    public static function ownerField(): Select
    {
        return Select::make('owner_id')
            ->label('Penanggung jawab')
            ->options(fn (): array => Fields::members())
            ->searchable()
            ->required();
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('number')
                    ->label('No.')
                    ->formatStateUsing(fn (Ticket $record): string => $record->code())
                    ->searchable(query: fn (Builder $query, string $search) => preg_match('/^\s*(?:t-?)?(\d{1,9})\s*$/i', $search, $part) ? $query->where('number', (int) $part[1]) : $query->whereRaw('1 = 0'))
                    ->sortable(),
                TextColumn::make('subject')
                    ->label('Masalah')
                    ->description(fn (Ticket $record): string => $record->contact->name)
                    ->searchable()
                    ->wrap(),
                TextColumn::make('contact.name')->label('Kontak')->searchable()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('priority')->label('Prioritas')->badge(),
                TextColumn::make('status')->label('Status')->badge(),
                self::dueColumn(),
                TextColumn::make('owner.name')->label('Penanggung jawab')->placeholder('–')->toggleable(),
                TextColumn::make('created_at')->label('Masuk')->dateTime('j M Y H.i')->sortable()->toggleable(isToggledHiddenByDefault: true),
                ...CustomFields::columns(CustomFieldEntity::Ticket),
            ])
            ->filters([
                SelectFilter::make('owner_id')->label('Penanggung jawab')->options(fn (): array => Fields::members()),
                SelectFilter::make('priority')->label('Prioritas')->options(TicketPriority::class)->multiple(),
                ...CustomFields::filters(CustomFieldEntity::Ticket),
                TrashedFilter::make()->visible(fn (): bool => auth()->user()->can('restoreAny', Ticket::class)),
            ])
            ->recordActions([EditAction::make()->label('Buka'), RestoreAction::make()])
            ->emptyStateIcon(Heroicon::OutlinedLifebuoy)
            ->emptyStateHeading('Tidak ada tiket di sini')
            ->emptyStateDescription('Catat keluhan atau permintaan pelanggan sebagai tiket, dari sini atau langsung dari chat WhatsApp.');
    }

    public static function dueColumn(): TextColumn
    {
        return TextColumn::make('due_at')
            ->label('Batas waktu')
            ->state(fn (Ticket $record) => $record->resolved_at ?? $record->due_at)
            ->dateTime('j M Y H.i')
            ->description(fn (Ticket $record): ?string => match (true) {
                $record->resolved_at !== null => $record->resolved_at->lte($record->due_at) ? 'Selesai tepat waktu' : 'Selesai terlambat',
                $record->status === TicketStatus::Waiting => 'Berhenti sementara',
                $record->isOverdue() => 'Terlambat',
                default => null,
            })
            ->color(fn (Ticket $record): ?string => $record->isOverdue() ? 'danger' : null)
            ->sortable();
    }

    /** @return array<string, string> */
    public static function getGlobalSearchResultDetails(Model $record): array
    {
        return ['Nomor' => $record->code(), 'Kontak' => $record->contact->name, 'Status' => $record->status->getLabel()];
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['contact', 'owner'])->visibleTo(auth()->user());
    }

    public static function getRecordRouteBindingEloquentQuery(): Builder
    {
        return self::getEloquentQuery()->withoutGlobalScope(SoftDeletingScope::class);
    }

    public static function getRelations(): array
    {
        return [RelationManagers\NotesRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListTickets::route('/'),
            'create' => Pages\CreateTicket::route('/create'),
            'edit' => Pages\EditTicket::route('/{record}/edit'),
        ];
    }
}
