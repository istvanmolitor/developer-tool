# Terv: Legacy modernizáció — régi rendszerből nulláról újraírt projekt

## 1. Cél és folyamat

A projekt-létrehozásba épüljön be egy új lehetőség: **legacy projektből új projekt
létrehozása**. Amikor ezt választjuk (megadva a régi repó linkjét és a cél-stacket):

1. **létrejön az új, üres projekt** a megadott cél-stackben (greenfield),
2. a **régi rendszer a projekt `legacy/` mappájába klónozódik** *olvasható referenciaként*,
3. **automatikusan létrejön egy feladat a `legacy-analyst` agentnek**, aki a `legacy/`
   kódból funkcionális dokumentációt ír a `docs/legacy/` mappába.

Innen a meglévő feladat-/auto-run motoron fut tovább a munka: a legacy dokumentáció
alapján később (külön feladatokkal) készül a migrációs terv és a nulláról újraírás a
cél-stackben. A régi kódot **nem portoljuk 1:1-ben** — a régi rendszer a *követelmény
forrása*, az új kód a cél-stack konvenciói szerint készül.

A lánc első eleme (a `legacy-analyst` feladat) magából a projekt-létrehozásból
keletkezik — **nem** kell hozzá külön orchestráció vagy állapotgép.

**Indítás kétféleképpen, azonos eredménnyel:**
- **Űrlapról** (elsődleges): a projekt-létrehozó felületen a `modernize` mód.
- **Chatből (opcionális, nem kötelező):** egy agent/chat a `create-project` MCP
  eszközt hívja `mode: modernize`-zal.

Mindkét út a **ugyanabba a provisioning jobba** fut be, így a klón és az automatikus
`legacy-analyst` feladat ugyanúgy létrejön — a logika egy helyen él, nem duplikálódik.

## 2. Jelenlegi építőkövek (amire építünk)

| Terület | Fájl / mechanizmus | Szerep a tervben |
|---|---|---|
| Projekt létrehozás | `ProjectService::createProject`, `resolveNameAndPath`, `creationRules` | új `modernize` mód |
| Klónozás + provisioning | `Jobs/ProvisionProject`, `ProjectService::cloneRepository` | legacy klón a `legacy/`-ba + strip `.git` |
| Stack a projektbe | `ProjectStackWriter` (CLAUDE.md managed blokk) | a cél-stack rögzítése |
| Izolált DB | `ProjectDatabaseProvisioner` | változatlanul, projektenként saját DB |
| Feladat létrehozás | `TaskService::create` (kötelező útvonal) | auto-feladat a `legacy-analyst`-nak |
| Auto-run | `auto_start_tasks` flag, soros task-processzor | a feladat elindítja a `legacy-analyst`-ot |
| Legacy dokumentáció | **új `legacy-analyst` agent** → `docs/legacy/` | funkcionális követelmény-doksi |
| Doksi → kereshető | `docs` MCP `sync-documents` | a generált doksi beolvasása |

## 3. Központi tervezési döntések *(mind eldöntött)*

### 3.1 Hol él a régi kód?
A legacy forrás az **új projekt könyvtárán belül**, dedikált, csak olvasható
almappában: **`legacy/`**.

- Az agentek a projekt könyvtárból futnak, így a `legacy/`-t közvetlenül `Read`/`Grep`-elhetik.
- Az új (cél) kód a projekt **gyökerében** készül, ahol a `CLAUDE.md`/stack érvényes.
- Klónozás után a `legacy/.git`-et **eltávolítjuk** (ne ágyazódjon be idegen repó),
  és a `legacy/`-t felvesszük a cél projekt **`.gitignore`**-jába.
- A `CLAUDE.md`-ba kerül egy szabály: *„a `legacy/` mappa CSAK OLVASHATÓ referencia,
  SOHA ne szerkeszd; az új kód a gyökérben készül."*
- A legacy `.env` és titkok **nem** másolódnak az új kódba és **nem** kerülnek a doksiba.

