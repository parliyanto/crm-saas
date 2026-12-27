<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Casts\Attribute;

/**
 * Data dengan kolom tambahan. Mengisi "custom" selalu menambahkan ke isi yang sudah ada, supaya
 * kolom yang sedang disembunyikan tidak hilang saat form disimpan. Nilai null menghapus isinya.
 */
trait HasCustomFields
{
    protected function custom(): Attribute
    {
        return Attribute::make(
            get: fn (?string $value): array => json_decode($value ?? '[]', true),
            set: function (?array $value): array {
                $merged = array_filter([...$this->custom, ...$value ?? []], fn (mixed $item): bool => $item !== null && $item !== '');

                return ['custom' => $merged ? json_encode($merged, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE) : null];
            },
        )->withoutObjectCaching();
    }
}
