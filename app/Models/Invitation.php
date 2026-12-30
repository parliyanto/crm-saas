<?php

namespace App\Models;

use App\Enums\Role;
use App\Models\Concerns\BelongsToWorkspace;
use App\Notifications\WorkspaceInvitation;
use App\Support\CurrentWorkspace;
use App\Support\TeamNotifier;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

class Invitation extends Model
{
    use BelongsToWorkspace;

    public const VALID_DAYS = 7;

    /** Pengingat pertama dikirim saat masa berlakunya tinggal segini. */
    private const FIRST_REMINDER_HOURS = (self::VALID_DAYS - 3) * 24;

    /** Yang terakhir. Pengingat hanya dikirim pukul 08.00-20.00, jadi 36 jam menyisakan minimal sekitar sehari. */
    private const LAST_REMINDER_HOURS = 36;

    /** Per perusahaan. Tanpa batas ini, akun coba bisa dipakai untuk mengirim spam dari domain kita. */
    public const DAILY_LIMIT = 50;

    protected $fillable = ['email', 'role', 'message'];

    protected $hidden = ['token', 'token_hash'];

    protected function casts(): array
    {
        return ['role' => Role::class, 'token' => 'encrypted', 'expires_at' => 'datetime', 'reminders_sent' => 'integer'];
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
     * Mengirim (ulang) undangan. Setiap pengiriman ulang membuat tautan sebelumnya
     * tidak berlaku, dan hitungan pengingatnya mulai lagi.
     */
    public function send(User $inviter): string
    {
        $token = Str::random(48);

        $this->token = $token;
        $this->token_hash = hash('sha256', $token);
        $this->reminders_sent = 0;
        $this->expires_at = now()->addDays(self::VALID_DAYS);
        $this->invited_by = $inviter->getKey();
        $this->save();

        $url = route('invitations.show', $token);

        Notification::route('mail', $this->email)
            ->notify(new WorkspaceInvitation($this->workspace->name, $inviter->name, $this->role, $url, $inviter->email, $this->message));

        RateLimiter::hit(self::limiterKey($this->workspace_id), 86400);

        return $url;
    }

    /** Yang sudah waktunya diingatkan. Undangan dari sebelum tokennya disimpan dilewati. */
    #[Scope]
    protected function needsReminder(Builder $query): void
    {
        $query->whereNotNull('token')
            ->where('expires_at', '>', now())
            ->where(fn (Builder $query) => $query
                ->where(fn (Builder $query) => $query->where('reminders_sent', 0)->where('expires_at', '<', now()->addHours(self::FIRST_REMINDER_HOURS)))
                ->orWhere(fn (Builder $query) => $query->where('reminders_sent', 1)->where('expires_at', '<', now()->addHours(self::LAST_REMINDER_HOURS))));
    }

    /** Mengingatkan dengan tautan yang sama. Mengembalikan false kalau sudah didahului proses lain. */
    public function remind(): bool
    {
        return DB::transaction(function (): bool {
            $isLast = $this->expires_at->lt(now()->addHours(self::LAST_REMINDER_HOURS));

            // Ditandai lebih dulu, supaya dua proses bersamaan tidak mengirim dobel. Kalau yang pertama
            // terlewat (misalnya server mati), langsung dihitung sebagai yang terakhir.
            $claimed = self::whereKey($this->getKey())
                ->where('reminders_sent', $this->reminders_sent)
                ->where('token_hash', $this->token_hash)
                ->toBase()
                ->update(['reminders_sent' => $isLast ? 2 : 1]);

            if (! $claimed) {
                return false;
            }

            // Pengundang yang sudah keluar dari tim tidak disebut lagi.
            $inviter = $this->inviter?->roleIn($this->workspace) ? $this->inviter : null;

            Notification::route('mail', $this->email)->notify(new WorkspaceInvitation(
                $this->workspace->name,
                $inviter?->name,
                $this->role,
                route('invitations.show', $this->token),
                $inviter?->email,
                $inviter ? $this->message : null,
                reminderUntil: $this->expires_at->timezone(config('crm.timezone'))->translatedFormat('l, j F Y, H.i').' WIB',
            ));

            return true;
        });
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
