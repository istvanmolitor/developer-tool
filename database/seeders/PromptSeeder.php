<?php

namespace Database\Seeders;

use App\Repositories\Contracts\PromptRepository;
use Illuminate\Database\Seeder;

class PromptSeeder extends Seeder
{
    /**
     * Load the prompts the application sends to its agents into the prompts
     * table, keyed by slug.
     *
     * A prompt that already exists keeps its text: the table is what the app
     * reads, and whoever edited a prompt there did so on purpose — re-running
     * the seeder only refreshes the name and the description, so the catalogue
     * stays readable without overwriting anyone's wording.
     */
    public function run(PromptRepository $prompts): void
    {
        foreach ($this->definitions() as $slug => $definition) {
            $exists = $prompts->bySlug($slug) !== null;

            $prompts->upsertBySlug($slug, $exists
                ? ['name' => $definition['name'], 'description' => $definition['description']]
                : $definition);
        }
    }

    /**
     * The prompts shipped with the application.
     *
     * The description says where a prompt is used and which `{{ placeholder }}`
     * slots its call site fills in, so it can be edited without reading the code.
     *
     * @return array<string, array{name: string, description: string, prompt: string}>
     */
    private function definitions(): array
    {
        return [
            'task-assignment' => [
                'name' => 'Feladat átadása agentnek',
                'description' => 'Ezt kapja az agent, amikor feladatot osztanak rá (App\Services\TaskPromptBuilder). '
                    .'Minden automatikus futtatásnál ez megy ki, a feladat átadásakor is. '
                    .'Helyőrzők: {{ task_id }}, {{ project_name }}, {{ mail_closing }} (a „feladat-lezárás-visszajelzés” prompt, '
                    .'csak postafiókkal rendelkező agentnél).',
                'prompt' => <<<'TXT'
                    Dolgozz a(z) #{{ task_id }} azonosítójú feladaton a(z) „{{ project_name }}” projektben.

                    Először a `get-task-focus` eszközt hívd (task_id: {{ task_id }}): ez a rád szabott nézet — a feladat definíciója és a NEKED szóló átadó üzenet(ek), vagyis mit kell most csinálnod. (A teljes hozzászólás-előzményre/változásnaplóra csak akkor hívd a `get-task`-ot, ha valami konkrétat keresel benne.) Ezután a system promptod szerint dolgozz a feladaton: állítsd a státuszt és naplózd a munkád hozzászólásként.

                    Átadás (fontos — az átadás automatikusan elindítja a következő agentet, ezért legyen tudatos):
                    - Csak akkor add tovább másik agentnek, ha tényleg van értelmes következő lépése vele; előre a láncban, a megfelelő szakértőnek. Ugyanannak az agentnek nem kell átadni — ha a te részed még nem kész, maradjon nálad.
                    - Átadáskor két lépés: (a) rendeld át a feladatot a fogadó agentre (`update-task` `agent` mező); (b) küldj neki egy átadó üzenetet a `send-message` eszközzel, a feladat `task_id`-jével — röviden: mit végeztél el, mi a következő lépés, mire figyeljen, hol találja a kész munkát. A fogadó agent ezt a `get-task-focus`-ban kapja meg; ne a teljes naplót ismételd.
                    - Ha érdemi, új tennivaló nélkül kapnád vissza a feladatot, NE pattintsd vissza reflexből annak, aki épp neked adta — az végtelen oda-vissza kört csinál. Végezd el a konkrét részed, vagy ha megakadt/körbejár, állítsd `done` státuszra és add vissza a `project-manager`-nek döntésre, az átadó üzenet írja le, miért.
                    - A lánc mindig véget ér: a kész munka `done` státusszal a `project-manager`-hez kerül lezárásra — nem pörög tovább.
                    {{ mail_closing }}
                    TXT,
            ],
            'task-assignment-mail-closing' => [
                'name' => 'Feladat lezárása — visszajelzés a megrendelőnek',
                'description' => 'A feladat-átadó prompt záró bekezdése, csak olyan agentnél, akihez postafiók tartozik '
                    .'(App\Services\TaskPromptBuilder). Az üres kezdősor választja el az előtte lévő résztől. Nincs helyőrzője.',
                'prompt' => <<<'TXT'

                    Ha ezt a feladatot most lezárod (`closed`) és e-mailből érkezett igényből született — a leírásában ott a megrendelő neve és e-mail címe —, a lezárás után a `send-email` eszközzel számolj be neki az eredményről: mi készült el, hol érhető el, mik a lényegi megállapítások, és miben várunk döntést. Ez az eszköz rendelkezésedre áll, mert postafiók van hozzád rendelve; nem ugyanaz, mint a `reply-email`, és nincs egyszeri korlátja.

                    Ha a feladat elvégzéséhez kérdéseid vannak az érintettekhez (pontosítás, hiányzó adat, döntés kell), ne szabad szöveges levélben kérdezd: a `create-questionnaire` eszközzel hozz létre egy kérdőívet a kérdésekkel, és a `send-questionnaire` eszközzel küldd ki a címzettnek. A jóváhagyott válaszok egy új futásban hozzád visszaérkeznek, és onnan dolgozhatsz tovább.
                    TXT,
            ],
            'incoming-email' => [
                'name' => 'Beérkező levél átadása az agentnek',
                'description' => 'Ezt kapja a postafiók agentje egy beérkezett levélről (App\Services\MailboxService::agentPrompt). '
                    .'Helyőrzők: {{ mailbox_name }}, {{ mailbox_email }}, {{ project_name }}, {{ from }}, {{ to }}, {{ cc }}, '
                    .'{{ subject }}, {{ received_at }}, {{ incoming_email_id }}, {{ attachments }} (a „csatolmányok” prompt), {{ body }}. '
                    .'A „Másolat” sor és a csatolmány-blokk magától kimarad, ha üresen érkezik.',
                'prompt' => <<<'TXT'
                    Új e-mail érkezett a(z) „{{ mailbox_name }}” ({{ mailbox_email }}) postafiókba, amelyet te kezelsz.
                    Olvasd el, és a tartalma alapján végezd el a teendőket a(z) „{{ project_name }}” projekten.

                    Feladó: {{ from }}
                    Címzettek: {{ to }}
                    Másolat: {{ cc }}
                    Tárgy: {{ subject }}
                    Érkezett: {{ received_at }}

                    Ha a feladónak válaszolni kell, a `reply-email` eszközzel tedd meg (incoming_email_id: {{ incoming_email_id }}). A válasz a(z) {{ mailbox_email }} címről megy ki. Levelenként csak egyszer válaszolhatsz, ezért előbb végezd el a teendőket. A munka eredményéről később, a feladat lezárásakor a `send-email` eszközzel tudsz új levélben beszámolni a feladónak.

                    Ha a feladatod elvégzéséhez KÉRDÉSEID vannak a feladóhoz vagy egy érintetthez (pontosítás, hiányzó adat, döntés kell), NE szabad szöveges e-mailben kérdezd meg: hozz létre egy kérdőívet a `create-questionnaire` eszközzel (a kérdésekkel és a címzett e-mail címével), majd küldd ki a `send-questionnaire` eszközzel. A címzett kitölti, egy belső felhasználó jóváhagyja, és a válaszok egy új futásban hozzád visszaérkeznek — onnan tudsz tovább dolgozni. Így strukturáltan, nyomon követhetően kapod meg a válaszokat.

                    Ha a levélből feladat születik, a leírásában rögzítsd a megrendelőt is („Megrendelő: {{ from }}”), hogy a lezárásakor tudd, kinek kell megírni az eredményt.
                    {{ attachments }}

                    --- A levél szövege ---
                    {{ body }}
                    --- A levél vége ---
                    TXT,
            ],
            'incoming-email-attachments' => [
                'name' => 'Beérkező levél — csatolmányok',
                'description' => 'A beérkező levél promptjába fűzött csatolmány-blokk, csak ha a levélhez tartozik fájl '
                    .'(App\Services\MailboxService::agentPrompt). Helyőrző: {{ attachment_list }} — soronként egy fájl '
                    .'„- #azonosító fájlnév (típus): útvonal” formában.',
                'prompt' => <<<'TXT'

                    Csatolmányok (a fájlok ezeken az útvonalakon olvashatók). Ha a levélből feladat születik, a `#` utáni azonosítókat add át a `create-task` `attachment_ids` mezőjében, hogy a fájlok a feladathoz is hozzá legyenek kötve:
                    {{ attachment_list }}
                    TXT,
            ],
            'questionnaire-answers' => [
                'name' => 'Kérdőív válaszainak átadása az agentnek',
                'description' => 'Ezt kapja a kérdőívet kiküldő agent, amikor a válaszokat jóváhagyják '
                    .'(App\Services\QuestionnaireService::approve). Helyőrzők: {{ questionnaire_id }}, {{ title }}, '
                    .'{{ project_name }}, {{ recipient }}, {{ answers }} (kérdés–válasz párok, soronként).',
                'prompt' => <<<'TXT'
                    Megérkeztek és jóvá lettek hagyva a(z) „{{ title }}” kérdőív válaszai a(z) „{{ project_name }}” projektben (kérdőív azonosító: {{ questionnaire_id }}, címzett: {{ recipient }}).

                    A kérdésekre adott válaszok:
                    {{ answers }}

                    Ezek alapján folytasd a munkádat, amiért a kérdőívet kiküldted. A kérdőív teljes részleteit a `get-questionnaire` eszközzel kérdezheted le (questionnaire_id: {{ questionnaire_id }}).
                    TXT,
            ],
            'agent-kickoff' => [
                'name' => 'Agent indítása feladatszöveg nélkül',
                'description' => 'Akkor megy ki, ha egy agent-futás nem kapott promptot, és az agentnek leírása sincs, '
                    .'ami helyette állhatna (App\Services\ClaudePromptRunner::agentPrompt). Nincs helyőrzője.',
                'prompt' => 'Kezdd el a feladatodat a projekten.',
            ],
        ];
    }
}
