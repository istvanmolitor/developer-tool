<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateStackRequest extends FormRequest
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
            'name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('stacks', 'name')->ignore($this->route('stack')),
            ],
            'backend' => ['nullable', 'string', 'max:255'],
            'frontend' => ['nullable', 'string', 'max:255'],
            'database' => ['nullable', 'string', 'max:255'],
            'testing' => ['nullable', 'string', 'max:255'],
            'infra' => ['nullable', 'string', 'max:255'],
            'guidelines' => ['nullable', 'string', 'max:5000'],
        ];
    }
}
