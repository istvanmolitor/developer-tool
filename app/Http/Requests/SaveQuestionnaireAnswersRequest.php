<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The recipient's answers posted from the public fill-in form, keyed by question
 * id. Access is guarded in the controller (token, and login for a user
 * recipient), so the request itself authorizes.
 */
class SaveQuestionnaireAnswersRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Normalize every answer to a string before validation. A number question is
     * rendered with an `<input type="number">`, whose `v-model` yields a JavaScript
     * number, and a boolean/choice may arrive as a non-string too; the answer is
     * stored as text, so any scalar is coerced to a string here (null kept as null)
     * so the `string` rule does not reject an otherwise valid answer.
     */
    protected function prepareForValidation(): void
    {
        $answers = $this->input('answers');

        if (! is_array($answers)) {
            return;
        }

        $this->merge([
            'answers' => array_map(
                fn ($answer) => is_scalar($answer) ? (string) $answer : $answer,
                $answers,
            ),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'answers' => ['nullable', 'array'],
            'answers.*' => ['nullable', 'string', 'max:10000'],
        ];
    }

    /**
     * The answers as a question-id => answer map.
     *
     * @return array<int, string|null>
     */
    public function answers(): array
    {
        $answers = [];

        foreach ((array) $this->validated('answers', []) as $questionId => $answer) {
            $answers[(int) $questionId] = $answer === null ? null : (string) $answer;
        }

        return $answers;
    }
}
