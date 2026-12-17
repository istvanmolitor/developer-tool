<?php

namespace App\Http\Controllers;

use App\Enums\SprintStatus;
use App\Http\Requests\StoreSprintRequest;
use App\Http\Requests\UpdateSprintRequest;
use App\Models\Project;
use App\Models\Sprint;
use App\Repositories\Contracts\SprintRepository;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class SprintController extends Controller
{
    public function __construct(
        private SprintRepository $sprints,
    ) {}

    public function index(Project $project): Response
    {
        return Inertia::render('Projects/Sprints/Index', [
            'project' => $project,
            'sprints' => $this->sprints->forProjectWithTaskCounts($project),
            'statuses' => $this->statusOptions(),
        ]);
    }

    public function create(Project $project): Response
    {
        return Inertia::render('Projects/Sprints/Create', [
            'project' => $project,
            'statuses' => $this->statusOptions(),
        ]);
    }

    public function store(StoreSprintRequest $request, Project $project): RedirectResponse
    {
        // project_id is guarded, so compose the sprint through the relation.
        $sprint = $project->sprints()->make($request->validated());
        $this->sprints->save($sprint);

        $this->toast('Sprint létrehozva.');

        return redirect()->route('projects.sprints.index', $project);
    }

    public function edit(Project $project, Sprint $sprint): Response
    {
        return Inertia::render('Projects/Sprints/Edit', [
            'project' => $project,
            'sprint' => $sprint,
            'statuses' => $this->statusOptions(),
        ]);
    }

    public function update(UpdateSprintRequest $request, Project $project, Sprint $sprint): RedirectResponse
    {
        $this->sprints->update($sprint, $request->validated());

        $this->toast('Sprint frissítve.');

        return redirect()->route('projects.sprints.index', $project);
    }

    public function destroy(Project $project, Sprint $sprint): RedirectResponse
    {
        // The sprint's tasks keep existing; their sprint_id is nulled by the FK.
        $this->sprints->delete($sprint);

        $this->toast('Sprint törölve.');

        return redirect()->route('projects.sprints.index', $project);
    }

    /**
     * Status values with Hungarian labels for the frontend selects.
     *
     * @return list<array{value: string, label: string}>
     */
    private function statusOptions(): array
    {
        return array_map(
            fn (SprintStatus $status): array => ['value' => $status->value, 'label' => $status->label()],
            SprintStatus::cases(),
        );
    }
}
