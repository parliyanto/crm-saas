<?php

namespace App\Models\Scopes;

use App\Support\CurrentWorkspace;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

class WorkspaceScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $id = app(CurrentWorkspace::class)->id();

        // Tanpa workspace aktif, hasilnya kosong: lupa mengisi konteks
        // tidak boleh berujung pada bocornya data semua perusahaan.
        $id === null
            ? $builder->whereRaw('1 = 0')
            : $builder->where($model->qualifyColumn('workspace_id'), $id);
    }
}
