<?php

namespace App\Mcp\Servers;

use App\Mcp\Tools\AddTaskCommentTool;
use App\Mcp\Tools\CreateTaskTool;
use App\Mcp\Tools\DeleteTaskTool;
use App\Mcp\Tools\GetTaskFocusTool;
use App\Mcp\Tools\GetTaskTool;
use App\Mcp\Tools\LinkTasksTool;
use App\Mcp\Tools\ListTaskCommentsTool;
use App\Mcp\Tools\ListTasksTool;
use App\Mcp\Tools\NextTaskTool;
use App\Mcp\Tools\SearchCommentsTool;
use App\Mcp\Tools\SearchTasksTool;
use App\Mcp\Tools\UnlinkTasksTool;
use App\Mcp\Tools\UpdateTaskTool;
use App\Models\AgentContext;
use App\Repositories\Contracts\PromptRunRepository;
use App\Services\Mcp\RunContext;
use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Attributes\Instructions;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Version;
use Laravel\Mcp\Server\Tool;

#[Name('Developer Tool – Feladatok')]
#[Version('1.0.0')]
#[Instructions(<<<'TXT'
    Egyszerű feladatkezelő a developer-tool alkalmazáshoz. Minden feladat egy
    projekthez tartozik.

    Tipikus munkafolyamat:
    1. Hívd a `list-tasks` eszközt egy projekt feladatainak listázásához
       (opcionálisan szűrj státuszra: draft, todo, in_progress, done, closed).
       A hozzád rendelt következő feladatot a `next-task` eszközzel kérdezheted le.
    2. Amikor egy konkrét feladaton dolgozol, ELŐBB a `get-task-focus` eszközt
       hívd (task_id): ez a rád szabott, lényegre törő nézet — a feladat
       definíciója, hogy rád van-e osztva, a NEKED szóló átadó üzenetek (mit
       csinálj most), a blokkolók és a mutatók. Ezzel kezdj. A TELJES kontextusra
       (teljes hozzászólás-előzmény, változásnapló) csak akkor hívd a `get-task`-ot,
       ha valami konkrétat keresel benne.
    3. ÁTADÁS másik agentnek: két lépés. (a) rendeld át a feladatot az `update-task`
       `agent` mezőjével; (b) küldj a fogadó agentnek egy átadó üzenetet a messages
       szerver `send-message` eszközével, a feladat `task_id`-jével — röviden: mit
       végeztél el, mi van hátra (a következő lépés), mire figyeljen, hol találja a
       kész munkát. Az átrendelés automatikusan elindítja a fogadó agentet, aki az
       üzenetet a `get-task-focus`-ban kapja meg. NE a teljes naplót ismételd a
       hozzászólásban; az átadó utasítás az üzenetbe való.
    4. A haladást/eredményt `add-task-comment`-tel naplózd (nyílt napló, audit);
       a `list-task-comments` olvassa vissza. Új feladatot a `create-task`,
       módosítást a `update-task`, törlést a `delete-task` eszközzel végezhetsz.
    5. Ha nem tudod, melyik feladatról van szó, keress: a `search-tasks` a
       feladatok címében és leírásában, a `search-comments` a hozzászólásokban
       keres szabad szöveggel. A találat azonosítójával utána `get-task-focus`.

    A feladatok közé Jira-szerű kapcsolatok állíthatók be a `link-tasks`
    eszközzel (forrás → típus → cél), törölni a `unlink-tasks` eszközzel lehet.
    Típusok: blocks (a forrás blokkolja a célt), depends_on (a forrás függ a
    céltól), relates (laza kapcsolat), duplicates, clones, causes. A blocks és a
    depends_on funkcionális: a blokkolt feladat automatikus indítása VÁR, amíg a
    blokkoló feladat kész (done/closed) nem lesz — és a blokkoló befejezésekor a
    feloldott feladat magától elindul. Egy feladat kapcsolatait és azt, hogy épp
    blokkolt-e, a `get-task` „links", „blocked" és „blockers" mezői mutatják.

    Egy feladat opcionálisan agenthez rendelhető. A `create-task` és
    `update-task` `agent` paraméterének az agent nevét (vagy azonosítóját) add
    meg; a hozzárendelést az `update-task` eszközben üres `agent` szöveggel
    törölheted. A projektek és az agentek nevét a `projects` szerver
    `list-projects`, illetve az `agents` szerver `list-agents` eszköze adja.

    Státuszok: draft, todo, in_progress, done, closed (Lezárt — csak a
    projektvezető állítja). Prioritások: low, medium, high.
    A feladatokra az azonosítójukkal (`task_id`), a projektekre és agentekre a
    nevükkel (`project`, `agent`) hivatkozz.
    TXT)]
class TaskServer extends Server
{
    /**
     * Environment variable holding the id of the prompt run the server was started for.
     * Task changes made through the server are attributed to that run's agent.
     */
    public const PROMPT_RUN_ENV = MailServer::PROMPT_RUN_ENV;

    /**
     * @var array<int, class-string<Tool>>
     */
    protected array $tools = [
        ListTasksTool::class,
        NextTaskTool::class,
        GetTaskTool::class,
        GetTaskFocusTool::class,
        CreateTaskTool::class,
        UpdateTaskTool::class,
        DeleteTaskTool::class,
        ListTaskCommentsTool::class,
        AddTaskCommentTool::class,
        SearchTasksTool::class,
        SearchCommentsTool::class,
        LinkTasksTool::class,
        UnlinkTasksTool::class,
    ];

    /**
     * The agent of the prompt run the server was started for, if any.
     */
    public static function currentAgentId(): ?int
    {
        return self::currentContext()?->agent_id;
    }

    /**
     * The project of the prompt run the server was started for, if any.
     */
    public static function currentProjectId(): ?int
    {
        return self::currentContext()?->project_id;
    }

    /**
     * The agent context of the prompt run the server was started for, if any.
     */
    private static function currentContext(): ?AgentContext
    {
        $promptRunId = app(RunContext::class)->promptRunId();

        if ($promptRunId === null) {
            return null;
        }

        return app(PromptRunRepository::class)->findWithContext($promptRunId)?->agentContext;
    }
}
