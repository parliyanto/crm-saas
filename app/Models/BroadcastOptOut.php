<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use App\Support\ChangeLog;
use App\Support\Phone;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/** Nomor yang tidak mau menerima broadcast. Hanya ditulis lewat add() dan remove(), supaya masuk riwayat kontaknya. */
class BroadcastOptOut extends Model
{
    use BelongsToWorkspace;

    /** Pelanggan membalas dengan kata berhenti. */
    public const REPLY = 'reply';

    /** Pelanggan mematikan pesan promosi di aplikasi WhatsApp. */
    public const WHATSAPP = 'whatsapp';

    /** Dicatat oleh anggota tim. */
    public const TEAM = 'team';

    private const WORDS = [
        'stop', 'berhenti', 'unsubscribe', 'unsub', 'stop promo', 'stop promosi', 'stop broadcast', 'stop promotions',
        'berhenti promo', 'berhenti promosi', 'berhenti berlangganan', 'hentikan promo', 'hentikan promosi',
    ];

    protected $fillable = ['phone', 'reason'];

    /** Hanya kalau seluruh pesannya berisi kata berhenti. "Stop dulu ya, saya cek" bukan permintaan. */
    public static function isRequest(?string $text): bool
    {
        return in_array(Str::squish(preg_replace('/[^\pL\s]+/u', ' ', mb_strtolower(mb_substr($text ?? '', 0, 100)))), self::WORDS, true);
    }

    public static function for(?string $phone): ?self
    {
        $phone = Phone::normalize($phone);

        return $phone === null ? null : self::where('phone', $phone)->first();
    }

    public static function add(string $phone, string $reason): void
    {
        $phone = Phone::normalize($phone);

        if ($phone !== null && self::firstOrCreate(['phone' => $phone], ['reason' => $reason])->wasRecentlyCreated) {
            self::record($phone, 'Boleh dikirimi', 'Tidak mau dikirimi');
        }
    }

    public static function remove(string $phone, ?string $onlyReason = null): void
    {
        $phone = Phone::normalize($phone);

        if (self::where('phone', $phone)->when($onlyReason, fn ($query) => $query->where('reason', $onlyReason))->delete()) {
            self::record($phone, 'Tidak mau dikirimi', 'Boleh dikirimi');
        }
    }

    public function explanation(): string
    {
        $date = $this->created_at->timezone(config('crm.timezone'))->translatedFormat('j M Y');

        return match ($this->reason) {
            self::REPLY => "Pelanggan membalas minta berhenti pada {$date}.",
            self::WHATSAPP => "Pelanggan mematikan pesan promosi di WhatsApp pada {$date}.",
            default => "Dicatat tim pada {$date}.",
        };
    }

    private static function record(string $phone, string $from, string $to): void
    {
        foreach (Contact::where('phone', $phone)->pluck('id') as $id) {
            ChangeLog::part(Contact::class, $id, 'broadcast', 'Broadcast', $from, $to);
        }
    }
}
