<?php

namespace App\Http\Requests;

use App\Concerns\ScheduledTaskValidationRules;
use Illuminate\Foundation\Http\FormRequest;

class StoreScheduledTaskRequest extends FormRequest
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
        return $this->scheduledTaskRules();
    }
}
