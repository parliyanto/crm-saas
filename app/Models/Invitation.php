<?php

namespace App\Models;

use App\Enums\Role;
use App\Models\Concerns\BelongsToWorkspace;
use App\Notifications\WorkspaceInvitation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

class Invitation extends Model
{
    use BelongsToWorkspace;

    public const VALID_DAYS = 7;

    protected $fillable = ['email', 'role'];

    protected $hidden = ['token_hash'];

    protected function casts(): array
    {
        return ['role' => Role::class, 'expires_at' => 'datetime'];
    }

    protected function email(): Attribute
    {
        return Attribute::set(fn (string $value) => mb_strtolower(trim($value)));
    }

    public function inviter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invited_by');
    }

    /**
     * Mengirim (ulang) undangan. Yang disimpan hanya hash token, dan setiap
     * pengiriman ulang membuat tautan sebelumnya tidak berlaku.
     */
    public function send(User $inviter): string
    {
        $token = Str::random(48);

        $this->token_hash = hash('sha256', $token);
        $this->expires_at = now()->addDays(self::VALID_DAYS);
        $this->invited_by = $inviter->getKey();
        $this->save();

        $url = route('invitations.show', $token);

        Notification::route('mail', $this->email)
            ->notify(new WorkspaceInvitation($this->workspace->name, $inviter->name, $this->role, $url));

        return $url;
    }

    /** Dibuka dari tautan email, jadi belum ada workspace aktif. */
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

    public function isFor(User $user): bool
    {
        return $this->email === mb_strtolower($user->email);
    }

    public function accept(User $user): Workspace
    {
        abort_unless($this->isFor($user), 403);

        return DB::transaction(function () use ($user): Workspace {
            // Yang sudah jadi anggota tidak berubah perannya lewat undangan lama.
            if ($user->roleIn($this->workspace) === null) {
                // Dikunci supaya dua orang yang bergabung bersamaan tidak melewati batas paket.
                $workspace = Workspace::lockForUpdate()->findOrFail($this->workspace_id);
                abort_if($workspace->isFull(), 409, 'Kuota pengguna perusahaan ini sudah penuh.');
                $this->workspace->addMember($user, $this->role);
            }

            self::withoutGlobalScopes()->whereKey($this->getKey())->delete();

            return $this->workspace;
        });
    }
}
