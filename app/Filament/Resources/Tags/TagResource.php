<?php

namespace App\Filament\Resources\Tags;

use App\Models\Automation;
use App\Models\Tag;
use App\Models\WebForm;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

class TagResource extends Resource
{
    protected static ?string $model = Tag::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTag;

    protected static string|UnitEnum|null $navigationGroup = 'Pelanggan';

    protected static ?int $navigationSort = 3;

    protected static ?string $modelLabel = 'tag';

    protected static ?string $pluralModelLabel = 'tag';

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            TextInput::make('name')->label('Nama')->required()->maxLength(50)->scopedUnique(ignoreRecord: true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('Nama')->searchable()->sortable(),
                TextColumn::make('contacts_count')->label('Dipakai di kontak')->counts('contacts')->sortable(),
            ])
            ->defaultSort('name')
            ->recordActions([EditAction::make(), DeleteAction::make()->before(function (Tag $record, DeleteAction $action): void {
                $usedIn = match (true) {
                    Automation::where('tag_id', $record->id)->exists() => 'Tag ini dipakai di Otomatisasi. Ubah atau hapus aturannya dulu.',
                    WebForm::where('tag_id', $record->id)->exists() => 'Tag ini dipakai di Formulir website. Ganti tag di formulirnya dulu.',
                    default => null,
                };

                if ($usedIn) {
                    Notification::make()->danger()->title('Tag tidak bisa dihapus')->body($usedIn)->send();
                    $action->cancel();
                }
            })])
            ->emptyStateHeading('Belum ada tag');
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageTags::route('/')];
    }
}
