<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreStackRequest;
use App\Http\Requests\UpdateStackRequest;
use App\Models\Stack;
use App\Repositories\Contracts\StackRepository;
use App\Services\ProjectStackWriter;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class StackController extends Controller
{
    public function __construct(
        private StackRepository $stacks,
        private ProjectStackWriter $stackWriter,
    ) {}

    public function index(): Response
    {
        return Inertia::render('Stacks/Index', [
            'stacks' => $this->stacks->allWithProjectCounts(),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('Stacks/Create');
    }

    public function store(StoreStackRequest $request): RedirectResponse
    {
        $this->stacks->create($request->validated());

        $this->toast('Stack létrehozva.');

        return redirect()->route('stacks.index');
    }

    public function edit(Stack $stack): Response
    {
        return Inertia::render('Stacks/Edit', [
            'stack' => $stack,
        ]);
    }

    public function update(UpdateStackRequest $request, Stack $stack): RedirectResponse
    {
        $this->stacks->update($stack, $request->validated());

        // A stack's fields changed, so refresh the CLAUDE.md of every project
        // that uses it.
        $this->rewriteAssignedProjects($stack);

        $this->toast('Stack frissítve.');

        return redirect()->route('stacks.index');
    }

    public function destroy(Stack $stack): RedirectResponse
    {
        // Capture the assigned projects before the delete nulls their stack_id,
        // so their CLAUDE.md stack block can be cleaned up afterwards.
        $projects = $stack->projects()->get();

        $this->stacks->delete($stack);

        foreach ($projects as $project) {
            $project->setRelation('stack', null);
            $this->stackWriter->write($project);
        }

        $this->toast('Stack eltávolítva.');

        return redirect()->route('stacks.index');
    }

    /**
     * Re-write the stack block in the CLAUDE.md of every project assigned to the
     * given stack.
     */
    private function rewriteAssignedProjects(Stack $stack): void
    {
        $stack->loadMissing('projects');

        foreach ($stack->projects as $project) {
            $project->setRelation('stack', $stack);
            $this->stackWriter->write($project);
        }
    }
}
