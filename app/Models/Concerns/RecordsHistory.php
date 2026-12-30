<?php

namespace App\Models\Concerns;

use App\Enums\ChangeEvent;
use App\Enums\HistorySubject;
use App\Models\CustomField;
use App\Models\RecordChange;
use App\Models\Stage;
use App\Models\User;
use App\Support\ChangeLog;
use App\Support\QuoteTotals;
use App\Support\Rupiah;
use DateTimeInterface;
use Filament\Support\Contracts\HasLabel;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/**
 * Data yang perubahannya dicatat di riwayat. Kolom yang dicatat ada di konstanta HISTORY (kolom => labelnya);
 * kolom baru di form harus ditambahkan ke sana. Query massal tidak lewat sini, jadi harus melapor sendiri ke ChangeLog.
 */
trait RecordsHistory
{
    abstract public function historyName(): string;

    public static function bootRecordsHistory(): void
    {
        static::created(fn (self $model) => ChangeLog::event($model, ChangeEvent::Created));
        static::updated(fn (self $model) => ChangeLog::changed($model, $model->historyDiff()));
        static::deleted(fn (self $model) => ChangeLog::event($model, ChangeEvent::Deleted));

        if (method_exists(static::class, 'restored')) {
            static::restored(fn (self $model) => ChangeLog::event($model, ChangeEvent::Restored));
        }
    }

    public function history(): HasMany
    {
        return $this->hasMany(RecordChange::class, 'subject_id')->where('subject_type', HistorySubject::of(static::class));
    }

    /** @return array<string, array{label: string, from: ?string, to: ?string}> */
    private function historyDiff(): array
    {
        $diff = [];

        foreach (static::HISTORY as $field => $label) {
            if (! $this->wasChanged($field)) {
                continue;
            }

            $from = $this->historyText($field, $this->getOriginal($field));
            $to = $this->historyText($field, $this->getAttribute($field));

            // Dua orang bisa bernama sama, jadi untuk rujukan yang dibandingkan id-nya, bukan namanya.
            if ($from !== $to || ($from !== null && isset($this->workspaceReferences()[$field]))) {
                $diff[$field] = compact('label', 'from', 'to');
            }
        }

        return $this->wasChanged('custom') ? [...$diff, ...$this->customDiff()] : $diff;
    }

    /** @return array<string, array{label: string, from: ?string, to: ?string}> */
    private function customDiff(): array
    {
        $old = json_decode($this->getRawOriginal('custom') ?? '[]', true);
        $new = $this->custom;
        $keys = array_filter(array_keys([...$old, ...$new]), fn (string $key): bool => ($old[$key] ?? null) !== ($new[$key] ?? null));

        return CustomField::whereKey(array_map(fn (string $key): int => (int) substr($key, 1), $keys))->orderBy('position')->get()
            ->mapWithKeys(fn (CustomField $field): array => [$field->key() => [
                'label' => $field->label,
                'from' => $field->display($old[$field->key()] ?? null),
                'to' => $field->display($new[$field->key()] ?? null),
            ]])->all();
    }

    /** Teks seperti yang dilihat pengguna saat itu, supaya riwayat tetap terbaca setelah tahap atau anggotanya tidak ada lagi. */
    private function historyText(string $field, mixed $value): ?string
    {
        $table = $this->workspaceReferences()[$field] ?? null;

        return match (true) {
            $value === null || $value === '' => null,
            $table === 'stages' => Stage::labels()[$value] ?? null,
            $table === 'memberships' => User::whereKey($value)->value('name'),
            $table !== null => DB::table($table)->where('id', $value)->value($table === 'deals' ? 'title' : 'name'),
            $value instanceof HasLabel => $value->getLabel(),
            $value instanceof DateTimeInterface => $this->getCasts()[$field] === 'date'
                ? $value->translatedFormat('j M Y')
                : $value->copy()->timezone(config('crm.timezone'))->translatedFormat('j M Y H.i'),
            $field === 'tax_rate' => QuoteTotals::percentText($value),
            // Semua kolom angka bulat yang dicatat berisi rupiah.
            is_int($value) => Rupiah::format($value),
            default => (string) $value,
        };
    }
}