### 3.2 Új projekt mód: `modernize`
A meglévő `existing`/`new`/`git` mellé egy **negyedik mód: `modernize`**.
Bemenet: **`name` (kötelező)**, `legacy_git_url` (kötelező), `stack_id` (kötelező —
a cél-stack), opcionális `description`/`stack_notes`.

A **megadott névvel** jön létre az **üres** projekt (a név NEM a git URL-ből
származik, mint `git` módban — mint a `new` mód), és **ebbe a projektbe** klónozódik a
legacy a `legacy/` almappába. A projekt gyökere üresen indul.

### 3.3 `legacy-analyst` agent → `docs/legacy/`
Dedikált **`legacy-analyst`** agent készül (nem a `documentarian`, mert annak briefje
„a jelenlegi kódot dokumentáld as-is" — ez 1:1 portra csábít). A `legacy-analyst` a
régi rendszert *követelményként* írja le: funkciók, felhasználói folyamatok,
útvonalak/endpointok, adatmodell, üzleti szabályok, integrációk, ütemezett jobok —
**nem** a régi kód szerkezetét. A doksi a **`docs/legacy/`** mappába kerül.

### 3.4 A `legacy-analyst` feladat automatikus létrejötte
A feladatot a **provisioning befejezése után** hozzuk létre (`TaskService`-en át, a
`tasks-go-through-taskservice` konvenció szerint), amikor a `legacy/` már a lemezen van,
így az agent tud miből dolgozni. A feladat a **új projektre** szól, **`legacy-analyst`**
agentre rendelve, `auto_run` a globális `auto_start_tasks` szerint — ha be van kapcsolva,
az auto-run motor magától elindítja az agentet.

## 4. Adatmodell változás

`projects` tábla (migráció):
- `legacy_git_url` — string, nullable (a régi rendszer repója; csak `modernize` módban).

`Project` modell: `legacy_git_url` felvétele a `fillable`-be. (Nincs új enum vagy
stádium-oszlop.)

## 5. Megvalósítási fázisok

### 1. fázis — `modernize` mód + adatmodell (backend)
- Migráció a `legacy_git_url` oszlopra; `Project::$fillable` kiegészítés.
- `ProjectService`:
  - `resolveNameAndPath`: `modernize` mód — a név az **explicit `name`** mezőből (mint
    `new`), NEM a `legacy_git_url`-ből. Az üres projekt ezzel a névvel jön létre, ide
    klónozódik a legacy a `legacy/`-ba.
  - `creationRules`/`creationMessages`: `mode` elfogadja a `modernize`-ot; **`name`
    kötelező** (explicit); `legacy_git_url` kötelező + `isAllowedGitUrl`; `stack_id`
    **kötelező** ebben a módban; a cél könyvtár ne létezzen (mint `git`/`new`).
  - `createProject`: `modernize` módnál `provision_status = Pending` és
    `ProvisionProject::dispatch` (a klón háttérben fut).
- **Teszt:** `ProjectStackTest`/`StacksTest` mintájára unit + feature teszt a mód
  validációjára (kötelező URL + stack) és a projekt létrejöttére.

### 2. fázis — Provisioning: legacy klón a `legacy/`-ba
- Új service metódus: `cloneRepositoryInto(string $url, string $projectPath, string $subdir = 'legacy')`
  — `--depth 1` klón a `legacy/`-ba, majd `legacy/.git` törlése; a projekt gyökerébe
  `.gitignore` írása/kiegészítése `legacy/` bejegyzéssel.
- `ProvisionProject::handle`: ha `legacy_git_url` van → a **gyökér üres marad**, a legacy a
  `legacy/`-ba kerül; marad a DB-provision + `ProjectStackWriter::write` + sandbox.
  A `CLAUDE.md`-ba a „`legacy/` csak olvasható" szabály hozzáírása (külön managed blokk).
- **Teszt:** a klón-cél (`legacy/`), a `.git` eltávolítás és a `.gitignore` bejegyzés
  (Process mock), valamint hogy a gyökér üres marad.

### 3. fázis — `legacy-analyst` agent
- Új `.claude/agents/legacy-analyst.md` (lásd `editing-agents` skill: `.md` + DB kétirányú sync):
  brief = *a `legacy/`-ból funkcionális követelmény-doksit írj a `docs/legacy/` mappába;
  mit csinál a rendszer (nem a kódszerkezetet); titkokat redaktálj; a `legacy/`-t ne szerkeszd*.
  Eszközök/model a `documentarian`-hoz hasonlóan, kiegészítve a `docs` MCP `sync-documents`
  eszközzel, hogy a doksit a végén be is olvassa.
- Agent-sync: az új `.md` bekerül a DB `agents` táblába, hogy feladatra rendelhető legyen.
- **Teszt:** agent-sync teszt (a `.md` → DB sor a helyes briefhgel/eszközökkel).

### 4. fázis — Auto-feladat a `legacy-analyst`-nak
- A **provisioning végén** (ha `legacy_git_url` van) `TaskService::create($project, [...])`:
  cím pl. „Legacy rendszer dokumentálása", típus dokumentáció, `legacy-analyst` agentre,
  `auto_run` a `auto_start_tasks` flag szerint. A feladat leírása utasítja az agentet:
  olvasd a `legacy/`-t, írd a `docs/legacy/`-t, majd `sync-documents`.
- A `legacy-analyst` Agent sor feloldása név szerint; ha nincs (sync nem futott), a feladat
  agent nélkül jön létre + hibajelzés a projekt provision-hibájába, ne dőljön el a provisioning.
- **Teszt:** `modernize` projekt provisioning után létrejön 1 feladat a `legacy-analyst`-ra a
  helyes projekten; nem-`modernize` projektnél nem jön létre feladat.

### 5. fázis — UI + MCP (létrehozás)
- Projekt-létrehozó űrlap (`resources/js/pages/Projects/…`): `modernize` mód — legacy git
  URL mező + **kötelező** stack választó.
- MCP: `CreateProjectTool` schema bővítése `mode: modernize` + `legacy_git_url` + `stack`
  (név vagy id) paraméterrel, hogy agentből/chatből is indítható legyen.
- Projekt detail: egyszerű jelölés, hogy ez modernizációs projekt (legacy repó URL +
  link a `docs/legacy/`-hoz és a `legacy-analyst` feladathoz).
- **Teszt:** feature teszt a controller store-ra (`modernize` mód) + MCP tool teszt.

## 6. Biztonsági és éles szempontok
- **Titkok:** a `legacy/.env` és kulcsok nem másolódnak az új kódba, és a doksiból
  redaktálandók (a `legacy-analyst` briefben kötelező).
- **Idegen repó:** `legacy/.git` törlése, `legacy/` a `.gitignore`-ban.
- **Nagy repók:** `--depth 1`, a meglévő `clone_timeout` újrahasznosítása.
- **DB-izoláció:** változatlanul projektenként saját DB (`ProjectDatabaseProvisioner`);
  a modernizáció soha nem nyúl a control-plane `laravel` DB-hez.
- **Provisioning robosztusság:** a feladat-létrehozás hibája (pl. hiányzó agent) ne
  bukatassa el a provisioningot — a projekt és a klón maradjon ép.

## 7. Scope határok és későbbi fázisok
A v1 a **létrehozás → klón → `legacy-analyst` feladat** láncot építi meg. Később,
a legacy doksi elkészülte után:
- a **migrációs terv** (`planner`) és a **nulláról újraíró feladatok** (`project-manager`/
  `developer`) létrehozása — v1-ben ezt ember vagy a PM indítja; később automatizálható
  (pl. a `legacy-analyst` feladat befejezésére kötött következő feladat).
- Automatikus **adatmigráció** (a régi DB adatai) — külön, későbbi fázis.
- Részleges/inkrementális (strangler-fig) átállás — v1 tiszta greenfield újraírás.

## 8. Nyitott kérdések
Nincs — a tervezési döntések lezárva: `legacy/` mappa + gitignore, dedikált
`legacy-analyst` → `docs/legacy/`, és a `legacy-analyst` feladat automatikus
létrejötte a projekt-létrehozásból (provisioning után).
