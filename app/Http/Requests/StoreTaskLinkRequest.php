<?php

namespace App\Http\Requests;

use App\Enums\TaskLinkType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Enum;

class StoreTaskLinkRequest extends FormRequest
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
            'target_task_id' => ['required', 'integer'],
            'type' => ['required', new Enum(TaskLinkType::class)],
        ];
    }
}
