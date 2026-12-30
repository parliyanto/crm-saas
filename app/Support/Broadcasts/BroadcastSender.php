<?php

namespace App\Support\Broadcasts;

use App\Enums\BroadcastStatus;
use App\Enums\MessageStatus;
use App\Enums\RecipientStatus;
use App\Models\Broadcast;
use App\Models\BroadcastOptOut;
use App\Models\BroadcastRecipient;
use App\Models\ChatMessage;
use App\Models\WhatsAppConnection;
use App\Support\CurrentWorkspace;
use App\Support\WhatsApp\Demo;
use App\Support\WhatsApp\GraphError;
use App\Support\WhatsApp\Messenger;
use App\Support\WhatsApp\Template;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/**
 * Mengirim broadcast sedikit demi sedikit, dipanggil oleh crm:broadcast. Satu nomor tidak pernah dikirimi dua kali:
 * penerima ditandai dulu sebelum diserahkan ke WhatsApp, dan yang nasibnya tidak jelas tidak diulang.
 */
class BroadcastSender
{
    /** Penerima per giliran, supaya broadcast perusahaan lain tidak menunggu yang besar selesai. */
    private const CHUNK = 10;

    /** Promo yang terlambat lebih dari ini tidak dikirim diam-diam, misalnya tengah malam setelah server mati. */
    private const LATE_HOURS = 3;

    /** Kegagalan beruntun dengan sebab yang tidak dikenal. */
    private const MAX_FAILURES = 5;

    private const UNCERTAIN = 'Tidak ada jawaban dari WhatsApp, jadi belum pasti terkirim. Tidak dikirim ulang supaya tidak dobel.';

    /** @var array<int, int> id broadcast => jumlah kegagalan beruntun */
    private array $failures = [];

    public function __construct(private readonly Messenger $messenger, private readonly CurrentWorkspace $current) {}

    /**
     * Satu giliran di dalam workspace pemilik broadcast.
     *
     * @param  Closure(): bool  $isOutOfTime
     * @return bool masih ada yang bisa dikirim sekarang
     */
    public function step(Broadcast $broadcast, Closure $isOutOfTime): bool
    {
        if ($broadcast->next_at->lt(now()->subHours(self::LATE_HOURS))) {
            $broadcast->halt('Waktu kirimnya sudah lewat, karena server atau akses CRM sempat mati. Tekan Lanjutkan kalau tetap ingin dikirim.');

            return false;
        }

        $broadcast->start();

        if (! $connection = WhatsAppConnection::current()) {
            $broadcast->halt('WhatsApp perusahaan belum terhubung.');

            return false;
        }

        try {
            $template = Template::all($connection)->get($broadcast->template);
        } catch (GraphError $error) {
            $this->stop($broadcast, $error);

            return false;
        }

        if ($template?->body !== $broadcast->body) {
            $broadcast->halt($template ? 'Isi template ini berubah sejak broadcast dibuat. Buat broadcast baru dengan isi yang sekarang.' : 'Template ini sudah tidak bisa dipakai. Periksa di WhatsApp Manager.');

            return false;
        }

        $this->giveUpOnLostOnes($broadcast);
        $quota = $this->quota($broadcast, $connection);
        $recipients = $quota === 0 ? collect() : $broadcast->recipients()->where('status', RecipientStatus::Pending)
            ->with(['contact.company', 'contact.owner'])->orderBy('id')->limit(min(self::CHUNK, $quota))->get();
        $personalization = new Personalization($broadcast->values);
        // Pembuatnya bisa sudah keluar dari perusahaan.
        $senderId = $broadcast->user?->roleIn($this->current->get()) ? $broadcast->user_id : null;

        foreach ($recipients as $recipient) {
            if ($isOutOfTime() || ! $this->claim($recipient)) {
                return false;
            }

            if ($reason = $this->reasonToSkip($recipient)) {
                $recipient->update(['status' => RecipientStatus::Skipped, 'error' => $reason]);

                continue;
            }

            try {
                $this->messenger->broadcast($recipient, $template, $personalization->for($recipient->contact), $senderId);
                $this->failures[$broadcast->id] = 0;
            } catch (GraphError $error) {
                if ($this->failed($broadcast, $recipient, $error)) {
                    return false;
                }
            }
        }

        if ($quota === 0) {
            return false;
        }

        if ($connection->isDemo()) {
            Demo::answer($recipients);
        }

        if (! $broadcast->recipients()->whereIn('status', RecipientStatus::WAITING)->exists()) {
            $broadcast->finish();

            return false;
        }

        $broadcast->wait(now(), null);

        return $broadcast->recipients()->where('status', RecipientStatus::Pending)->exists();
    }

