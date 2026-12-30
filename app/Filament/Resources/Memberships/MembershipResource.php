<?php

namespace App\Filament\Resources\Memberships;

use App\Enums\Role;
use App\Models\ApiKey;
use App\Models\InviteLink;
use App\Models\Membership;
use BackedEnum;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;
use UnitEnum;

class MembershipResource extends Resource
{
    protected static ?string $model = Membership::class;

    protected static ?string $slug = 'anggota';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    protected static string|UnitEnum|null $navigationGroup = 'Pengaturan';

    protected static ?int $navigationSort = 2;

    protected static ?string $modelLabel = 'anggota tim';

    protected static ?string $pluralModelLabel = 'anggota tim';

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('user.name')->label('Nama')->searchable(),
                TextColumn::make('user.email')->label('Email')->searchable(),
                TextColumn::make('role')->label('Peran')->badge(),
                TextColumn::make('created_at')->label('Bergabung')->date('j M Y'),
            ])
            ->recordActions([
                Action::make('changeRole')
                    ->label('Ubah peran')
                    ->icon(Heroicon::OutlinedKey)
                    ->authorize('update')
                    ->fillForm(fn (Membership $record): array => ['role' => $record->role])
                    ->schema([
                        Select::make('role')->label('Peran')->options(Role::class)->required(),
                    ])
                    ->action(function (Membership $record, array $data): void {
                        self::attempt('Peran diubah', fn () => $record->changeRole(
                            $data['role'] instanceof Role ? $data['role'] : Role::from($data['role']),
                        ));
                    }),
                Action::make('remove')
                    ->label('Keluarkan')
                    ->icon(Heroicon::OutlinedUserMinus)
                    ->color('danger')
                    ->authorize('delete')
                    ->hidden(fn (Membership $record): bool => $record->user_id === auth()->id())
                    ->requiresConfirmation()
                    ->modalHeading(fn (Membership $record): string => "Keluarkan {$record->user->name}?")
                    ->modalDescription(fn (Membership $record): string => 'Aksesnya langsung hilang. Kontak dan deal miliknya dialihkan ke Anda.'
                        .(InviteLink::current() ? ' Tautan undangan ikut dimatikan supaya ia tidak bisa bergabung lagi.' : '')
                        .(ApiKey::where('created_by', $record->user_id)->exists() ? ' Ia pernah membuat kunci API. Kuncinya tetap berlaku, jadi ganti kalau mungkin masih disimpan.' : ''))
                    ->action(function (Membership $record): void {
                        self::attempt('Anggota dikeluarkan', fn () => $record->removeAndTransferTo(auth()->user()));
                    }),
            ]);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with('user');
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageMemberships::route('/')];
    }

    private static function attempt(string $success, Closure $callback): void
    {
        try {
            $callback();
            Notification::make()->success()->title($success)->send();
        } catch (ValidationException $exception) {
            Notification::make()->danger()->title($exception->getMessage())->send();
        }
    }
}
