<?php

namespace App\Support;

use Illuminate\Contracts\Debug\ShouldntReport;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Email ke pemilik kalau ada kesalahan di server. Hanya memuat jenis dan tempatnya: pesan aslinya bisa berisi
 * data pelanggan, jadi cukup dibaca di log. Tidak pernah melempar kesalahan sendiri.
 */
class ErrorAlert
{
    /** Kesalahan yang sama cukup dikabarkan sekali dalam sekian detik. */
    private const QUIET_SECONDS = 3600;

    private const MAX_PER_HOUR = 10;

    public static function handle(Throwable $exception): void
    {
        $address = config('crm.alert_email');

        if (! app()->isProduction() || blank($address) || $exception instanceof ShouldntReport || ! self::isNews($exception)) {
            return;
        }

        $send = fn () => self::send($address, $exception);

        // Setelah halamannya terkirim, supaya pengunjung tidak ikut menunggu server email.
        app()->runningInConsole() ? $send() : app()->terminating($send);
    }

    private static function isNews(Throwable $exception): bool
    {
        try {
            // Bukan cache database, karena database bisa jadi yang sedang bermasalah.
            $cache = Cache::store('file');
            $hour = 'error-alerts:'.now()->format('YmdH');

            if (! $cache->add('error-alert:'.sha1($exception::class.$exception->getFile().$exception->getLine()), 1, self::QUIET_SECONDS)) {
                return false;
            }

            $cache->add($hour, 0, self::QUIET_SECONDS);

            return $cache->increment($hour) <= self::MAX_PER_HOUR;
        } catch (Throwable) {
            return false;
        }
    }

    private static function send(string $address, Throwable $exception): void
    {
        try {
            $type = class_basename($exception);
            $file = str_replace(['\\', str_replace('\\', '/', base_path()).'/'], ['/', ''], str_replace('\\', '/', $exception->getFile()));
            // Pola alamatnya saja, karena alamat lengkap bisa berisi token.
            $place = app()->runningInConsole() ? 'Tugas di latar belakang' : 'Halaman '.(request()->route()?->uri() ?? '(tidak dikenal)');

            Mail::raw(implode("\n", [
                'Ada kesalahan di '.config('app.name').'.',
                '',
                "Jenis: {$type}",
                "Tempat: {$file}:{$exception->getLine()}",
                $place,
                'Waktu: '.now(config('crm.timezone'))->translatedFormat('j F Y, H.i'),
                '',
                'Rinciannya ada di /var/www/crm/storage/logs di server. Kesalahan yang sama tidak dikirim lagi selama satu jam.',
            ]), fn ($message) => $message->to($address)->subject('Kesalahan di '.config('app.name').": {$type}"));
        } catch (Throwable) {
            // Rinciannya tetap ada di log.
        }
    }
}
