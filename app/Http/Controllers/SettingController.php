<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateCostSettingsRequest;
use App\Http\Requests\UpdateRunSettingsRequest;
use App\Repositories\Contracts\SettingRepository;
use App\Services\ClaudeAccountStatus;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class SettingController extends Controller
{
    public function __construct(private SettingRepository $settings) {}

    /**
     * Show the run-control settings tab.
     */
    public function edit(): Response
    {
        return Inertia::render('AppSettings/Running', [
            'settings' => [
                'auto_start_tasks' => $this->settings->flag('auto_start_tasks'),
                'pause_prompt_runs' => $this->settings->flag('pause_prompt_runs'),
            ],
        ]);
    }

    /**
     * Persist the run-control settings.
     */
    public function update(UpdateRunSettingsRequest $request): RedirectResponse
    {
        $this->settings->setFlag('auto_start_tasks', $request->boolean('auto_start_tasks'));
        $this->settings->setFlag('pause_prompt_runs', $request->boolean('pause_prompt_runs'));

        $this->toast(__('Beállítások mentve.'));

        return to_route('app-settings.edit');
    }

    /**
     * Show the cost-limit settings tab.
     */
    public function editCosts(): Response
    {
        return Inertia::render('AppSettings/Costs', [
            'settings' => [
                'daily_cost_limit_usd' => $this->settings->get('daily_cost_limit_usd'),
                'weekly_cost_limit_usd' => $this->settings->get('weekly_cost_limit_usd'),
            ],
        ]);
    }

    /**
     * Persist the cost-limit settings.
     */
    public function updateCosts(UpdateCostSettingsRequest $request): RedirectResponse
    {
        foreach (['daily_cost_limit_usd', 'weekly_cost_limit_usd'] as $limit) {
            $value = $request->input($limit);

            // An empty field means "no limit", stored as a missing value.
            $this->settings->set($limit, $value === null || $value === '' ? null : (string) (float) $value);
        }

        $this->toast(__('Beállítások mentve.'));

        return to_route('app-settings.costs.edit');
    }

    /**
     * Show the Claude account + usage tab: which account the headless `claude -p`
     * runs are logged in as, and how much of each usage window is left.
     */
    public function claude(ClaudeAccountStatus $status): Response
    {
        return Inertia::render('AppSettings/Claude', [
            'status' => $status->get(),
        ]);
    }
}
