<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Bukti pembayaran online untuk admin perusahaan. */
class PaymentReceived extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public string $workspaceName,
        public string $item,
        public string $amount,
        public string $activeUntil,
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
            ->subject("Pembayaran {$this->workspaceName} diterima")
            ->greeting("Halo {$notifiable->name},")
            ->line("Pembayaran {$this->amount} untuk {$this->workspaceName} sudah kami terima. {$this->item}, berlaku sampai {$this->activeUntil}.")
            ->action('Lihat langganan', $this->url)
            ->salutation('Salam, '.config('app.name'));
    }
}
