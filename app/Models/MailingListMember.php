<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['mail_list_id', 'member'])]
class MailingListMember extends Model
{
    protected $table = 'mail_list_members';

    public function list(): BelongsTo
    {
        return $this->belongsTo(MailingList::class, 'mail_list_id');
    }
}
