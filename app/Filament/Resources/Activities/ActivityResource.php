<?php

namespace App\Filament\Resources\Activities;

use App\Enums\ActivityType;
use App\Filament\Resources\Deals\DealResource;
use App\Filament\Support\Fields;
use App\Models\Activity;
use App\Support\LocalTime;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class ActivityResource extends Resource
{
    protected static ?string $model = Activity::class;

    protected static ?string $slug = 'follow-up';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBellAlert;

    protected static string|UnitEnum|null $navigationGroup = 'Penjualan';

    protected static ?int $navigationSort = 1;

    protected static ?string $modelLabel = 'follow-up';

    protected static ?string $pluralModelLabel = 'follow-up';

    protected static ?string $navigationLabel = 'Follow-up';

    public static function getNavigationBadge(): ?string
    {
        $count = Activity::dueToday()->where('owner_id', auth()->id())->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): string
    {
        return 'danger';
    }

    public static function getNavigationBadgeTooltip(): string
    {
        return 'Harus dikerjakan hari ini';
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            ...self::planFields(),
            Select::make('deal_id')
                ->label('Deal')
                ->relationship(
                    'deal',
                    'title',
                    fn (Builder $query, ?Activity $record) => Fields::visibleOrSelected($record?->deal_id)($query),
                )
                ->searchable()
                ->preload(),
            Select::make('contact_id')
                ->label('Kontak')
                ->relationship(
                    'contact',
                    'name',
                    fn (Builder $query, ?Activity $record) => Fields::visibleOrSelected($record?->contact_id)($query),
                )
                ->searchable(['name', 'phone', 'email'])
                ->preload()
                ->helperText('Boleh kosong jika deal sudah dipilih.')
                ->requiredWithout('deal_id'),
            Fields::owner(),
            Textarea::make('notes')->label('Catatan')->rows(3)->maxLength(5000)->columnSpanFull(),
        ]);
    }

    /**
     * Kolom inti sebuah rencana, dipakai juga di deal, kontak, dan saat menjadwalkan lanjutan.
     *
     * @return list<Component>
     */
    public static function planFields(): array
    {
        return [
            TextInput::make('title')
                ->label('Yang harus dilakukan')
                ->placeholder('Contoh: Tanya kabar soal penawaran')
                ->required()
                ->maxLength(255)
                ->columnSpanFull(),
            self::typeField(),
            DateTimePicker::make('due_at')
                ->label('Kapan')
                ->seconds(false)
                ->default(fn () => LocalTime::inDays(1))
                ->required(),
        ];
    }

    public static function typeField(): Select
    {
        return Select::make('type')
            ->label('Lewat')
            ->options(ActivityType::class)
            ->default(ActivityType::WhatsApp)
            ->required();
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                self::dueColumn(),
                TextColumn::make('title')
                    ->label('Yang harus dilakukan')
                    ->icon(fn (Activity $record) => $record->type->getIcon())
                    ->description(fn (Activity $record): ?string => $record->result ?? $record->notes)
                    ->searchable()
                    ->wrap(),
                TextColumn::make('contact.name')->label('Kontak')->searchable()->placeholder('–'),
                Fields::phoneColumn('contact.phone'),
                TextColumn::make('deal.title')
                    ->label('Deal')
                    ->url(fn (Activity $record): ?string => $record->deal && auth()->user()->can('update', $record->deal)
                        ? DealResource::getUrl('edit', ['record' => $record->deal])
                        : null)
                    ->placeholder('–')
                    ->wrap(),
                TextColumn::make('owner.name')
                    ->label('Penanggung jawab')
                    ->toggleable(isToggledHiddenByDefault: true)
                    ->placeholder('–'),
            ])
            ->filters([
                SelectFilter::make('owner_id')
                    ->label('Penanggung jawab')
                    ->options(fn (): array => Fields::members())
                    ->default(fn () => auth()->id())
                    ->visible(fn (): bool => (bool) auth()->user()->currentRole()?->managesAllRecords()),
                SelectFilter::make('type')->label('Lewat')->options(ActivityType::class),
            ])
            ->recordActions(self::recordActions())
            ->emptyStateIcon(Heroicon::OutlinedCheckCircle)
            ->emptyStateHeading('Tidak ada follow-up di sini')
            ->emptyStateDescription('Jadwalkan dari sini, atau dari halaman deal dan kontak.');
    }

    public static function dueColumn(): TextColumn
    {
        return TextColumn::make('due_at')
            ->label('Waktu')
            ->state(fn (Activity $record) => $record->completed_at ?? $record->due_at)
            ->dateTime('D, j M Y H.i')
            ->description(fn (Activity $record): ?string => match (true) {
                $record->completed_at !== null => 'Selesai',
                $record->isOverdue() => 'Terlambat',
                default => null,
            })
            ->color(fn (Activity $record): ?string => $record->isOverdue() ? 'danger' : null);
    }

    /** @return list<Action|ActionGroup> */
    public static function recordActions(): array
    {
        return [
            Action::make('complete')
                ->label('Selesai')
                ->icon(Heroicon::OutlinedCheck)
                ->color('success')
                ->authorize('update')
                ->visible(fn (Activity $record): bool => $record->completed_at === null)
                ->modalHeading(fn (Activity $record): string => $record->title)
                ->modalSubmitActionLabel('Simpan')
                ->schema([
                    Textarea::make('result')
                        ->label('Hasilnya')
                        ->placeholder('Contoh: Minta diskon, akan dibahas dengan atasannya')
                        ->rows(3)
                        ->maxLength(5000),
                    Toggle::make('has_next')->label('Jadwalkan follow-up berikutnya')->live(),
                    ...array_map(
                        fn (Component $field) => $field->visible(fn (Get $get): bool => (bool) $get('has_next')),
                        self::planFields(),
                    ),
                ])
                ->action(function (Activity $record, array $data): void {
                    $next = ($data['has_next'] ?? false)
                        ? ['title' => $data['title'], 'type' => $data['type'], 'due_at' => $data['due_at']]
                        : null;

                    $record->complete($data['result'] ?? null, $next);
                    Notification::make()->success()->title($next ? 'Selesai, lanjutannya dijadwalkan' : 'Follow-up selesai')->send();
                }),
            ActionGroup::make([
                Action::make('postpone')
                    ->label('Tunda ke besok')
                    ->icon(Heroicon::OutlinedClock)
                    ->authorize('update')
                    ->visible(fn (Activity $record): bool => $record->completed_at === null)
                    ->action(function (Activity $record): void {
                        $record->update(['due_at' => LocalTime::inDays(1)]);
                        Notification::make()->success()->title('Ditunda ke besok jam 09.00')->send();
                    }),
                EditAction::make()->visible(fn (Activity $record): bool => $record->completed_at === null),
                DeleteAction::make(),
            ]),
        ];
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->with(['contact', 'deal', 'owner'])
            ->visibleTo(auth()->user());
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageActivities::route('/')];
    }
}
