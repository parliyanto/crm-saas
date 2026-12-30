<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;

/** Sekelompok kontak yang mirip tetapi sudah dipastikan orang yang berbeda. Lihat DuplicateContacts. */
class IgnoredDuplicate extends Model
{
    use BelongsToWorkspace;

    protected $fillable = ['fingerprint'];
}
