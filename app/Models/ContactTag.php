<?php

namespace App\Models;

use App\Exceptions\WorkspaceViolation;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Support\Facades\DB;

class ContactTag extends Pivot
{
    protected $table = 'contact_tag';

    public $timestamps = false;

    protected static function booted(): void
    {
        static::creating(function (self $pivot): void {
            $contact = DB::table('contacts')->where('id', $pivot->contact_id)->value('workspace_id');
            $tag = DB::table('tags')->where('id', $pivot->tag_id)->value('workspace_id');

            if ($contact === null || $contact !== $tag) {
                throw new WorkspaceViolation('Tag dan kontak harus berada di workspace yang sama.');
            }
        });
    }
}
