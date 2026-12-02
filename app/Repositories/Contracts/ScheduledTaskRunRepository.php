<?php

namespace App\Repositories\Contracts;

use App\Models\ScheduledTaskRun;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/**
 * Data access for {@see ScheduledTaskRun} log rows.
 *
 * @extends Repository<ScheduledTaskRun>
 */
interface ScheduledTaskRunRepository extends Repository
{
    /**
     * The firings for the analysis list, paginated: each with its scheduled task
     * and the prompt run it queued (plus that run's project and agent). Filterable
     * by scheduled task, prompt-run status and project, and sortable.
     *
     * @param  array{scheduled_task: int|null, status: string|null, project: int|null}  $filters
     * @return LengthAwarePaginator<int, ScheduledTaskRun>
     */
    public function paginateFiltered(array $filters, string $sortColumn, string $sortDirection, int $perPage): LengthAwarePaginator;
}
