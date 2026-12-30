<?php

namespace App\Filament\Resources\Deals;

use App\Enums\CustomFieldEntity;
use App\Enums\StageType;
use App\Filament\Resources\Activities\RelationManagers\ActivitiesRelationManager;
use App\Filament\Resources\Deals\Pages\CreateDeal;
use App\Filament\Support\CustomFields;
use App\Filament\Support\Fields;
use App\Models\Contact;
use App\Models\Deal;
use App\Models\Pipeline;
use App\Models\Stage;
use App\Support\LocalTime;
use App\Support\Rupiah;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\RestoreAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Pages\Page;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use UnitEnum;

class DealResource extends Resource
{
    protected static ?string $model = Deal::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBriefcase;

    protected static string|UnitEnum|null $navigationGroup = 'Penjualan';

    protected static ?int $navigationSort = 2;

    protected static ?string $modelLabel = 'deal';

    protected static ?string $pluralModelLabel = 'deal';

    protected static ?string $navigationLabel = 'Daftar deal';

    protected static ?string $recordTitleAttribute = 'title';

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('title')
                ->label('Judul')
                ->placeholder('Contoh: Pengadaan 10 mesin kasir')
                ->required()
                ->maxLength(255)
                ->columnSpanFull(),
            Select::make('contact_id')
                ->label('Kontak')
                ->relationship(
                    'contact',
                    'name',
                    fn (Builder $query, ?Deal $record) => Fields::visibleOrSelected($record?->contact_id)($query),
                )
                ->searchable(['name', 'phone', 'email'])
                ->preload()
                ->live()
                ->afterStateUpdated(function (?string $state, Get $get, Set $set): void {
                    if ($state && blank($get('company_id'))) {
                        $set('company_id', Contact::find($state)?->company_id);
                    }
                })
                ->createOptionForm([
                    TextInput::make('name')->label('Nama')->required()->maxLength(255),
                    Fields::phone(),
                ]),
            Select::make('company_id')
                ->label('Perusahaan')
                ->relationship('company', 'name')
                ->searchable()
                ->preload(),
            Fields::rupiah('value')->label('Nilai'),
            DatePicker::make('expected_close_date')->label('Perkiraan closing')->helperText('Dipakai untuk perkiraan omzet.'),
            Select::make('stage_id')
                ->label('Tahap')
                ->options(fn (): array => Stage::options())
                ->default(fn (Page $livewire): ?int => Pipeline::firstStageId($livewire instanceof CreateDeal ? (int) $livewire->pipeline : null))
                ->selectablePlaceholder(false)
                ->live()
                ->required()
                ->helperText(fn (?string $state): ?string => Pipeline::hasSeveral() ? 'Pipeline: '.Stage::find($state)?->pipeline->name : null),
            Fields::owner(),
            TextInput::make('lost_reason')
                ->label('Alasan gagal')
                ->placeholder('Contoh: harga, pilih kompetitor, belum butuh')
                ->maxLength(255)
                ->columnSpanFull()
                ->visible(fn (Get $get): bool => Stage::find($get('stage_id'))?->type === StageType::Lost),
            Textarea::make('notes')->label('Catatan')->rows(3)->maxLength(5000)->columnSpanFull(),
            CustomFields::section(CustomFieldEntity::Deal),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('title')->label('Judul')->searchable()->sortable()->wrap(),
                TextColumn::make('contact.name')
                    ->label('Kontak')
                    ->description(fn (Deal $record): ?string => $record->company?->name)
                    ->searchable()
                    ->placeholder('–'),
                TextColumn::make('value')
                    ->label('Nilai')
                    ->formatStateUsing(fn (int $state): string => Rupiah::format($state))
                    ->alignEnd()
                    ->sortable(),
                TextColumn::make('stage.name')
                    ->label('Tahap')
                    ->badge()
                    ->color(fn (Deal $record): string => $record->stage->type->getColor()),
                TextColumn::make('stage.pipeline.name')->label('Pipeline')->visible(fn (): bool => Pipeline::hasSeveral())->toggleable(),
                TextColumn::make('owner.name')->label('Penanggung jawab')->toggleable()->placeholder('–'),
                TextColumn::make('expected_close_date')->label('Perkiraan closing')->date('j M Y')
                    ->sortable(query: fn (Builder $query, string $direction) => $query->orderByRaw('expected_close_date '.($direction === 'desc' ? 'desc' : 'asc').' nulls last'))
                    ->placeholder('–'),
                ...CustomFields::columns(CustomFieldEntity::Deal),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                SelectFilter::make('stage_id')
                    ->label('Tahap')
                    ->options(fn (): array => Stage::options())
                    ->multiple(),
                SelectFilter::make('pipeline')
                    ->label('Pipeline')
                    ->options(fn (): array => Pipeline::options())
                    ->query(fn (Builder $query, array $data) => $query->when($data['value'] ?? null, fn (Builder $query, string $value) => $query
                        ->whereIn('stage_id', Stage::where('pipeline_id', (int) $value)->select('id'))))
                    ->visible(fn (): bool => Pipeline::hasSeveral()),
                SelectFilter::make('owner_id')
                    ->label('Penanggung jawab')
                    ->options(fn (): array => Fields::members())
                    ->visible(fn (): bool => (bool) auth()->user()->currentRole()?->managesAllRecords()),
                SelectFilter::make('closing')
                    ->label('Perkiraan closing')
                    ->options(['undated' => 'Belum diisi', 'passed' => 'Lewat dari bulan sebelumnya'])
                    ->query(fn (Builder $query, array $data) => $query->when($data['value'] ?? null, fn (Builder $query, string $value) => $query
                        ->whereIn('stage_id', Stage::where('type', StageType::Open)->select('id'))
                        ->when(
                            $value === 'undated',
                            fn (Builder $query) => $query->whereNull('expected_close_date'),
                            fn (Builder $query) => $query->where('expected_close_date', '<', LocalTime::month().'-01'),
                        ))),
                ...CustomFields::filters(CustomFieldEntity::Deal),
                TrashedFilter::make()->visible(fn (): bool => auth()->user()->can('restoreAny', Deal::class)),
            ])
            ->recordActions([
                EditAction::make(),
                RestoreAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([DeleteBulkAction::make()]),
            ])
            ->emptyStateHeading('Belum ada deal');
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->with(['stage.pipeline', 'contact', 'company', 'owner'])
            ->visibleTo(auth()->user());
    }

    public static function getRecordRouteBindingEloquentQuery(): Builder
    {
        return self::getEloquentQuery()->withoutGlobalScope(SoftDeletingScope::class);
    }

    public static function getRelations(): array
    {
        return [ActivitiesRelationManager::class, RelationManagers\QuotesRelationManager::class, RelationManagers\InvoicesRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListDeals::route('/'),
            'create' => CreateDeal::route('/create'),
            'edit' => Pages\EditDeal::route('/{record}/edit'),
        ];
    }
}
