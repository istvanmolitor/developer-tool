<?php

namespace App\Concerns;

use App\Models\ScheduledTask;
use Closure;
use Cron\CronExpression;
use Illuminate\Validation\Rule;

trait ScheduledTaskValidationRules
{
    /**
     * Validation rules shared by the scheduled-task create and update requests.
     *
     * Unlike a mailbox, a scheduled task is meaningless without both an agent and
     * a project, so both are required here.
     *
     * @return array<string, array<int, mixed>>
     */
    protected function scheduledTaskRules(?ScheduledTask $ignore = null): array
    {
        return [
            'agent_id' => ['required', 'integer', 'exists:agents,id'],
            'project_id' => ['required', 'integer', 'exists:projects,id'],
            'name' => ['required', 'string', 'max:255', Rule::unique('scheduled_tasks', 'name')->ignore($ignore)],
            'prompt' => ['required', 'string', 'max:20000'],
            'cron_expression' => [
                'required', 'string', 'max:255',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (! CronExpression::isValidExpression((string) $value)) {
                        $fail('Érvénytelen cron kifejezés.');
                    }
                },
            ],
            'is_active' => ['boolean'],
        ];
    }
}
