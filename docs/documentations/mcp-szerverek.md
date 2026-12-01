# MCP szerverek

A `routes/ai.php` helyi (stdio) MCP szervereket regisztrál (`laravel/mcp`); indítás: `php artisan mcp:start <név>`. A `.mcp.json` a Claude Code számára a `tasks`, `agents`, `projects`, `messages`, `docs` szervereket (és a `laravel-boost`-ot) tartalmazza. Szerverek: `app/Mcp/Servers`, eszközök: `app/Mcp/Tools`.

| Szerver (`mcp:start`) | Osztály | Eszközök | Megjegyzés |
| --------------------- | ------- | -------- | ---------- |
| `tasks` | `TaskServer` | `list-tasks`, `next-task`, `get-task`, `create-task`, `update-task`, `delete-task`, `list-task-comments`, `add-task-comment`, `search-tasks`, `search-comments` | opt-in (`mcp__tasks__*`); a futáshoz kötött (`PROMPT_RUN_ENV`), így a változások az agent nevén naplózódnak |
| `agents` | `AgentServer` | `list-agents`, `run-agent`, `get-prompt-run`, `search-prompt-runs` | prompt sorba állítása agentnek; opt-in (`mcp__agents__*`) |
| `projects` | `ProjectServer` | `list-projects`, `list-project-directories`, `create-project` | opt-in (`mcp__projects__*`) |
| `messages` | `MessageServer` | `send-message`, `list-messages`, `search-messages` | opt-in (`mcp__messages__*`); a futáshoz kötve |
| `mail` | `MailServer` | `reply-email`, `send-email`, `search-mail` | nem az eszközlista adja: annak az agentnek a futása kapja meg (a futáshoz kötve), akihez postafiók van rendelve |
| `docs` | `DocumentServer` | `sync-documents`, `search-documents` | opt-in (`mcp__docs__*`) |
| `attachments` | `AttachmentServer` | `sync-attachments`, `create-attachment`, `list-attachments`, `attach-to-task`, `detach-from-task`, `delete-attachment` | opt-in (`mcp__attachments__*`) |

Minden eszköz pontosan egy szerveren él: a projektek listázása a `projects`, az agentek listázása az `agents` szerver dolga, a többi szerver innen várja a neveket (korábban négy, illetve három szerveren is regisztrálva volt ugyanaz az eszköz). Mivel az agent eszközönként kapja az engedélyt, a `list-projects` engedélyezése nem jár együtt a `create-project` joggal — csak a szerver indul el hozzá.

Egy futás MCP szerverei **opt-in** alapon állnak össze: a szerver csak akkor indul el, ha az agent eszközlistáján van `mcp__<szerver>__*` bejegyzés (eszközlista nélküli agent — aki minden eszközt örököl — mindet megkapja). Egyetlen kivétel a `mail`: a kimenő levelezés a **postafiók-hozzárendelésen** múlik — ha az agenthez tartozik `Mailbox`, a futása az eszközlistájától függetlenül megkapja a szervert és a `reply-email`, `send-email`, `search-mail` eszközt (a válasz maga továbbra is csak a futásnak átadott levélre, egyszer adható; a keresés csak a hozzá rendelt postafiókok leveleiben). Ezért a `mail` eszközök az agent űrlapján nem is jelölhetők be.

## Keresés az MCP-ből

Minden tartalomtípusnak **saját kereső eszköze** van, azon a szerveren, ahová a tartalom tartozik: `search-tasks`, `search-comments` (tasks), `search-documents` (docs), `search-mail` (mail), `search-messages` (messages), `search-prompt-runs` (agents). Mind ugyanazt az Elasticsearch-indexet kérdezi, amit a webes keresés (lásd [kereses-es-dokumentacio.md](kereses-es-dokumentacio.md)), a saját `SearchType`-jára szűrve; a közös rész (`query`, `limit`, `page`, a találatok alakja, a projekt-hatókör) az `app/Mcp/Concerns/SearchesIndex.php` trait.

Hatókör és határok:

- **Projekt**: ha a hívás nem ad `project` paramétert, a futáshoz kötött szervereknél a futás projektje a hatókör — az agent nem olvas véletlenül más projektbe. Futáson kívül (Claude Code) nincs szűkítés.
- **Levelezés**: a `search-mail` csak az agenthez rendelt postafiókok leveleiben keres, és futás nélkül hibát ad.
- **Üzenetek**: a `search-messages` csak a hívó agent saját levelezését adja vissza (ő a feladó vagy a címzett), és nem jelöli olvasottnak őket.
- **Elasticsearch kiesése**: a válasz `degraded: true` mezőt és magyarázó `note`-ot kap, mert ilyenkor az adatbázis-fallback válaszol, és a sorrend/teljesség nem garantált.

A találat `model` és `id` mezőjével a megfelelő olvasó eszköz adja a teljes rekordot (`get-task`, `get-prompt-run`), a dokumentumnál a `path` a fájl helye a projekt `docs` mappájában.

Közös segédek: `app/Mcp/Concerns/FormatsTasks.php`, `ResolvesMessagingContext.php`, `SearchesIndex.php`. A futásokhoz adott szerverek és a futás agentjének adott extra MCP eszközök összeállítása: `AgentMcpConfig` (`app/Services/AgentMcpConfig.php`), amit a `ClaudePromptRunner::command` használ (lásd [prompt-futtatas.md](prompt-futtatas.md)).
