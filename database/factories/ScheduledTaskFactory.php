<?php

namespace Database\Factories;

use App\Models\Agent;
use App\Models\Project;
use App\Models\ScheduledTask;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ScheduledTask>
 */
class ScheduledTaskFactory extends Factory
{
    protected $model = ScheduledTask::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'project_id' => Project::factory(),
            'agent_id' => Agent::factory(),
            'name' => $this->faker->unique()->words(3, true),
            'prompt' => $this->faker->sentence(),
            'cron_expression' => '0 6 * * *',
            'is_active' => true,
            'last_run_at' => null,
        ];
    }

    public function inactive(): static
    {
        return $this->state(['is_active' => false]);
    }
}
