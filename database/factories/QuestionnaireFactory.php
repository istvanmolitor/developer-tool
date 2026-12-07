<?php

namespace Database\Factories;

use App\Enums\QuestionnaireStatus;
use App\Models\Project;
use App\Models\Questionnaire;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Questionnaire>
 */
class QuestionnaireFactory extends Factory
{
    protected $model = Questionnaire::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'project_id' => Project::factory(),
            'created_by_agent_id' => null,
            'recipient_user_id' => null,
            'recipient_email' => $this->faker->safeEmail(),
            'title' => $this->faker->sentence(4),
            'description' => $this->faker->optional()->paragraph(),
            'token' => Str::random(64),
            'status' => QuestionnaireStatus::Draft,
        ];
    }

    public function sent(): static
    {
        return $this->state(fn (): array => ['status' => QuestionnaireStatus::Sent, 'sent_at' => now()]);
    }

    public function answered(): static
    {
        return $this->state(fn (): array => [
            'status' => QuestionnaireStatus::Answered,
            'sent_at' => now(),
            'answered_at' => now(),
        ]);
    }
}
