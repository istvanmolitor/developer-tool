<?php

namespace App\Repositories\Contracts;

use App\Models\Stack;
use Illuminate\Database\Eloquent\Collection;

/**
 * Data access for {@see Stack} rows.
 *
 * @extends Repository<Stack>
 */
interface StackRepository extends Repository
{
    /**
     * Every stack, alphabetical.
     *
     * @param  array<int, string>  $columns
     * @return Collection<int, Stack>
     */
    public function allOrderedByName(array $columns = ['*']): Collection;

    /**
     * Every stack, alphabetical, with its assigned-project count
     * (`projects_count`) — the stacks index.
     *
     * @return Collection<int, Stack>
     */
    public function allWithProjectCounts(): Collection;

    /**
     * Resolve a single stack by its name or numeric id, or null if none matches.
     */
    public function resolveByNameOrId(string $identifier): ?Stack;
}
