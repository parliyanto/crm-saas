<?php

namespace App\Models;

use App\Enums\MessageStatus;
use App\Models\Concerns\BelongsToWorkspace;
use App\Support\Phone;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Percakapan WhatsApp dengan satu orang. Penanggung jawabnya mengikuti kontak. */
class Chat extends Model
{
    use BelongsToWorkspace;

    /** Aturan Meta: pesan bebas hanya boleh dikirim dalam 24 jam sejak pesan terakhir pelanggan. */
    public const WINDOW_HOURS = 24;

    protected $fillable = [
        'contact_id', 'wa_id', 'wa_user_id', 'profile_name', 'preview', 'last_message_at', 'last_incoming_at', 'awaiting_since',
    ];

    protected $attributes = [
        'contact_id' => null, 'wa_id' => null, 'wa_user_id' => null, 'profile_name' => null, 'preview' => null,
        'last_message_at' => null, 'last_incoming_at' => null, 'awaiting_since' => null,
    ];

    protected function casts(): array
    {
        return ['last_message_at' => 'datetime', 'last_incoming_at' => 'datetime', 'awaiting_since' => 'datetime'];
    }

    protected function workspaceReferences(): array
    {
        return ['contact_id' => 'contacts'];
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(ChatMessage::class);
    }

    /**
     * Sales melihat chat kontaknya sendiri, ditambah chat baru yang belum ada penanggung jawabnya dan
     * chat pelanggan yang tiketnya sedang ia tangani.
     */
    #[Scope]
    protected function visibleTo(Builder $query, User $user): void
    {
        if ($user->currentRole()?->managesAllRecords()) {
            return;
        }

        $query->whereHas('contact', fn (Builder $query) => $query
            ->where(fn (Builder $query) => $query
                ->where('owner_id', $user->getKey())
                ->orWhereNull('owner_id')
                ->orWhereHas('tickets', fn (Builder $query) => $query->unresolved()->where('owner_id', $user->getKey()))));
    }

    #[Scope]
    protected function awaitingReply(Builder $query): void
    {
        $query->whereNotNull($this->qualifyColumn('awaiting_since'));
    }

    public function name(): string
    {
        return $this->contact?->name ?? $this->profile_name ?? $this->phone() ?? 'Tanpa nama';
    }

    public function phone(): ?string
    {
        return $this->wa_id === null ? null : '+'.$this->wa_id;
    }

    /** Pesan pelanggan sejak balasan terakhir tim, untuk mengisi tiket baru. */
    public function unansweredText(): string
    {
        $lastReply = $this->messages()->where('status', '!=', MessageStatus::Received)->whereDoesntHave('broadcastRecipient')->max('id') ?? 0;

        return $this->messages()->where('id', '>', $lastReply)->where('status', MessageStatus::Received)->whereNotNull('body')->orderBy('id')->pluck('body')->join("\n");
    }

    public function isWindowOpen(): bool
    {
        return $this->last_incoming_at !== null && $this->last_incoming_at->gt(now()->subHours(self::WINDOW_HOURS));
    }

    /** Chat milik kontak ini, atau yang baru kalau belum pernah ada. Null kalau nomornya tidak lengkap. */
    public static function for(Contact $contact): ?self
    {
        $existing = self::latestFor($contact);

        if ($existing) {
            return $existing;
        }

        $phone = Phone::normalize($contact->phone);

        // Nomor yang sama bisa tercatat di dua kontak; chat-nya tetap satu.
        return $phone && str_starts_with($phone, '+')
            ? self::firstOrCreate(['wa_id' => substr($phone, 1)], ['contact_id' => $contact->getKey()])
            : null;
    }

    /** Chat dengan nomor ini, atau yang baru untuk $contact. */
    public static function forPhone(string $phone, Contact $contact): self
    {
        $chat = self::firstOrCreate(['wa_id' => ltrim($phone, '+')], ['contact_id' => $contact->getKey()]);

        // Kontak lamanya sudah dihapus.
        if (! $chat->contact) {
            $chat->contact()->associate($contact)->save();
        }

        return $chat;
    }

    public static function latestFor(Contact $contact): ?self
    {
        return self::where('contact_id', $contact->getKey())->orderByDesc('id')->first();
    }
}
