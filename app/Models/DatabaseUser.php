<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['database_id', 'username', 'host', 'privileges', 'password'])]
class DatabaseUser extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'privileges' => 'array',
            'password' => 'encrypted',
        ];
    }

    /**
     * @return BelongsTo<DatabaseInstance, covariant $this>
     */
    public function database(): BelongsTo
    {
        return $this->belongsTo(DatabaseInstance::class, 'database_id');
    }
}
