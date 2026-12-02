<?php

namespace Database\Factories;

use App\Models\PromptRun;
use App\Models\ScheduledTask;
use App\Models\ScheduledTaskRun;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ScheduledTaskRun>
 */
class ScheduledTaskRunFactory extends Factory
{
    protected $model = ScheduledTaskRun::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'scheduled_task_id' => ScheduledTask::factory(),
            'prompt_run_id' => PromptRun::factory(),
        ];
    }
}
