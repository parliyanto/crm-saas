<?php

namespace App\Filament\Resources\Memberships\Pages;

use App\Filament\Resources\Invitations\InvitationResource;
use App\Filament\Resources\Memberships\MembershipResource;
use Filament\Actions\Action;
use Filament\Resources\Pages\ManageRecords;

class ManageMemberships extends ManageRecords
{
    protected static string $resource = MembershipResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('invite')
                ->label('Undang anggota')
                ->url(InvitationResource::getUrl()),
        ];
    }
}
