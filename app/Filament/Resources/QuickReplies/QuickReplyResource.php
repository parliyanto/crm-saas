<?php

namespace App\Filament\Resources\QuickReplies;

use App\Models\QuickReply;
use BackedEnum;
use Closure;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

class QuickReplyResource extends Resource
{
    protected static ?string $model = QuickReply::class;

    protected static ?string $slug = 'balasan-cepat';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBolt;

    protected static string|UnitEnum|null $navigationGroup = 'Pengaturan';

    protected static ?int $navigationSort = 2;

    protected static ?string $modelLabel = 'balasan cepat';

    protected static ?string $pluralModelLabel = 'balasan cepat';

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            TextInput::make('title')
                ->label('Judul')
                ->placeholder('Contoh: Nomor rekening')
                ->helperText('Hanya dilihat tim. Di chat, ketik / lalu judulnya untuk mencari.')
                ->required()
                ->maxLength(60)
                ->scopedUnique(ignoreRecord: true),
            Textarea::make('body')
                ->label('Isi pesan')
                ->placeholder("Halo {nama}, saya {saya}.\nPembayaran bisa lewat transfer ke ...")
                ->helperText('{nama} diganti nama pelanggan, {saya} diganti nama anggota tim yang mengirim.')
                ->rows(7)
                ->required()
                ->maxLength(QuickReply::MAX_LENGTH)
                ->rule(fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                    if ($unknown = QuickReply::unknownPlaceholders((string) $value)) {
                        $fail(implode(', ', $unknown).' tidak dikenal. Yang tersedia hanya {nama} dan {saya}.');
                    }
                }),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('title')->label('Judul')->searchable()->sortable(),
                TextColumn::make('body')->label('Isi pesan')->searchable()->limit(90)->wrap(),
            ])
            ->defaultSort('title')
            ->recordActions([EditAction::make(), DeleteAction::make()])
            ->emptyStateHeading('Belum ada balasan cepat')
            ->emptyStateDescription('Simpan jawaban yang sering dipakai, misalnya nomor rekening atau jam buka. Tim memakainya dari halaman chat.');
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageQuickReplies::route('/')];
    }
}
