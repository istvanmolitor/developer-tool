<?php

namespace App\Services;

use App\Enums\PromptRunStatus;
use App\Enums\TaskStatus;
use App\Models\Agent;
use App\Models\PromptRun;
use App\Models\Sprint;
use App\Models\Task;
use App\Models\TaskChange;
use App\Repositories\Contracts\AgentRepository;
use App\Repositories\Contracts\SprintRepository;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Builds the display-ready analytics for a sprint's detail views from the raw
 * aggregates the {@see SprintRepository} returns: the task list summary, the
 * burndown + activity timeline, the economics (AI cost) breakdown and the
 * per-agent work rollup. Pure read model — never writes.
 *
 * Each sprint's tasks, prompt runs and status changes are fetched at most once
 * per request and memoised, so a page that needs the summary and a chart doesn't
 * query twice.
 */
class SprintStats
{
    /**
     * Longest date axis a burndown/activity chart is built for, so a sprint with
     * no dates and a stray old run can't blow up into thousands of buckets.
     */
    private const MAX_AXIS_DAYS = 180;

    /** @var array<int, Collection<int, Task>> */
    private array $tasksCache = [];

    /** @var array<int, Collection<int, PromptRun>> */
    private array $runsCache = [];

    /** @var array<int, Collection<int, TaskChange>> */
    private array $changesCache = [];

    public function __construct(
        private SprintRepository $sprints,
        private AgentRepository $agents,
    ) {}

    /**
     * Top-of-page summary shared by every sprint view: task totals and their
     * status breakdown, completion percentage, and the total AI cost and run
     * count booked against the sprint.
     *
     * @return array{
     *     task_count: int,
     *     done_count: int,
     *     done_pct: int,
     *     status_counts: list<array{status: string, label: string, count: int}>,
     *     total_cost: float,
     *     run_count: int
     * }
     */
    public function summary(Sprint $sprint): array
    {
        $tasks = $this->tasks($sprint);
        $runs = $this->runs($sprint);

        $total = $tasks->count();
        $done = $tasks->filter(fn (Task $task): bool => $this->isDone($task->status))->count();

        $statusCounts = [];
        foreach (TaskStatus::cases() as $status) {
            $count = $tasks->where('status', $status)->count();
            if ($count > 0) {
                $statusCounts[] = [
                    'status' => $status->value,
                    'label' => $status->label(),
                    'count' => $count,
                ];
            }
        }

        return [
            'task_count' => $total,
            'done_count' => $done,
            'done_pct' => $total > 0 ? (int) round($done / $total * 100) : 0,
            'status_counts' => $statusCounts,
            'total_cost' => $this->sumCost($runs),
            'run_count' => $runs->count(),
        ];
    }

    /**
     * The burndown: for each day of the sprint's period, how many tasks are
     * still open (total minus the tasks that had reached done/closed by that
     * day), against the ideal straight line from the full scope down to zero.
     *
     * @return array{dates: list<string>, remaining: list<int>, ideal: list<float>, total: int}
     */
    public function burndown(Sprint $sprint): array
    {
        $tasks = $this->tasks($sprint);
        $total = $tasks->count();
        $dates = $this->dateAxis($sprint);
        $doneDates = $this->taskDoneDates($sprint);

        $remaining = [];
        foreach ($dates as $date) {
            $completed = $doneDates->filter(fn (string $doneDate): bool => $doneDate <= $date)->count();
            $remaining[] = max(0, $total - $completed);
        }

        $count = count($dates);
        $ideal = [];
        foreach (array_keys($dates) as $index) {
            $ideal[] = $count > 1
                ? round($total * (1 - $index / ($count - 1)), 2)
                : (float) $total;
        }

        return [
            'dates' => $dates,
            'remaining' => $remaining,
            'ideal' => $ideal,
            'total' => $total,
        ];
    }

    /**
     * Development activity over the sprint's period: prompt runs started and USD
     * spent per day, plus the running cumulative cost.
     *
     * @return array{dates: list<string>, runs: list<int>, cost: list<float>, cumulative_cost: list<float>}
     */
    public function activity(Sprint $sprint): array
    {
        $runs = $this->runs($sprint);
        $dates = $this->dateAxis($sprint);

        $runsByDay = $runs->groupBy(fn (PromptRun $run): string => $this->day($run->created_at));
        $costByDay = $runsByDay->map(
            fn (Collection $dayRuns): float => $this->sumCost($dayRuns),
        );

        $runsSeries = [];
        $costSeries = [];
        $cumulative = [];
        $running = 0.0;
        foreach ($dates as $date) {
            $dayRuns = $runsByDay->get($date);
            $runsSeries[] = $dayRuns?->count() ?? 0;

            $dayCost = round((float) ($costByDay->get($date) ?? 0), 6);
            $costSeries[] = $dayCost;

            $running += $dayCost;
            $cumulative[] = round($running, 6);
        }

        return [
            'dates' => $dates,
            'runs' => $runsSeries,
            'cost' => $costSeries,
            'cumulative_cost' => $cumulative,
        ];
    }

