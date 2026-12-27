<?php

namespace App\Filament\Resources\Companies;

use App\Enums\CustomFieldEntity;
use App\Filament\Support\CustomFields;
use App\Filament\Support\Fields;
use App\Models\Company;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\RestoreAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use UnitEnum;

class CompanyResource extends Resource
{
    protected static ?string $model = Company::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingOffice2;

    protected static string|UnitEnum|null $navigationGroup = 'Pelanggan';

    protected static ?int $navigationSort = 2;

    protected static ?string $modelLabel = 'perusahaan';

    protected static ?string $pluralModelLabel = 'perusahaan';

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Data perusahaan')->columns(2)->columnSpanFull()->components([
                TextInput::make('name')->label('Nama')->required()->maxLength(255),
                TextInput::make('industry')->label('Bidang usaha')->maxLength(255),
                Fields::phone(),
                TextInput::make('email')->label('Email')->email()->maxLength(255),
                TextInput::make('website')->label('Website')->url()->maxLength(255)->placeholder('https://'),
                TextInput::make('city')->label('Kota')->maxLength(255),
                Textarea::make('address')->label('Alamat')->rows(2)->maxLength(1000)->columnSpanFull(),
                Textarea::make('notes')->label('Catatan')->rows(4)->maxLength(5000)->columnSpanFull(),
            ]),
            CustomFields::section(CustomFieldEntity::Company),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('Nama')->searchable()->sortable(),
                TextColumn::make('industry')->label('Bidang usaha')->searchable()->toggleable()->placeholder('–'),
                TextColumn::make('city')->label('Kota')->searchable()->sortable()->placeholder('–'),
                Fields::phoneColumn(),
                TextColumn::make('contacts_count')->label('Kontak')->sortable(),
                ...CustomFields::columns(CustomFieldEntity::Company),
            ])
            ->defaultSort('name')
            ->filters([
                ...CustomFields::filters(CustomFieldEntity::Company),
                TrashedFilter::make()->visible(fn (): bool => auth()->user()->can('restoreAny', Company::class)),
            ])
            ->recordActions([
                EditAction::make(),
                RestoreAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([DeleteBulkAction::make()]),
            ])
            ->emptyStateHeading('Belum ada perusahaan');
    }

    public static function getEloquentQuery(): Builder
    {
        // Jumlahnya mengikuti kontak yang boleh dilihat user.
        return parent::getEloquentQuery()->withCount([
            'contacts' => fn (Builder $query) => $query->visibleTo(auth()->user()),
        ]);
    }

    public static function getRecordRouteBindingEloquentQuery(): Builder
    {
        return self::getEloquentQuery()->withoutGlobalScope(SoftDeletingScope::class);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListCompanies::route('/'),
            'create' => Pages\CreateCompany::route('/create'),
            'edit' => Pages\EditCompany::route('/{record}/edit'),
        ];
    }
}
