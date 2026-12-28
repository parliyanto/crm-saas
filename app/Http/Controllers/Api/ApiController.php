<?php

namespace App\Http\Controllers\Api;

use App\Enums\CustomFieldEntity;
use App\Enums\CustomFieldType;
use App\Http\Controllers\Controller;
use App\Models\ApiKey;
use App\Models\Contact;
use App\Models\CustomField;
use App\Support\CurrentWorkspace;
use App\Support\Rupiah;
use BackedEnum;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\Cursor;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Dasar semua data di API. Turunannya menyebutkan kolom, saringan, dan bentuk jawabannya;
 * halaman dokumentasi dibuat dari daftar yang sama.
 */
abstract class ApiController extends Controller
{
    /** Bagian alamat, contoh: "contacts". */
    public const PATH = '';

    public const TITLE = '';

    public const NOTE = null;

    public const METHODS = ['store', 'update'];

    /** Contoh isi satu data. Kolomnya dijaga sama dengan jawaban sebenarnya oleh ApiTest. */
    public const EXAMPLE = [];

    public const PER_PAGE = 50;

    public const MAX_PER_PAGE = 100;

    private const MOMENT = '/^\d{4}-\d{2}-\d{2}([T ]\d{2}:\d{2}(:\d{2}(\.\d+)?)?(Z|[+-]\d{2}:?\d{2})?)?$/';

    protected const ENTITY = null;

    /** @var Collection<int, CustomField>|null */
    private ?Collection $customFields = null;

    /** @return array<string, string> kolom yang bisa diisi => penjelasannya */
    abstract public static function fields(): array;

    /** @return array<string, array{string, list<mixed>, Closure(Builder, mixed): mixed}> nama => [penjelasan, aturan, penerapan] */
    abstract public static function filters(): array;

    /** @return Builder data yang boleh dibaca, lengkap dengan relasi yang dipakai present() */
    abstract protected function query(): Builder;

    /** @return array<string, mixed> */
    abstract protected function present(Model $record): array;

    /** @return array<string, mixed> aturan tiap kolom, tanpa "required" */
    protected function rules(?Model $record): array
    {
        return [];
    }

    /** @return list<string> */
    protected function required(): array
    {
        return [];
    }

    /** @param array<string, mixed> $data */
    protected function save(?Model $record, array $data): Model
    {
        if ($record) {
            $record->update($data);

            return $record;
        }

        return $this->query()->getModel()->newQuery()->create($data);
    }

    public function index(Request $request): JsonResponse
    {
        $query = $request->query();
        $filters = static::filters();
        $rules = [
            ...array_column(array_map(fn (string $name, array $filter): array => [$name, $filter[1]], array_keys($filters), $filters), 1, 0),
            'updated_since' => [$this->momentRule()],
            'per_page' => ['integer', 'min:1', 'max:'.self::MAX_PER_PAGE],
            'cursor' => ['string'],
        ];
        // Saringan yang dikirim kosong ditolak; kalau dianggap tidak ada, semua data ikut terambil.
        $values = $this->validate(
            $query,
            array_map(fn (array $rule): array => ['required', ...$rule], array_intersect_key($rules, $query)),
            array_keys($rules),
            'Saringan ini tidak dikenal.',
        );

        $records = $this->query();

        foreach (array_intersect_key($filters, $values) as $name => $filter) {
            $filter[2]($records, $values[$name]);
        }

        $changes = isset($values['updated_since']);

        // Yang berubah saat halaman-halamannya sedang diambil akan muncul lagi di akhir, jadi tidak ada yang terlewat.
        $records = $changes
            ? $records->where('updated_at', '>=', $this->moment($values['updated_since']))->orderBy('updated_at')->orderBy('id')
            : $records->orderByDesc('id');

        $page = $records->cursorPaginate(
            (int) ($values['per_page'] ?? self::PER_PAGE),
            cursor: isset($values['cursor']) ? $this->cursor($values['cursor'], $changes) : null,
        )->withQueryString();

        return $this->json([
            'data' => array_map($this->present(...), $page->items()),
            'next' => $page->nextPageUrl(),
        ]);
    }

    public function show(int $id): JsonResponse
    {
        return $this->json(['data' => $this->present($this->query()->findOrFail($id))]);
    }

