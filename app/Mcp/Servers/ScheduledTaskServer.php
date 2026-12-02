<?php

namespace App\Mcp\Servers;

use App\Mcp\Tools\CreateScheduledTaskTool;
use App\Mcp\Tools\DeleteScheduledTaskTool;
use App\Mcp\Tools\GetScheduledTaskTool;
use App\Mcp\Tools\ListScheduledTasksTool;
use App\Mcp\Tools\UpdateScheduledTaskTool;
use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Attributes\Instructions;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Version;
use Laravel\Mcp\Server\Tool;

#[Name('Developer Tool – Ütemezett feladatok')]
#[Version('1.0.0')]
#[Instructions(<<<'TXT'
    Ütemezett feladatok kezelése a developer-tool alkalmazásban. Egy ütemezett
    feladat összeköt egy projektet, egy agentet, egy prompt szöveget és egy
    ismétlődő ütemezést (cron). Az ütemezés szerint a prompt szövege bekerül a
    prompt futások közé, és az agent lefuttatja a projekten — ugyanúgy, mintha
    kézzel indítottad volna.

    Tipikus munkafolyamat:
    1. A `list-scheduled-tasks` eszközzel listázod a meglévő ütemezett
       feladatokat (opcionálisan egy projektre vagy csak az aktívakra szűrve).
    2. Egy konkrét feladat teljes adatait a `get-scheduled-task` eszközzel
       olvasod be az azonosítója alapján.
    3. Újat a `create-scheduled-task`, módosítást a `update-scheduled-task`,
       törlést a `delete-scheduled-task` eszközzel végzel.

    Az ütemezés cron kifejezésként tárolódik: öt mező (perc óra hónap-napja
    hónap hét-napja). Példák: `0 6 * * *` = naponta 06:00, `0 8 * * 1` = hetente
    hétfőn 08:00, `*/15 * * * *` = negyedóránként, `0 9 1 * *` = havonta elsején
    09:00. Egy újonnan létrehozott feladat a következő esedékes alkalomtól indul.

    A projektet és az agentet a nevükkel (vagy azonosítójukkal) add meg; a
    projektek nevét a `projects` szerver `list-projects`, az agentekét az
    `agents` szerver `list-agents` eszköze adja. Az ütemezett feladatokra az
    azonosítójukkal (`scheduled_task_id`) hivatkozz.
    TXT)]
class ScheduledTaskServer extends Server
{
    /**
     * @var array<int, class-string<Tool>>
     */
    protected array $tools = [
        ListScheduledTasksTool::class,
        GetScheduledTaskTool::class,
        CreateScheduledTaskTool::class,
        UpdateScheduledTaskTool::class,
        DeleteScheduledTaskTool::class,
    ];
}
