<?php

namespace App\Filament\Pages\Auth;

use App\Http\Controllers\InvitationController;
use App\Models\Invitation;
use Filament\Auth\Pages\Register as BaseRegister;
use Filament\Schemas\Components\Component;
use Illuminate\Database\Eloquent\Model;
use SensitiveParameter;

/** Pendaftaran akun. Jika datang dari undangan, email dikunci ke email yang diundang. */
class Register extends BaseRegister
{
    protected function getEmailFormComponent(): Component
    {
        $invitation = $this->invitation();

        return parent::getEmailFormComponent()
            ->mutateStateForValidationUsing(fn (?string $state): string => mb_strtolower(trim((string) $state)))
            ->default($invitation?->email)
            ->readOnly($invitation !== null);
    }

    protected function handleRegistration(#[SensitiveParameter] array $data): Model
    {
        $invitation = $this->invitation();

        // readOnly hanya berlaku di browser, jadi nilainya ditetapkan lagi di sini.
        if ($invitation) {
            $data['email'] = $invitation->email;
        }

        $user = parent::handleRegistration($data);

        if ($invitation) {
            // Token hanya dikirim ke email ini, jadi kepemilikannya sudah terbukti.
            $user->forceFill(['email_verified_at' => now()])->save();
            $invitation->accept($user);
            session()->forget([InvitationController::SESSION_KEY, 'url.intended']);
        }

        return $user;
    }

    private function invitation(): ?Invitation
    {
        return Invitation::findValid(session(InvitationController::SESSION_KEY));
    }
}
