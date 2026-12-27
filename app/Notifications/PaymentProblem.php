<?php

namespace App\Notifications;

use Filament\Facades\Filament;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Pembayaran online yang harus diputuskan pemilik CRM. */
class PaymentProblem extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public string $workspaceName,
        public string $item,
        public string $amount,
        public string $problem,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject("Pembayaran {$this->workspaceName} perlu diperiksa")
            ->greeting("Halo {$notifiable->name},")
            ->line("{$this->workspaceName}: {$this->item}, {$this->amount}.")
            ->line($this->problem)
            ->action('Buka panel pemilik', Filament::getPanel('owner')->getUrl().'/pembayaran-online')
            ->salutation('Salam, '.config('app.name'));
    }
}
