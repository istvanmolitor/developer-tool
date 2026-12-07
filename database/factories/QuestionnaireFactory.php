<?php

namespace Database\Factories;

use App\Enums\QuestionnaireStatus;
use App\Models\Agent;
use App\Models\AgentContext;
use App\Models\MailAddress;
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
            'agent_context_id' => AgentContext::factory(),
            'recipient_mail_address_id' => MailAddress::factory(),
            'title' => $this->faker->sentence(4),
            'description' => $this->faker->optional()->paragraph(),
            'token' => Str::random(64),
            'status' => QuestionnaireStatus::Draft,
        ];
    }

    /**
     * Anchor the questionnaire to a context in the given project (optionally as a
     * given sending agent), so its project and agent resolve through the context.
     */
    public function forProject(Project $project, ?Agent $agent = null): static
    {
        return $this->state(fn (): array => [
            'agent_context_id' => AgentContext::factory()->state([
                'project_id' => $project->id,
                'agent_id' => $agent?->id,
            ]),
        ]);
    }

    /**
     * Send the questionnaire as the given agent (a fresh context in its project).
     */
    public function fromAgent(Agent $agent): static
    {
        return $this->state(fn (): array => [
            'agent_context_id' => AgentContext::factory()->state([
                'agent_id' => $agent->id,
            ]),
        ]);
    }

    /**
     * Address the questionnaire to a specific e-mail (recorded as a mail address).
     */
    public function recipient(string $email): static
    {
        return $this->state(fn (): array => [
            'recipient_mail_address_id' => MailAddress::factory()->state([
                'mail' => Str::lower($email),
            ]),
        ]);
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
