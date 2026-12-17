<?php

namespace Database\Factories;

use App\Enums\SprintStatus;
use App\Models\Project;
use App\Models\Sprint;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Sprint>
 */
class SprintFactory extends Factory
{
    protected $model = Sprint::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'project_id' => Project::factory(),
            'name' => 'Sprint '.$this->faker->unique()->numberBetween(1, 999),
            'goal' => $this->faker->optional()->sentence(),
            'status' => $this->faker->randomElement(SprintStatus::cases()),
            'start_date' => $this->faker->optional()->dateTimeBetween('-1 month', 'now'),
            'end_date' => $this->faker->optional()->dateTimeBetween('now', '+1 month'),
        ];
    }
}
