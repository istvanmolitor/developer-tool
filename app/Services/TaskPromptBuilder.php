<?php

namespace App\Services;

use App\Models\Project;
use App\Models\Task;

class TaskPromptBuilder
{
    /**
     * Build the prompt that hands the task to its agent. The prompt only names the
     * task (id + project) and tells the agent to read its full context through the
     * tasks MCP `get-task` tool — the task's title, description, history, change log
     * and attachments all come from there, so this prompt stays minimal.
     *
     * The closing paragraph is the runtime guard against hand-off loops: a run is
     * started automatically whenever a task is reassigned to another agent, so the
     * agent is reminded to hand off only with real next work, forward in the chain,
     * and to break out to the project manager instead of bouncing a task back and
     * forth. This reaches every auto-run uniformly without touching agent prompts.
     *
     * An agent a mailbox is assigned to also gets the reminder to report back to the
     * customer when it closes a task that came from an e-mail: the agent's own system
     * prompt saying so is not enough — what the run is actually told to do is what
     * gets done (see {@see closingMailLines()}).
     */
    public function build(Project $project, Task $task): string
    {
        return implode("\n", [
            "Dolgozz a(z) #{$task->id} azonosítójú feladaton a(z) „{$project->name}” projektben.",
            '',
            "Először olvasd be a feladat teljes kontextusát a `get-task` eszközzel (task_id: {$task->id}): "
                .'a leírást, a hozzászólás-előzményt, a változásnaplót és a csatolt fájlokat. Ebből derül ki, '
                .'mi a dolgod és mi vonatkozik rád. Ezután a system promptod szerint dolgozz a feladaton: '
                .'állítsd a státuszt és naplózd a munkád hozzászólásként.',
            '',
            'Átadás (fontos — az átadás automatikusan elindítja a következő agentet, ezért legyen tudatos):',
            '- Csak akkor add tovább másik agentnek, ha tényleg van értelmes következő lépése vele; '
                .'előre a láncban, a megfelelő szakértőnek. Ugyanannak az agentnek nem kell átadni — '
                .'ha a te részed még nem kész, maradjon nálad.',
            '- Nézd meg a változásnaplóban, járt-e már nálad ez a feladat. Ha érdemi, új tennivaló nélkül '
                .'kapnád vissza, NE pattintsd vissza reflexből annak, aki épp neked adta — az végtelen '
                .'oda-vissza kört csinál. Végezd el a konkrét részed, vagy ha megakadt/körbejár, állítsd '
                .'`done` státuszra és add vissza a `project-manager`-nek döntésre, a komment írja le, miért.',
            '- A lánc mindig véget ér: a kész munka `done` státusszal a `project-manager`-hez kerül '
                .'lezárásra — nem pörög tovább.',
            ...$this->closingMailLines($task),
        ]);
    }

    /**
     * The reminder to report the result back to the customer, for an agent a mailbox
     * is assigned to. Such an agent closes tasks that were born from an e-mail, and
     * the sender is waiting for an answer; the `send-email` tool it gets from that
     * mailbox assignment is the way to send one.
     *
     * @return list<string>
     */
    private function closingMailLines(Task $task): array
    {
        if ($task->agent?->mailboxes()->exists() !== true) {
            return [];
        }

        return [
            '',
            'Ha ezt a feladatot most lezárod (`closed`) és e-mailből érkezett igényből született — '
                .'a leírásában ott a megrendelő neve és e-mail címe —, a lezárás után a `send-email` '
                .'eszközzel számolj be neki az eredményről: mi készült el, hol érhető el, mik a lényegi '
                .'megállapítások, és miben várunk döntést. Ez az eszköz rendelkezésedre áll, mert '
                .'postafiók van hozzád rendelve; nem ugyanaz, mint a `reply-email`, és nincs egyszeri korlátja.',
        ];
    }
}
