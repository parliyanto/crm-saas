<?php

namespace App\Models;

use App\Enums\Role;
use App\Models\Concerns\BelongsToWorkspace;
use App\Support\TeamNotifier;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Tautan yang bisa dibagikan ke grup kantor: siapa pun yang memegangnya bisa bergabung.
 * Karena itu perannya tidak pernah admin, dan tautannya mati saat ada anggota yang dikeluarkan.
 */
class InviteLink extends Model
{
    use BelongsToWorkspace;

    public const VALID_DAYS = 30;

    protected $fillable = ['role'];

    protected $hidden = ['token', 'token_hash'];

    protected function casts(): array
    {
        return ['role' => Role::class, 'token' => 'encrypted', 'expires_at' => 'datetime'];
    }

    /** @return array<string, string> */
    public static function roles(): array
    {
        return [Role::Sales->value => Role::Sales->getLabel(), Role::Manager->value => Role::Manager->getLabel()];
    }

    public static function current(): ?self
    {
        return self::where('expires_at', '>', now())->first();
    }

    /** Membuat tautan baru untuk workspace aktif. Tautan sebelumnya langsung mati. */
    public static function issue(User $creator, Role $role): self
    {
        if ($role === Role::Admin) {
            throw new InvalidArgumentException('Tautan undangan tidak boleh memberi peran admin.');
        }

        $token = Str::random(48);
        $link = self::firstOrNew();
        $link->forceFill([
            'role' => $role,
            'token' => $token,
            'token_hash' => hash('sha256', $token),
            'expires_at' => now()->addDays(self::VALID_DAYS),
            'created_by' => $creator->getKey(),
        ])->save();

        return $link;
    }

    /** Dibuka dari tautan, jadi belum ada workspace aktif. */
    public static function findValid(?string $token): ?self
    {
        if (blank($token)) {
            return null;
        }

        return self::withoutGlobalScopes()
            ->with('workspace')
            ->where('token_hash', hash('sha256', $token))
            ->where('expires_at', '>', now())
            ->whereHas('workspace', fn (Builder $query) => $query->accessible())
            ->first();
    }

    public function url(): string
    {
        return route('invite-links.show', $this->token);
    }

    public function join(User $user): Workspace
    {
        if ($this->workspace->admit($user, $this->role, reserved: true)) {
            TeamNotifier::joined($this->workspace, $user, $this->role, $this->created_by);
        }

        return $this->workspace;
    }
}
