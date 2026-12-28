<?php

namespace App\Support;

use App\Enums\ChangeEvent;
use App\Enums\HistorySubject;
use App\Models\RecordChange;
use App\Models\User;
use ArrayObject;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use WeakMap;

/** Satu-satunya penulis riwayat perubahan. Dipanggil otomatis oleh model yang memakai RecordsHistory. */
class ChangeLog
{
    private ?string $source = null;

    private bool $isAutomatic = false;

    /** @var WeakMap<object, ArrayObject<string, array{id: int, event: ChangeEvent, source: ?string}>> catatan terakhir tiap data, per permintaan */
    private WeakMap $written;

    public function __construct()
    {
        $this->written = new WeakMap;
    }

    /**
     * Menandai semua perubahan di dalam $callback dengan asalnya, misalnya "Impor".
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @param  bool  $isAutomatic  dikerjakan sistem, walau dipicu oleh tindakan pengguna yang sedang masuk
     * @return T
     */
    public static function as(string $source, callable $callback, bool $isAutomatic = false): mixed
    {
        $log = app(self::class);
        [$previousSource, $previousAutomatic] = [$log->source, $log->isAutomatic];
        [$log->source, $log->isAutomatic] = [Str::limit($source, 97), $isAutomatic];

        try {
            return $callback();
        } finally {
            [$log->source, $log->isAutomatic] = [$previousSource, $previousAutomatic];
        }
    }

    public static function event(Model $subject, ChangeEvent $event): void
    {
        app(self::class)->write($subject, $event, []);
    }

    /** @param array<string, array{label: string, from: ?string, to: ?string}> $diff */
    public static function changed(Model $subject, array $diff): void
    {
        if ($diff !== [] && ! app(self::class)->merge($subject, $diff)) {
            app(self::class)->write($subject, ChangeEvent::Updated, $diff);
        }
    }

    /**
     * Perubahan pada bagian dari sebuah data, misalnya barang di penawaran atau tag di kontak.
     * Isi awal yang tersimpan bersama data barunya tidak dicatat sebagai perubahan.
     *
     * @param  class-string<Model>  $model
     */
    public static function part(string $model, int $id, string $key, string $label, ?string $from, ?string $to): void
    {
        $log = app(self::class);
        $last = $log->last($model, $id);

        if ($from === $to || ($last && $last['event'] === ChangeEvent::Created)) {
            return;
        }

        $subject = $model::withTrashed()->find($id);

        if ($subject) {
            self::changed($subject, [$key => compact('label', 'from', 'to')]);
        }
    }

    /**
     * Untuk pemindahan massal, yang tidak menjalankan kejadian model. Dipanggil sebelum datanya dipindah.
     *
     * @param  class-string<Model>  $model
     */
    public static function transferring(string $model, User $from, User $to): void
    {
        $log = app(self::class);
        $shared = [
            'workspace_id' => app(CurrentWorkspace::class)->id(),
            'subject_type' => HistorySubject::of($model)->value,
            'event' => ChangeEvent::Updated->value,
            'user_id' => $log->userId(app(CurrentWorkspace::class)->id()),
            'source' => $log->source,
            'diff' => json_encode(['owner_id' => ['label' => 'Penanggung jawab', 'from' => $from->name, 'to' => $to->name]], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            'created_at' => now(),
        ];

        $model::withTrashed()->where('owner_id', $from->getKey())->chunkById(500, fn ($records) => DB::table('record_changes')->insert(
            $records->map(fn (Model $record): array => [...$shared, 'subject_id' => $record->getKey(), 'subject_name' => Str::limit($record->historyName(), 250)])->all(),
        ));
    }

    /** @param array<string, mixed> $diff */
    private function write(Model $subject, ChangeEvent $event, array $diff): void
    {
        $change = new RecordChange([
            'subject_type' => HistorySubject::of($subject::class),
            'subject_id' => $subject->getKey(),
            'subject_name' => Str::limit($subject->historyName(), 250),
            'event' => $event,
            'user_id' => $this->userId($subject->workspace_id),
            'source' => $this->source,
            'diff' => $diff ?: null,
        ]);
        $change->workspace_id = $subject->workspace_id;
        $change->save();

        $this->remember($subject::class, $subject->getKey(), ['id' => $change->id, 'event' => $event, 'source' => $this->source]);
    }

    /**
     * Satu kali simpan bisa mengubah beberapa bagian, misalnya tiga barang dan diskonnya. Semuanya menjadi satu catatan.
     *
     * @param  array<string, mixed>  $diff
     */
    private function merge(Model $subject, array $diff): bool
    {
        $last = $this->last($subject::class, $subject->getKey());

        if (! $last || $last['event'] !== ChangeEvent::Updated || $last['source'] !== $this->source) {
            return false;
        }

        // Dibaca ulang, karena catatan atau tambahannya bisa ikut batal bersama transaksinya.
        $entry = RecordChange::withoutGlobalScopes()->find($last['id']);

        if (! $entry) {
            return false;
        }

        $merged = $entry->diff;

        foreach ($diff as $field => $change) {
            $merged[$field] = [...$change, 'from' => array_key_exists($field, $merged) ? $merged[$field]['from'] : $change['from']];
        }

        $merged = array_filter($merged, fn (array $change): bool => $change['from'] !== $change['to']);
        $merged ? $entry->update(['subject_name' => Str::limit($subject->historyName(), 250), 'diff' => $merged]) : $entry->delete();

        return true;
    }

    /** @return array{id: int, event: ChangeEvent, source: ?string}|null */
    private function last(string $model, int $id): ?array
    {
        return $this->written[request()]["{$model}:{$id}"] ?? null;
    }

    /** @param array{id: int, event: ChangeEvent, source: ?string} $entry */
    private function remember(string $model, int $id, array $entry): void
    {
        $this->written[request()] ??= new ArrayObject;
        $this->written[request()]["{$model}:{$id}"] = $entry;
    }

    /** Pemilik CRM atau pekerjaan otomatis bukan anggota perusahaan, jadi dicatat tanpa nama. */
    private function userId(?int $workspaceId): ?int
    {
        $user = $this->isAutomatic ? null : auth()->user();

        return $user?->roleIn($workspaceId) ? $user->getKey() : null;
    }
}
