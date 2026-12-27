<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class KbSearch extends Model
{
    protected $table = 'kb_searches';

    protected $fillable = [
        'query',
        'results',
    ];
}
