<?php

namespace App\Repositories\Eloquent;

use App\Models\Stack;
use App\Repositories\Contracts\StackRepository;
use Illuminate\Database\Eloquent\Collection;

/**
 * @extends EloquentRepository<Stack>
 */
class EloquentStackRepository extends EloquentRepository implements StackRepository
{
    protected function model(): string
    {
        return Stack::class;
    }

    public function allOrderedByName(array $columns = ['*']): Collection
    {
        return $this->newQuery()->orderBy('name')->get($columns);
    }

    public function allWithProjectCounts(): Collection
    {
        return $this->newQuery()
            ->withCount('projects')
            ->orderBy('name')
            ->get();
    }
}
