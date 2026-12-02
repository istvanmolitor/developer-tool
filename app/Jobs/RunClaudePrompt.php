<?php

namespace App\Jobs;

use App\Enums\PromptRunStatus;
use App\Models\PromptRun;
use App\Models\Task;
use App\Repositories\Contracts\PromptRunRepository;
use App\Repositories\Contracts\SettingRepository;
use App\Services\ClaudePromptRunner;
use App\Services\TaskService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class RunClaudePrompt implements ShouldQueue
{
    use Queueable;

    /**
     * How long to wait before re-checking a paused run.
     */
    private const PAUSE_RECHECK_SECONDS = 30;

    /**
     * How long to wait before retrying a run that hit the Claude subscription
     * usage limit. The limit is global and time-based (e.g. a 5-hour window), so
     * a short poll just fails fast until it resets; a few minutes keeps the retry
     * cheap without stalling long past the reset.
     */
    private const USAGE_LIMIT_RETRY_SECONDS = 300;

    /**
     * The claude run can take a long while; give it room beyond the CLI timeout.
     */
    public int $timeout = 2100;

    public int $tries = 1;

    public function __construct(public PromptRun $promptRun) {}

    public function handle(ClaudePromptRunner $runner, SettingRepository $settings): void
    {
        // The global pause switch holds every pending run in the queue without
        // executing it (the emergency brake for a run-away loop). Keep the run
        // pending and re-queue a fresh check — a new dispatch, not release(),
        // so the single try isn't spent while paused.
        if ($settings->flag('pause_prompt_runs')) {
            self::dispatch($this->promptRun)->delay(now()->addSeconds(self::PAUSE_RECHECK_SECONDS));

            return;
        }

        $run = $runner->run($this->promptRun);

        // A Claude-előfizetés használati limitje (pl. az 5 órás keret) GLOBÁLIS és
        // átmeneti: minden futásra ugyanúgy hatna. Ha hibaként kezelnénk és
        // továbbgördítenénk a sort, egyetlen limit-esemény sorban végigégetné az
        // összes jogosult feladatot (mindet failed + in_progress állapotba lökve).
        // Ezért — a szünet-kapcsolóhoz hasonlóan — a futást függőben hagyjuk, a
        // feladat foglalását MEGTARTJUK (a sor nem indít mást), és később
        // újrapróbáljuk. Amint a keret visszaáll, a futás magától lefut.
        if ($this->hitUsageLimit($run)) {
            $run->forceFill([
                'status' => PromptRunStatus::Pending,
                'started_at' => null,
                'finished_at' => null,
                'exit_code' => null,
                'error_output' => null,
            ]);
            app(PromptRunRepository::class)->save($run);

            self::dispatch($this->promptRun)->delay(now()->addSeconds(self::USAGE_LIMIT_RETRY_SECONDS));

            return;
        }

        // A futás véget ért: ha feladathoz tartozott, a foglalást feloldjuk és a
        // soros feldolgozó továbbgördül a következő feladatra.
        $this->finishTask();
    }

    /**
     * True when a finished run failed because the Claude subscription hit its
     * usage limit (a transient, global condition), not because of a real error.
     * Only a failed run qualifies — a successful run that merely mentions the
     * words in its output is left alone.
     */
    private function hitUsageLimit(PromptRun $run): bool
    {
        if ($run->status !== PromptRunStatus::Failed) {
            return false;
        }

        $text = strtolower((string) $run->output.' '.(string) $run->error_output);

        foreach (['limit · resets', 'usage limit', 'hour limit', "you've hit your", 'rate limit'] as $needle) {
            if (str_contains($text, $needle)) {
                return true;
            }
        }

        return false;
    }

    public function failed(?Throwable $exception): void
    {
        $this->promptRun->forceFill([
            'status' => PromptRunStatus::Failed,
            'error_output' => $exception?->getMessage() ?? 'A feladat váratlanul meghiúsult.',
            'finished_at' => now(),
        ]);
        app(PromptRunRepository::class)->save($this->promptRun);

        // Hibás futásnál is feloldjuk a foglalást, hogy a sor ne akadjon meg;
        // a feladat in_progress-ben marad (nem sorképes), így nincs retry-hurok.
        $this->finishTask();
    }

    /**
     * Release the task's hold (if this run belonged to a task) and let the
     * serial processor pick up the next task. Chat/mailbox runs have no task.
     */
    private function finishTask(): void
    {
        $task = $this->promptRun->loadMissing('agentContext.task')->agentContext?->task;

        if ($task instanceof Task) {
            app(TaskService::class)->onRunFinished($task);
        }
    }
}
