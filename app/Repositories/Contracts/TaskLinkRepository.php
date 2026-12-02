<?php

namespace App\Repositories\Contracts;

use App\Enums\TaskLinkType;
use App\Models\Task;
use App\Models\TaskLink;
use Illuminate\Database\Eloquent\Collection;

/**
 * Data access for {@see TaskLink} rows and the queries the blocking gate needs.
 *
 * @extends Repository<TaskLink>
 */
interface TaskLinkRepository extends Repository
{
    /**
     * The existing link of this type between the ordered pair, if any.
     */
    public function findBetween(int $sourceTaskId, int $targetTaskId, TaskLinkType $type): ?TaskLink;

    /**
     * Ids of the tasks the given task waits for in the blocking graph,
     * irrespective of their status — used for cycle detection.
     *
     * @return list<int>
     */
    public function blockerIdsOf(int $taskId): array;

    /**
     * Tasks that must finish before the given task may run, and which are not
     * finished yet (status other than done/closed): sources of a `blocks` link
     * targeting it, plus targets of its own `depends_on` links.
     *
     * @return Collection<int, Task>
     */
    public function unfinishedBlockersOf(Task $task): Collection;

    /**
     * Tasks that were waiting on the given (now finished) task — the ones a
     * `blocks`/`depends_on` link ties to it — regardless of their own status.
     * The caller decides which of them are now fully unblocked and runnable.
     *
     * @return Collection<int, Task>
     */
    public function tasksWaitingOn(Task $task): Collection;
}
