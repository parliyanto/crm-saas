<?php

namespace App\Models;

use App\Enums\ChangeEvent;
use App\Enums\HistorySubject;
use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Satu catatan di riwayat perubahan. Hanya ditulis oleh App\Support\ChangeLog, dan tidak pernah diubah pengguna. */
class RecordChange extends Model
{
    use BelongsToWorkspace;

    public const UPDATED_AT = null;

    protected $fillable = ['subject_type', 'subject_id', 'subject_name', 'event', 'user_id', 'source', 'diff'];

    protected function casts(): array
    {
        return [
            'subject_type' => HistorySubject::class,
            'subject_id' => 'integer',
            'event' => ChangeEvent::class,
            'diff' => 'array',
        ];
    }

    protected function workspaceReferences(): array
    {
        return ['user_id' => 'memberships'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Contoh: "Andi Admin", "Andi Admin, lewat Impor", atau "Otomatisasi". */
    public function actor(): string
    {
        return match (true) {
            $this->user !== null => $this->user->name.($this->source ? ", lewat {$this->source}" : ''),
            default => $this->source ?? 'Sistem',
        };
    }

    /** @return list<string> contoh: "Tahap: Prospek Baru → Negosiasi" */
    public function lines(int $limit = 80): array
    {
        $text = fn (?string $value): string => $value === null ? 'kosong' : str($value)->squish()->limit($limit)->toString();

        return array_values(array_map(
            fn (array $change): string => "{$change['label']}: {$text($change['from'])} → {$text($change['to'])}",
            $this->diff ?? [],
        ));
    }
}
