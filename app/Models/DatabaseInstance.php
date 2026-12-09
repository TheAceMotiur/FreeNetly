<?php

namespace App\Models;

use App\Enums\DatabaseEngine;
use App\Enums\ResourceStatus;
use App\Models\Concerns\OwnedByUser;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $name
 * @property DatabaseEngine $engine
 * @property string $username
 * @property string $password
 * @property string $charset
 * @property int $size_mb
 * @property string $remote_host
 * @property string $privileges
 * @property ResourceStatus $status
 * @property int|null $user_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'user_id',
    'name',
    'engine',
    'username',
    'password',
    'charset',
    'size_mb',
    'remote_host',
    'privileges',
    'status',
])]
#[Hidden(['password'])]
class DatabaseInstance extends Model
{
    use HasFactory, OwnedByUser;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'engine' => DatabaseEngine::class,
            'status' => ResourceStatus::class,
            'password' => 'encrypted',
            'size_mb' => 'integer',
        ];
    }
}
