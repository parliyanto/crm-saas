<?php

namespace App\Models;

use App\Enums\Role;
use App\Support\CurrentWorkspace;
use Database\Factories\UserFactory;
use Filament\Auth\MultiFactor\App\Concerns\InteractsWithAppAuthentication;
use Filament\Auth\MultiFactor\App\Concerns\InteractsWithAppAuthenticationRecovery;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthentication;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthenticationRecovery;
use Filament\Models\Contracts\FilamentUser;
use Filament\Models\Contracts\HasTenants;
use Filament\Panel;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class User extends Authenticatable implements FilamentUser, HasAppAuthentication, HasAppAuthenticationRecovery, HasTenants, MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, InteractsWithAppAuthentication, InteractsWithAppAuthenticationRecovery, Notifiable;

    protected $fillable = [
        'name',
        'email',
        'password',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    // Hanya diubah lewat perintah crm:owner di server, jadi tidak ada di $fillable.
    protected $attributes = [
        'is_platform_owner' => false,
        'app_authentication_secret' => null,
        'app_authentication_recovery_codes' => null,
        'terms_version' => null,
        'terms_accepted_at' => null,
    ];

    protected function casts(): array
    {
        return [
            'is_platform_owner' => 'boolean',
            'email_verified_at' => 'datetime',
            'terms_accepted_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $user): void {
            $user->email = mb_strtolower(trim($user->email));
        });
    }

    public function workspaces(): BelongsToMany
    {
        return $this->belongsToMany(Workspace::class, 'memberships')
            ->withPivot('role', 'last_active_at')
            ->withTimestamps();
    }

    public function roleIn(Workspace|int|null $workspace): ?Role
    {
        $id = $workspace instanceof Workspace ? $workspace->getKey() : $workspace;

        if ($id === null) {
            return null;
        }

        // Relasi di-cache pada objek user, jadi hanya satu query per request.
        $role = $this->workspaces->firstWhere('id', $id)?->pivot->role;

        return $role === null ? null : Role::from($role);
    }

    public function currentRole(): ?Role
    {
        return $this->roleIn(app(CurrentWorkspace::class)->id());
    }

    /** Dicatat paling sering sekali per 10 menit, supaya tidak menulis ke database di setiap halaman. */
    public function recordActivityIn(Workspace $workspace): void
    {
        $lastActive = $this->workspaces->firstWhere('id', $workspace->getKey())?->pivot->last_active_at;

        if ($lastActive !== null && now()->subMinutes(10)->lt($lastActive)) {
            return;
        }

        Membership::withoutGlobalScopes()
            ->where('workspace_id', $workspace->getKey())
            ->where('user_id', $this->getKey())
            ->toBase()
            ->update(['last_active_at' => now()]);
    }

    /** Alasan akun ini belum bisa dihapus pemiliknya, atau null. */
    public function deletionObstacle(): ?string
    {
        if ($this->is_platform_owner) {
            return 'Akun pemilik CRM tidak bisa dihapus dari sini.';
        }

        $names = $this->workspaces()->pluck('workspaces.name');

        return $names->isEmpty()
            ? null
            : 'Anda masih menjadi anggota '.$names->join(', ', ' dan ').'. Minta adminnya mengeluarkan Anda dulu, supaya data yang Anda pegang dialihkan ke rekan lain. Kalau Anda satu-satunya admin, hapus dulu perusahaannya di Profil perusahaan; akun Anda bisa dihapus setelah masa tunggunya selesai.';
    }

    public function eraseAccount(): void
    {
        DB::transaction(function (): void {
            DB::table('sessions')->where('user_id', $this->getKey())->delete();
            DB::table('password_reset_tokens')->where('email', $this->email)->delete();
            Invitation::withoutGlobalScopes()->where('email', $this->email)->delete();
            $this->notifications()->delete();
            $this->delete();
        });
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return match ($panel->getId()) {
            'app' => true,
            'owner' => $this->is_platform_owner,
            default => false,
        };
    }

    public function getTenants(Panel $panel): Collection
    {
        // Yang pertama dibuka otomatis setelah login, jadi yang aksesnya tertutup ditaruh di belakang.
        return $this->workspaces->sortBy(fn (Workspace $workspace): bool => $workspace->isBlocked())->values();
    }

    public function canAccessTenant(Model $tenant): bool
    {
        return $tenant instanceof Workspace && $this->roleIn($tenant) !== null;
    }
}
