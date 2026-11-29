<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdatePromptRequest;
use App\Models\Prompt;
use App\Repositories\Contracts\PromptRepository;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The prompts the application sends to its agents, editable in place.
 *
 * Prompts are not created or deleted here: each one is looked up by a slug the
 * code names (see the `PromptSeeder`), so an extra row would reach no agent and
 * a missing one would break the service that asks for it.
 */
class PromptController extends Controller
{
    public function __construct(private PromptRepository $prompts) {}

    public function index(): Response
    {
        return Inertia::render('Prompts/Index', [
            // The list shows what each prompt is for, not its text, so the
            // bodies — thousands of characters each — stay out of the payload.
            'prompts' => $this->prompts->allOrderedByName(
                ['id', 'slug', 'name', 'description', 'updated_at'],
            ),
        ]);
    }

    public function edit(Prompt $prompt): Response
    {
        return Inertia::render('Prompts/Edit', [
            'prompt' => $prompt,
        ]);
    }

    public function update(UpdatePromptRequest $request, Prompt $prompt): RedirectResponse
    {
        $this->prompts->update($prompt, [
            'name' => $request->validated('name'),
            'description' => $request->validated('description'),
            'prompt' => $request->validated('prompt'),
        ]);

        $this->toast('Prompt mentve.');

        return to_route('prompts.index');
    }
}
