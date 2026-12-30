<?php

namespace App\Models;

use App\Enums\MessageStatus;
use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class ChatMessage extends Model
{
    use BelongsToWorkspace;

    /** Hanya jenis ini yang ditampilkan langsung di browser. Sisanya, termasuk SVG dan HTML, harus diunduh. */
    public const INLINE_TYPES = [
        'image/jpeg', 'image/png', 'image/webp',
        'audio/aac', 'audio/amr', 'audio/mpeg', 'audio/mp4', 'audio/ogg',
        'video/mp4', 'video/3gpp',
    ];

    protected $fillable = [
        'chat_id', 'user_id', 'wa_message_id', 'type', 'status', 'body', 'error',
        'media_id', 'media_mime', 'media_name', 'media_path', 'sent_at',
    ];

    protected $attributes = [
        'type' => 'text', 'user_id' => null, 'body' => null, 'error' => null,
        'media_id' => null, 'media_mime' => null, 'media_name' => null, 'media_path' => null,
    ];

    protected function casts(): array
    {
        return ['status' => MessageStatus::class, 'sent_at' => 'datetime'];
    }

    protected function workspaceReferences(): array
    {
        return ['chat_id' => 'chats', 'user_id' => 'memberships'];
    }

    public function chat(): BelongsTo
    {
        return $this->belongsTo(Chat::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Terisi kalau pesan ini bagian dari broadcast. */
    public function broadcastRecipient(): HasOne
    {
        return $this->hasOne(BroadcastRecipient::class);
    }

    public function isIncoming(): bool
    {
        return $this->status === MessageStatus::Received;
    }

    /** "image", "audio", atau "video" kalau aman ditampilkan langsung. */
    public function inlineKind(): ?string
    {
        return in_array($this->media_mime, self::INLINE_TYPES, true) ? strtok($this->media_mime, '/') : null;
    }
}
