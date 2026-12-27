<?php

namespace App\Filament\Resources\Invitations\Pages;

use App\Enums\Role;
use App\Filament\Resources\Invitations\InvitationResource;
use App\Models\Invitation;
use App\Support\CurrentWorkspace;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;

class ManageInvitations extends ManageRecords
{
    protected static string $resource = InvitationResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('invite')
                ->label('Undang anggota')
                ->authorize(fn (): bool => auth()->user()->can('create', Invitation::class))
                ->schema([
                    TextInput::make('email')
                        ->label('Email')
                        ->email()
                        ->required()
                        ->maxLength(255)
                        ->rule(fn (): Closure => function (string $attribute, string $value, Closure $fail): void {
                            $email = mb_strtolower(trim($value));

                            if (app(CurrentWorkspace::class)->get()->users()->where('email', $email)->exists()) {
                                $fail('Orang ini sudah menjadi anggota tim.');
                            } elseif (! app(CurrentWorkspace::class)->get()->canInvite($email)) {
                                $limit = app(CurrentWorkspace::class)->get()->userLimit();
                                $fail("Paket Anda untuk {$limit} pengguna, termasuk undangan yang belum diterima. Lihat pilihan paket di menu Langganan.");
                            }
                        }),
                    Select::make('role')
                        ->label('Peran')
                        ->options(Role::class)
                        ->default(Role::Sales)
                        ->required()
                        ->helperText('Sales hanya melihat kontak dan deal miliknya. Manajer melihat semua. Admin juga mengatur tim.'),
                ])
                ->action(function (array $data): void {
                    // Mengundang email yang sama lagi memperbarui undangan lamanya.
                    $invitation = Invitation::firstOrNew(['email' => mb_strtolower(trim($data['email']))]);
                    $invitation->role = $data['role'];
                    $invitation->send(auth()->user());

                    Notification::make()->success()->title("Undangan dikirim ke {$invitation->email}")->send();
                }),
        ];
    }
}
