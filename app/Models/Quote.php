<?php

namespace App\Models;

use App\Enums\ActivityType;
use App\Enums\ApprovalStatus;
use App\Enums\AutomationTrigger;
use App\Enums\QuoteStatus;
use App\Enums\StageType;
use App\Models\Concerns\BelongsToWorkspace;
use App\Models\Concerns\HasOwner;
use App\Models\Concerns\RecordsHistory;
use App\Support\AutomationRunner;
use App\Support\LocalTime;
use App\Support\Phone;
use App\Support\QuoteApprovalNotifier;
use App\Support\QuoteTotals;
use App\Support\Rupiah;
use Database\Factories\QuoteFactory;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class Quote extends Model
{
    /** @use HasFactory<QuoteFactory> */
    use BelongsToWorkspace, HasFactory, HasOwner, RecordsHistory, SoftDeletes;

    protected const HISTORY = [
        'status' => 'Status', 'deal_id' => 'Deal', 'contact_id' => 'Kontak', 'company_id' => 'Perusahaan', 'owner_id' => 'Penanggung jawab',
        'issued_at' => 'Tanggal', 'valid_until' => 'Berlaku sampai', 'discount' => 'Diskon', 'tax_rate' => 'PPN',
        'notes' => 'Catatan untuk pelanggan', 'terms' => 'Syarat dan ketentuan',
    ];

    public const VALID_DAYS = 14;

    public const FOLLOW_UP_DAYS = 3;

    protected $fillable = [
        'deal_id', 'contact_id', 'company_id', 'owner_id', 'issued_at', 'valid_until',
        'discount', 'tax_rate', 'notes', 'terms',
    ];

    protected $attributes = ['status' => 'draft', 'discount' => 0, 'tax_rate' => 0, 'price_cut' => 0];

    protected $hidden = ['public_token'];

    protected function casts(): array
    {
        return [
            'status' => QuoteStatus::class,
            'issued_at' => 'date',
            'valid_until' => 'date',
            'subtotal' => 'integer',
            'price_cut' => 'integer',
            'discount' => 'integer',
            'tax_rate' => 'decimal:2',
            'tax' => 'integer',
            'total' => 'integer',
            'sent_at' => 'datetime',
            'responded_at' => 'datetime',
            'approval_requested_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $quote): void {
            $quote->issued_at ??= today(config('crm.timezone'))->toDateString();
            $quote->valid_until ??= $quote->issued_at->copy()->addDays(self::VALID_DAYS);
            $quote->public_token = Str::random(40);
            $quote->assignNumber();
        });

        static::saved(function (self $quote): void {
            if ($quote->wasRecentlyCreated || $quote->wasChanged(['discount', 'tax_rate'])) {
                self::recalculate($quote->getKey());
            }
        });
    }

    protected function workspaceReferences(): array
    {
        return [
            'deal_id' => 'deals',
            'contact_id' => 'contacts',
            'company_id' => 'companies',
            'owner_id' => 'memberships',
        ];
    }

    public function historyName(): string
    {
        return $this->number;
    }

    public function items(): HasMany
    {
        return $this->hasMany(QuoteItem::class)->orderBy('position')->orderBy('id');
    }

    public function activities(): HasMany
    {
        return $this->hasMany(Activity::class);
    }

    /** Riwayat persetujuan harga, terbaru lebih dulu. */
    public function approvals(): HasMany
    {
        return $this->hasMany(QuoteApproval::class)->with(['requester', 'decider'])->latest('id');
    }

    // Penawaran lama tetap harus terbaca walau kontak atau deal-nya sudah dihapus.
    public function deal(): BelongsTo
    {
        return $this->belongsTo(Deal::class)->withTrashed();
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class)->withTrashed();
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class)->withTrashed();
    }

    /** Menghitung ulang dari isi database, bukan dari objek yang mungkin sudah usang. */
    public static function recalculate(int $id): void
    {
        $quote = self::withTrashed()->findOrFail($id);
        $items = $quote->items()->get();
        $totals = QuoteTotals::from($items->pluck('line_total'), $quote->discount, $quote->tax_rate);

        self::withTrashed()->whereKey($id)->update([
            'subtotal' => $totals->subtotal,
            'price_cut' => $items->sum(fn (QuoteItem $item): int => $item->priceCut()),
            'tax' => $totals->tax,
            'total' => $totals->total,
        ]);
    }

    public function isExpired(): bool
    {
        return $this->status === QuoteStatus::Sent
            && $this->valid_until->toDateString() < today(config('crm.timezone'))->toDateString();
    }

    /** Subtotal kalau semua barang memakai harga katalog. */
    public function listSubtotal(): int
    {
        return $this->subtotal + $this->price_cut;
    }

    /** Semua potongan: kolom Diskon ditambah harga satuan yang di bawah katalog. */
    public function reduction(): int
    {
        return min($this->discount, $this->subtotal) + $this->price_cut;
    }

    public function discountPercent(): float
    {
        return QuoteTotals::discountPercent($this->listSubtotal(), $this->reduction());
    }

    /** @return EloquentCollection<int, QuoteItem> barang di luar katalog, kalau perusahaan mengharuskannya disetujui */
    public function unlistedItems(): EloquentCollection
    {
        return $this->workspace->discount_limit !== null && $this->workspace->approve_off_catalog
            ? $this->items()->where('off_catalog', true)->get()
            : new EloquentCollection;
    }

    public function isAwaitingApproval(): bool
    {
        return $this->approval_requested_at !== null;
    }

    /** Potongan di atas batas perusahaan hanya boleh dikirim manajer dan admin, atau setelah mereka setujui. */
    public function needsApproval(?User $user): bool
    {
        return ! $user?->roleIn($this->workspace_id)?->managesAllRecords()
            && ($this->hasUnapprovedDiscount() || $this->hasUnapprovedItems());
    }

    public function hasUnapprovedDiscount(): bool
    {
        $limit = $this->workspace->discount_limit;

        return $limit !== null
            && $this->discountPercent() > (float) $limit
            && ! $this->granted()->contains(fn (QuoteApproval $approval): bool => $approval->covers($this));
    }

    public function hasUnapprovedItems(): bool
    {
        $items = $this->unlistedItems();

        return $items->isNotEmpty()
            && ! $this->granted()->contains(fn (QuoteApproval $approval): bool => $approval->coversItems($items));
    }

    /** @return EloquentCollection<int, QuoteApproval> */
    private function granted(): EloquentCollection
    {
        return $this->approvals()->where('status', ApprovalStatus::Approved)->get();
    }

    public function canBeSentBy(?User $user): bool
    {
        return $this->status === QuoteStatus::Draft && ! $this->isAwaitingApproval() && ! $this->needsApproval($user);
    }

    /** Isi penawaran terkunci sampai ada keputusan, supaya yang disetujui sama dengan yang dilihat manajer. */
    public function requestApproval(User $user, string $reason): void
    {
        $this->locked(function () use ($user, $reason): void {
            if ($this->status !== QuoteStatus::Draft || $this->isAwaitingApproval() || ! $this->needsApproval($user)) {
                throw new DomainException('Harga penawaran ini tidak perlu dimintakan persetujuan.');
            }

            $approval = $this->approvals()->create([
                'requested_by' => $user->getKey(),
                'reason' => $reason,
                'subtotal' => $this->listSubtotal(),
                'discount' => $this->reduction(),
                'other_items' => $this->unlistedItems()->map->signature()->values()->all(),
            ]);
            $this->forceFill(['approval_requested_at' => now()])->save();
            QuoteApprovalNotifier::requested($approval);
        });
    }

    public function decideApproval(User $user, bool $approve, ?string $note = null): void
    {
        if (! $user->roleIn($this->workspace_id)?->managesAllRecords()) {
            throw new DomainException('Hanya manajer dan admin yang bisa memutuskan harga.');
        }

        QuoteApprovalNotifier::decided($this->closeApproval($approve ? ApprovalStatus::Approved : ApprovalStatus::Rejected, $user, $note));
    }

    public function cancelApproval(User $user): void
    {
        $this->closeApproval(ApprovalStatus::Cancelled, $user);
    }

    private function closeApproval(ApprovalStatus $status, User $user, ?string $note = null): QuoteApproval
    {
        return $this->locked(function () use ($status, $user, $note): QuoteApproval {
            $approval = $this->approvals()->where('status', ApprovalStatus::Pending)->first();

            if (! $approval) {
                throw new DomainException('Permintaan ini sudah diputuskan atau dibatalkan.');
            }

            $approval->forceFill(['status' => $status, 'decided_by' => $user->getKey(), 'note' => $note, 'decided_at' => now()])->save();
            $this->forceFill(['approval_requested_at' => null])->save();

            return $approval;
        });
    }

    /**
     * Menjalankan perubahan dengan isi terbaru dari database, satu per satu untuk penawaran yang sama.
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    private function locked(callable $callback): mixed
    {
        return DB::transaction(function () use ($callback): mixed {
            self::withTrashed()->whereKey($this->getKey())->lockForUpdate()->first();
            $this->refresh();
            $result = $callback();
            $this->unsetRelation('approvals');

            return $result;
        });
    }

    /** @param bool $followUp jadwalkan follow-up untuk menanyakan keputusan pelanggan */
    public function markSent(bool $followUp = false): void
    {
        if ($this->status === QuoteStatus::Sent) {
            return;
        }

        $this->locked(function () use ($followUp): void {
            if ($this->status === QuoteStatus::Draft && ! $this->canBeSentBy(auth()->user())) {
                throw new DomainException('Harga penawaran ini belum disetujui manajer.');
            }

            $this->transitionTo(QuoteStatus::Sent, ['sent_at' => now()]);

            if ($followUp) {
                $this->activities()->create([
                    'deal_id' => $this->deal_id,
                    'contact_id' => $this->contact_id,
                    'owner_id' => $this->owner_id,
                    'type' => ActivityType::WhatsApp,
                    'title' => "Tanya keputusan penawaran {$this->number}",
                    'due_at' => LocalTime::inDays(self::FOLLOW_UP_DAYS),
                ]);
            }
        });
    }

    /** Kembali jadi draf. Tautan pelanggan mati sampai penawaran dikirim lagi. */
    public function revise(): void
    {
        $this->transitionTo(QuoteStatus::Draft, ['sent_at' => null, 'responded_at' => null]);
    }

    public function reject(): void
    {
        $this->transitionTo(QuoteStatus::Rejected, ['responded_at' => now()]);
    }

    public function accept(bool $closeDeal): void
    {
        DB::transaction(function () use ($closeDeal): void {
            $this->transitionTo(QuoteStatus::Accepted, ['responded_at' => now()]);

            $won = $closeDeal ? Stage::where('type', StageType::Won)->orderBy('position')->first() : null;

            if ($won && $this->deal) {
                $this->deal->value = $this->total;
                $this->deal->stage_id === $won->id ? $this->deal->save() : $this->deal->moveTo($won);
            }
        });
    }

    public function publicUrl(): string
    {
        return route('quotes.public', $this->public_token);
    }

    /** Dibuka pelanggan tanpa login, jadi belum ada workspace aktif. Draf tidak bisa dibuka. */
    public static function findPublic(string $token): ?self
    {
        return self::withoutGlobalScopes()
            ->with('workspace')
            ->where('public_token', $token)
            ->where('status', '!=', QuoteStatus::Draft)
            ->whereNull('deleted_at')
            ->whereHas('workspace', fn (Builder $query) => $query->accessible())
            ->first();
    }

    public function whatsappMessage(): string
    {
        return "Halo {$this->contact?->name},\n\n"
            ."Berikut penawaran {$this->number} dari {$this->workspace->name} senilai ".Rupiah::format($this->total)
            .", berlaku sampai {$this->valid_until->translatedFormat('j F Y')}:\n{$this->publicUrl()}\n\n"
            .'Silakan kabari kami kalau ada pertanyaan. Terima kasih.';
    }

    public function whatsappUrl(string $message): ?string
    {
        $url = Phone::whatsappUrl($this->contact?->phone);

        return $url ? $url.'?text='.rawurlencode($message) : null;
    }

    /** @param array<string, mixed> $attributes */
    private function transitionTo(QuoteStatus $status, array $attributes): void
    {
        if (! $this->status->canBecome($status)) {
            throw new DomainException("Penawaran {$this->status->getLabel()} tidak bisa menjadi {$status->getLabel()}.");
        }

        DB::transaction(function () use ($status, $attributes): void {
            $this->forceFill(['status' => $status, ...$attributes])->save();

            // Sudah ada jawaban atau sedang direvisi: tidak perlu lagi menanyakan keputusan.
            if ($status !== QuoteStatus::Sent) {
                $result = $status === QuoteStatus::Draft ? 'Penawaran direvisi' : "Penawaran {$status->getLabel()}";
                $this->activities()->whereNull('completed_at')->get()->each->complete($result);
            }

            if (($trigger = AutomationTrigger::forQuote($status)) && $this->deal) {
                AutomationRunner::fire($trigger, $this->deal);
            }
        });
    }

    private function assignNumber(): void
    {
        // Baris workspace dikunci agar dua penawaran bersamaan tidak mendapat nomor sama.
        Workspace::whereKey($this->workspace_id)->lockForUpdate()->first();

        $this->number_year = $this->issued_at->year;
        $this->number_sequence = 1 + (int) self::withoutGlobalScopes()
            ->where('workspace_id', $this->workspace_id)
            ->where('number_year', $this->number_year)
            ->max('number_sequence');
        $this->number = sprintf('PNW/%d/%04d', $this->number_year, $this->number_sequence);
    }
}