    public function store(Request $request): JsonResponse
    {
        return $this->write($request, null);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        return $this->write($request, $this->query()->findOrFail($id));
    }

    private function write(Request $request, ?Model $record): JsonResponse
    {
        $input = $this->clean($request->isJson() ? $request->json()->all() : $request->request->all());
        $rules = $this->rules($record);

        foreach ($this->required() as $field) {
            $rules[$field] = [...($record ? ['sometimes'] : []), 'required', ...$rules[$field]];
        }

        $data = $this->validate($input, $rules, array_keys(static::fields()), 'Kolom ini tidak bisa diisi.');

        if (isset($data['custom'])) {
            $data['custom'] = $this->customValues($data['custom']);
        }

        // Baris workspace dikunci, supaya dua panggilan bersamaan tidak membuat data kembar.
        $saved = DB::transaction(function () use ($record, $data): Model {
            DB::table('workspaces')->where('id', app(CurrentWorkspace::class)->id())->lockForUpdate()->first();

            return $this->save($record, $data);
        });

        return $this->json(['data' => $this->present($this->query()->findOrFail($saved->getKey()))], $record ? 200 : 201);
    }

    /**
     * @param  array<string, mixed>  $input
     * @param  array<string, mixed>  $rules
     * @param  list<string>  $known
     * @return array<string, mixed>
     */
    private function validate(array $input, array $rules, array $known, string $unknownMessage): array
    {
        // Nama kolom ditulis apa adanya ("contact_id"), karena yang membaca adalah programmer.
        $validator = Validator::make($input, $rules, attributes: array_combine(array_keys($rules), array_keys($rules)));
        $errors = $validator->errors()->messages();

        // Salah ketik nama kolom atau saringan tidak boleh diam-diam diabaikan.
        foreach (array_diff(array_map(strval(...), array_keys($input)), $known) as $name) {
            $errors[$name] = [$unknownMessage];
        }

        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        return $validator->validated();
    }

    /** Karakter kendali dan teks rusak ditolak PostgreSQL. */
    private function clean(mixed $value): mixed
    {
        return match (true) {
            is_array($value) => array_map($this->clean(...), $value),
            is_string($value) => trim((string) preg_replace('/[^\P{Cc}\n\t]/u', ' ', str_replace("\r\n", "\n", mb_scrub($value)))),
            default => $value,
        };
    }

    private function cursor(string $encoded, bool $changes): Cursor
    {
        try {
            $cursor = Cursor::fromEncoded($encoded);

            if (is_int($cursor?->parameter('id')) && (! $changes || preg_match(self::MOMENT, (string) $cursor->parameter('updated_at')))) {
                return $cursor;
            }
        } catch (Throwable) {
            // Dianggap sama dengan penanda yang rusak.
        }

        throw ValidationException::withMessages(['cursor' => 'Penanda halamannya tidak dikenal. Pakai alamat "next" dari jawaban sebelumnya apa adanya.']);
    }