    /** Gagal kalau broadcast-nya baru saja dijeda atau dibatalkan. */
    private function claim(BroadcastRecipient $recipient): bool
    {
        $claimed = BroadcastRecipient::whereKey($recipient->getKey())
            ->where('status', RecipientStatus::Pending)
            ->whereHas('broadcast', fn (Builder $query) => $query->where('status', BroadcastStatus::Sending))
            ->update(['status' => RecipientStatus::Sending]);
        // Tanpa ini, mengembalikannya ke "menunggu" dianggap tidak mengubah apa-apa.
        $recipient->setAttribute('status', RecipientStatus::Sending)->syncOriginal();

        return $claimed > 0;
    }

    private function reasonToSkip(BroadcastRecipient $recipient): ?string
    {
        return match (true) {
            $recipient->contact === null, $recipient->contact->trashed() => 'Kontaknya sudah dihapus.',
            $recipient->contact->phone !== $recipient->phone => 'Nomor kontaknya sudah diganti.',
            BroadcastOptOut::for($recipient->phone) !== null => 'Tidak mau dikirimi broadcast.',
            default => null,
        };
    }

    /** @return bool pengiriman harus berhenti dulu */
    private function failed(Broadcast $broadcast, BroadcastRecipient $recipient, GraphError $error): bool
    {
        // Bukan salah penerimanya dan pasti belum terkirim, jadi ia menunggu lagi.
        if ($error->isAboutAccount() || $error->isBusy()) {
            $recipient->update(['status' => RecipientStatus::Pending]);
            $this->stop($broadcast, $error);

            return true;
        }

        $recipient->update([
            'status' => RecipientStatus::Failed,
            'error' => $error->isUncertain() ? self::UNCERTAIN : Str::limit($error->getMessage(), 250),
            'can_retry' => ! $error->isUncertain() && ! $error->isAboutRecipient(),
        ]);

        if ($error->isUncertain()) {
            $this->stop($broadcast, $error);

            return true;
        }

        if (! $error->isAboutRecipient() && ($this->failures[$broadcast->id] = ($this->failures[$broadcast->id] ?? 0) + 1) >= self::MAX_FAILURES) {
            $broadcast->halt("Beberapa pesan berturut-turut ditolak. {$error->getMessage()}");

            return true;
        }

        return false;
    }

    /** Masalah akun menunggu orang; gangguan dicoba lagi sendiri. */
    private function stop(Broadcast $broadcast, GraphError $error): void
    {
        $error->isBusy() || $error->isUncertain()
            ? $broadcast->wait(now()->addMinutes(5), 'WhatsApp sedang tidak lancar. Dicoba lagi otomatis tiap beberapa menit.')
            : $broadcast->halt($error->getMessage());
    }

    /** Prosesnya mati selagi menyerahkan pesan ini, misalnya server dimatikan. */
    private function giveUpOnLostOnes(Broadcast $broadcast): void
    {
        $broadcast->recipients()->where('status', RecipientStatus::Sending)->where('updated_at', '<', now()->subMinutes(10))
            ->update(['status' => RecipientStatus::Failed, 'error' => self::UNCERTAIN]);
    }

    /**
     * Sisa pelanggan yang boleh dihubungi menurut batas 24 jam dari Meta. Kalau habis, broadcast menunggu sendiri.
     * Semua template dihitung, termasuk yang sebenarnya gratis karena pelanggannya baru membalas.
     */
    private function quota(Broadcast $broadcast, WhatsAppConnection $connection): int
    {
        $limit = $connection->messagingLimit();

        if ($limit === null) {
            return self::CHUNK;
        }

        $recent = ChatMessage::where('type', 'template')->where('status', '!=', MessageStatus::Failed)->where('sent_at', '>', now()->subDay());
        $left = max(0, $limit - $recent->clone()->distinct()->count('chat_id'));

        if ($left === 0) {
            $oldest = $recent->orderBy('sent_at')->first()?->sent_at->addDay()->addMinute();
            $until = $oldest?->gt(now()->addMinutes(10)) ? $oldest : now()->addMinutes(10);
            $time = $until->copy()->timezone(config('crm.timezone'))->translatedFormat('j M, H.i');
            $broadcast->wait($until, 'Batas Meta untuk nomor Anda tercapai: '.number_format($limit, 0, ',', '.')." pelanggan per 24 jam. Dilanjutkan otomatis {$time}.");
        }

        return $left;
    }
}
