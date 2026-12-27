<?php

namespace App\Models;

use App\Enums\CustomFieldEntity;
use App\Enums\CustomFieldType;
use App\Models\Concerns\BelongsToWorkspace;
use App\Support\Rupiah;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Isian buatan perusahaan sendiri di kontak, perusahaan, atau deal. Nilainya disimpan di kolom
 * JSON "custom" pada data itu, dengan kunci key(). Untuk jenis pilihan yang disimpan adalah id
 * pilihannya, jadi namanya boleh diganti.
 */
class CustomField extends Model
{
    use BelongsToWorkspace;

    /** Paling banyak untuk satu jenis data. */
    public const MAX = 30;

    public const MAX_OPTIONS = 50;

    public const MAX_TEXT = 255;

    protected $fillable = ['entity', 'label', 'type', 'options', 'is_required', 'is_active', 'position'];

    protected function casts(): array
    {
        return [
            'entity' => CustomFieldEntity::class,
            'type' => CustomFieldType::class,
            'options' => 'array',
            'is_required' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $field): void {
            $field->options = $field->type === CustomFieldType::Select
                ? $field->withOptionIds($field->options ?? [])
                : null;
        });

        // Isinya ikut dihapus, supaya tidak tertinggal tanpa bisa dilihat siapa pun.
        static::deleted(function (self $field): void {
            $table = (new ($field->entity->model()))->getTable();
            $expression = DB::getDriverName() === 'pgsql' ? "custom - '{$field->key()}'" : "json_remove(custom, '$.{$field->key()}')";

            DB::table($table)->where('workspace_id', $field->workspace_id)->whereNotNull("custom->{$field->key()}")
                ->update(['custom' => DB::raw($expression)]);
        });
    }

    /** @return Collection<int, self> yang ditampilkan, sesuai urutannya */
    public static function for(CustomFieldEntity $entity): Collection
    {
        return self::where('entity', $entity)->where('is_active', true)->orderBy('position')->orderBy('id')->get();
    }

    /** Diawali huruf, karena PostgreSQL membaca kunci berupa angka sebagai urutan larik. */
    public function key(): string
    {
        return "f{$this->id}";
    }

    /** @return array<string, string> id pilihan => namanya */
    public function choices(): array
    {
        return match ($this->type) {
            CustomFieldType::Select => array_column($this->options ?? [], 'label', 'id'),
            CustomFieldType::YesNo => ['ya' => 'Ya', 'tidak' => 'Tidak'],
            default => [],
        };
    }

    /** Data yang sudah terisi, termasuk yang dihapus. */
    public function filled(): Builder
    {
        return $this->entity->model()::withTrashed()->whereNotNull("custom->{$this->key()}");
    }

    /** Nilai siap simpan, atau null bila kosong. */
    public function normalize(mixed $value): string|int|float|null
    {
        if (blank($value)) {
            return null;
        }

        return match ($this->type) {
            CustomFieldType::Money => Rupiah::parse($value),
            CustomFieldType::Number => round((float) $value, 2) + 0,
            CustomFieldType::Date => CarbonImmutable::parse($value)->toDateString(),
            default => (string) $value,
        };
    }

    /** Nilai dari file impor, atau null bila tidak dikenali. */
    public function fromText(string $text): string|int|float|null
    {
        if ($text === '') {
            return null;
        }

        return match ($this->type) {
            CustomFieldType::Text => mb_strlen($text) <= self::MAX_TEXT ? $text : null,
            CustomFieldType::Money => Rupiah::fromText($text),
            CustomFieldType::Number => $this->numberFromText($text),
            CustomFieldType::Date => $this->dateFromText($text),
            CustomFieldType::Select => $this->choiceFromText($text),
            CustomFieldType::YesNo => match (Str::lower($text)) {
                'ya', 'y', 'yes', 'iya', '1', 'true' => 'ya',
                'tidak', 't', 'no', 'n', '0', 'false' => 'tidak',
                default => null,
            },
        };
    }

    public function display(mixed $value): ?string
    {
        if (blank($value)) {
            return null;
        }

        return match ($this->type) {
            CustomFieldType::Text => (string) $value,
            CustomFieldType::Money => Rupiah::format($value),
            CustomFieldType::Number => rtrim(rtrim(number_format((float) $value, 2, ',', '.'), '0'), ','),
            CustomFieldType::Date => CarbonImmutable::parse($value)->translatedFormat('j M Y'),
            default => $this->choices()[$value] ?? null,
        };
    }

    /**
     * Id lama dipertahankan. Yang tidak dikenal, misalnya karena diubah lewat browser, diganti baru.
     *
     * @param  array<array{id?: ?string, label: string}>  $options
     * @return list<array{id: string, label: string}>
     */
    private function withOptionIds(array $options): array
    {
        $known = array_column($this->getOriginal('options') ?? [], 'id', 'id');
        $result = [];

        foreach ($options as $option) {
            $id = $known[$option['id'] ?? ''] ?? 'p'.Str::lower(Str::random(8));
            unset($known[$id]);
            $result[] = ['id' => $id, 'label' => $option['label']];
        }

        return $result;
    }

    private function numberFromText(string $text): int|float|null
    {
        $number = match (true) {
            (bool) preg_match('/^-?[1-9]\d{0,2}(\.\d{3})+(,\d+)?$/', $text) => strtr($text, ['.' => '', ',' => '.']),
            (bool) preg_match('/^-?\d+([.,]\d+)?$/', $text) => str_replace(',', '.', $text),
            default => null,
        };

        return $number === null || abs((float) $number) > Rupiah::MAX ? null : round((float) $number, 2) + 0;
    }

    /** Hari selalu di depan bulan, seperti kebiasaan di Indonesia. */
    private function dateFromText(string $text): ?string
    {
        [$year, $month, $day] = match (true) {
            (bool) preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})$/', $text, $part) => [$part[1], $part[2], $part[3]],
            (bool) preg_match('/^(\d{1,2})([\/.-])(\d{1,2})\2(\d{4})$/', $text, $part) => [$part[4], $part[3], $part[1]],
            default => [0, 0, 0],
        };

        return $year >= 1900 && $year <= 2200 && checkdate((int) $month, (int) $day, (int) $year)
            ? sprintf('%04d-%02d-%02d', $year, $month, $day)
            : null;
    }

    private function choiceFromText(string $text): ?string
    {
        foreach ($this->choices() as $id => $label) {
            if (Str::lower(Str::squish($label)) === Str::lower(Str::squish($text))) {
                return (string) $id;
            }
        }

        return null;
    }
}
