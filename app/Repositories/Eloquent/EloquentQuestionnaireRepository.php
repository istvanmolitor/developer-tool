<?php

namespace App\Repositories\Eloquent;

use App\Enums\QuestionnaireStatus;
use App\Models\Project;
use App\Models\Questionnaire;
use App\Repositories\Contracts\QuestionnaireRepository;
use Illuminate\Database\Eloquent\Collection;

/**
 * @extends EloquentRepository<Questionnaire>
 */
class EloquentQuestionnaireRepository extends EloquentRepository implements QuestionnaireRepository
{
    protected function model(): string
    {
        return Questionnaire::class;
    }

    public function findByToken(string $token): ?Questionnaire
    {
        return $this->newQuery()
            ->with(['questions', 'recipientMailAddress'])
            ->where('token', $token)
            ->first();
    }

    public function findWithQuestions(int $id): ?Questionnaire
    {
        return $this->newQuery()
            ->with(['questions', 'agentContext', 'recipientMailAddress'])
            ->find($id);
    }

    public function forProject(Project $project, ?QuestionnaireStatus $status = null): Collection
    {
        return $this->newQuery()
            ->whereHas('agentContext', fn ($query) => $query->where('project_id', $project->id))
            ->when($status !== null, fn ($query) => $query->where('status', $status->value))
            ->with('recipientMailAddress')
            ->withCount('questions')
            ->latest()
            ->get();
    }
}
