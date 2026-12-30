<?php

namespace App\Support\Broadcasts;

use App\Models\Contact;
use Illuminate\Support\Str;

/** Mengisi bagian template yang berbeda untuk tiap penerima. */
readonly class Personalization
{
    public const TEXT = 'text';

    /** Meta menolak pesan yang terlalu panjang setelah diisi. */
    public const MAX_LENGTH = 200;

    /** @param array<string, array{source: string, text: string}> $values isian template => sumber, dan teksnya kalau data kontaknya kosong */
    public function __construct(private array $values) {}

    /** @return array<string, string> */
    public static function sources(): array
    {
        return [
            'name' => 'Nama kontak',
            'company' => 'Nama perusahaan kontak',
            'owner' => 'Nama penanggung jawab',
            self::TEXT => 'Teks yang sama untuk semua',
        ];
    }

    /** @return array<string, string> */
    public function for(Contact $contact): array
    {
        return array_map(function (array $value) use ($contact): string {
            $text = match ($value['source']) {
                // Kontak dari chat yang tidak punya nama dicatat dengan nomornya.
                'name' => preg_match('/^\+?[\d\s-]+$/', $contact->name) ? null : $contact->name,
                'company' => $contact->company?->name,
                'owner' => $contact->owner?->name,
                default => null,
            };

            return self::clean(filled($text) ? $text : $value['text']);
        }, $this->values);
    }

    /** Meta menolak isian yang mengandung baris baru atau banyak spasi. */
    public static function clean(?string $text): string
    {
        return trim(mb_substr(Str::squish((string) $text), 0, self::MAX_LENGTH));
    }

    /** @return array<string, string> isian => sumbernya, untuk dibaca pengguna */
    public function describe(): array
    {
        return array_map(fn (array $value): string => $value['source'] === self::TEXT
            ? "\"{$value['text']}\""
            : (self::sources()[$value['source']] ?? '?').", atau \"{$value['text']}\" kalau kosong", $this->values);
    }
}
