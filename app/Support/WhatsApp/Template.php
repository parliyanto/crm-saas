<?php

namespace App\Support\WhatsApp;

use App\Models\WhatsAppConnection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/** Pesan yang sudah disetujui Meta, untuk menghubungi pelanggan di luar 24 jam. */
readonly class Template
{
    /** @param list<string> $variables nama isian di dalam teks: "1", "2", atau "nama_pelanggan" */
    private function __construct(
        public string $key,
        public string $name,
        public string $language,
        public string $category,
        public string $body,
        public array $variables,
        private bool $isNamed,
    ) {}

    /** @return Collection<string, self> template yang isiannya hanya teks, disimpan 5 menit */
    public static function all(WhatsAppConnection $connection): Collection
    {
        $raw = Cache::remember("whatsapp-templates:{$connection->getKey()}:{$connection->business_account_id}", 300, fn (): array => $connection->api()->templates());

        return collect($raw)->map(self::from(...))->filter()->keyBy('key')->sortBy('name');
    }

    /** @param array<string, mixed> $raw */
    private static function from(array $raw): ?self
    {
        $components = collect($raw['components'] ?? []);
        $part = fn (string $type): ?array => $components->first(fn ($component): bool => strtoupper($component['type'] ?? '') === $type);
        $header = $part('HEADER');
        $body = (string) ($part('BODY')['text'] ?? '');

        // Kepala bergambar, isian di kepala, dan tombol dengan isian belum didukung.
        $isSupported = ($raw['status'] ?? '') === 'APPROVED'
            && ($raw['category'] ?? '') !== 'AUTHENTICATION'
            && $body !== ''
            && ($header === null || (strtoupper($header['format'] ?? '') === 'TEXT' && ! str_contains($header['text'] ?? '', '{{')))
            && $components->every(fn ($component): bool => in_array(strtoupper($component['type'] ?? ''), ['HEADER', 'BODY', 'FOOTER', 'BUTTONS'], true))
            && collect($part('BUTTONS')['buttons'] ?? [])->every(fn ($button): bool => in_array(strtoupper($button['type'] ?? ''), ['QUICK_REPLY', 'URL', 'PHONE_NUMBER'], true)
                && ! str_contains($button['url'] ?? '', '{{'));

        if (! $isSupported) {
            return null;
        }

        preg_match_all('/{{\s*(\w+)\s*}}/', $body, $matches);
        $variables = array_values(array_unique($matches[1]));
        $isNamed = strtoupper($raw['parameter_format'] ?? '') === 'NAMED';

        return new self("{$raw['name']}|{$raw['language']}", $raw['name'], $raw['language'], $raw['category'] ?? '', $body, $isNamed ? $variables : collect($variables)->sort(SORT_NUMERIC)->values()->all(), $isNamed);
    }

    /** @param array<string, string> $values */
    public function render(array $values): string
    {
        return preg_replace_callback('/{{\s*(\w+)\s*}}/', fn (array $match): string => filled($values[$match[1]] ?? null) ? $values[$match[1]] : $match[0], $this->body);
    }

    /**
     * @param  array<string, string>  $values
     * @return array<string, mixed>
     */
    public function content(array $values): array
    {
        $parameters = array_map(fn (string $variable): array => [
            'type' => 'text',
            ...($this->isNamed ? ['parameter_name' => $variable] : []),
            'text' => $values[$variable],
        ], $this->variables);

        return ['type' => 'template', 'template' => [
            'name' => $this->name,
            'language' => ['code' => $this->language],
            ...($parameters ? ['components' => [['type' => 'body', 'parameters' => $parameters]]] : []),
        ]];
    }

    public function label(): string
    {
        return str_replace('_', ' ', $this->name).($this->category === 'MARKETING' ? ' (promosi)' : '');
    }
}
