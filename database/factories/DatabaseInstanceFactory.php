<?php

namespace Database\Factories;

use App\Enums\DatabaseEngine;
use App\Enums\ResourceStatus;
use App\Models\DatabaseInstance;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<DatabaseInstance>
 */
class DatabaseInstanceFactory extends Factory
{
    protected $model = DatabaseInstance::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = Str::of(fake()->unique()->word())->lower()->append('_db')->toString();

        return [
            'name' => $name,
            'engine' => fake()->randomElement(DatabaseEngine::cases()),
            'username' => Str::substr($name, 0, 16).'_user',
            'password' => Str::password(18, symbols: true),
            'charset' => 'utf8mb4',
            'size_mb' => fake()->numberBetween(4, 5120),
            'status' => ResourceStatus::Active,
        ];
    }
}
