<?php

namespace App\Repositories\Eloquent;

use App\Models\Prompt;
use App\Repositories\Contracts\PromptRepository;
use Illuminate\Database\Eloquent\Collection;

/**
 * @extends EloquentRepository<Prompt>
 */
class EloquentPromptRepository extends EloquentRepository implements PromptRepository
{
    protected function model(): string
    {
        return Prompt::class;
    }

    public function allOrderedByName(array $columns = ['*']): Collection
    {
        return $this->newQuery()->orderBy('name')->get($columns);
    }

    public function bySlug(string $slug): ?Prompt
    {
        return $this->newQuery()->where('slug', $slug)->first();
    }

    public function bySlugOrFail(string $slug): Prompt
    {
        return $this->newQuery()->where('slug', $slug)->firstOrFail();
    }

    public function upsertBySlug(string $slug, array $attributes): Prompt
    {
        return $this->newQuery()->updateOrCreate(['slug' => $slug], $attributes);
    }
}
