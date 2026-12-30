<?php

namespace App\Support;

use App\Enums\Role;
use App\Filament\Resources\Memberships\MembershipResource;
use App\Models\User;
use App\Models\Workspace;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;

/** Pemberitahuan lonceng ke admin yang mengundang. */
class TeamNotifier
{
    public static function joined(Workspace $workspace, User $user, Role $role, ?int $inviterId): void
    {
        $inviter = $inviterId ? User::find($inviterId) : null;

        // Pengundangnya bisa saja sudah keluar atau bukan admin lagi.
        if ($inviter?->roleIn($workspace) !== Role::Admin) {
            return;
        }

        Notification::make()
            ->title(e("{$user->name} sudah bergabung"))
            ->body(e("{$user->email} · {$role->getLabel()}"))
            ->icon(Heroicon::OutlinedUserPlus)
            ->actions([
                Action::make('open')
                    ->label('Lihat anggota tim')
                    ->url(MembershipResource::getUrl(panel: 'app', tenant: $workspace))
                    ->markAsRead(),
            ])
            ->sendToDatabase($inviter);
    }
}
