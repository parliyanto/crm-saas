<?php

namespace App\Filament\Resources\Invitations;

use App\Models\Invitation;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

class InvitationResource extends Resource
{
    protected static ?string $model = Invitation::class;

    protected static ?string $slug = 'undangan';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedEnvelope;

    protected static string|UnitEnum|null $navigationGroup = 'Pengaturan';

    protected static ?int $navigationSort = 3;

    protected static ?string $modelLabel = 'undangan';

    protected static ?string $pluralModelLabel = 'undangan';

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('email')->label('Email')->searchable(),
                TextColumn::make('role')->label('Peran')->badge(),
                TextColumn::make('expires_at')
                    ->label('Berlaku sampai')
                    ->dateTime('j M Y H:i')
                    ->color(fn (Invitation $record): ?string => $record->expires_at->isPast() ? 'danger' : null),
            ])
            ->defaultSort('created_at', 'desc')
            ->recordActions([
                Action::make('resend')
                    ->label('Kirim ulang')
                    ->icon(Heroicon::OutlinedPaperAirplane)
                    ->authorize('update')
                    ->requiresConfirmation()
                    ->modalDescription('Tautan yang lama tidak akan berlaku lagi.')
                    ->action(function (Invitation $record): void {
                        $record->send(auth()->user());
                        Notification::make()->success()->title('Undangan dikirim ulang')->send();
                    }),
                DeleteAction::make()->label('Batalkan'),
            ])
            ->emptyStateHeading('Tidak ada undangan yang menunggu')
            ->emptyStateDescription('Undangan yang sudah diterima otomatis hilang dari daftar ini.');
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageInvitations::route('/')];
    }
}
