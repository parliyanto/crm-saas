<?php

namespace App\Filament\Resources\RecordChanges;

use App\Enums\ChangeEvent;
use App\Enums\HistorySubject;
use App\Models\RecordChange;
use App\Models\User;
use App\Support\LocalTime;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use UnitEnum;

class RecordChangeResource extends Resource
{
    /** Pilihan saringan untuk perubahan yang bukan dilakukan anggota. */
    private const NOBODY = 'otomatis';

    protected static ?string $model = RecordChange::class;

    protected static ?string $slug = 'riwayat';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClock;

    protected static string|UnitEnum|null $navigationGroup = 'Pengaturan';

    protected static ?int $navigationSort = 6;

    protected static ?string $modelLabel = 'perubahan';

    protected static ?string $pluralModelLabel = 'riwayat perubahan';

    protected static ?string $navigationLabel = 'Riwayat perubahan';

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('created_at')->label('Waktu')->dateTime('j M Y H.i'),
                TextColumn::make('subject_name')
                    ->label('Data')
                    ->description(fn (RecordChange $record): string => $record->subject_type->getLabel())
                    ->url(fn (RecordChange $record): ?string => $record->subject_type->url($record->subject_id))
                    ->searchable()
                    ->wrap(),
                TextColumn::make('event')->label('Kejadian')->badge(),
                TextColumn::make('lines')
                    ->label('Perubahan')
                    ->state(fn (RecordChange $record): array => $record->lines())
                    ->listWithLineBreaks()
                    ->limitList(4)
                    ->placeholder('–')
                    // Tanpa lebar minimal, kolom ini terjepit di layar HP dan barisnya menjadi sangat tinggi.
                    ->extraCellAttributes(['style' => 'min-width: 18rem'])
                    ->wrap(),
                TextColumn::make('user.name')->label('Oleh')->state(fn (RecordChange $record): string => $record->actor())->wrap(),
            ])
            ->defaultSort('id', 'desc')
            ->filters([
                SelectFilter::make('subject_type')->label('Jenis data')->options(HistorySubject::class),
                SelectFilter::make('event')->label('Kejadian')->options(ChangeEvent::class),
                SelectFilter::make('user_id')
                    ->label('Oleh')
                    // Termasuk mantan anggota yang pernah mengubah data.
                    ->options(fn (): array => User::whereIn('id', RecordChange::query()->select('user_id'))->orderBy('name')->pluck('name', 'id')->all() + [self::NOBODY => 'Bukan anggota (otomatis, API, formulir)'])
                    ->query(fn (Builder $query, array $data): Builder => match (true) {
                        blank($data['value'] ?? null) => $query,
                        $data['value'] === self::NOBODY => $query->whereNull('user_id'),
                        default => $query->where('user_id', (int) $data['value']),
                    }),
                Filter::make('period')
                    ->schema([
                        DatePicker::make('from')->label('Dari tanggal'),
                        DatePicker::make('until')->label('Sampai tanggal'),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when($data['from'] ?? null, fn (Builder $query, string $date) => $query->where('created_at', '>=', LocalTime::dayStart($date)))
                        ->when($data['until'] ?? null, fn (Builder $query, string $date) => $query->where('created_at', '<', LocalTime::dayStart($date, 1))))
                    ->indicateUsing(fn (array $data): array => array_filter([
                        'from' => filled($data['from'] ?? null) ? 'Dari '.CarbonImmutable::parse($data['from'])->translatedFormat('j M Y') : null,
                        'until' => filled($data['until'] ?? null) ? 'Sampai '.CarbonImmutable::parse($data['until'])->translatedFormat('j M Y') : null,
                    ])),
            ])
            ->recordActions([
                Action::make('detail')
                    ->label('Rincian')
                    ->icon(Heroicon::OutlinedEye)
                    ->color('gray')
                    ->visible(fn (RecordChange $record): bool => $record->diff !== null)
                    ->modalHeading(fn (RecordChange $record): string => $record->subject_name)
                    ->modalContent(fn (RecordChange $record): View => view('history.entries', ['changes' => collect([$record]), 'limit' => 0, 'isPartial' => false]))
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Tutup'),
            ])
            ->emptyStateHeading('Belum ada perubahan yang tercatat');
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with('user');
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListRecordChanges::route('/')];
    }

    /** Saat fitur ini mulai dipasang, supaya data yang lebih lama tidak dikira belum pernah diubah. */
    public static function startedAt(): CarbonImmutable
    {
        return once(fn (): CarbonImmutable => CarbonImmutable::parse(DB::table('record_changes')->min('created_at') ?? now()));
    }
}
