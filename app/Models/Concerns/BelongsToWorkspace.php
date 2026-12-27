<?php

namespace App\Models\Concerns;

use App\Exceptions\WorkspaceViolation;
use App\Models\Scopes\WorkspaceScope;
use App\Models\Workspace;
use App\Support\CurrentWorkspace;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

/**
 * Wajib dipakai semua model yang tabelnya punya kolom workspace_id.
 * (Dijaga oleh tests/Feature/WorkspaceIsolationTest.)
 */
trait BelongsToWorkspace
{
    public static function bootBelongsToWorkspace(): void
    {
        static::addGlobalScope(new WorkspaceScope);

        static::saving(function (self $model): void {
            $current = app(CurrentWorkspace::class)->id();

            if (! $model->exists) {
                $model->workspace_id ??= $current;
            }

            if ($model->workspace_id === null) {
                throw new WorkspaceViolation(static::class.' disimpan tanpa workspace.');
            }

            if ($model->exists && $model->isDirty('workspace_id')) {
                throw new WorkspaceViolation(static::class.' tidak boleh dipindah ke workspace lain.');
            }

            if ($current !== null && (int) $model->workspace_id !== $current) {
                throw new WorkspaceViolation(static::class.' milik workspace lain.');
            }

            $model->guardWorkspaceReferences();
        });
    }

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    /**
     * Kolom foreign key ke data lain yang harus berada di workspace yang sama.
     *
     * @return array<string, string> kolom => nama tabel
     */
    protected function workspaceReferences(): array
    {
        return [];
    }

    private function guardWorkspaceReferences(): void
    {
        foreach ($this->workspaceReferences() as $column => $table) {
            $value = $this->getAttribute($column);

            if ($value === null || ! $this->isDirty($column)) {
                continue;
            }

            // Untuk user, yang dicek adalah keanggotaannya di workspace.
            $key = $table === 'memberships' ? 'user_id' : 'id';

            $valid = DB::table($table)
                ->where($key, $value)
                ->where('workspace_id', $this->workspace_id)
                ->exists();

            if (! $valid) {
                throw new WorkspaceViolation(static::class.".{$column} merujuk data di luar workspace.");
            }
        }
    }
}
