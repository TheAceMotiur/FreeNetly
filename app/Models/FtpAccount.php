<?php

namespace App\Models;

use App\Enums\FtpProtocol;
use App\Enums\ResourceStatus;
use App\Models\Concerns\OwnedByUser;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $username
 * @property string $home_directory
 * @property FtpProtocol $protocol
 * @property int $quota_mb
 * @property string $password
 * @property string|null $allowed_ips
 * @property ResourceStatus $status
 * @property int|null $user_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'user_id',
    'username',
    'home_directory',
    'protocol',
    'quota_mb',
    'password',
    'allowed_ips',
    'status',
])]
#[Hidden(['password'])]
class FtpAccount extends Model
{
    use OwnedByUser;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'protocol' => FtpProtocol::class,
            'status' => ResourceStatus::class,
            'password' => 'encrypted',
            'quota_mb' => 'integer',
        ];
    }
}
