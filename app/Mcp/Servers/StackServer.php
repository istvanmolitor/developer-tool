<?php

namespace App\Mcp\Servers;

use App\Mcp\Tools\AssignStackTool;
use App\Mcp\Tools\CreateStackTool;
use App\Mcp\Tools\GetStackTool;
use App\Mcp\Tools\ListStacksTool;
use App\Mcp\Tools\UpdateStackTool;
use App\Services\ProjectStackWriter;
use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Attributes\Instructions;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Version;
use Laravel\Mcp\Server\Tool;

/**
 * The reusable technology-stack presets of the developer-tool: list them, read
 * one, create and edit them, and assign one to a project. A stack's fields are
 * written into each assigned project's CLAUDE.md by {@see ProjectStackWriter},
 * so the stack is a property of the PROJECT, not of the agents.
 *
 * Given to a prompt run only when the agent's tools opt into it (an
 * `mcp__stacks__*` entry) — the orchestrator (project-manager) and the planner.
 */
#[Name('Developer Tool – Technológiai stackek')]
#[Version('1.0.0')]
#[Instructions(<<<'TXT'
    A developer-tool technológiai stackjei. Egy stack újrahasznosítható preset
    (pl. „Laravel + Vue"): egy név, a rétegek egysoros leírása
    (backend/frontend/adatbázis/tesztelés/infrastruktúra) és opcionális szabad
    szöveges irányelvek. A stacket projektekhez lehet rendelni; a hozzárendelt
    stack a projekt gyökerében lévő CLAUDE.md-be íródik, így minden azon a
    projekten futó agent azt a stacket követi.

    Tipikus munkafolyamat:
    1. A `list-stacks` eszközzel nézd meg, mely stackek léteznek már (a név
       egyedi), a `get-stack` eszközzel egy konkrét stack teljes adatait és a
       hozzárendelt projekteket kérdezed le.
    2. Újat a `create-stack`, meglévő módosítását a `update-stack` eszközzel
       végzel. A `update-stack` részlegesen frissít (csak a megadott mezőket),
       és utána a stacket használó MINDEN projekt CLAUDE.md-jét újraírja.
    3. Egy meglévő projekt stackjét az `assign-stack` eszközzel állítod be.

    Eltérő stack egy fejlesztési kérésnél: ha egy beérkező fejlesztés a
    projektétől ELTÉRŐ technológiai stacket igényel, NE írd át az `assign-stack`
    eszközzel a már futó projekt stackjét (az a projekt meglévő kódját és
    konvencióit borítaná). Helyette NYISS ÚJ PROJEKTET a megfelelő stackkel: a
    `projects` szerver `create-project` eszközét hívd, és add meg a `stack`
    paramétert (egy létező stack neve/azonosítója — előbb ellenőrizd a
    `list-stacks`-szel, és ha nincs ilyen, a `create-stack`-kel hozd létre). A
    feladatot ekkor az új projektre vedd fel.

    A stackre a nevével vagy az azonosítójával hivatkozz.
    TXT)]
class StackServer extends Server
{
    /**
     * @var array<int, class-string<Tool>>
     */
    protected array $tools = [
        ListStacksTool::class,
        GetStackTool::class,
        CreateStackTool::class,
        UpdateStackTool::class,
        AssignStackTool::class,
    ];
}
