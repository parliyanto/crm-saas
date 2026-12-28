<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/** Kunci untuk sistem lain yang membaca atau mengisi data satu perusahaan lewat API. */
class ApiKey extends Model
{
    use BelongsToWorkspace;

    public const MAX = 10;

    protected $fillable = ['name', 'can_write', 'owner_id'];

    protected $attributes = ['can_write' => false, 'last_used_at' => null];

    protected $hidden = ['token_hash'];

    protected function casts(): array
    {
        return ['can_write' => 'boolean', 'last_used_at' => 'datetime'];
    }

    protected function workspaceReferences(): array
    {
        return ['owner_id' => 'memberships', 'created_by' => 'memberships'];
    }

    /** Penanggung jawab data baru yang dikirim tanpa owner_id. */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** Membuat kunci baru. Isinya hanya diketahui saat ini, karena yang disimpan hanya sidik jarinya. */
    public function issue(User $creator): string
    {
        $token = 'crm_'.Str::random(40);

        $this->forceFill([
            'token_hash' => self::hash($token),
            'token_hint' => substr($token, -4),
            'created_by' => $creator->getKey(),
        ])->save();

        return $token;
    }

    /** Dipanggil sebelum ada workspace aktif. */
    public static function findByToken(string $token): ?self
    {
        return self::withoutGlobalScopes()->with('workspace')->where('token_hash', self::hash($token))->first();
    }

    /** Dicatat paling sering sekali per 5 menit, supaya tidak menulis ke database di setiap panggilan. */
    public function recordUse(): void
    {
        if ($this->last_used_at === null || $this->last_used_at->lt(now()->subMinutes(5))) {
            self::withoutGlobalScopes()->whereKey($this->getKey())->toBase()->update(['last_used_at' => now()]);
        }
    }

    private static function hash(string $token): string
    {
        return hash('sha256', $token);
    }
}
