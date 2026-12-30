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

    public int $tries = 5;

    public function __construct(
        public string $workspaceName,
        public ?string $inviterName,
        public Role $role,
        public string $url,
        public ?string $inviterEmail = null,
        public ?string $personalMessage = null,
        /** Hanya untuk email pengingat: kapan undangannya kedaluwarsa. */
        public ?string $reminderUntil = null,
    ) {}

    /** @return list<int> jeda detik; Resend menolak sementara kalau kirimannya terlalu rapat */
    public function backoff(): array
    {
        return [10, 60, 300, 1800];
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        // Tampilan sendiri, bukan markdown bawaan, supaya nama dan pesannya tidak bisa berubah jadi tautan.
        return (new MailMessage)
            ->subject($this->reminderUntil
                ? "Pengingat: undangan Anda ke {$this->workspaceName} belum diterima"
                : "{$this->inviterName} mengundang Anda ke {$this->workspaceName}")
            ->view(['mail.invitation', 'mail.invitation-text'], [
                'workspaceName' => $this->workspaceName,
                'inviterName' => $this->inviterName,
                'inviterEmail' => $this->inviterEmail,
                'initials' => str($this->inviterName ?? $this->workspaceName)->squish()->explode(' ')->take(2)->map(fn (string $word): string => mb_strtoupper(mb_substr($word, 0, 1)))->join(''),
                'role' => $this->role->getLabel(),
                'personalMessage' => $this->personalMessage,
                'reminderUntil' => $this->reminderUntil,
                'url' => $this->url,
                'validDays' => Invitation::VALID_DAYS,
            ]);
    }
}
