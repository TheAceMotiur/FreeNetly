<?php

namespace Database\Factories;

use App\Enums\ResourceStatus;
use App\Enums\WebServerEngine;
use App\Models\Website;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Website>
 */
class WebsiteFactory extends Factory
{
    protected $model = Website::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $domain = fake()->unique()->domainName();

        return [
            'domain' => $domain,
            'engine' => WebServerEngine::Apache,
            'document_root' => '/var/www/'.$domain.'/public_html',
            'php_version' => fake()->randomElement(config('panel.php_versions')),
            'port' => 80,
            'ssl_enabled' => true,
            'force_https' => true,
            'gzip_enabled' => true,
            'status' => ResourceStatus::Active,
            'owner' => fake()->name(),
            'notes' => null,
        ];
    }

    public function suspended(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => ResourceStatus::Suspended,
        ]);
    }
}
