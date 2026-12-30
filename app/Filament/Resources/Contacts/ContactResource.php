<?php

namespace App\Filament\Resources\Contacts;

use App\Enums\CustomFieldEntity;
use App\Enums\LeadSource;
use App\Filament\Resources\Activities\RelationManagers\ActivitiesRelationManager;
use App\Filament\Resources\Tickets\RelationManagers\TicketsRelationManager;
use App\Filament\Support\CustomFields;
use App\Filament\Support\Fields;
use App\Models\Contact;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\RestoreAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use UnitEnum;

class ContactResource extends Resource
{
    protected static ?string $model = Contact::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    protected static string|UnitEnum|null $navigationGroup = 'Pelanggan';

    protected static ?int $navigationSort = 1;

    protected static ?string $modelLabel = 'kontak';

    protected static ?string $pluralModelLabel = 'kontak';

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Data kontak')->columns(2)->columnSpanFull()->components([
                TextInput::make('name')->label('Nama')->required()->maxLength(255),
                TextInput::make('job_title')->label('Jabatan')->maxLength(255),
                Fields::phone(),
                TextInput::make('email')->label('Email')->email()->maxLength(255),
                Select::make('company_id')
                    ->label('Perusahaan')
                    ->relationship('company', 'name')
                    ->searchable()
                    ->preload()
                    ->createOptionForm([
                        TextInput::make('name')->label('Nama perusahaan')->required()->maxLength(255),
                    ]),
                Select::make('source')->label('Sumber')->options(LeadSource::class),
                Fields::owner(),
                Select::make('tags')
                    ->label('Tag')
                    ->relationship('tags', 'name')
                    ->multiple()
                    ->preload()
                    ->createOptionForm([
                        TextInput::make('name')->label('Nama tag')->required()->maxLength(50)->scopedUnique(),
                    ]),
                Textarea::make('notes')->label('Catatan')->rows(4)->maxLength(5000)->columnSpanFull(),
            ]),
            CustomFields::section(CustomFieldEntity::Contact),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->label('Nama')
                    ->description(fn (Contact $record): ?string => $record->job_title)
                    ->searchable()
                    ->sortable(),
                TextColumn::make('company.name')->label('Perusahaan')->searchable()->sortable()->placeholder('–'),
                Fields::phoneColumn(),
                TextColumn::make('email')->label('Email')->searchable()->toggleable(isToggledHiddenByDefault: true)->placeholder('–'),
                TextColumn::make('tags.name')->label('Tag')->badge()->toggleable(),
                TextColumn::make('source')->label('Sumber')->toggleable(isToggledHiddenByDefault: true)->placeholder('–'),
                TextColumn::make('owner.name')->label('Penanggung jawab')->toggleable()->placeholder('–'),
                TextColumn::make('created_at')->label('Dibuat')->date('j M Y')->sortable()->toggleable(isToggledHiddenByDefault: true),
                ...CustomFields::columns(CustomFieldEntity::Contact),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                SelectFilter::make('owner_id')
                    ->label('Penanggung jawab')
                    ->options(fn (): array => Fields::members())
                    ->visible(fn (): bool => (bool) auth()->user()->currentRole()?->managesAllRecords()),
                SelectFilter::make('tags')->label('Tag')->relationship('tags', 'name')->multiple()->preload(),
                SelectFilter::make('source')->label('Sumber')->options(LeadSource::class),
                ...CustomFields::filters(CustomFieldEntity::Contact),
                TrashedFilter::make()->visible(fn (): bool => auth()->user()->can('restoreAny', Contact::class)),
            ])
            ->recordActions([
                EditAction::make(),
                RestoreAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([DeleteBulkAction::make()]),
            ])
            ->emptyStateHeading('Belum ada kontak')
            ->emptyStateDescription('Tambahkan prospek pertama Anda, misalnya dari chat WhatsApp yang masuk.');
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->with(['company', 'owner', 'tags'])
            ->visibleTo(auth()->user());
    }

    public static function getRecordRouteBindingEloquentQuery(): Builder
    {
        return self::getEloquentQuery()->withoutGlobalScope(SoftDeletingScope::class);
    }

    public static function getRelations(): array
    {
        return [ActivitiesRelationManager::class, TicketsRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListContacts::route('/'),
            'create' => Pages\CreateContact::route('/create'),
            'import' => Pages\ImportContacts::route('/import'),
            'duplicates' => Pages\FindDuplicateContacts::route('/dobel'),
            'edit' => Pages\EditContact::route('/{record}/edit'),
        ];
    }
}
