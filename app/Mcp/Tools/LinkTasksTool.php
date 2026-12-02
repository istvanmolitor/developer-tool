<?php

namespace App\Mcp\Tools;

use App\Enums\TaskLinkType;
use App\Exceptions\TaskLinkException;
use App\Mcp\Concerns\FormatsTasks;
use App\Repositories\Contracts\TaskRepository;
use App\Services\TaskLinkService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\Rules\Enum;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;

#[Name('link-tasks')]
#[Title('Feladatok összekapcsolása')]
#[Description('Két feladat közé Jira-szerű kapcsolatot hoz létre a forrás → (típus) → cél irányban. Típusok: blocks (a forrás blokkolja a célt), depends_on (a forrás függ a céltól), relates (laza kapcsolat), duplicates, clones, causes. A blocks és a depends_on FUNKCIONÁLIS: a blokkolt feladat automatikus indítása VÁR, amíg a blokkoló feladat kész (done/closed) nem lesz. Csak ugyanazon projekt feladatai kapcsolhatók össze.')]
class LinkTasksTool extends LoggedTool
{
    use FormatsTasks;

    public function run(Request $request, TaskRepository $tasks, TaskLinkService $links): Response
    {
        $validated = $request->validate([
            'source_task_id' => ['required', 'integer'],
            'target_task_id' => ['required', 'integer'],
            'type' => ['required', new Enum(TaskLinkType::class)],
        ]);

        $source = $tasks->find($validated['source_task_id']);

        if ($source === null) {
            return Response::error("Nincs {$validated['source_task_id']} azonosítójú feladat.");
        }

        $target = $tasks->find($validated['target_task_id']);

        if ($target === null) {
            return Response::error("Nincs {$validated['target_task_id']} azonosítójú feladat.");
        }

        $type = TaskLinkType::from($validated['type']);

        try {
            $link = $links->link($source, $target, $type);
        } catch (TaskLinkException $e) {
            return Response::error($e->getMessage());
        }

        return Response::json([
            'message' => "Kapcsolat létrehozva: „{$source->title}” {$type->outwardLabel()} „{$target->title}”.",
            'link' => $this->taskLinkToArray($link, $source),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'source_task_id' => $schema->integer()
                ->description('A forrás feladat azonosítója (amelyikből a kapcsolat indul).')
                ->required(),
            'target_task_id' => $schema->integer()
                ->description('A cél feladat azonosítója (amelyikre a kapcsolat mutat).')
                ->required(),
            'type' => $schema->string()
                ->description('A kapcsolat típusa a forrás → cél irányban. A blocks és depends_on visszatartja a blokkolt feladat automatikus indítását, amíg a blokkoló kész nem lesz.')
                ->enum(array_map(fn (TaskLinkType $type): string => $type->value, TaskLinkType::cases()))
                ->required(),
        ];
    }
}
