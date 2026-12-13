<?php

namespace Database\Factories;

use App\Models\Stack;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Stack>
 */
class StackFactory extends Factory
{
    protected $model = Stack::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => $this->faker->unique()->words(2, true),
            'backend' => 'Laravel 11 / PHP 8.3',
            'frontend' => 'Inertia 3 + Vue',
            'database' => 'MySQL 8',
            'testing' => 'Pest',
            'infra' => 'Docker (Sail), Vite',
            'guidelines' => $this->faker->optional()->paragraph(),
        ];
    }
}
