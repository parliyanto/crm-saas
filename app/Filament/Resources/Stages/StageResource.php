<?php

namespace App\Filament\Resources\Stages;

use App\Enums\StageType;
use App\Filament\Resources\Stages\Pages\ManageStages;
use App\Models\Stage;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class StageResource extends Resource
{
    protected static ?string $model = Stage::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedQueueList;

    protected static string|UnitEnum|null $navigationGroup = 'Pengaturan';

    protected static ?int $navigationSort = 1;

    protected static ?string $modelLabel = 'tahap pipeline';

    protected static ?string $pluralModelLabel = 'tahap pipeline';

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            TextInput::make('name')->label('Nama')->required()->maxLength(50)->scopedUnique(
                ignoreRecord: true,
                modifyQueryUsing: fn (Builder $query, ManageStages $livewire) => $query->where('pipeline_id', $livewire->pipeline()->id),
            ),
            Select::make('type')
                ->label('Jenis')
                ->options(StageType::class)
                ->default(StageType::Open)
                ->required()
                // Mengubah jenis akan mengacaukan status deal yang sudah ada di dalamnya.
                ->disabledOn('edit')
                ->live()
                ->helperText('Deal yang masuk ke jenis "Deal" atau "Gagal" dianggap selesai.'),
            TextInput::make('probability')
                ->label('Peluang menang')
                ->suffix('%')
                ->integer()
                ->minValue(0)
                ->maxValue(100)
                ->default(Stage::DEFAULT_PROBABILITY)
                ->required()
                ->visible(fn (Get $get): bool => in_array($get('type'), [StageType::Open, StageType::Open->value], true))
                ->helperText('Dari 10 deal di tahap ini, kira-kira berapa yang jadi? 5 dari 10 berarti 50%. Dipakai untuk perkiraan omzet.'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('Nama'),
                TextColumn::make('type')->label('Jenis')->badge(),
                TextColumn::make('probability')->label('Peluang menang')->suffix('%')->placeholder('–'),
                TextColumn::make('deals_count')->label('Jumlah deal')->counts('deals'),
            ])
            ->defaultSort('position')
            ->reorderable('position')
            ->paginated(false)
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()->before(function (Stage $record, DeleteAction $action): void {
                    if ($reason = $record->deletionBlocker()) {
                        Notification::make()->danger()->title('Tahap tidak bisa dihapus')->body($reason)->send();
                        $action->cancel();
                    }
                }),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageStages::route('/')];
    }
}
