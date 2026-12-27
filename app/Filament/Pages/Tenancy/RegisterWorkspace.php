<?php

namespace App\Filament\Pages\Tenancy;

use App\Models\Workspace;
use Filament\Forms\Components\TextInput;
use Filament\Pages\Tenancy\RegisterTenant;
use Filament\Schemas\Schema;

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
        return Workspace::register($data['name'], auth()->user());
    }
}
