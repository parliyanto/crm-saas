<?php

namespace App\Notifications;

use App\Enums\Role;
use App\Models\Invitation;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Isinya memuat tautan rahasia, jadi payload antreannya dienkripsi. */
class WorkspaceInvitation extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public function __construct(
        public string $workspaceName,
        public string $inviterName,
        public Role $role,
        public string $url,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject("Undangan bergabung ke {$this->workspaceName}")
            ->greeting('Halo!')
            ->line("{$this->inviterName} mengundang Anda bergabung ke {$this->workspaceName} sebagai {$this->role->getLabel()}.")
            ->action('Terima undangan', $this->url)
            ->line('Tautan ini berlaku '.Invitation::VALID_DAYS.' hari. Abaikan email ini jika Anda tidak merasa diundang.')
            ->salutation('Salam, '.config('app.name'));
    }
}
