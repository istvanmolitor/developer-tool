<?php

namespace App\Http\Controllers;

use App\Enums\ProjectContainerStatus;
use App\Http\Requests\StoreProjectRequest;
use App\Http\Requests\UpdateProjectRequest;
use App\Jobs\StartProjectSandbox;
use App\Jobs\StopProjectSandbox;
use App\Jobs\StopSandboxContainer;
use App\Models\Project;
use App\Repositories\Contracts\AgentContextRepository;
use App\Repositories\Contracts\AgentRepository;
use App\Repositories\Contracts\ProjectRepository;
use App\Repositories\Contracts\StackRepository;
use App\Services\ProjectService;
use App\Services\ProjectStackWriter;
use App\Services\Sandbox\ProjectSandbox;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ProjectController extends Controller
{
    public function __construct(
        private ProjectService $projects,
        private ProjectRepository $projectRepository,
        private AgentRepository $agents,
        private AgentContextRepository $agentContexts,
        private StackRepository $stacks,
        private ProjectStackWriter $stackWriter,
    ) {}

    public function index(): Response
    {
        return Inertia::render('Projects/Index', [
            'projects' => $this->projectRepository->allWithRunStats(),
            'projects_path' => $this->projects->projectsPath(),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('Projects/Create', [
            'projects_path' => $this->projects->projectsPath(),
            'directories' => $this->projects->availableDirectories(),
            'stacks' => $this->stacks->allOrderedByName(['id', 'name']),
        ]);
    }

    public function store(StoreProjectRequest $request): RedirectResponse
    {
        $project = $this->projects->createProject($request->validated());

        $this->toast($project->provision_status->isInProgress()
            ? 'Projekt létrehozva, a mappa előkészítése folyamatban.'
            : 'Projekt létrehozva.');

        return redirect()->route('projects.index');
    }

    public function show(Project $project): Response
    {
        $project->loadCount([
            'tasks',
            'documents',
            'attachments',
            'promptRuns as runs_count',
        ]);

        $sandboxEnabled = (bool) config('developer-tool.sandbox.enabled');

        // The container claude runs in for this project: the project's own
        // sandbox sidecar when the sandbox is on, otherwise the shared queue
        // worker. Shown on the page so you know where to exec (e.g. to re-login).
        $claudeContainer = $sandboxEnabled
            ? app(ProjectSandbox::class)->containerName($project)
            : (string) config('developer-tool.claude.container');

        // The command to open a shell in that container. The sandbox sidecar
        // (project-runner image) runs as `node` and is addressed by its
        // container_name with plain `docker exec`; the shared queue worker is a
        // compose service reached via `docker compose exec` as `sail`.
        $enterCommand = $sandboxEnabled
            ? 'docker exec -it '.$claudeContainer.' bash'
            : 'docker compose exec -u sail '.$claudeContainer.' bash';

        return Inertia::render('Projects/Show', [
            'project' => $project,
            'last_run_at' => $project->promptRuns()->max('prompt_runs.created_at'),
            'sandbox_enabled' => $sandboxEnabled,
            'claude_container' => $claudeContainer,
            'claude_container_command' => $enterCommand,
        ]);
    }

    /**
     * The prompt form plus the project's prompt runs from the search index,
     * filterable by text (prompt and output), status and agent, and paginated.
     */
    /**
     * How many of the latest messages the project chat shows.
     */
    private const CHAT_MESSAGE_LIMIT = 30;

    /**
     * The project's chat: a live conversation (like the dashboard's), showing
     * the project's latest messages across agents, with an agent picker that
     * continues that agent's conversation on this project.
     */
    public function prompts(Request $request, Project $project): Response
    {
        return Inertia::render('Projects/Prompts', [
            'project' => $project,
            'agents' => $this->agents->allOrderedByName(['id', 'name', 'avatar_path', 'updated_at'])
                ->map->only(['id', 'name', 'avatar_url'])->values(),
            'runs' => $project->promptRuns()
                ->with('agent:id,name,avatar_path')
                ->latest('prompt_runs.created_at')
                ->limit(self::CHAT_MESSAGE_LIMIT)
                ->get(),
            'contexts' => $this->agentContexts->latestPerAgentForProjectUser($project, $request->user()),
        ]);
    }

    public function edit(Project $project): Response
    {
        return Inertia::render('Projects/Edit', [
            'project' => $project,
            'stacks' => $this->stacks->allOrderedByName(['id', 'name']),
        ]);
    }

    public function update(UpdateProjectRequest $request, Project $project): RedirectResponse
    {
        $validated = $request->validated();

        $this->projectRepository->update($project, $validated);

        // Reflect the (possibly changed) stack assignment in the project's
        // CLAUDE.md so the developing agents pick it up on their next run. The
        // repository mutated $project in place, so reloading the relation picks
        // up the new stack_id.
        $this->stackWriter->write($project->load('stack'));

        $this->toast('Projekt frissítve.');

        return redirect()->route('projects.show', $project);
    }

    /**
     * Start the project's sandbox sidecar. The actual docker work runs on the
     * queue (the only tier with docker access); here the status is set to
     * "starting" for immediate feedback and the job reconciles it to the real
     * state. The sandbox must be enabled (plan.md II./7.1, II./7.3).
     */
    public function startSandbox(Project $project): RedirectResponse
    {
        if (! config('developer-tool.sandbox.enabled')) {
            $this->toast('A projekt-sandbox nincs bekapcsolva.', 'error');

            return back();
        }

        $project->forceFill(['container_status' => ProjectContainerStatus::Starting])->save();

        StartProjectSandbox::dispatch($project);

        $this->toast('A projekt konténerének indítása elindult.');

        return back();
    }

    /**
     * Stop the project's sandbox sidecar (queued, like {@see startSandbox()}).
     */
    public function stopSandbox(Project $project): RedirectResponse
    {
        if (! config('developer-tool.sandbox.enabled')) {
            $this->toast('A projekt-sandbox nincs bekapcsolva.', 'error');

            return back();
        }

        $project->forceFill(['container_status' => ProjectContainerStatus::Stopping])->save();

        StopProjectSandbox::dispatch($project);

        $this->toast('A projekt konténerének leállítása elindult.');

        return back();
    }

    public function destroy(Project $project): RedirectResponse
    {
        // A running sandbox is stopped on delete — reversible, but no orphaned
        // container should outlive the project record. Addressed by name so the
        // job survives the row's deletion and never resurrects it (plan.md II./7.4).
        if (config('developer-tool.sandbox.enabled') && $project->container_status !== ProjectContainerStatus::Stopped) {
            StopSandboxContainer::dispatch($project->name);
        }

        $this->projectRepository->delete($project);

        $this->toast('Projekt eltávolítva.');

        return redirect()->route('projects.index');
    }
}
