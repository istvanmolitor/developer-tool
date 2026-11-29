<?php

namespace App\Repositories\Contracts;

use App\Models\Prompt;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;

/**
 * Data access for the editable {@see Prompt} texts.
 *
 * @extends Repository<Prompt>
 */
interface PromptRepository extends Repository
{
    /**
     * Every prompt, alphabetical by name.
     *
     * @param  array<int, string>  $columns
     * @return Collection<int, Prompt>
     */
    public function allOrderedByName(array $columns = ['*']): Collection;

    /**
     * Resolve a prompt by its slug, or null when there is no such prompt.
     */
    public function bySlug(string $slug): ?Prompt;

    /**
     * Resolve a prompt by its slug or throw.
     *
     * A call site asks for a prompt it cannot work without, so a missing row is
     * an error worth surfacing rather than an empty prompt sent to an agent.
     *
     * @throws ModelNotFoundException
     */
    public function bySlugOrFail(string $slug): Prompt;

    /**
     * Upsert a prompt keyed by slug.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function upsertBySlug(string $slug, array $attributes): Prompt;
}
