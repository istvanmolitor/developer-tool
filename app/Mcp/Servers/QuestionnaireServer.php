<?php

namespace App\Mcp\Servers;

use App\Mcp\Tools\CreateQuestionnaireTool;
use App\Mcp\Tools\GetQuestionnaireTool;
use App\Mcp\Tools\ListQuestionnairesTool;
use App\Mcp\Tools\SendQuestionnaireTool;
use App\Models\AgentContext;
use App\Repositories\Contracts\PromptRunRepository;
use App\Services\Mcp\RunContext;
use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Attributes\Instructions;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Version;
use Laravel\Mcp\Server\Tool;

#[Name('Developer Tool – Kérdőívek')]
#[Version('1.0.0')]
#[Instructions(<<<'TXT'
    Kérdőívekkel strukturált választ kérhetsz egy embertől, mielőtt tovább tudsz
    dolgozni. Minden kérdőív a futásod projektjéhez tartozik, és te leszel a
    kiküldő agent.

    Tipikus munkafolyamat:
    1. A `create-questionnaire` eszközzel létrehozol egy kérdőívet: adj meg egy
       címet, opcionális leírást, a címzett e-mail címét és a kérdéseket. Ha az
       e-mail cím egy ismert felhasználóé, a kitöltéshez be kell majd
       jelentkeznie; egyébként külső címzett, aki egy linkről tölti ki. A kérdőív
       ekkor még csak piszkozat.
    2. A `send-questionnaire` eszközzel kiküldöd a kérdőívet a címzettnek
       e-mailben (a hozzád rendelt postafiókból), egy kitöltő linkkel. A
       `create-` és a `send-questionnaire` is visszaad egy `fill_url` mezőt: ez a
       kitöltő link.

       FONTOS: ha épp egy emberrel CHATELSZ (interaktív beszélgetés, nem háttér-
       feladat), a válaszodba írd be ezt a `fill_url` linket, hogy a beszélgető-
       partnered ott helyben, azonnal ki tudja tölteni — ne sorold fel újra a
       kérdéseket szövegesen a chatben, a link a lényeg.
    3. A címzett kitölti és beküldi a válaszokat, majd egy belső felhasználó
       jóváhagyja azokat. A jóváhagyás egy ÚJ futásban visszaadja NEKED a
       válaszokat — abban a futásban tudsz tovább dolgozni belőlük.
    4. A `get-questionnaire` eszközzel bármikor lekérdezheted egy kérdőív
       állapotát és (jóváhagyás után) a válaszokat; a `list-questionnaires`
       felsorolja a projekt kérdőíveit, opcionálisan státusz szerint szűrve.

    Kérdéstípusok: text (rövid szöveg), textarea (hosszú szöveg), number (szám),
    boolean (igen/nem), choice (az options listából választ). A kérdőívekre az
    azonosítójukkal (`questionnaire_id`) hivatkozz. Státuszok: draft, sent,
    answered, approved.
    TXT)]
class QuestionnaireServer extends Server
{
    /**
     * Environment variable holding the id of the prompt run the server was started
     * for. The created questionnaire is attributed to that run's agent and project.
     */
    public const PROMPT_RUN_ENV = MailServer::PROMPT_RUN_ENV;

    /**
     * @var array<int, class-string<Tool>>
     */
    protected array $tools = [
        CreateQuestionnaireTool::class,
        SendQuestionnaireTool::class,
        GetQuestionnaireTool::class,
        ListQuestionnairesTool::class,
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
     * A created questionnaire hangs off this context — its project, sending agent
     * and task all come from it.
     */
    public static function currentContext(): ?AgentContext
    {
        $promptRunId = app(RunContext::class)->promptRunId();

        if ($promptRunId === null) {
            return null;
        }

        return app(PromptRunRepository::class)->findWithContext($promptRunId)?->agentContext;
    }
}
