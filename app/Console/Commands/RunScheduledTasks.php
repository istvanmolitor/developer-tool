<?php

namespace App\Console\Commands;

use App\Models\ScheduledTask;
use App\Repositories\Contracts\ScheduledTaskRepository;
use App\Repositories\Contracts\ScheduledTaskRunRepository;
use App\Services\ClaudePromptRunner;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Cron\CronExpression;
use Illuminate\Console\Command;
use Throwable;

class RunScheduledTasks extends Command
{
    protected $signature = 'scheduled-tasks:run';

    protected $description = 'Az esedékes ütemezett feladatok promptjának besorolása futtatásra.';

    public function handle(
        ScheduledTaskRepository $scheduledTasks,
        ScheduledTaskRunRepository $scheduledTaskRuns,
        ClaudePromptRunner $runner,
    ): int {
        $timezone = config('developer-tool.scheduled_tasks_timezone');
        $now = now($timezone);

        $failed = false;
        $fired = 0;

        foreach ($scheduledTasks->due() as $task) {
            try {
                if (! $this->isDue($task, $now, $timezone)) {
                    continue;
                }

                $run = $runner->queueAgent($task->project, $task->agent, $task->prompt);

                // Mark the occurrence consumed only after it was queued, so a mid-loop
                // failure never marks an unfired task as run.
                $scheduledTasks->update($task, ['last_run_at' => now()]);

                // Log the firing: which task, which prompt run, when. Written after
                // last_run_at so a log failure cannot cause the occurrence to re-fire.
                $scheduledTaskRuns->create([
                    'scheduled_task_id' => $task->id,
                    'prompt_run_id' => $run->id,
                ]);

                $this->info("{$task->name}: besorolva.");
                $fired++;
            } catch (Throwable $exception) {
                report($exception);
                $this->error("{$task->name}: {$exception->getMessage()}");
                $failed = true;
            }
        }

        $this->info("Esedékes feladatok besorolva: {$fired}.");

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    /**
     * Whether the task's most recent scheduled occurrence has not been run yet.
     *
     * Comparing the previous run date against last_run_at (instead of an exact
     * isDue(now)) is self-healing — a minute the scheduler missed still fires on a
     * later tick — and idempotent: once last_run_at passes that occurrence, it
     * never fires again.
     */
    private function isDue(ScheduledTask $task, CarbonInterface $now, string $timezone): bool
    {
        $previous = Carbon::instance(
            (new CronExpression($task->cron_expression))->getPreviousRunDate($now, 0, true, $timezone)
        );

        return $task->last_run_at === null || $task->last_run_at->lt($previous);
    }
}
