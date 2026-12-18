<?php

namespace App\Services;

use App\Enums\TaskLinkType;
use App\Enums\TaskStatus;
use App\Exceptions\TaskHandoffException;
use App\Jobs\RunClaudePrompt;
use App\Mcp\Servers\TaskServer;
use App\Models\AgentContext;
use App\Models\Project;
use App\Models\PromptRun;
use App\Models\Sprint;
use App\Models\Task;
use App\Models\User;
use App\Repositories\Contracts\SettingRepository;
use App\Repositories\Contracts\TaskRepository;
use Illuminate\Support\Facades\Cache;
use RuntimeException;

/**
 * Minden feladat-létrehozás és -módosítás egyetlen belépési pontja, és a
 * soros, egy-dolgozós feldolgozó otthona.
 *
 * A működés két, egymástól független mechanizmusra épül:
 *
 *  - A feladatokat egy központi sor ({@see TaskRepository::executionQueue()})
 *    adja, fontossági sorrendben, a blokkoltak és a már foglaltak nélkül. A
 *    {@see processQueue()} a sor első elemét adja át az agentjének, de csak ha
 *    a rendszer nem foglalt. Minden releváns esemény (create/update/delete,
 *    futás vége, heartbeat) meghívja a feldolgozót.
 *  - A foglaltságot a task {@see Task::$held_by_agent_id} mezője jelzi: a
 *    diszpécseléskor beáll, a futás végén ({@see onRunFinished()}) automatikusan
 *    törlődik. Amíg van held task, a rendszer FOGLALT (nem indít újat), és a
 *    held task kívül van a soron — az agent bármit módosíthat rajta anélkül,
 *    hogy újraindulna. Az agentnek NEM kell elengednie, tehát nem is felejtheti el.
 *
 * A hurokvédelem a {@see enforceDoneHandoff()} kényszerből adódik: aki egy
 * (auto_run) feladatot „kész" (done) státuszba tesz, kötelezően egy MÁSIK,
 * jóváhagyó agentre adja át — sosem önmagára. Így egy `done` feladat mindig
 * más agenthez kerül, és nem indíthatja újra magát. A félbehagyott futás a
 * feladatot `in_progress`-ben hagyja, ami nem sorképes, így sem hurok, sem
 * holtpont nem keletkezik; az anti-ping-pong fegyelmet a futtatási prompt
 * ({@see TaskPromptBuilder}) adja, a vészfék a `pause_prompt_runs`
 * ({@see RunClaudePrompt}).
 */
class TaskService
{
    /**
     * The lock that keeps two concurrent triggers from both dispatching a run.
     */
    private const PROCESS_LOCK = 'tasks:process';

    public function __construct(
        private ClaudePromptRunner $runner,
        private TaskPromptBuilder $prompts,
        private TaskRepository $tasks,
        private SettingRepository $settings,
        private TaskLinkService $links,
    ) {}

    /**
     * A create-nél beállítandó auto_run alapértelmezés: a globális „feladatok
     * automatikus indítása" (auto_start_tasks) kapcsoló értéke.
     */
    public function getDefaultAutoRun(): bool
    {
        return $this->settings->flag('auto_start_tasks');
    }

    /**
     * Feladat létrehozása a megadott projekt alatt.
     *
     * Ha $parent meg van adva (subtask), a gyerek örökli a szülő auto_run
     * értékét, és egy `blocks` link jön létre (a gyerek blokkolja a szülőt), így
     * a szülő addig kiesik a sorból, amíg a gyerek el nem készül.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function create(Project $project, array $attributes, ?Task $parent = null): Task
    {
        // Subtasknál a gyerek a szülő auto_run értékét kapja; egyébként a
        // rendszer alapértelmezését (auto_start_tasks), függetlenül a hívótól.
        $attributes['auto_run'] = $parent !== null
            ? $parent->auto_run
            : $this->getDefaultAutoRun();

        // A project_id védett (guarded), ezért a reláción át állítjuk össze.
        $task = $project->tasks()->make($attributes);

        $userId = auth()->id();
        $task->created_by_user_id = $userId;
        $task->created_by_agent_id = $userId === null ? TaskServer::currentAgentId() : null;

        $task = $this->tasks->save($task);
        $task->setRelation('project', $project);

        if ($parent !== null) {
            // A gyerek blokkolja a szülőt: a szülő vár, amíg a gyerek kész nem lesz.
            $this->links->link($task, $parent, TaskLinkType::Blocks);
        }

        $this->processQueue();

        return $task;
    }

    /**
     * A megadott attribútumok alkalmazása egy meglévő feladatra és mentés.
     *
     * @param  array<string, mixed>  $attributes
     *
     * @throws TaskHandoffException ha egy auto_run feladat „kész" státuszba
     *                              kerülne jóváhagyó (≠ önmaga) agent nélkül.
     */
    public function update(Task $task, array $attributes): Task
    {
        $this->enforceDoneHandoff($task, $attributes);

        $task = $this->tasks->update($task, $attributes);

        $this->processQueue();

        return $task;
    }

    /**
     * Put a single task in a sprint, or clear it with null. A plain membership
     * change: sprint_id is not a tracked field and does not affect the run queue,
     * so this neither logs a change nor triggers queue processing.
     */
    public function setSprint(Task $task, ?int $sprintId): Task
    {
        return $this->tasks->update($task, ['sprint_id' => $sprintId]);
    }

    /**
     * Assign many of a project's tasks to a sprint at once. Scoped to the project
     * so a stray id can't touch another project's task. Returns how many rows
     * changed. A membership-only mass update — no change log, no queue work.
     *
     * @param  array<int, int>  $taskIds
     */
    public function assignTasksToSprint(Project $project, Sprint $sprint, array $taskIds): int
    {
        if ($taskIds === []) {
            return 0;
        }

        return $project->tasks()->whereIn('id', $taskIds)->update(['sprint_id' => $sprint->id]);
    }

