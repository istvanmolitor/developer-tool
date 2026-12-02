<?php

namespace App\Mcp\Tools;

use App\Enums\TaskLinkType;
use App\Repositories\Contracts\TaskLinkRepository;
use App\Services\TaskLinkService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\Rules\Enum;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;

#[Name('unlink-tasks')]
#[Title('Feladatkapcsolat törlése')]
#[Description('Két feladat közötti kapcsolat megszüntetése. Ugyanazt a forrás → cél irányt és típust add meg, amivel a kapcsolat létrejött (a get-task „links" szekciójában látható).')]
class UnlinkTasksTool extends LoggedTool
{
    public function run(Request $request, TaskLinkRepository $linkRepository, TaskLinkService $links): Response
    {
        $validated = $request->validate([
            'source_task_id' => ['required', 'integer'],
            'target_task_id' => ['required', 'integer'],
            'type' => ['required', new Enum(TaskLinkType::class)],
        ]);

        $type = TaskLinkType::from($validated['type']);

        $link = $linkRepository->findBetween(
            $validated['source_task_id'],
            $validated['target_task_id'],
            $type,
        );

        if ($link === null) {
            return Response::error('Nincs ilyen kapcsolat a két feladat között a megadott iránnyal és típussal.');
        }

        $links->unlink($link);

        return Response::json([
            'message' => 'Kapcsolat törölve.',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'source_task_id' => $schema->integer()
                ->description('A forrás feladat azonosítója.')
                ->required(),
            'target_task_id' => $schema->integer()
                ->description('A cél feladat azonosítója.')
                ->required(),
            'type' => $schema->string()
                ->description('A törlendő kapcsolat típusa.')
                ->enum(array_map(fn (TaskLinkType $type): string => $type->value, TaskLinkType::cases()))
                ->required(),
        ];
    }
}
