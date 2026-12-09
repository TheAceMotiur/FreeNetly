<?php

namespace App\Models;

use App\Enums\HostingStack;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property HostingStack $stack
 * @property string $method
 * @property array<string, array{label: string, version: string, expected?: string}> $components
 * @property array<int, string>|null $php_versions
 * @property Carbon|null $installed_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'stack',
    'method',
    'components',
    'php_versions',
    'installed_at',
])]
class ServerStack extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'stack' => HostingStack::class,
            'components' => 'array',
            'php_versions' => 'array',
            'installed_at' => 'datetime',
        ];
    }

    public function webServer(): string
    {
        return $this->stack->webServer()->label();
    }
}
