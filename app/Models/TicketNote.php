<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Catatan tim di sebuah tiket, termasuk perubahan yang dicatat otomatis. Tidak dilihat pelanggan. */
class TicketNote extends Model
{
    use BelongsToWorkspace;

    protected $fillable = ['ticket_id', 'user_id', 'body', 'is_event'];

    protected $attributes = ['is_event' => false];

    protected function casts(): array
    {
        return ['is_event' => 'boolean'];
    }

    protected function workspaceReferences(): array
    {
        return ['ticket_id' => 'tickets', 'user_id' => 'memberships'];
    }

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
