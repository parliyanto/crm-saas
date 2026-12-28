<?php

namespace App\Models;

use App\Enums\AutomationTrigger;
use App\Enums\LeadSource;
use App\Models\Concerns\BelongsToWorkspace;
use App\Models\Concerns\HasCustomFields;
use App\Models\Concerns\HasOwner;
use App\Models\Concerns\RecordsHistory;
use App\Support\AutomationRunner;
use App\Support\Phone;
use Database\Factories\ContactFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Contact extends Model
{
    /** @use HasFactory<ContactFactory> */
    use BelongsToWorkspace, HasCustomFields, HasFactory, HasOwner, RecordsHistory, SoftDeletes;

    protected const HISTORY = [
        'name' => 'Nama', 'job_title' => 'Jabatan', 'phone' => 'Telepon', 'email' => 'Email', 'company_id' => 'Perusahaan',
        'source' => 'Sumber', 'owner_id' => 'Penanggung jawab', 'notes' => 'Catatan',
    ];

    protected $fillable = [
        'company_id', 'owner_id', 'name', 'job_title', 'phone', 'email', 'source', 'notes', 'custom',
    ];

    protected function casts(): array
    {
        return ['source' => LeadSource::class];
    }

    protected static function booted(): void
    {
        static::created(fn (self $contact) => AutomationRunner::fire(AutomationTrigger::ContactCreated, $contact));
    }

    protected function workspaceReferences(): array
    {
        return ['company_id' => 'companies', 'owner_id' => 'memberships'];
    }

    protected function phone(): Attribute
    {
        return Attribute::set(fn (?string $value) => Phone::normalize($value));
    }

    public function historyName(): string
    {
        return $this->name;
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function activities(): HasMany
    {
        return $this->hasMany(Activity::class);
    }

    public function deals(): HasMany
    {
        return $this->hasMany(Deal::class);
    }

    public function tickets(): HasMany
    {
        return $this->hasMany(Ticket::class);
    }

    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class)->using(ContactTag::class);
    }
}
