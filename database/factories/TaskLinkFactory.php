<?php

namespace Database\Factories;

use App\Enums\TaskLinkType;
use App\Models\Task;
use App\Models\TaskLink;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TaskLink>
 */
class TaskLinkFactory extends Factory
{
    protected $model = TaskLink::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'source_task_id' => Task::factory(),
            'target_task_id' => Task::factory(),
            'type' => $this->faker->randomElement(TaskLinkType::cases()),
            'created_by_user_id' => null,
            'created_by_agent_id' => null,
        ];
    }

    public function type(TaskLinkType $type): static
    {
        return $this->state(fn (): array => ['type' => $type]);
    }
}
