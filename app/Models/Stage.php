<?php

namespace App\Models;

use App\Enums\StageType;
use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Stage extends Model
{
    use BelongsToWorkspace;

    protected $fillable = ['name', 'type', 'position'];

    protected function casts(): array
    {
        return ['type' => StageType::class];
    }

    public function deals(): HasMany
    {
        return $this->hasMany(Deal::class);
    }

    /** Alasan tahap ini tidak bisa dihapus, atau null kalau boleh. */
    public function deletionBlocker(): ?string
    {
        if ($this->deals()->withTrashed()->exists()) {
            return 'Masih ada deal di tahap ini (termasuk yang sudah dihapus). Pindahkan dulu.';
        }

        if (self::where('type', $this->type)->count() <= 1) {
            return "Minimal harus ada satu tahap berjenis \"{$this->type->getLabel()}\".";
        }

        if (Automation::where('stage_id', $this->id)->orWhere('target_stage_id', $this->id)->exists()) {
            return 'Tahap ini dipakai di Otomatisasi. Ubah atau hapus aturannya dulu.';
        }

        return null;
    }
}
