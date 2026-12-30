<?php

namespace App\Models;

use App\Enums\Role;
use App\Models\Concerns\BelongsToWorkspace;
use App\Notifications\WorkspaceInvitation;
use App\Support\CurrentWorkspace;
use App\Support\TeamNotifier;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

class Invitation extends Model
{
    use BelongsToWorkspace;

    public const VALID_DAYS = 7;

    /** Per perusahaan. Tanpa batas ini, akun coba bisa dipakai untuk mengirim spam dari domain kita. */
    public const DAILY_LIMIT = 50;

    protected $fillable = ['email', 'role', 'message'];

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
            ->notify(new WorkspaceInvitation($this->workspace->name, $inviter->name, $this->role, $url, $inviter->email, $this->message));

        RateLimiter::hit(self::limiterKey($this->workspace_id), 86400);

        return $url;
    }

    /** Sisa email undangan yang boleh dikirim workspace aktif hari ini. */
    public static function remainingToday(): int
    {
        return RateLimiter::remaining(self::limiterKey(app(CurrentWorkspace::class)->id()), self::DAILY_LIMIT);
    }

    private static function limiterKey(int $workspaceId): string
    {
        return "invitations:{$workspaceId}";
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

        if ($this->workspace->admit($user, $this->role)) {
            TeamNotifier::joined($this->workspace, $user, $this->role, $this->invited_by);
        }

        return $this->workspace;
    }
}
