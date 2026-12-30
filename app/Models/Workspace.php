<?php

namespace App\Models;

use App\Enums\Role;
use App\Enums\StageType;
use App\Enums\TicketPriority;
use App\Models\Concerns\CanBeErased;
use App\Models\Concerns\HasSubscription;
use App\Support\CurrentWorkspace;
use App\Support\LocalTime;
use Database\Factories\WorkspaceFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class Workspace extends Model
{
    /** @use HasFactory<WorkspaceFactory> */
    use CanBeErased, HasFactory, HasSubscription;

    public const DEFAULT_STAGES = [
        ['Prospek Baru', StageType::Open, 10],
        ['Dihubungi', StageType::Open, 25],
        ['Penawaran', StageType::Open, 50],
        ['Negosiasi', StageType::Open, 75],
        ['Deal', StageType::Won, null],
        ['Gagal', StageType::Lost, null],
    ];

    protected $fillable = [
        'name', 'address', 'phone', 'email', 'tax_id', 'quote_tax_rate', 'quote_terms', 'payment_instructions',
    ];

    protected $attributes = ['quote_tax_rate' => 0, 'suspended_at' => null, 'plan_id' => null, 'active_until' => null, 'billing_notice' => null, 'ticket_hours' => null, 'discount_limit' => null, 'approve_off_catalog' => false, 'delete_after' => null, 'deletion_requested_by' => null, 'erased_at' => null, 'guide_hidden_at' => null];

    // Catatan pemilik jangan sampai terkirim ke browser pelanggan.
    protected $hidden = ['suspension_note', 'deletion_requested_by'];

    protected function casts(): array
    {
        return ['quote_tax_rate' => 'decimal:2', 'suspended_at' => 'datetime', 'active_until' => 'immutable_date', 'ticket_hours' => 'array', 'discount_limit' => 'decimal:2', 'approve_off_catalog' => 'boolean', 'delete_after' => 'datetime', 'erased_at' => 'datetime', 'guide_hidden_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::creating(function (self $workspace): void {
            $workspace->slug ??= self::uniqueSlug($workspace->name);
        });

        static::created(function (self $workspace): void {
            app(CurrentWorkspace::class)->run($workspace, function (): void {
                Pipeline::create(['name' => Pipeline::DEFAULT_NAME]);

                foreach (self::DEFAULT_STAGES as $position => [$name, $type, $probability]) {
                    Stage::create(compact('name', 'type', 'position', 'probability'));
                }
            });
        });
    }

    /** Membuat workspace baru dengan masa coba; pembuatnya menjadi admin. */
    public static function register(string $name, User $admin): self
    {
        return DB::transaction(function () use ($name, $admin): self {
            $workspace = new self(['name' => $name]);
            $workspace->setSubscription(null, LocalTime::today()->addDays(config('crm.trial_days')));
            $workspace->addMember($admin, Role::Admin);

            return $workspace;
        });
    }

    /** @return array<string, int> prioritas tiket => batas waktu dalam jam */
    public function ticketHours(): array
    {
        return collect(TicketPriority::cases())
            ->mapWithKeys(fn (TicketPriority $priority): array => [$priority->value => (int) ($this->ticket_hours[$priority->value] ?? $priority->defaultHours())])
            ->all();
    }

    public function isSuspended(): bool
    {
        return $this->suspended_at !== null;
    }

    /** Menutup akses semua anggota dan tautan publiknya. Datanya tidak dihapus. */
    public function suspend(?string $note = null): void
    {
        $this->forceFill(['suspended_at' => now(), 'suspension_note' => $note])->save();
    }

    public function reactivate(): void
    {
        $this->forceFill(['suspended_at' => null, 'suspension_note' => null])->save();
    }

    public function addMember(User $user, Role $role): void
    {
        $this->users()->syncWithoutDetaching([$user->getKey() => ['role' => $role->value]]);
        $user->unsetRelation('workspaces');
    }

    /**
     * Memasukkan orang yang menerima undangan. Mengembalikan false kalau ia sudah anggota; perannya tidak berubah.
     *
     * @param  bool  $reserved  kursi milik undangan email yang belum diterima ikut dianggap terisi
     */
    public function admit(User $user, Role $role, bool $reserved = false): bool
    {
        return DB::transaction(function () use ($user, $role, $reserved): bool {
            // Dikunci supaya dua orang yang bergabung bersamaan tidak melewati batas paket.
            $workspace = self::lockForUpdate()->findOrFail($this->getKey());
            $joining = ! $workspace->users()->whereKey($user->getKey())->exists();

            if ($joining) {
                abort_if($reserved ? ! $workspace->canInvite($user->email) : $workspace->isFull(), 409, 'Kuota pengguna perusahaan ini sudah penuh.');
                $this->addMember($user, $role);
            }

            Invitation::withoutGlobalScopes()
                ->where('workspace_id', $this->getKey())
                ->where('email', mb_strtolower($user->email))
                ->delete();

            return $joining;
        });
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'memberships')
            ->withPivot('role', 'last_active_at')
            ->withTimestamps();
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(Membership::class);
    }

    public function invitations(): HasMany
    {
        return $this->hasMany(Invitation::class);
    }

    public function companies(): HasMany
    {
        return $this->hasMany(Company::class);
    }

    public function contacts(): HasMany
    {
        return $this->hasMany(Contact::class);
    }

    public function tags(): HasMany
    {
        return $this->hasMany(Tag::class);
    }

    public function pipelines(): HasMany
    {
        return $this->hasMany(Pipeline::class);
    }

    public function stages(): HasMany
    {
        return $this->hasMany(Stage::class);
    }

    public function deals(): HasMany
    {
        return $this->hasMany(Deal::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    public function quotes(): HasMany
    {
        return $this->hasMany(Quote::class);
    }

    public function activities(): HasMany
    {
        return $this->hasMany(Activity::class);
    }

    public function tickets(): HasMany
    {
        return $this->hasMany(Ticket::class);
    }

    public function broadcasts(): HasMany
    {
        return $this->hasMany(Broadcast::class);
    }

    public function chats(): HasMany
    {
        return $this->hasMany(Chat::class);
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    private static function uniqueSlug(string $name): string
    {
        $base = Str::limit(Str::slug($name), 60, '') ?: 'workspace';
        // "new" dipakai halaman pendaftaran workspace.
        $slug = $base === 'new' ? 'new-1' : $base;

        while (self::where('slug', $slug)->exists()) {
            $slug = $base.'-'.Str::lower(Str::random(5));
        }

        return $slug;
    }
}
