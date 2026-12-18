<?php

namespace App\Http\Requests;

use App\Enums\SprintStatus;
use App\Models\Project;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;

class UpdateSprintRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'goal' => ['nullable', 'string', 'max:5000'],
            'status' => ['nullable', new Enum(SprintStatus::class)],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'task_ids' => ['array'],
            'task_ids.*' => [
                'integer',
                // Only tasks of this sprint's project may be assigned.
                Rule::exists('tasks', 'id')->where('project_id', $this->sprintProject()->id),
            ],
        ];
    }

    /**
     * The project the edited sprint belongs to (bound on the route).
     */
    private function sprintProject(): Project
    {
        /** @var Project $project */
        $project = $this->route('project');

        return $project;
    }
}
