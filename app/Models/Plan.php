<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Paket langganan yang dijual pemilik CRM. Berlaku untuk semua workspace. */
class Plan extends Model
{
    protected $fillable = ['name', 'description', 'price', 'max_users', 'is_active'];

    protected $attributes = ['is_active' => true];

    protected function casts(): array
    {
        return ['price' => 'integer', 'max_users' => 'integer', 'is_active' => 'boolean'];
    }

    public function workspaces(): HasMany
    {
        return $this->hasMany(Workspace::class);
    }

    #[Scope]
    protected function offered(Builder $query): void
    {
        $query->where('is_active', true)->orderBy('price')->orderBy('id');
    }

    public function userLimitLabel(): string
    {
        return $this->max_users === null ? 'Pengguna tanpa batas' : "Sampai {$this->max_users} pengguna";
    }

    /** Yang pernah dipakai cukup berhenti ditawarkan, supaya riwayat pembayarannya utuh. */
    public function isUsed(): bool
    {
        return $this->workspaces()->exists()
            || Payment::withoutGlobalScopes()
                ->where(fn (Builder $query) => $query->where('plan_id', $this->getKey())->orWhere('previous_plan_id', $this->getKey()))
                ->exists()
            || PaymentOrder::withoutGlobalScopes()->where('plan_id', $this->getKey())->exists();
    }
}
