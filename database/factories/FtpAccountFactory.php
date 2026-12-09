<?php

namespace Database\Factories;

use App\Enums\FtpProtocol;
use App\Enums\ResourceStatus;
use App\Models\FtpAccount;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<FtpAccount>
 */
class FtpAccountFactory extends Factory
{
    protected $model = FtpAccount::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $username = Str::of(fake()->unique()->userName())->lower()->replace('.', '-')->toString();

        return [
            'username' => $username,
            'home_directory' => '/var/www/'.$username.'/public_html',
            'protocol' => fake()->randomElement(FtpProtocol::cases()),
            'quota_mb' => fake()->randomElement([1024, 2048, 4096]),
            'password' => Str::password(18, symbols: true),
            'status' => ResourceStatus::Active,
        ];
    }
}
