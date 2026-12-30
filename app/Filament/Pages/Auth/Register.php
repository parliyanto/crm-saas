<?php

namespace App\Filament\Pages\Auth;

use App\Http\Controllers\InvitationController;
use App\Http\Controllers\InviteLinkController;
use App\Models\Invitation;
use App\Models\InviteLink;
use App\Support\Legal;
use Filament\Auth\Pages\Register as BaseRegister;
use Filament\Forms\Components\Checkbox;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Schema;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\HtmlString;
use SensitiveParameter;

/**
 * Pendaftaran akun. Yang datang dari undangan langsung bergabung ke perusahaan pengundangnya;
 * kalau undangannya lewat email, alamatnya dikunci ke email yang diundang.
 */
class Register extends BaseRegister
{
    public function getHeading(): string|Htmlable|null
    {
        $workspace = ($this->invitation() ?? $this->inviteLink())?->workspace;

        return $workspace ? "Bergabung ke {$workspace->name}" : parent::getHeading();
    }

    public function getSubheading(): string|Htmlable|null
    {
        if ($invitation = $this->invitation()) {
            $inviter = $invitation->inviter?->name;

            return ($inviter ? "{$inviter} mengundang Anda" : 'Anda diundang')." sebagai {$invitation->role->getLabel()}. Isi nama dan kata sandi untuk mulai.";
        }

        if ($link = $this->inviteLink()) {
            return new HtmlString(e("Buat akun untuk bergabung sebagai {$link->role->getLabel()}, atau").' '.$this->loginAction->toHtml());
        }

        return parent::getSubheading();
    }

    public function form(Schema $schema): Schema
    {
        $link = fn (string $route, string $text): string => '<a class="fi-link" style="text-decoration: underline" href="'.e(route($route)).'" target="_blank">'.$text.'</a>';

        return parent::form($schema)->components([
            ...parent::form($schema)->getComponents(withHidden: true),
            Checkbox::make('terms')
                ->label(new HtmlString('Saya menyetujui '.$link('terms', 'Ketentuan layanan').' dan sudah membaca '.$link('privacy', 'Kebijakan privasi').'.'))
                ->accepted()
                ->validationMessages(['accepted' => 'Centang dulu untuk melanjutkan.']),
        ]);
    }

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
        $link = $invitation ? null : $this->inviteLink();

        // readOnly hanya berlaku di browser, jadi nilainya ditetapkan lagi di sini.
        if ($invitation) {
            $data['email'] = $invitation->email;
        }

        unset($data['terms']);
        $user = parent::handleRegistration($data);
        $user->forceFill(['terms_version' => Legal::VERSION, 'terms_accepted_at' => now()])->save();

        if ($invitation) {
            // Token hanya dikirim ke email ini, jadi kepemilikannya sudah terbukti.
            $user->forceFill(['email_verified_at' => now()])->save();
            $invitation->accept($user);
        }

        // Tautan yang dibagikan tidak membuktikan apa pun tentang emailnya, jadi verifikasi emailnya tetap diminta.
        $link?->join($user);

        if ($invitation || $link) {
            session()->forget([InvitationController::SESSION_KEY, InviteLinkController::SESSION_KEY, 'url.intended']);
        }

        return $user;
    }

    private function invitation(): ?Invitation
    {
        return once(fn (): ?Invitation => Invitation::findValid(session(InvitationController::SESSION_KEY))?->load('inviter'));
    }

    private function inviteLink(): ?InviteLink
    {
        return once(fn (): ?InviteLink => InviteLink::findValid(session(InviteLinkController::SESSION_KEY)));
    }
}
