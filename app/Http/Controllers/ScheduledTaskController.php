<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreScheduledTaskRequest;
use App\Http\Requests\UpdateScheduledTaskRequest;
use App\Models\ScheduledTask;
use App\Repositories\Contracts\AgentRepository;
use App\Repositories\Contracts\ProjectRepository;
use App\Repositories\Contracts\ScheduledTaskRepository;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class ScheduledTaskController extends Controller
{
    public function __construct(
        private ScheduledTaskRepository $scheduledTasks,
        private AgentRepository $agents,
        private ProjectRepository $projects,
    ) {}

    public function index(): Response
    {
        return Inertia::render('ScheduledTasks/Index', [
            'scheduledTasks' => $this->scheduledTasks->allForIndex(),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('ScheduledTasks/Create', [
            'agents' => $this->agentOptions(),
            'projects' => $this->projectOptions(),
        ]);
    }

    public function store(StoreScheduledTaskRequest $request): RedirectResponse
    {
        // Seed last_run_at to now so the task fires from its next occurrence
        // instead of immediately catching up the most recent past one.
        $this->scheduledTasks->create([
            ...$request->validated(),
            'last_run_at' => now(),
        ]);

        $this->toast('Ütemezett feladat létrehozva.');

        return redirect()->route('scheduled-tasks.index');
    }

    public function edit(ScheduledTask $scheduledTask): Response
    {
        return Inertia::render('ScheduledTasks/Edit', [
            'scheduledTask' => $scheduledTask,
            'agents' => $this->agentOptions(),
            'projects' => $this->projectOptions(),
        ]);
    }

    public function update(UpdateScheduledTaskRequest $request, ScheduledTask $scheduledTask): RedirectResponse
    {
        $this->scheduledTasks->update($scheduledTask, $request->validated());

        $this->toast('Ütemezett feladat frissítve.');

        return redirect()->route('scheduled-tasks.index');
    }

    public function destroy(ScheduledTask $scheduledTask): RedirectResponse
    {
        $this->scheduledTasks->delete($scheduledTask);

        $this->toast('Ütemezett feladat eltávolítva.');

        return redirect()->route('scheduled-tasks.index');
    }

    /**
     * Agents a scheduled task can run, for the form's agent select.
     *
     * @return list<array{id: int, name: string, avatar_url: string|null}>
     */
    private function agentOptions(): array
    {
        $options = [];

        foreach ($this->agents->allOrderedByName(['id', 'name', 'avatar_path', 'updated_at']) as $agent) {
            $options[] = ['id' => $agent->id, 'name' => $agent->name, 'avatar_url' => $agent->avatar_url];
        }

        return $options;
    }

    /**
     * Projects a scheduled task can run against, for the form's project select.
     *
     * @return list<array{id: int, name: string}>
     */
    private function projectOptions(): array
    {
        $options = [];

        foreach ($this->projects->allOrderedByName(['id', 'name']) as $project) {
            $options[] = ['id' => $project->id, 'name' => $project->name];
        }

        return $options;
    }
}
