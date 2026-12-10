<?php

namespace App\Models;

use App\Enums\DatabaseEngine;
use App\Enums\ResourceStatus;
use App\Models\Concerns\OwnedByUser;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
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
    'dump_path',
    'dump_at',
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
            'dump_at' => 'datetime',
        ];
    }

    /**
     * @return HasMany<DatabaseUser, covariant $this>
     */
    public function users(): HasMany
    {
        return $this->hasMany(DatabaseUser::class, 'database_id');
    }

    public function sizeLabel(): string
    {
        return $this->size_mb >= 1024
            ? number_format($this->size_mb / 1024, 1).' GB'
            : $this->size_mb.' MB';
    }
}
