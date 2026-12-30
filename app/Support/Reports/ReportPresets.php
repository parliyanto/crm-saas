<?php

namespace App\Support\Reports;

use App\Enums\ReportRange;

/** Contoh laporan untuk memulai. Semuanya bisa diubah sebelum disimpan. */
class ReportPresets
{
    public const EMPTY = [
        'source' => 'deal', 'measure' => 'count', 'group' => null, 'date_field' => 'created_at', 'range' => ReportRange::ThisYear->value,
        'from' => null, 'until' => null, 'filters' => [], 'columns' => [], 'chart' => true,
    ];

    private const ALL = [
        'omzet-per-bulan' => ['Omzet per bulan', ['measure' => 'sum:value', 'group' => 'closed_at', 'date_field' => 'closed_at', 'filters' => [['field' => 'result', 'values' => ['won']]], 'columns' => ['title', 'contact', 'value', 'owner', 'closed_at']]],
        'alasan-gagal' => ['Alasan deal gagal', ['group' => 'lost_reason', 'date_field' => 'closed_at', 'filters' => [['field' => 'result', 'values' => ['lost']]], 'columns' => ['title', 'lost_reason', 'value', 'owner', 'closed_at']]],
        'pelanggan-terbesar' => ['Pelanggan terbesar', ['measure' => 'sum:value', 'group' => 'company', 'date_field' => 'closed_at', 'filters' => [['field' => 'result', 'values' => ['won']]], 'columns' => ['title', 'company', 'value', 'closed_at']]],
        'prospek-per-sumber' => ['Prospek baru per sumber', ['source' => 'contact', 'group' => 'source']],
        'penawaran-per-status' => ['Nilai penawaran per status', ['source' => 'quote', 'measure' => 'sum:total', 'group' => 'status', 'date_field' => 'issued_at']],
        'tagihan-belum-lunas' => ['Tagihan belum lunas per pelanggan', ['source' => 'invoice', 'measure' => 'sum:remaining', 'group' => 'contact', 'date_field' => 'issued_at', 'filters' => [['field' => 'status', 'values' => ['sent', 'partial']]], 'columns' => ['number', 'contact', 'total', 'remaining', 'due_date']]],
        'lama-penyelesaian-tiket' => ['Lama penyelesaian tiket per orang', ['source' => 'ticket', 'measure' => 'avg:hours', 'group' => 'owner', 'date_field' => 'resolved_at', 'filters' => [['field' => 'status', 'values' => ['done']]], 'columns' => ['number', 'subject', 'owner', 'hours', 'resolved_at']]],
    ];

    /** @return array<string, string> */
    public static function names(): array
    {
        return array_map(fn (array $preset): string => $preset[0], self::ALL);
    }

    /** @return array{name: string, config: array<string, mixed>}|null */
    public static function find(string $key): ?array
    {
        return isset(self::ALL[$key]) ? ['name' => self::ALL[$key][0], 'config' => [...self::EMPTY, ...self::ALL[$key][1]]] : null;
    }
}
