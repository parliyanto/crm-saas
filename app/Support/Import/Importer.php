<?php

namespace App\Support\Import;

use Illuminate\Support\Str;

/**
 * Impor data dari file ke workspace yang sedang aktif.
 *
 * analyze() menentukan nasib tiap baris tanpa menulis apa pun; run() memakai hasil yang sama,
 * jadi pratinjau dan hasil akhirnya tidak bisa berbeda aturan.
 */
abstract class Importer
{
    /** @var array<string, string> kolom CRM => labelnya */
    public const FIELDS = [];

    /** @var list<string> kolom yang harus dipilih */
    public const REQUIRED = ['name'];

    /** @var array<string, list<string>> kolom CRM => judul yang lazim dipakai */
    protected const ALIASES = [];

    /** @var array<string, int|null> kolom CRM => urutan kolom di file */
    protected readonly array $columns;

    /**
     * @return list<array{row: int, status: 'new'|'update'|'skip'|'error', reason: ?string, data: array<string, mixed>, ...}>
     */
    abstract public function analyze(Spreadsheet $sheet): array;

    /** @param list<array<string, mixed>> $entries hasil analyze() */
    abstract public function run(array $entries): void;

    /** @return array<string, string> kolom CRM => labelnya, termasuk kolom buatan perusahaan */
    public static function fields(): array
    {
        return static::FIELDS;
    }

    /**
     * @param  list<string>  $headers
     * @return array<string, int|null>
     */
    public static function guessColumns(array $headers): array
    {
        $headers = self::normalize($headers);
        $guess = array_fill_keys(array_keys(static::fields()), null);

        foreach (static::ALIASES as $field => $aliases) {
            foreach ($aliases as $alias) {
                if (($index = array_search($alias, $headers, true)) !== false) {
                    $guess[$field] = $index;
                    break;
                }
            }
        }

        return $guess;
    }

    /**
     * @param  list<string>  $headers
     * @return list<string> huruf kecil tanpa tanda baca: "No. HP/WA" menjadi "no hp wa"
     */
    protected static function normalize(array $headers): array
    {
        return array_map(
            fn (string $header): string => trim(preg_replace('/[^a-z0-9]+/', ' ', Str::lower(Str::ascii($header)))),
            $headers,
        );
    }

    /** @param list<string> $cells */
    protected function value(array $cells, string $field): ?string
    {
        $index = $this->columns[$field] ?? null;
        $text = $index === null ? '' : ($cells[$index] ?? '');

        // Tanda "-" lazim dipakai untuk mengisi sel kosong.
        return in_array($text, ['', '-', '–', 'N/A', 'n/a'], true) ? null : $text;
    }
}
