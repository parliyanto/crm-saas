<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Untuk semua admin perusahaan yang diminta dihapus. */
class WorkspaceDeletionScheduled extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public string $workspaceName,
        public string $requestedBy,
        public string $date,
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
            ->subject("{$this->workspaceName} akan dihapus pada {$this->date}")
            ->greeting("Halo {$notifiable->name},")
            ->line("{$this->requestedBy} meminta {$this->workspaceName} dihapus dari ".config('app.name').'. Aksesnya sudah ditutup, dan semua datanya dihapus permanen pada '.$this->date.'.')
            ->line('Kalau ini keliru, batalkan sebelum tanggal itu.')
            ->action('Batalkan penghapusan', $this->url)
            ->salutation('Salam, '.config('app.name'));
    }
}
