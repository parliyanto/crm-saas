<?php

namespace App\Filament\Pages\Auth;

use Filament\Actions\Action;
use Filament\Auth\Pages\EditProfile as BaseEditProfile;
use Filament\Facades\Filament;
use Filament\Forms\Components\TextInput;
use Filament\Support\Components\Attributes\Unexposed;

class EditProfile extends BaseEditProfile
{
    protected function getFormActions(): array
    {
        return [...parent::getFormActions(), $this->deleteAccountAction()];
    }

    #[Unexposed]
    public function deleteAccountAction(): Action
    {
        $obstacle = $this->getUser()->deletionObstacle();

        return Action::make('deleteAccount')
            ->label('Hapus akun')
            ->color('danger')
            ->link()
            ->modalHeading('Hapus akun Anda?')
            ->modalDescription($obstacle ?? 'Nama, email, dan kata sandi Anda dihapus permanen. Ini tidak bisa dibatalkan.')
            ->modalWidth('md')
            ->schema($obstacle ? [] : [
                TextInput::make('current')->label('Kata sandi Anda')->password()->currentPassword()->required(),
            ])
            ->modalSubmitActionLabel('Hapus permanen')
            ->modalSubmitAction($obstacle ? false : null)
            ->modalCancelActionLabel($obstacle ? 'Tutup' : 'Batal')
            ->action(function (): void {
                $user = $this->getUser();
                abort_if($user->deletionObstacle() !== null, 409);

                Filament::auth()->logout();
                $user->eraseAccount();
                session()->invalidate();
                session()->regenerateToken();
                $this->redirect(route('home'));
            });
    }
}