    /**
     * The economics view: cost per task and per agent, plus the derived headline
     * figures (averages and the single most expensive task/agent). USD only.
     *
     * @return array{
     *     total_cost: float,
     *     run_count: int,
     *     tasks_with_cost: int,
     *     avg_per_task: float,
     *     avg_per_run: float,
     *     by_task: list<array{task_id: int, title: string, cost: float, run_count: int}>,
     *     by_agent: list<array{agent_id: int|null, name: string, avatar_url: string|null, cost: float, run_count: int, task_count: int}>,
     *     top_task: array{task_id: int, title: string, cost: float, run_count: int}|null,
     *     top_agent: array{agent_id: int|null, name: string, avatar_url: string|null, cost: float, run_count: int, task_count: int}|null
     * }
     */
    public function economics(Sprint $sprint): array
    {
        $runs = $this->runs($sprint);
        $titles = $this->tasks($sprint)->pluck('title', 'id');

        $byTask = $runs
            ->groupBy(fn (PromptRun $run): int => (int) $run->getAttribute('task_id'))
            ->map(fn (Collection $taskRuns, int $taskId): array => [
                'task_id' => $taskId,
                'title' => (string) ($titles->get($taskId) ?? '#'.$taskId),
                'cost' => $this->sumCost($taskRuns),
                'run_count' => $taskRuns->count(),
            ])
            ->filter(fn (array $row): bool => $row['cost'] > 0)
            ->sortByDesc('cost')
            ->values();

        $byAgent = $this->agentRollup($runs)
            ->map(fn (array $row): array => [
                'agent_id' => $row['agent_id'],
                'name' => $row['name'],
                'avatar_url' => $row['avatar_url'],
                'cost' => $row['cost'],
                'run_count' => $row['run_count'],
                'task_count' => $row['task_count'],
            ])
            ->filter(fn (array $row): bool => $row['cost'] > 0)
            ->sortByDesc('cost')
            ->values();

        $totalCost = $this->sumCost($runs);
        $tasksWithCost = $byTask->count();

        return [
            'total_cost' => $totalCost,
            'run_count' => $runs->count(),
            'tasks_with_cost' => $tasksWithCost,
            'avg_per_task' => $tasksWithCost > 0 ? round($totalCost / $tasksWithCost, 6) : 0.0,
            'avg_per_run' => $runs->count() > 0 ? round($totalCost / $runs->count(), 6) : 0.0,
            'by_task' => array_values($byTask->all()),
            'by_agent' => array_values($byAgent->all()),
            'top_task' => $byTask->first(),
            'top_agent' => $byAgent->first(),
        ];
    }

    /**
     * The per-agent work rollup: each agent that ran against the sprint with its
     * run count, outcome split, tasks touched, active time, spend and last
     * activity. Sorted by spend, then run count.
     *
     * @return list<array{
     *     agent_id: int|null, name: string, avatar_url: string|null, model: string|null,
     *     run_count: int, completed: int, failed: int, running: int, task_count: int,
     *     active_seconds: int, cost: float, last_activity: string|null
     * }>
     */
    public function agents(Sprint $sprint): array
    {
        return array_values(
            $this->agentRollup($this->runs($sprint))
                ->sortBy([['cost', 'desc'], ['run_count', 'desc']])
                ->values()
                ->all(),
        );
    }