    /** @param array<string, mixed> $data */
    protected function json(array $data, int $status = 200): JsonResponse
    {
        return response()->json($data, $status, options: JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    protected function key(): ApiKey
    {
        return request()->attributes->get('api_key');
    }

    /** Data tentang seorang kontak mengikuti penanggung jawab kontaknya, supaya sales itu bisa melihatnya. */
    protected function ownerFor(?int $contactId): ?int
    {
        $owner = $contactId ? Contact::with('owner')->find($contactId)?->owner : null;

        return $owner?->roleIn($this->key()->workspace_id) ? $owner->getKey() : $this->key()->owner_id;
    }

    // Aturan yang dipakai bersama

    /** @param class-string<Model> $model */
    protected static function exists(string $model, string $label): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($model, $label): void {
            if (! is_numeric($value) || ! $model::whereKey((int) $value)->exists()) {
                $fail("{$label} dengan id ini tidak ditemukan.");
            }
        };
    }

    /** @return list<mixed> */
    protected static function member(): array
    {
        return ['integer', function (string $attribute, mixed $value, Closure $fail): void {
            if (! app(CurrentWorkspace::class)->get()->memberships()->where('user_id', (int) $value)->exists()) {
                $fail('Anggota dengan id ini tidak ditemukan. Lihat GET /members.');
            }
        }];
    }

    /** @return list<mixed> */
    protected static function phone(): array
    {
        return ['nullable', 'string', 'max:25', 'regex:/^[+]?[0-9\s().-]{6,25}$/'];
    }

    protected function momentRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if ($this->moment($value) === null) {
                $fail("{$attribute} harus berupa waktu ISO 8601, contoh: 2026-12-28T10:00:00+07:00.");
            }
        };
    }

    /** Tanpa zona waktu berarti waktu setempat. */
    protected function moment(mixed $value): ?CarbonImmutable
    {
        // Tanda + yang tidak disandikan di alamat terbaca sebagai spasi.
        $value = is_string($value) ? preg_replace('/ (\d{2}:?\d{2})$/', '+$1', $value, 1) : '';

        if (preg_match('/^\d{4}-\d{2}-\d{2}\+/', $value)) {
            $value = strtr($value, ['+' => ' ']);
        }

        try {
            return preg_match(self::MOMENT, $value) && checkdate((int) substr($value, 5, 2), (int) substr($value, 8, 2), (int) substr($value, 0, 4)) ? CarbonImmutable::parse($value, config('crm.timezone'))->utc()->startOfSecond() : null;
        } catch (Throwable) {
            return null;
        }
    }

    protected static function time(?CarbonInterface $time): ?string
    {
        return $time?->toImmutable()->timezone(config('crm.timezone'))->toIso8601String();
    }

    /** @param class-string<BackedEnum> $enum */
    protected static function choices(string $enum): string
    {
        return implode(', ', array_column($enum::cases(), 'value'));
    }

    /** @return array{string, list<mixed>, Closure} */
    protected static function idFilter(string $column, string $description): array
    {
        return [$description, ['integer'], fn (Builder $query, mixed $value) => $query->where($column, (int) $value)];
    }

    /**
     * @param  class-string<BackedEnum>  $enum
     * @return array{string, list<mixed>, Closure}
     */
    protected static function enumFilter(string $column, string $enum, string $description): array
    {
        return ["{$description}: ".self::choices($enum), [Rule::enum($enum)], fn (Builder $query, mixed $value) => $query->where($column, $value)];
    }

    // Kolom tambahan

    /** @return Collection<int, CustomField> */
    private function customFields(): Collection
    {
        return $this->customFields ??= static::ENTITY instanceof CustomFieldEntity ? CustomField::for(static::ENTITY) : new Collection;
    }

    /** Pilihan ditulis dengan namanya, ya/tidak sebagai true/false. */
    protected function presentCustom(Model $record): object
    {
        $values = $record->custom;

        return (object) $this->customFields()->mapWithKeys(function (CustomField $field) use ($values): array {
            $value = $values[$field->key()] ?? null;

            return [$field->key() => $value === null ? null : match ($field->type) {
                CustomFieldType::Select => $field->choices()[$value] ?? null,
                CustomFieldType::YesNo => $value === 'ya',
                default => $value,
            }];
        })->all();
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private function customValues(array $input): array
    {
        $fields = $this->customFields()->keyBy(fn (CustomField $field): string => $field->key());
        $values = $errors = [];

        foreach ($input as $key => $value) {
            $field = $fields->get($key);
            $values[$key] = $field && $value !== null && $value !== '' ? $this->customValue($field, $value) : null;

            if (! $field) {
                $errors["custom.{$key}"] = 'Kolom tambahan ini tidak ada. Lihat GET /custom-fields.';
            } elseif ($values[$key] === null && $value !== null && $value !== '') {
                $errors["custom.{$key}"] = "Isinya tidak cocok untuk kolom {$field->label}.";
            }
        }

        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        return $values;
    }

    private function customValue(CustomField $field, mixed $value): string|int|float|null
    {
        return match (true) {
            is_bool($value) => $field->type === CustomFieldType::YesNo ? ($value ? 'ya' : 'tidak') : null,
            // Angka JSON sudah pasti maksudnya, jadi tidak ditafsirkan sebagai "12.345" ribuan.
            is_int($value) || is_float($value) => match ($field->type) {
                CustomFieldType::Number => abs($value) <= Rupiah::MAX ? round($value, 2) + 0 : null,
                CustomFieldType::Money => $value >= 0 && $value <= Rupiah::MAX && fmod((float) $value, 1.0) === 0.0 ? (int) $value : null,
                default => $field->fromText((string) $value),
            },
            is_string($value) => $field->fromText($value),
            default => null,
        };
    }
}
