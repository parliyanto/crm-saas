<?php

namespace App\Notifications;

use App\Models\Payment;
use App\Support\Billing\Checkout;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Pengingat jatuh tempo untuk admin perusahaan. Dikirim crm:remind-billing. */
class SubscriptionNotice extends Notification implements ShouldQueue
{
    use Queueable;

    public const UPCOMING = 'upcoming';

    public const GRACE = 'grace';

    public const CLOSED = 'closed';

    public function __construct(
        public string $kind,
        public string $workspaceName,
        public bool $isTrial,
        public string $activeUntil,
        public string $lastDay,
        public string $url,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $subject = $this->isTrial ? 'Masa coba' : 'Langganan';

        [$title, $line] = match ($this->kind) {
            self::UPCOMING => [
                "{$subject} {$this->workspaceName} berakhir {$this->activeUntil}",
                "{$subject} ".config('app.name')." untuk {$this->workspaceName} berlaku sampai {$this->activeUntil}. Lakukan pembayaran sebelum tanggal itu supaya tim Anda bisa terus memakainya.",
            ],
            self::GRACE => [
                "Langganan {$this->workspaceName} sudah jatuh tempo",
                "Langganan {$this->workspaceName} jatuh tempo pada {$this->activeUntil}. CRM masih bisa dibuka sampai {$this->lastDay}, setelah itu aksesnya tertutup.",
            ],
            self::CLOSED => [
                "Akses {$this->workspaceName} ditutup sementara",
                "{$subject} {$this->workspaceName} berakhir pada {$this->activeUntil}, jadi CRM belum bisa dibuka. Semua data Anda tetap tersimpan dan bisa dipakai lagi setelah pembayaran kami terima.",
            ],
        };

        $online = Checkout::make() !== null;
        $message = (new MailMessage)
            ->subject($title)
            ->greeting("Halo {$notifiable->name},")
            ->line($line)
            ->line($online ? 'Bayar lewat tombol di bawah ini. Masa aktifnya bertambah otomatis begitu pembayaran masuk.' : Payment::instructions())
            ->line('Abaikan email ini jika Anda sudah membayar.')
            ->salutation('Salam, '.config('app.name'));

        // Kalau aksesnya tertutup, alamat ini hanya berguna untuk membayar online.
        return $this->kind === self::CLOSED && ! $online ? $message : $message->action($online ? 'Bayar langganan' : 'Lihat langganan', $this->url);
    }
}
