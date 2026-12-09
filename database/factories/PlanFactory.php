<?php

namespace Database\Factories;

use App\Models\Plan;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Plan>
 */
class PlanFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->words(2, true),
            'notes' => null,
            'max_websites' => 5,
            'max_databases' => 5,
            'max_mailboxes' => 10,
            'max_ftp_accounts' => 5,
            'max_disk_mb' => 5120,
        ];
    }
}
