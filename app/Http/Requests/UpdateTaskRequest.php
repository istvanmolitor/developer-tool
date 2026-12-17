<?php

namespace App\Http\Requests;

use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Enums\TaskType;
use App\Models\Project;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;

class UpdateTaskRequest extends FormRequest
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
        /** @var Project $project */
        $project = $this->route('project');

        return [
            'title' => ['sometimes', 'required', 'string', 'max:255'],
            'type' => ['sometimes', 'required', new Enum(TaskType::class)],
            'agent_id' => ['nullable', 'integer', 'exists:agents,id'],
            // The sprint, if given, must belong to this same project.
            'sprint_id' => [
                'nullable',
                'integer',
                Rule::exists('sprints', 'id')->where('project_id', $project->id),
            ],
            'description' => ['nullable', 'string', 'max:5000'],
            'status' => ['sometimes', 'required', new Enum(TaskStatus::class)],
            'auto_run' => ['sometimes', 'boolean'],
            'priority' => ['sometimes', 'required', new Enum(TaskPriority::class)],
            'due_date' => ['nullable', 'date'],
            'position' => ['nullable', 'integer', 'min:0'],
        ];
    }
}