    /**
     * A chronological feed (newest first, capped) merging the sprint's task
     * status transitions and its prompt runs — the raw story of what happened.
     *
     * @return list<array{
     *     type: 'status'|'run', at: string|null, task: array{id: int, title: string}|null,
     *     from: string|null, to: string|null,
     *     agent: array{name: string, avatar_url: string|null}|null,
     *     status: string|null, cost: float|null
     * }>
     */
    public function feed(Sprint $sprint, int $limit = 50): array
    {
        $titles = $this->tasks($sprint)->pluck('title', 'id');
        $agents = $this->agentsKeyed($this->runs($sprint));
        $items = collect();

        foreach ($this->runs($sprint) as $run) {
            $agentId = $run->getAttribute('agent_id');
            $taskId = (int) $run->getAttribute('task_id');
            $agent = $agentId === null ? null : $agents->get((int) $agentId);

            $items->push([
                'sort' => $run->created_at,
                'type' => 'run',
                'at' => $this->isoOrNull($run->created_at),
                'task' => $titles->has($taskId)
                    ? ['id' => $taskId, 'title' => (string) $titles->get($taskId)]
                    : null,
                'from' => null,
                'to' => null,
                'agent' => $agent === null ? null : ['name' => $agent->name, 'avatar_url' => $agent->avatar_url],
                'status' => $run->status->value,
                'cost' => $run->cost_usd === null ? null : (float) $run->cost_usd,
            ]);
        }

        foreach ($this->statusTransitions($sprint) as $change) {
            $taskId = (int) $change['task_id'];
            $items->push([
                'sort' => $change['at'],
                'type' => 'status',
                'at' => $change['at']?->toIso8601String(),
                'task' => $titles->has($taskId)
                    ? ['id' => $taskId, 'title' => (string) $titles->get($taskId)]
                    : null,
                'from' => $change['from'],
                'to' => $change['to'],
                'agent' => null,
                'status' => null,
                'cost' => null,
            ]);
        }

        return array_values(
            $items
                ->sortByDesc('sort')
                ->take($limit)
                ->map(fn (array $item): array => [
                    'type' => $item['type'],
                    'at' => $item['at'],
                    'task' => $item['task'],
                    'from' => $item['from'],
                    'to' => $item['to'],
                    'agent' => $item['agent'],
                    'status' => $item['status'],
                    'cost' => $item['cost'],
                ])
                ->all(),
        );
    }

    /**
     * Group the given runs by agent, resolving each agent's name/avatar/model.
     *
     * @param  Collection<int, PromptRun>  $runs
     * @return Collection<int, array{
     *     agent_id: int|null, name: string, avatar_url: string|null, model: string|null,
     *     run_count: int, completed: int, failed: int, running: int, task_count: int,
     *     active_seconds: int, cost: float, last_activity: string|null
     * }>
     */
    private function agentRollup(Collection $runs): Collection
    {
        $agents = $this->agentsKeyed($runs);

        return $runs
            // Key null agents under 0 so they group together under "System".
            ->groupBy(fn (PromptRun $run): int => (int) ($run->getAttribute('agent_id') ?? 0))
            ->map(function (Collection $agentRuns, int $agentKey) use ($agents): array {
                $agentId = $agentKey === 0 ? null : $agentKey;
                $agent = $agentId === null ? null : $agents->get($agentId);

                $activeSeconds = $agentRuns->sum(function (PromptRun $run): int {
                    if ($run->started_at === null || $run->finished_at === null) {
                        return 0;
                    }

                    // The model casts these to Carbon at runtime; parse so the
                    // computation holds whether a raw string or a date arrives.
                    $started = Carbon::parse($run->started_at);
                    $finished = Carbon::parse($run->finished_at);

                    return max(0, $finished->getTimestamp() - $started->getTimestamp());
                });

                return [
                    'agent_id' => $agentId,
                    'name' => $agent instanceof Agent ? $agent->name : 'Rendszer',
                    'avatar_url' => $agent instanceof Agent ? $agent->avatar_url : null,
                    'model' => $agent instanceof Agent ? $agent->model : null,
                    'run_count' => $agentRuns->count(),
                    'completed' => $agentRuns->where('status', PromptRunStatus::Completed)->count(),
                    'failed' => $agentRuns->where('status', PromptRunStatus::Failed)->count(),
                    'running' => $agentRuns->whereIn('status', [PromptRunStatus::Pending, PromptRunStatus::Running])->count(),
                    'task_count' => $agentRuns->pluck('task_id')->filter()->unique()->count(),
                    'active_seconds' => (int) $activeSeconds,
                    'cost' => $this->sumCost($agentRuns),
                    'last_activity' => $this->isoOrNull($agentRuns->max('created_at')),
                ];
            })
            ->values();
    }

    /**
     * The sprint's status transitions reduced to {task_id, at, from, to} rows,
     * only where a status actually changed, oldest first.
     *
     * @return list<array{task_id: int, at: CarbonImmutable|Carbon|null, from: string|null, to: string|null}>
     */
    private function statusTransitions(Sprint $sprint): array
    {
        $rows = [];
        foreach ($this->changes($sprint) as $change) {
            $status = $change->changes['status'] ?? null;
            if ($status === null) {
                continue;
            }

            $rows[] = [
                'task_id' => $change->task_id,
                'at' => $change->created_at,
                'from' => $this->statusLabel($status['old'] ?? null),
                'to' => $this->statusLabel($status['new'] ?? null),
            ];
        }

        return $rows;
    }

