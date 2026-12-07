<?php

namespace App\Repositories\Contracts;

use App\Enums\QuestionnaireStatus;
use App\Models\Project;
use App\Models\Questionnaire;
use Illuminate\Database\Eloquent\Collection;

/**
 * Data access for {@see Questionnaire} headers.
 *
 * Questions are reached as children of a questionnaire (`$questionnaire->questions()`);
 * those relationship-scoped reads/writes stay on the relation. This repository
 * owns the top-level questionnaire lookups.
 *
 * @extends Repository<Questionnaire>
 */
interface QuestionnaireRepository extends Repository
{
    /**
     * Resolve a questionnaire by its link token, with its questions, or null.
     */
    public function findByToken(string $token): ?Questionnaire;

    /**
     * Resolve a questionnaire by id with its questions eager loaded, or null.
     */
    public function findWithQuestions(int $id): ?Questionnaire;

    /**
     * A project's questionnaires, newest first, optionally filtered by status.
     *
     * @return Collection<int, Questionnaire>
     */
    public function forProject(Project $project, ?QuestionnaireStatus $status = null): Collection;
}
