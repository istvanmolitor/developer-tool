<?php

namespace Database\Factories;

use App\Enums\QuestionType;
use App\Models\Questionnaire;
use App\Models\QuestionnaireQuestion;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<QuestionnaireQuestion>
 */
class QuestionnaireQuestionFactory extends Factory
{
    protected $model = QuestionnaireQuestion::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'questionnaire_id' => Questionnaire::factory(),
            'label' => $this->faker->sentence(6),
            'type' => QuestionType::Text,
            'options' => null,
            'required' => false,
            'answer' => null,
            'position' => 0,
        ];
    }

    public function required(): static
    {
        return $this->state(fn (): array => ['required' => true]);
    }
}