    /**
     * Each currently-done task's completion date (Y-m-d) — the day it last moved
     * into done/closed. Tasks never completed are absent.
     *
     * @return Collection<int, string>
     */
    private function taskDoneDates(Sprint $sprint): Collection
    {
        $tasks = $this->tasks($sprint);
        $changes = $this->changes($sprint);

        // Latest "moved into done/closed" day per task (changes are oldest-first,
        // so a later entry overwrites an earlier one).
        $fromLog = [];
        foreach ($changes as $change) {
            $new = $change->changes['status']['new'] ?? null;
            if ($new !== null && $this->isDone($new)) {
                $fromLog[$change->task_id] = $this->day($change->created_at);
            }
        }

        $doneDates = [];
        foreach ($tasks as $task) {
            if (! $this->isDone($task->status)) {
                continue;
            }

            // Prefer the log; fall back to the task's own updated_at for tasks
            // completed before the change log existed or created already done.
            $doneDates[$task->id] = $fromLog[$task->id] ?? $this->day($task->updated_at ?? $task->created_at);
        }

        return collect($doneDates);
    }

    /**
     * The continuous Y-m-d axis both time charts share: the sprint's period when
     * set, otherwise spanned from the earliest task/run to today, capped.
     *
     * @return list<string>
     */
    private function dateAxis(Sprint $sprint): array
    {
        $tasks = $this->tasks($sprint);
        $runs = $this->runs($sprint);

        $candidates = collect([
            $sprint->start_date,
            ...$tasks->pluck('created_at'),
            ...$runs->pluck('created_at'),
        ])->filter();

        $start = $sprint->start_date
            ? CarbonImmutable::parse($sprint->start_date)->startOfDay()
            : ($candidates->min() ? CarbonImmutable::parse($candidates->min())->startOfDay() : CarbonImmutable::now()->startOfDay());

        $endCandidates = collect([
            $sprint->end_date,
            CarbonImmutable::now(),
            ...$runs->pluck('created_at'),
        ])->filter();

        $end = $sprint->end_date
            ? CarbonImmutable::parse($sprint->end_date)->startOfDay()
            : CarbonImmutable::parse($endCandidates->max())->startOfDay();

        if ($end->lt($start)) {
            $end = $start;
        }

        // Never render more than the cap: clamp the window to its last days.
        if ($start->diffInDays($end) > self::MAX_AXIS_DAYS) {
            $start = $end->subDays(self::MAX_AXIS_DAYS);
        }

        $dates = [];
        for ($day = $start; $day->lte($end); $day = $day->addDay()) {
            $dates[] = $day->toDateString();
        }

        return $dates;
    }

    /**
     * Agents that appear in the given runs, keyed by id, with the columns the
     * views need (name/avatar/model). One query.
     *
     * @param  Collection<int, PromptRun>  $runs
     * @return Collection<int, Agent>
     */
    private function agentsKeyed(Collection $runs): Collection
    {
        $ids = $runs->pluck('agent_id')->filter()->unique()->values();

        if ($ids->isEmpty()) {
            return collect();
        }

        return $this->agents->byIdsKeyed($ids->all(), ['id', 'name', 'model', 'avatar_path', 'updated_at']);
    }

    /**
     * @param  Collection<int, PromptRun>  $runs
     */
    private function sumCost(Collection $runs): float
    {
        return round((float) $runs->sum(fn (PromptRun $run): float => (float) $run->cost_usd), 6);
    }

    private function isDone(TaskStatus|string|null $status): bool
    {
        $value = $status instanceof TaskStatus ? $status->value : $status;

        return $value === TaskStatus::Done->value || $value === TaskStatus::Closed->value;
    }

    private function statusLabel(?string $value): ?string
    {
        return $value === null ? null : (TaskStatus::tryFrom($value)?->label() ?? $value);
    }

    private function day(CarbonImmutable|Carbon|string|null $value): string
    {
        return $value === null ? '' : Carbon::parse($value)->toDateString();
    }

    private function isoOrNull(mixed $value): ?string
    {
        return $value instanceof CarbonInterface ? $value->toIso8601String() : null;
    }

    /**
     * @return Collection<int, Task>
     */
    private function tasks(Sprint $sprint): Collection
    {
        return $this->tasksCache[$sprint->id] ??= $this->sprints->tasksForStats($sprint);
    }

    /**
     * @return Collection<int, PromptRun>
     */
    private function runs(Sprint $sprint): Collection
    {
        return $this->runsCache[$sprint->id] ??= $this->sprints->runsForTimeline($sprint);
    }

    /**
     * @return Collection<int, TaskChange>
     */
    private function changes(Sprint $sprint): Collection
    {
        return $this->changesCache[$sprint->id] ??= $this->sprints->statusChanges($sprint);
    }
}
