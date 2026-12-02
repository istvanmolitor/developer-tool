<?php

namespace App\Http\Requests;

use App\Concerns\ScheduledTaskValidationRules;
use App\Models\ScheduledTask;
use Illuminate\Foundation\Http\FormRequest;

class UpdateScheduledTaskRequest extends FormRequest
{
    use ScheduledTaskValidationRules;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        /** @var ScheduledTask $scheduledTask */
        $scheduledTask = $this->route('scheduled_task');

        return $this->scheduledTaskRules($scheduledTask);
    }
}
