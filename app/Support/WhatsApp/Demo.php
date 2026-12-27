<?php

namespace App\Support\WhatsApp;

use App\Models\Chat;
use App\Models\Contact;
use App\Models\WhatsAppConnection;
use Illuminate\Support\Str;
use LogicException;

/** WhatsApp tiruan untuk mencoba fitur chat di laptop, tanpa akun Meta. */
class Demo
{
    private const REPLIES = [
        'Baik, terima kasih infonya.',
        'Boleh minta penawarannya?',
        'Harganya masih bisa kurang?',
        'Oke, saya diskusikan dulu dengan tim.',
    ];

    public static function isAvailable(): bool
    {
        return app()->isLocal() || app()->runningUnitTests();
    }

    public static function start(): void
    {
        self::guard();

        $connection = new WhatsAppConnection([
            'phone_number_id' => WhatsAppConnection::DEMO,
            'business_account_id' => WhatsAppConnection::DEMO,
            'access_token' => WhatsAppConnection::DEMO,
            'app_secret' => WhatsAppConnection::DEMO,
        ]);
        $connection->fill($connection->api()->phone())->save();

        $known = Contact::where('phone', 'like', '+62%')->orderBy('id')->first();

        if ($known) {
            self::receive(substr($known->phone, 1), $known->name, 'Halo, saya mau tanya soal penawaran kemarin.');
        }

        self::receive('628120000001', 'Pak Hendra', 'Selamat siang, apakah menerima pesanan partai besar?');
        self::receive('628120000001', 'Pak Hendra', 'Kira-kira 200 pcs per bulan.');
        self::receive('628120000002', 'Toko Berkah', 'Min, minta katalog dan daftar harganya dong');

        // Pesan sungguhan masuk tanpa ada yang login, jadi prospek barunya belum punya penanggung jawab.
        Contact::whereIn('phone', ['+628120000001', '+628120000002'])->whereDate('created_at', '>=', now()->toDateString())->update(['owner_id' => null]);
    }

    public static function incoming(Chat $chat): void
    {
        self::guard();
        self::receive($chat->wa_id, $chat->profile_name ?? $chat->name(), collect(self::REPLIES)->random());
    }

    private static function receive(string $phone, string $name, string $text): void
    {
        app(Inbox::class)->receive([
            'contacts' => [['wa_id' => $phone, 'profile' => ['name' => $name]]],
            'messages' => [['from' => $phone, 'id' => 'demo.'.Str::ulid(), 'timestamp' => (string) now()->timestamp, 'type' => 'text', 'text' => ['body' => $text]]],
        ]);
    }

    private static function guard(): void
    {
        self::isAvailable() || throw new LogicException('Nomor contoh hanya untuk mencoba di laptop.');
    }
}
