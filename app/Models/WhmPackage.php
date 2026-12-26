<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A hosting package (plan) synced from the WHM / FreeNetly panel.
 * remote_id is the package name on WHM, or the package id on FreeNetly.
 */
class WhmPackage extends Model
{
    protected $fillable = [
        'remote_id',
        'name',
    ];
}
