<?php

namespace App\Models;

use App\Enums\RecipientStatus;
use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Satu nomor di satu broadcast. Statusnya mengikuti pesan WhatsApp-nya (lihat Inbox). */
class BroadcastRecipient extends Model
{
    use BelongsToWorkspace;

    protected $fillable = ['broadcast_id', 'contact_id', 'chat_message_id', 'phone', 'status', 'error', 'can_retry', 'sent_at', 'replied_at'];

    protected function casts(): array
    {
        return ['status' => RecipientStatus::class, 'can_retry' => 'boolean', 'sent_at' => 'datetime', 'replied_at' => 'datetime'];
    }

    protected function workspaceReferences(): array
    {
        return ['broadcast_id' => 'broadcasts', 'contact_id' => 'contacts', 'chat_message_id' => 'chat_messages'];
    }

    public function broadcast(): BelongsTo
    {
        return $this->belongsTo(Broadcast::class);
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class)->withTrashed();
    }

    public function message(): BelongsTo
    {
        return $this->belongsTo(ChatMessage::class, 'chat_message_id');
    }
}