    /**
     * Remove every task from the sprint (clear their sprint_id). The tasks keep
     * existing. Returns how many were removed.
     */
    public function clearSprint(Sprint $sprint): int
    {
        return $sprint->tasks()->update(['sprint_id' => null]);
    }

    /**
     * Egy már összeállított (új vagy módosított) feladat mentése.
     */
    public function save(Task $task): Task
    {
        return $this->tasks->save($task);
    }

    /**
     * A megadott feladat törlése.
     */
    public function delete(Task $task): void
    {
        $this->tasks->delete($task);

        $this->processQueue();
    }

    /**
     * A sor feldolgozása: ha a rendszer nem foglalt (nincs held task), a sor
     * első jogosult feladatát átadja az agentjének. Visszaadja, indult-e futás.
     *
     * Egy atomi lock védi a „nem foglalt? → indíts" lépést, hogy két párhuzamos
     * trigger (webkérés + queue worker) ne indítson egyszerre két futást.
     */
    public function processQueue(): bool
    {
        $lock = Cache::lock(self::PROCESS_LOCK, 10);

        if (! $lock->get()) {
            return false;
        }

        try {
            // Önjavítás: elengedjük a beragadt foglalásokat (held, de nincs
            // mögötte pending/running futás — pl. kimaradt onRunFinished), hogy
            // egy elveszett foglalás ne állítsa meg véglegesen a sort.
            $this->tasks->releaseStaleHolds();

            // Foglalt: már fog egy agent egy feladatot — nem veszünk ki újat.
            if ($this->tasks->hasHeldTask()) {
                return false;
            }

            $task = $this->tasks->nextInQueue();

            if ($task === null) {
                return false;
            }

            $this->run($task);

            return true;
        } finally {
            $lock->release();
        }
    }

    /**
     * Egy futás végén (siker vagy hiba) a feladat foglalása mindig feloldódik,
     * majd a feldolgozó megpróbálja a következő feladatot. A feladat végső
     * állapota (átadták-e, `in_progress`-ben maradt-e) dönti el, visszakerül-e
     * a sorba.
     */
    public function onRunFinished(Task $task): void
    {
        // Elengedés: a futás véget ért. A repón át írjuk (nem az update()-en),
        // hogy ne lépjen vissza a done-kényszerbe vagy a feldolgozóba.
        $this->tasks->update($task, ['held_by_agent_id' => null]);

        $this->processQueue();
    }

    /**
     * A feladat átadása a hozzárendelt agentnek: beállít egy prompt-futást, a
     * feladatot in_progress-be teszi ÉS az agentre foglalja (held_by), hogy a
     * következő kör már ne vegye ki a sorból. A beállított futást adja vissza.
     *
     * A státusz- és foglalás-írás a repón át megy (nem az update()-en), így ez
     * az írás sosem lép vissza a done-kényszerbe vagy a feldolgozóba.
     *
     * @throws RuntimeException ha a feladatnak nincs projektje vagy agentje.
     */
    public function run(Task $task, ?User $user = null): PromptRun
    {
        $project = $task->project;
        $agent = $task->agent;

        if ($project === null || $agent === null) {
            throw new RuntimeException("A(z) #{$task->id} feladatnak nincs projektje vagy hozzárendelt agentje.");
        }

        $run = $this->runner->queueInContext(
            AgentContext::forTask($task, $agent, $user),
            $this->prompts->build($project, $task),
        );

        $this->tasks->update($task, [
            'status' => TaskStatus::InProgress,
            'held_by_agent_id' => $agent->id,
        ]);

        return $run;
    }

    /**
     * Kikényszeríti, hogy egy auto_run feladat „kész" (done) státuszba csak úgy
     * kerülhessen, ha egyúttal egy MÁSIK, jóváhagyó agentre adják át — sosem a
     * dolgozóra (a módosítás előtti felelősre) magára. Ez a soros feldolgozó
     * önhurok-védelme: egy `done` feladat mindig más agenthez kerül, így a
     * dolgozó sosem veheti fel újra a saját kész feladatát.
     *
     * @param  array<string, mixed>  $attributes
     *
     * @throws TaskHandoffException
     */
    private function enforceDoneHandoff(Task $task, array $attributes): void
    {
        // Csak a done-ba való ÁTMENET érdekes (nem egy már kész feladat egyéb
        // szerkesztése), és csak auto_run feladatnál (csak ezek kerülnek a sorba,
        // tehát csak ezek hurkolhatnának).
        if (! array_key_exists('status', $attributes)) {
            return;
        }

        $newStatus = $attributes['status'];
        $newStatus = $newStatus instanceof TaskStatus ? $newStatus : TaskStatus::from((string) $newStatus);

        if ($newStatus !== TaskStatus::Done || $task->status === TaskStatus::Done) {
            return;
        }

        $resultingAutoRun = array_key_exists('auto_run', $attributes)
            ? (bool) $attributes['auto_run']
            : $task->auto_run;

        if (! $resultingAutoRun) {
            return;
        }

        // A „dolgozó" a módosítás ELŐTTI felelős; az eredmény felelőse ettől
        // különbözzön (és legyen megadva), különben a feladat önmagát indítaná újra.
        $workerAgentId = $task->agent_id;
        $resultingAgentId = array_key_exists('agent_id', $attributes)
            ? ($attributes['agent_id'] === null ? null : (int) $attributes['agent_id'])
            : $workerAgentId;

        if ($resultingAgentId === null || $resultingAgentId === $workerAgentId) {
            throw TaskHandoffException::approverRequired();
        }
    }
}
