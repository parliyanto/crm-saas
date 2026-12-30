<?php

namespace App\Notifications;

use Filament\Facades\Filament;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Untuk penjual CRM, supaya pendaftar baru bisa segera dibantu. */
class WorkspaceRegistered extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public string $workspaceName,
        public string $adminName,
        public string $adminEmail,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject("Perusahaan baru: {$this->workspaceName}")
            ->greeting('Ada yang mendaftar')
            ->line("{$this->workspaceName} baru mendaftar, dan masa cobanya sudah dimulai.")
            ->line("Adminnya {$this->adminName} ({$this->adminEmail}).")
            ->action('Buka panel pemilik', Filament::getPanel('owner')->getUrl())
            ->salutation('Salam, '.config('app.name'));
    }
}
