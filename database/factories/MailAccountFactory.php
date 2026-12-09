<?php

namespace Database\Factories;

use App\Enums\ResourceStatus;
use App\Models\MailAccount;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<MailAccount>
 */
class MailAccountFactory extends Factory
{
    protected $model = MailAccount::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $domain = fake()->safeEmailDomain();
        $localPart = Str::of(fake()->unique()->userName())->lower()->replace('.', '')->toString();

        return [
            'email' => $localPart.'@'.$domain,
            'domain' => $domain,
            'quota_mb' => fake()->randomElement([512, 1024, 2048, 5120]),
            'password' => Str::password(18, symbols: true),
            'forward_to' => null,
            'status' => ResourceStatus::Active,
        ];
    }
}
