<?php

namespace App\Support\WhatsApp;

/** Membaca satu pesan dari Meta, apa pun jenisnya. */
readonly class IncomingMessage
{
    /** Bukan pesan yang perlu dibalas: emoji pada pesan lama, pergantian nomor, dan sejenisnya. */
    private const IGNORED = ['reaction', 'system', 'edit', 'revoke'];

    private function __construct(
        public string $type,
        public ?string $body,
        public ?string $mediaId = null,
        public ?string $mediaMime = null,
        public ?string $mediaName = null,
    ) {}

    /** @param array<string, mixed> $message */
    public static function from(array $message): ?self
    {
        $type = self::text($message['type'] ?? null) ?? 'unsupported';
        $get = fn (string $path): ?string => self::text(data_get($message, $path));

        if (in_array($type, self::IGNORED, true)) {
            return null;
        }

        return match ($type) {
            'text' => new self('text', $get('text.body')),
            'button' => new self('text', $get('button.text')),
            'interactive' => new self('text', $get('interactive.button_reply.title') ?? $get('interactive.list_reply.title') ?? 'Memilih jawaban'),
            'image', 'video', 'audio', 'document', 'sticker' => new self(
                $type,
                $get("{$type}.caption"),
                $get("{$type}.id"),
                // "audio/ogg; codecs=opus" menjadi "audio/ogg"
                mb_substr(strtolower(trim(strtok($get("{$type}.mime_type") ?? '', ';') ?: '')), 0, 100) ?: null,
                mb_substr($get("{$type}.filename") ?? '', 0, 200) ?: null,
            ),
            'location' => new self('location', trim(($get('location.name') ?? 'Lokasi')."\nhttps://maps.google.com/?q=".(float) $get('location.latitude').','.(float) $get('location.longitude'))),
            'contacts' => new self('contacts', 'Kartu kontak: '.collect(data_get($message, 'contacts', []))
                ->map(fn ($contact): string => trim((self::text(data_get($contact, 'name.formatted_name')) ?? '').' '.(self::text(data_get($contact, 'phones.0.phone')) ?? '')))
                ->filter()->join(', ')),
            default => new self('unsupported', null),
        };
    }

    /** Ringkasan untuk daftar chat dan notifikasi. */
    public function preview(): string
    {
        return $this->body ?? self::label($this->type, $this->mediaName);
    }

    /** Pengganti teks untuk pesan yang isinya hanya berkas. */
    public static function label(string $type, ?string $name): string
    {
        return match ($type) {
            'image' => 'Foto',
            'video' => 'Video',
            'audio' => 'Pesan suara',
            'document' => $name ?? 'Dokumen',
            'sticker' => 'Stiker',
            default => 'Pesan yang tidak bisa ditampilkan',
        };
    }

    /** PostgreSQL menolak karakter nol. */
    public static function text(mixed $value): ?string
    {
        $text = is_scalar($value) ? str_replace("\0", '', (string) $value) : '';

        return $text === '' ? null : $text;
    }
}
