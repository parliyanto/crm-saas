<?php

namespace App\Models;

use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Models\Concerns\BelongsToWorkspace;
use App\Models\Concerns\HasCustomFields;
use App\Models\Concerns\HasOwner;
use App\Models\Concerns\RecordsHistory;
use App\Support\CurrentWorkspace;
use App\Support\TicketNotifier;
use Carbon\CarbonImmutable;
use Database\Factories\TicketFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;

/** Keluhan atau permintaan pelanggan yang harus diselesaikan sebelum batas waktunya. */
class Ticket extends Model
{
    /** @use HasFactory<TicketFactory> */
    use BelongsToWorkspace, HasCustomFields, HasFactory, HasOwner, RecordsHistory, SoftDeletes;

    protected const HISTORY = [
        'subject' => 'Masalah', 'description' => 'Penjelasan', 'contact_id' => 'Kontak', 'owner_id' => 'Penanggung jawab', 'priority' => 'Prioritas',
        'status' => 'Status', 'due_at' => 'Batas waktu', 'resolution' => 'Penyelesaian',
    ];

    protected $fillable = ['contact_id', 'owner_id', 'subject', 'description', 'priority', 'status', 'due_at', 'resolution', 'custom'];

    protected $attributes = ['priority' => 'normal', 'status' => 'open', 'waiting_since' => null, 'resolved_at' => null];

    protected function casts(): array
    {
        return [
            'priority' => TicketPriority::class,
            'status' => TicketStatus::class,
            'due_at' => 'immutable_datetime',
            'waiting_since' => 'immutable_datetime',
            'resolved_at' => 'immutable_datetime',
            'reminded_at' => 'immutable_datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $ticket): void {
            $ticket->due_at ??= self::deadline($ticket->priority);
            $ticket->assignNumber();
        });

        static::saving(function (self $ticket): void {
            if ($ticket->isDirty('status')) {
                $ticket->followStatus();
            }

            // Batas waktu baru berarti perlu diingatkan lagi.
            if ($ticket->exists && $ticket->isDirty('due_at')) {
                $ticket->reminded_at = null;
            }
        });

        static::created(function (self $ticket): void {
            $ticket->log('Tiket dibuat');
            TicketNotifier::assigned($ticket);
        });

        static::updated(fn (self $ticket) => $ticket->logChanges());
    }

    protected function workspaceReferences(): array
    {
        return ['contact_id' => 'contacts', 'owner_id' => 'memberships'];
    }

    /** Batas waktu untuk prioritas ini, dihitung dari sekarang. */
    public static function deadline(TicketPriority $priority): CarbonImmutable
    {
        return CarbonImmutable::now()->addHours(app(CurrentWorkspace::class)->get()->ticketHours()[$priority->value]);
    }

    // Tiket lama tetap harus terbaca walau kontaknya sudah dihapus.
    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class)->withTrashed();
    }

    public function notes(): HasMany
    {
        return $this->hasMany(TicketNote::class);
    }

    /** Sales melihat tiket yang ditanganinya, ditambah tiket dari kontak miliknya. */
    #[Scope]
    protected function visibleTo(Builder $query, User $user): void
    {
        if ($user->currentRole()?->managesAllRecords()) {
            return;
        }

        $query->where(fn (Builder $query) => $query
            ->where($this->qualifyColumn('owner_id'), $user->getKey())
            ->orWhereHas('contact', fn (Builder $query) => $query->where('owner_id', $user->getKey())));
    }

    /** Yang harus dikerjakan tim. */
    #[Scope]
    protected function active(Builder $query): void
    {
        $query->whereIn($this->qualifyColumn('status'), TicketStatus::ACTIVE);
    }

    /** Belum selesai, termasuk yang menunggu pelanggan. */
    #[Scope]
    protected function unresolved(Builder $query): void
    {
        $query->where($this->qualifyColumn('status'), '!=', TicketStatus::Done);
    }

    #[Scope]
    protected function overdue(Builder $query): void
    {
        $query->active()->where($this->qualifyColumn('due_at'), '<', now());
    }

    public function historyName(): string
    {
        return "{$this->code()} {$this->subject}";
    }

    public function code(): string
    {
        return "T-{$this->number}";
    }

    public function isOverdue(): bool
    {
        return $this->status->isActive() && $this->due_at->isPast();
    }

    public function resolve(?string $resolution): void
    {
        $this->update(['status' => TicketStatus::Done, 'resolution' => $resolution]);
    }

    public function log(string $event): void
    {
        $this->notes()->create(['body' => $event, 'is_event' => true, 'user_id' => $this->actorId()]);
    }

    /** Dipanggil saat pelanggan mengirim pesan WhatsApp. Tiket yang menunggunya kembali dikerjakan. */
    public static function customerReplied(Contact $contact): void
    {
        self::where('contact_id', $contact->getKey())->where('status', TicketStatus::Waiting)->with(['owner.workspaces', 'contact'])->get()
            ->each(function (self $ticket): void {
                $ticket->log('Pelanggan membalas di WhatsApp');
                $ticket->update(['status' => TicketStatus::Progress]);

                // Penanggung jawab kontak sudah mendapat pemberitahuan chat.
                if ($ticket->owner_id !== $ticket->contact->owner_id) {
                    TicketNotifier::replied($ticket);
                }
            });
    }

    /** Menyesuaikan waktu dengan status barunya. */
    private function followStatus(): void
    {
        $now = CarbonImmutable::now();

        if ($this->status === TicketStatus::Waiting) {
            $this->waiting_since = $now;
        } elseif ($this->waiting_since) {
            if (! $this->isDirty('due_at')) {
                $this->due_at = $this->due_at->addSeconds((int) $this->waiting_since->diffInSeconds($now, true));
            }

            $this->waiting_since = null;
        }

        if ($this->status === TicketStatus::Done) {
            $this->resolved_at = $now;

            return;
        }

        // Dibuka lagi setelah selesai: batas waktu yang sudah lewat tidak adil dipakai lagi.
        if ($this->resolved_at && ! $this->isDirty('due_at') && $this->due_at->isPast()) {
            $this->due_at = self::deadline($this->priority);
        }

        $this->resolved_at = null;
    }

    private function logChanges(): void
    {
        if ($this->wasChanged('status')) {
            $this->log("Status: {$this->status->getLabel()}");
        }

        if ($this->wasChanged('priority')) {
            $this->log("Prioritas: {$this->priority->getLabel()}");
        }

        if ($this->wasChanged('due_at') && ! $this->wasChanged('status')) {
            $this->log('Batas waktu: '.$this->due_at->timezone(config('crm.timezone'))->translatedFormat('j M Y H.i'));
        }

        if ($this->wasChanged('owner_id')) {
            $this->unsetRelation('owner');
            $this->log('Penanggung jawab: '.($this->owner?->name ?? 'belum ada'));
            TicketNotifier::assigned($this);
        }
    }

    /** Pemilik CRM atau pekerjaan otomatis bukan anggota perusahaan, jadi dicatat tanpa nama. */
    private function actorId(): ?int
    {
        $user = auth()->user();

        return $user?->roleIn($this->workspace_id) ? $user->getKey() : null;
    }

    private function assignNumber(): void
    {
        // Baris workspace dikunci agar dua tiket bersamaan tidak mendapat nomor sama.
        DB::table('workspaces')->where('id', $this->workspace_id)->lockForUpdate()->first();

        $this->number = 1 + (int) self::withoutGlobalScopes()->where('workspace_id', $this->workspace_id)->max('number');
    }
}
