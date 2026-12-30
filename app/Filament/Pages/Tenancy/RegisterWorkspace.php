<?php

namespace App\Filament\Pages\Tenancy;

use App\Models\Workspace;
use App\Notifications\WorkspaceRegistered;
use Filament\Forms\Components\TextInput;
use Filament\Pages\Tenancy\RegisterTenant;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Notification;

class RegisterWorkspace extends RegisterTenant
{
    public static function getLabel(): string
    {
        return 'Daftarkan perusahaan';
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')
                ->label('Nama perusahaan')
                ->required()
                ->maxLength(100)
                ->autofocus(),
        ]);
    }

    protected function handleRegistration(array $data): Workspace
    {
        $user = auth()->user();
        $workspace = Workspace::register($data['name'], $user);

        if ($address = config('crm.alert_email')) {
            Notification::route('mail', $address)->notify(new WorkspaceRegistered($workspace->name, $user->name, $user->email));
        }

        return $workspace;
    }
}
