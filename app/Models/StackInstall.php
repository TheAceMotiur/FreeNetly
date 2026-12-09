<?php

namespace App\Models;

use App\Enums\HostingStack;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property HostingStack $stack
 * @property string $method
 * @property string $mode
 * @property string $status
 * @property int $progress
 * @property string|null $stage
 * @property bool $host_applied
 * @property Carbon|null $started_at
 * @property Carbon|null $finished_at
 * @property array<string, string|null> $components
 * @property array<int, string> $php_versions
 * @property array<int, array<string, string>> $steps
 * @property array<string, mixed>|null $website_snapshot
 * @property int $converted
 * @property int $realigned
 * @property string|null $message
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'stack',
    'method',
    'mode',
    'status',
    'progress',
    'stage',
    'host_applied',
    'started_at',
    'finished_at',
    'components',
    'php_versions',
    'steps',
    'website_snapshot',
    'converted',
    'realigned',
    'message',
])]
class StackInstall extends Model
{
    use HasFactory;

    public const STATUS_RUNNING = 'running';

    public const STATUS_SUCCEEDED = 'succeeded';

    public const STATUS_FAILED = 'failed';

    public const STATUS_ROLLED_BACK = 'rolled_back';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'stack' => HostingStack::class,
            'components' => 'array',
            'php_versions' => 'array',
            'steps' => 'array',
            'website_snapshot' => 'array',
            'converted' => 'integer',
            'realigned' => 'integer',
            'progress' => 'integer',
            'host_applied' => 'boolean',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    public function succeeded(): bool
    {
        return $this->status === self::STATUS_SUCCEEDED;
    }

    public function running(): bool
    {
        return $this->status === self::STATUS_RUNNING;
    }
}
