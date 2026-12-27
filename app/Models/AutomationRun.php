<?php

namespace App\Models;

use App\Enums\AutomationRunStatus;
use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Catatan satu kali jalannya aturan otomatis. */
class AutomationRun extends Model
{
    use BelongsToWorkspace;

    public const UPDATED_AT = null;

    protected $fillable = ['deal_id', 'contact_id', 'status', 'message'];

    protected function casts(): array
    {
        return ['status' => AutomationRunStatus::class];
    }

    protected function workspaceReferences(): array
    {
        return ['automation_id' => 'automations', 'deal_id' => 'deals', 'contact_id' => 'contacts'];
    }

    public function automation(): BelongsTo
    {
        return $this->belongsTo(Automation::class);
    }

    public function deal(): BelongsTo
    {
        return $this->belongsTo(Deal::class)->withTrashed();
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class)->withTrashed();
    }
}
