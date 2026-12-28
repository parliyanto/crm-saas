<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use App\Models\Concerns\HasCustomFields;
use App\Models\Concerns\RecordsHistory;
use App\Support\Phone;
use Database\Factories\CompanyFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Company extends Model
{
    /** @use HasFactory<CompanyFactory> */
    use BelongsToWorkspace, HasCustomFields, HasFactory, RecordsHistory, SoftDeletes;

    protected const HISTORY = [
        'name' => 'Nama', 'industry' => 'Bidang usaha', 'phone' => 'Telepon', 'email' => 'Email',
        'website' => 'Website', 'city' => 'Kota', 'address' => 'Alamat', 'notes' => 'Catatan',
    ];

    protected $fillable = [
        'name', 'industry', 'phone', 'email', 'website', 'city', 'address', 'notes', 'custom',
    ];

    protected function phone(): Attribute
    {
        return Attribute::set(fn (?string $value) => Phone::normalize($value));
    }

    public function historyName(): string
    {
        return $this->name;
    }

    public function contacts(): HasMany
    {
        return $this->hasMany(Contact::class);
    }

    public function deals(): HasMany
    {
        return $this->hasMany(Deal::class);
    }
}
