<?php

namespace App\Models;

use App\Enums\BroadcastStatus;
use App\Enums\RecipientStatus;
use App\Filament\Resources\Broadcasts\BroadcastResource;
use App\Models\Concerns\BelongsToWorkspace;
use App\Support\Broadcasts\Audience;
use App\Support\CurrentWorkspace;
use Carbon\CarbonInterface;
use DomainException;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Satu template WhatsApp ke banyak kontak. Penerimanya dikunci saat dibuat, lalu dikirim oleh BroadcastSender.
 * Statusnya hanya berubah lewat method di sini, supaya tombol dan pengirim yang berjalan bersamaan tidak saling menimpa.
 */
class Broadcast extends Model
{
    use BelongsToWorkspace;

    public const MAX_RECIPIENTS = 10_000;

    /** Balasan dalam sekian hari dianggap menanggapi broadcast. */
    public const REPLY_DAYS = 7;

    protected $fillable = ['user_id', 'name', 'template', 'body', 'values', 'audience', 'status', 'note', 'next_at'];

    protected $attributes = ['user_id' => null, 'note' => null, 'next_at' => null, 'started_at' => null, 'finished_at' => null];

    protected function casts(): array
    {
        return [
            'values' => 'array',
            'audience' => 'array',
            'status' => BroadcastStatus::class,
            'next_at' => 'datetime',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    protected function workspaceReferences(): array
    {
        return ['user_id' => 'memberships'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function recipients(): HasMany
    {
        return $this->hasMany(BroadcastRecipient::class);
    }

    /** @param array<string, mixed> $attributes name, template, body, values, dan user_id */
    public static function schedule(array $attributes, Audience $audience, ?CarbonInterface $at = null): self
    {
        return DB::transaction(function () use ($attributes, $audience, $at): self {
            $broadcast = self::create([
                ...$attributes,
                'audience' => $audience->filters,
                'status' => BroadcastStatus::Scheduled,
                'next_at' => $at ?? now(),
            ]);
            $shared = ['workspace_id' => $broadcast->workspace_id, 'broadcast_id' => $broadcast->id, 'status' => RecipientStatus::Pending->value, 'created_at' => now(), 'updated_at' => now()];
            $total = 0;

            foreach ($audience->people()->chunk(500) as $people) {
                BroadcastRecipient::insert($people->map(fn (string $phone, int $contactId): array => [...$shared, 'contact_id' => $contactId, 'phone' => $phone])->values()->all());
                $total += $people->count();
            }

            if ($total === 0 || $total > self::MAX_RECIPIENTS) {
                throw new DomainException($total === 0
                    ? 'Tidak ada kontak yang bisa dikirimi. Longgarkan pilihan penerimanya.'
                    : 'Paling banyak '.number_format(self::MAX_RECIPIENTS, 0, ',', '.').' penerima untuk satu broadcast. Persempit pilihannya.');
            }

            return $broadcast;
        });
    }

    /** Menambahkan jumlah penerima menurut nasibnya, untuk tabel dan halaman hasil. */
    #[Scope]
    protected function withResults(Builder $query): void
    {
        $query->withCount([
            'recipients',
            'recipients as waiting_count' => fn (Builder $query) => $query->whereIn('status', RecipientStatus::WAITING),
            'recipients as sent_count' => fn (Builder $query) => $query->whereIn('status', RecipientStatus::SENT),
            'recipients as delivered_count' => fn (Builder $query) => $query->whereIn('status', RecipientStatus::DELIVERED),
            'recipients as read_count' => fn (Builder $query) => $query->where('status', RecipientStatus::Read),
            'recipients as failed_count' => fn (Builder $query) => $query->where('status', RecipientStatus::Failed),
            'recipients as skipped_count' => fn (Builder $query) => $query->where('status', RecipientStatus::Skipped),
            'recipients as replied_count' => fn (Builder $query) => $query->whereNotNull('replied_at'),
        ]);
    }

    #[Scope]
    protected function open(Builder $query): void
    {
        $query->whereIn('status', BroadcastStatus::OPEN);
    }

    public function isOpen(): bool
    {
        return in_array($this->status, BroadcastStatus::OPEN, true);
    }

    public function start(): bool
    {
        return $this->become(BroadcastStatus::Sending, [BroadcastStatus::Scheduled], ['started_at' => now()]);
    }

    /** Tidak menunggu jadwalnya. Pengirimannya tetap oleh scheduler, paling lama satu menit kemudian. */
    public function sendNow(): bool
    {
        return $this->become(BroadcastStatus::Scheduled, [BroadcastStatus::Scheduled], ['next_at' => now()]);
    }

    /** Dihentikan sementara oleh pengguna. */
    public function pause(): bool
    {
        return $this->become(BroadcastStatus::Paused, [BroadcastStatus::Sending]);
    }

    public function resume(): bool
    {
        return $this->become(BroadcastStatus::Sending, [BroadcastStatus::Paused], ['next_at' => now(), 'started_at' => $this->started_at ?? now()]);
    }

    public function cancel(): bool
    {
        return $this->become(BroadcastStatus::Cancelled, BroadcastStatus::OPEN, ['next_at' => null, 'finished_at' => now()]);
    }

    /** Berhenti sendiri karena masalah yang mengenai semua penerima. Pembuatnya diberi tahu sekali. */
    public function halt(string $reason): void
    {
        $note = Str::limit($reason, 480);

        if ($this->become(BroadcastStatus::Paused, BroadcastStatus::RUNNING, ['note' => $note])) {
            $this->notify("Broadcast {$this->name} berhenti", $reason);

            return;
        }

        // Penolakan dari Meta bisa baru datang setelah semuanya diserahkan.
        if (self::whereKey($this->getKey())->where('status', BroadcastStatus::Done)->whereNull('note')->update(['note' => $note])) {
            $this->refresh();
            $this->notify("Broadcast {$this->name} ditolak Meta", $reason);
        }
    }

    /** Mengirim lagi nanti, tanpa mengubah status. */
    public function wait(CarbonInterface $until, ?string $reason): void
    {
        self::whereKey($this->getKey())->whereIn('status', BroadcastStatus::RUNNING)->update(['next_at' => $until, 'note' => $reason]);
        $this->refresh();
    }

    public function finish(): void
    {
        if (! $this->become(BroadcastStatus::Done, [BroadcastStatus::Sending], ['next_at' => null, 'finished_at' => now()])) {
            return;
        }

        $sent = $this->recipients()->whereIn('status', RecipientStatus::SENT)->count();
        $failed = $this->recipients()->where('status', RecipientStatus::Failed)->count();
        $this->notify("Broadcast {$this->name} selesai", "{$sent} terkirim".($failed > 0 ? ", {$failed} gagal" : '').'.');
    }

    /** Mengembalikan yang gagal bukan karena orangnya ke antrean. */
    public function retryFailed(): int
    {
        return DB::transaction(function (): int {
            $count = $this->recipients()->where('status', RecipientStatus::Failed)->where('can_retry', true)
                ->update(['status' => RecipientStatus::Pending, 'error' => null, 'can_retry' => false, 'chat_message_id' => null, 'sent_at' => null]);

            if ($count > 0) {
                $this->become(BroadcastStatus::Sending, [BroadcastStatus::Paused, BroadcastStatus::Done], ['next_at' => now(), 'finished_at' => null]);
            }

            return $count;
        });
    }

    /**
     * @param  list<BroadcastStatus>  $from
     * @param  array<string, mixed>  $columns
     */
    private function become(BroadcastStatus $status, array $from, array $columns = []): bool
    {
        $changed = self::whereKey($this->getKey())->whereIn('status', $from)->update(['note' => null, ...$columns, 'status' => $status]);
        $this->refresh();

        return $changed > 0;
    }

    private function notify(string $title, string $body): void
    {
        $workspace = app(CurrentWorkspace::class)->get();

        if (! $this->user?->roleIn($workspace)?->managesAllRecords()) {
            return;
        }

        Notification::make()
            ->title(e($title))
            ->body(e($body))
            ->icon(Heroicon::OutlinedMegaphone)
            ->actions([
                Action::make('open')
                    ->label('Lihat hasil')
                    ->url(BroadcastResource::getUrl('view', ['record' => $this], panel: 'app', tenant: $workspace))
                    ->markAsRead(),
            ])
            ->sendToDatabase($this->user);
    }
}
