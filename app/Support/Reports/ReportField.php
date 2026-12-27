<?php

namespace App\Support\Reports;

use App\Enums\ReportFieldType;
use App\Support\Rupiah;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\Builder;

/** Satu kolom yang bisa dipakai di laporan. */
readonly class ReportField
{
    /**
     * @param  string  $sql  isinya untuk satu baris data; selalu dari kode, tidak pernah dari pengguna
     * @param  array<int|string, string>|null  $options  pilihan tetap sesuai urutan tampilnya
     * @param  (Closure(list<int|string>): array<int|string, string>)|null  $names  mencari nama untuk isi yang berupa id
     * @param  (Closure(Builder, list<string>, bool): void)|null  $filter  penyaring khusus; kolomnya sendiri tidak ditampilkan
     */
    public function __construct(
        public string $key,
        public string $label,
        public ReportFieldType $type,
        public string $sql = '',
        public ?array $options = null,
        public ?Closure $names = null,
        public ?Closure $filter = null,
        public bool $groupable = true,
        public string $empty = 'Belum diisi',
    ) {}

    public function isGroupable(): bool
    {
        return $this->groupable && $this->filter === null && ! $this->type->isNumeric();
    }

    /** Tanggal disaring lewat rentang waktu, dan data yang jumlahnya tidak terbatas (kontak, perusahaan) tidak bisa dipilih satu per satu. */
    public function isFilterable(): bool
    {
        return ! $this->type->isDate() && ($this->type !== ReportFieldType::Option || $this->options !== null);
    }

    /**
     * @param  list<int|string>  $keys
     * @return array<int|string, string>
     */
    public function namesFor(array $keys): array
    {
        return $this->options ?? ($this->names ? ($this->names)($keys) : []);
    }

    /** @param array<int|string, string> $names */
    public function display(mixed $value, array $names = []): ?string
    {
        if ($this->type === ReportFieldType::Option) {
            return $value === null ? null : $names[$value] ?? null;
        }

        return match (true) {
            $value === null, $value === '' => null,
            $this->type === ReportFieldType::Date => CarbonImmutable::parse($value)->translatedFormat('j M Y'),
            $this->type === ReportFieldType::DateTime => $this->localTime($value)->translatedFormat('j M Y H.i'),
            $this->type->isNumeric() => $this->number($value),
            default => (string) $value,
        };
    }

    public function number(int|float|string $value): string
    {
        if ($this->type === ReportFieldType::Money) {
            return Rupiah::format($value);
        }

        $text = number_format((float) $value, 2, ',', '.');

        return rtrim(rtrim($text, '0'), ',');
    }

    public function localTime(string $value): CarbonImmutable
    {
        return CarbonImmutable::parse($value, 'UTC')->timezone(config('crm.timezone'));
    }
}
