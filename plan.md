# Terv: Feladatátadás a kontextus túlterhelése nélkül

## 1. A probléma

Az agentek ma így adják át egymásnak a munkát:

1. Az egyik agent **átrendeli a feladatot** a másik agentre (az `update-task`-ban
   megváltozik az `agent_id`) — ez a `TaskService` soros feldolgozóján keresztül
   **automatikusan elindítja** a következő agent futását.
2. Az átadó agent **hozzászólásban hagy üzenetet** (`add-task-comment`): mit
   csinált, mi a következő lépés.

A fogadó agent a futás elején a `get-task`-kal olvassa be a feladatot, ami
**a feladat ÖSSZES hozzászólását** visszaadja (lásd `GetTaskTool::run`, a
`comments => $task->comments->map(...)->all()` rész; az
`EloquentTaskRepository::findWithDetails` a teljes `comments` relációt betölti).

Következmény: **minden átadásnál egyre hosszabb lesz a hozzászólás-lista**, és
**minden futás újra beolvassa a teljes, egyre növekvő előzményt**. Az agent
kontextusa megtelik a korábbi lépések nyers naplójával, és nehezen találja meg,
mi vonatkozik épp rá — pont a lényeg vész el a sok régi szöveg között.

## 2. Mi történt eddig

Első lépésként **összevontuk az agenteket** (15-ről 7-re: planner / developer /
quality + project-manager / devops / documentarian / support, lásd
`agent-roster-consolidation`). Ez az **átadások számát** csökkenti — kevesebb
kézen megy át egy feladat, tehát kevesebb hozzászólás gyűlik össze.

Ez szükséges, de nem elég: egy több körös feladat így is hosszú előzményt termel,
és az továbbra is megmarad, hogy **minden átadáskor az egészet újra kell olvasni**.
A következő lépés ezt szünteti meg.

## 3. Mi okozza a bajt

A hozzászólás-lista ma **két különböző dolgot kever össze**:

- a **naplót** (ki mit csinált, időrendben) — ennek nőnie *kell*, ez az
  előzmény és az audit; és
- az **átadó üzenetet** (a fogadó agentnek szóló, *aktuális* összefoglalót: hol
  tart a feladat, mi a te dolgod) — ennek **rövidnek és előre mutatónak** kéne
  lennie.

Ma a második az elsőbe folyik bele: az átadó üzenet csak egy a sok hozzászólás
közül, és a fogadó agent a teljes naplót kapja ahelyett, hogy csak az aktuális
összefoglalót olvasná.

A megoldás: **adjunk az átadó üzenetnek külön, a fogadó agentnek címzett
csatornát**, és a futás alapból csak ezt az összefoglalót és a feladat lényegét
kapja. Erre a **már meglévő `agent_messages`** táblát (agent→agent üzenet)
használjuk, egy **feladathoz kötő `task_id`** mezővel kiegészítve — nem vezetünk
be új táblát. A hozzászólás-lista marad az, ami: a feladat tartós, ember által is
olvasható naplója.

## 4. A megoldás

### 4.1 Az átadó üzenet egy feladathoz kötött agent-üzenet lesz

Az `agent_messages` tábla kap egy **`task_id`** mezőt, ami **lehet üres (null)**:

- `task_id = null` — a mai, **feladathoz nem kötött** agent→agent üzenet
  (változatlanul működik),
- `task_id = N` — a(z) #N feladathoz tartozó **átadó üzenet**.

Átadáskor az agent két dolgot csinál (a sorrend mindegy, a tényleges indítást az
átrendelés végzi):

1. **átrendeli a feladatot** a fogadó agentre (`update-task`, mint eddig) — ez
   indítja el a következő futást;
2. **küld egy üzenetet** a fogadó agentnek (`send-message`), a **feladat
   `task_id`-jével**, rögzített, rövid szerkezettel:
   - **Mit végeztem el,**
   - **Mi van még hátra** (a te következő konkrét lépésed),
   - **Mire figyelj** (buktatók, döntések, amiket tudnod kell),
   - **Hol találod** (hivatkozások a kész munkára: fájlok, `docs/…`, tesztek,
     lásd 4.5).

Ez **nem** a teljes munkanapló — az a feladat hozzászólásai között marad. Ez az
üzenet csak az aktuális átadás: a fogadó agentnek címezve, a feladathoz kötve.

### 4.2 Az üzenet megbízható kézbesítése a futásba

A fogadó futás az átadó üzenetet a **karcsú feladat-eszközből** (4.3) kapja meg.
Ez minden olyan, **az aktuális agentnek címzett, ehhez a feladathoz tartozó**
üzenetet visszaad, amelyet **az agent utolsó, ezen a feladaton BEFEJEZETT futása óta**
küldtek (ahol `recipient_agent_id` = az aktuális agent, `task_id` = ez a feladat,
és az üzenet frissebb, mint az agent legutóbbi befejezett futásának vége ezen a
feladaton — ha még nem futott rajta, akkor az összes neki szóló üzenet).

Ez pontosan a felvetett esetet kezeli — ha a feladat A-tól átkerül B-hez, majd
egy új üzenettel visszakerül A-ra:

- A **másodszor csak az új üzenetet** kapja meg, mert a korábbi üzenet az első
  köréhez tartozott, amit A már elvégzett. A korábbi üzenet **nem vész el**: ott
  marad az üzenet-előzményben (`list-messages`, kereső), csak nem olvassa újra
  feleslegesen.
- Ha viszont **több üzenet érkezik ugyanannak az agentnek ugyanarra a feladatra,
  mielőtt egyszer is lefutna** (pl. valaki két külön üzenetben pontosít), akkor
  **mindet megkapja** — nem csak a legutolsót, tehát semmi nem vész el.

**Újraindítás-biztos:** egy megszakadt futás (használati limit, `pause_prompt_runs`)
nem számít „befejezett futásnak", ezért az időablak nem mozdul — az újraindított
futás ugyanazokat az üzeneteket látja. A karcsú eszköz ehhez csak **olvas**, nem
jelöl semmit olvasottnak, és nem is kell: az „amióta utoljára befejeztem egy
futást" szabály magától gondoskodik róla, hogy ne halmozódjon.

A `list-messages` (a mai postaláda) „egyszer olvasható" működése **változatlan**
marad a **feladathoz nem kötött** üzenetekre. Az átadó üzenetet szándékosan nem
ezen keresztül kézbesítjük, hanem a karcsú feladat-eszközön (4.3).

### 4.3 Két eszköz: teljes `get-task` + karcsú, rád szabott nézet

Ma a `get-task` **minden futásnál a teljes feladatot** átadja: a leírást, az
ÖSSZES hozzászólást és a teljes változásnaplót. A leírás még csak-csak (az a
feladat stabil definíciója), de a hozzászólás-előzmény futásról futásra nő, és a
legtöbb automatikus futásnak nincs is szüksége rá — neki csak az kell, **mi a
dolga most**.

Ezért a `get-task` csonkítása helyett **két eszközünk lesz**:

- **`get-task` — a teljes kontextus (változatlan).** Mindent ad, ahogy ma: leírás,
  teljes hozzászólás-előzmény, változásnapló, csatolmányok, kapcsolatok. Akkor
  hívja az agent, ha tényleg az **egész képre** kíváncsi — pl. amikor egy promptban
  kérdezünk rá a feladatra, vagy mélyebb vizsgálat kell. Ez marad a „nézd meg az
  egészet" eszköz.

- **Új, karcsú eszköz (pl. `get-task-focus`) — csak a rád szabott lényeg.** Ezt
  hívja az agent a normál automatikus futásban, elsőként. Csak azt adja vissza,
  amivel valóban dolgoznia kell, és **nem nő** az átadásokkal:
  - a feladat **definíciója**: cím, leírás, típus, prioritás, státusz, határidő
    (a stabil „mi ez a feladat" — ez kell az eligazodáshoz);
  - **rád van-e osztva** + **blokkolók** (futhatsz-e egyáltalán);
  - a **neked szóló átadó üzenet(ek)** a 4.2 időablak szerint (a „mit csinálj
    most");
  - **mutatók**: csatolmányok és kapcsolatok röviden (link, nem tartalom).

  Amit **nem** ad: a teljes hozzászólás-előzményt és a teljes változásnaplót. Ha
  az agentnek mégis kell, ott a `get-task` vagy a `list-task-comments`.

Így a normál futás egy **rövid, nem növekvő** csomagot kap (definíció + a neki
szóló friss üzenet), a teljes előzmény pedig egy külön, szándékos hívásra érhető
el.

### 4.4 Az átadás szabályai a futtatási promptban

A `task-assignment` prompt (`database/seeders/PromptSeeder.php`, a
`TaskPromptBuilder` állítja össze) ma azt mondja: „olvasd be a teljes
hozzászólás-előzményt". Ezt átírjuk:

- **kezdd a karcsú eszközzel** (`get-task-focus`): a feladat definíciója + a neked
  szóló átadó üzenet. A **teljes** képre (teljes hozzászólás-előzmény, változásnapló)
  csak akkor hívd a `get-task`-ot, ha valami konkrétat keresel benne;
- **átadáskor** az átrendelés *mellett* **küldj átadó üzenetet** (`send-message`,
  a feladat `task_id`-jével) a 4.1 szerkezettel — ne a régi naplóhoz toldj hozzá,
  és **ne ismételd meg** a már rögzített előzményt;
- a meglévő „ne pattintsd oda-vissza" és „ha kész, a project-manager zárja" szabály
  marad.

A **lényegi mechanika** (előbb `get-task-focus`; teljes képhez `get-task`;
átadáskor átrendelés + `send-message` a `task_id`-vel) ne csak itt, a promptban
legyen — tedd a **tasks MCP szerver `#[Instructions]` blokkjába és a tool-leírásokba**
is, mert az **minden** futásba odaér: a taskból indítottba és a chatből indítottba
egyaránt (lásd 4.7). A `task-assignment` prompt így a **feladat-specifikus** részt
viszi (dolgozz a #N feladaton; a hurok-elleni „ne pattintsd oda-vissza" / „kész →
project-manager" őr), a *hogyan*-t pedig az MCP-utasítás adja, egységesen.

> **Megjegyzés.** A „hogyan dolgozz egy feladaton" egységes munkamenetet egy
> ideig külön **skillbe** akartuk kiszervezni (minimális seed + injektált feladat).
> A skillt **egyelőre elvetettük** — helyette a megbízhatóan, minden futásba
> eljutó **MCP-utasítás** a közös hordozó (4.7).

### 4.5 Hivatkozz, ne másold újra

A tartós eredmény az **elkészült munka** (kód, `docs/analysis`, `docs/specs`,
`docs/plans`, tesztek), nem az üzenet szövege. Az átadó üzenet **mutasson rá** az
eredményre (útvonal, link), ahelyett hogy a tartalmát bemásolná. Így az üzenet
rövid marad, a részletek pedig ott maradnak, ahol úgyis karbantartjuk őket.

### 4.6 Üzenet vs. hozzászólás — mi mire való

A taskon mindkettő látszik, de **nem ugyanaz**, és nem váltják ki egymást:

- **Üzenet** (`agent_messages`, taskhoz kötve) — *címzett, átadó utasítás*: „te,
  most, ezt csináld". Egy konkrét agentnek szól, és a futásába kézbesül (4.2). Ez
  a feladatátadás mechanizmusa.
- **Hozzászólás** (`task_comments`) — *nyílt napló mindenkinek*: haladás,
  eredmény, döntés indoklása, kérdés, és az **ember** által a taskhoz írt
  megjegyzés vagy utasítás. Nincs címzettje, nem kézbesül senkinek — ott van a
  feladat auditjában, a weben bárki olvassa.

Miért kell mindkettő:

- **Az ember a hozzászóláson át szól bele.** Az `agent_messages` agent→agent (van
  `sender_agent_id`), emberi feladó nincs benne. A hozzászólás az ember
  csatornája a taskhoz — ezt nem adjuk fel.
- **Nem minden napló átadás.** Egy eredmény- vagy döntésbejegyzés nem egy konkrét
  következő agentnek szóló utasítás; ez a nyílt naplóba való, nem üzenetbe.

Hogy ne legyen kétszer leírva ugyanaz:

- **átadáskor** a következő lépés utasítása az **üzenetbe** megy (4.4), nem
  hozzászólásba;
- **munka közben** a haladás / eredmény / döntés a **hozzászólásba** kerül (vagy
  még inkább magába az elkészült munkába, 4.5), nem üzenetbe.

### 4.7 Chatből indított munka (nem taskhoz kötött futás)

Előfordul, hogy közvetlenül **chatben** írsz egy agentnek: „foglalkozz a #123
feladattal". Ez **nem** taskhoz kötött futás: chat-kontextusban
(`AgentContext::start`, `task_id = null`) a te üzeneted a prompt, nincs mögötte a
`task-assignment` prompt.

Honnan tudja az agent, mit tegyen? A futás megkapja az agent **MCP-eszközeit** és
az **MCP-szerverek utasításait** — köztük a tasks szerver `#[Instructions]`
blokkját, ami leírja a munkafolyamatot és az eszközöket (`get-task-focus`,
`get-task`, `list-tasks`, `next-task`, `search-tasks`…). Ez **minden** futásban
jelen van (taskból és chatből is). Tehát az agent ebből tudja, melyik eszközt
hívja: a megnevezett feladatot a `get-task-focus`/`get-task`-kal beolvassa; ha nem
egyértelmű, `search-tasks`/`list-tasks`/`next-task`.

Ezért a „feladaton dolgozás" lényegi mechanikáját a **tasks MCP szerver
`#[Instructions]` blokkjába és a tool-leírásokba** tesszük (4.4) — így taskból ÉS
chatből **egységesen** elérhető. Ez a parkolt skill szerepét tölti be, de
garantáltan odaér: az MCP-utasítás a protokoll része, minden futásba bekerül.

## 5. Adatmodell és érintett fájlok

**Migráció** — `agent_messages.task_id` (üres is lehet, kulcs a `tasks` táblára,
`nullOnDelete`; ha a feladatot törlik, az üzenet feladat nélkülivé válik, nem
vész el). Index a feladat szerinti kereséshez (pl. `['task_id', 'recipient_agent_id']`).

| Terület | Fájl | Változás |
|---|---|---|
| Üzenet modell | `app/Models/AgentMessage.php` | `task_id` a `fillable`-be; `task()` reláció; `toDisplayArray` adja a `task_id`-et |
| Üzenet küldése | `app/Mcp/Tools/SendMessageTool.php` | új, nem kötelező `task` paraméter (a feladat azonosítója) → `task_id` kitöltése |
| Üzenetek listája | `app/Mcp/Tools/ListMessagesTool.php` | nem kötelező feladat-szűrő (egy feladat üzenetei célzottan lekérhetők) |
| Repository | `app/Repositories/.../AgentMessageRepository` | metódus: „a feladat + címzett üzenetei egy adott időpont (az agent utolsó befejezett futása) óta" (olvasottnak jelölés nélkül) |
| Legutóbbi futás | `app/Repositories/.../PromptRunRepository` | metódus: „az agent utolsó BEFEJEZETT (`Completed`) futásának `finished_at`-je ezen a feladaton" — ez adja a 4.2 időablakot |
| Teljes feladat | `app/Mcp/Tools/GetTaskTool.php` | **VÁLTOZATLAN** — a teljes kontextust adja, mint ma (leírás, teljes hozzászólás-előzmény, változásnapló, csatolmányok, kapcsolatok) |
| Karcsú eszköz (ÚJ) | `app/Mcp/Tools/GetTaskFocusTool.php` | a feladat definíciója + a neki szóló átadó üzenet(ek) (4.2 időablak) + blokkolók + mutatók; a teljes hozzászólás-előzményt és változásnaplót **nem** adja |
| Eszköz regisztrálás | `app/Mcp/Servers/TaskServer.php` | az új `get-task-focus` eszköz felvétele a tasks MCP eszközlistába |
| Karcsú betöltés | `app/Repositories/.../TaskRepository` | könnyű lekérdezés a focus eszköznek: a feladat magja (cím/leírás/státusz) hozzászólás-előzmény nélkül |
| Hozzászólás-lista | `app/Mcp/Tools/ListTaskCommentsTool.php` | lapozás (a teljes előzmény igény szerint) — a `get-task` érintetlen marad |
| tasks MCP utasítások | `app/Mcp/Servers/TaskServer.php` (`#[Instructions]`) + a `get-task` / `get-task-focus` tool-leírások | a „feladaton dolgozás" mechanikája (focus→get-task; átadás = átrendelés + `send-message`), hogy taskból ÉS chatből egységes legyen (4.4, 4.7) |
| Futtatási prompt | `database/seeders/PromptSeeder.php` (`task-assignment`) | a 4.4 feladat-specifikus része; a `TaskPromptBuilder` nem változik |
| Web felület | a feladat nézete (Vue) | a feladathoz tartozó üzenetek megjelenítése a feladat idővonalán, a hozzászólásoktól **vizuálisan megkülönböztetve** (az üzenet mutatja a küldő→címzett agentet; a hozzászólás nyílt bejegyzés) — lásd 4.6 |

A `TaskService` átadás- és sor-logikája (`enforceDoneHandoff`, `processQueue`,
`held_by`) **nem változik** — a gond a kontextus mérete, nem a vezérlés. Az
átrendelés marad a futás kiváltója; az átadó üzenet csak a *tartalom*.

## 6. Megvalósítási fázisok

### 1. fázis — `agent_messages.task_id` + küldés/olvasás
- Migráció a `task_id` mezőre; `AgentMessage` (`fillable`, `task()` reláció,
  `toDisplayArray`).
- `SendMessageTool` `task` paraméter; `AgentMessageRepository` a „feladat +
  címzett legutóbbi üzenete" lekérdezéssel.
- **Teszt:** feladathoz kötött üzenet küldése és visszaolvasása; a `task_id`
  nélküli (mai) út változatlanul működik.

### 2. fázis — karcsú `get-task-focus` eszköz (a fő nyereség)
- Új `GetTaskFocusTool` + regisztrálás a `TaskServer`-ben; könnyű feladat-lekérdezés
  (mag, hozzászólás-előzmény nélkül).
- A `PromptRunRepository`-ben az „agent utolsó befejezett futása ezen a feladaton"
  lekérdezés; a focus eszköz ez alapján illeszti be az aktuális agentnek címzett,
  az ablakon belüli üzeneteket — **olvasottnak jelölés nélkül**.
- A `get-task` **nem változik** (teljes kontextus marad).
- **Teszt:**
  - a focus eszköz a definíciót + a neki szóló, az ablakon belüli üzeneteket adja,
    a teljes hozzászólás-előzményt **nem**;
  - az utolsó befejezett futás óta érkezett összes neki szóló üzenetet adja (több
    üzenet is, ha több jött);
  - egy korábbi, már befejezett körhöz tartozó üzenetet NEM ad (a felvetett A→B→A
    eset: másodszor csak az új üzenet);
  - más agentnek címzettet nem;
  - megszakadt (nem befejezett) futás után az újraindított futás ugyanazokat kapja;
  - a `get-task` továbbra is a teljes kontextust adja.

### 3. fázis — mechanika az MCP-utasításba + prompt
- A tasks MCP **`#[Instructions]`** és a `get-task` / `get-task-focus`
  **tool-leírások** frissítése a „feladaton dolgozás" mechanikájával (előbb
  `get-task-focus`; teljes képhez `get-task`; átadás = átrendelés + `send-message`
  a `task_id`-vel) — így taskból és chatből is egységes (4.4, 4.7).
- A `PromptSeeder` `task-assignment` átírása a feladat-specifikus részre (dolgozz a
  #N feladaton; a hurok-elleni őr marad).
- **Teszt:** a tasks MCP utasítás tartalmazza a focus→get-task és az átadás
  mechanikát; az összeállított prompt a feladatra + a hurok-elleni szabályra utasít.

### 4. fázis — web felület
- A feladathoz tartozó átadó üzenet(ek) megjelenítése a feladat idővonalán,
  vizuálisan megkülönböztetve a hozzászólásoktól.
- **Teszt:** komponens/feature teszt a feladathoz kötött üzenet megjelenítésére.

## 7. Mi marad változatlan

- **A feladathoz nem kötött üzenetküldés** (`task_id = null`): a mai
  `send-message` / `list-messages` postaláda (egyszer olvasható) ugyanúgy működik.
- **A `get-task` nem változik** — továbbra is a teljes kontextust adja (leírás,
  teljes hozzászólás-előzmény, változásnapló). A karcsúság egy **új, külön**
  eszközből (`get-task-focus`) jön, nem a `get-task` megcsonkításából (4.3).
- **A hozzászólások nem vesznek el és nem tömörülnek** — a teljes előzmény
  megmarad (audit, web felület, `search-comments`). A normál futás csak nem a
  `get-task`-ot hívja alapból, hanem a karcsú eszközt.
- A `TaskService` átadási és sor-szabályai érintetlenek
  (`taskservice-auto-run-loop-prevention`, `task-queue-serial-processor`).

## 8. Kockázatok és döntések

- **Döntés — `agent_messages` (a `task_id`-vel) tárolja az átadó üzenetet.**
  A meglévő agent→agent üzenet-táblát használjuk, nem vezetünk be új táblát vagy
  hozzászólás-típust: a küldő→címzett viszony, az MCP-eszközök és a kereső ingyen
  adódik. A feladathoz kötést az **üres is lehető `task_id`** adja — `null` = mai,
  feladat nélküli üzenet; kitöltve = átadás.
- **Melyik üzeneteket kapja meg az agent.** Nem „csak a legutolsót", hanem
  **minden neki szólót, amióta utoljára befejezett egy futást ezen a feladaton**
  (4.2). Így ha több üzenet gyűlik össze egy körre, egyiket sem veszítjük el; ha
  pedig a feladat elkerül és később visszatér, a már lezárt körhöz tartozó régi
  üzenetet nem olvassa újra. A régi üzenet nem vész el, csak nem ismétlődik.
- **Újraindítás-biztonság.** Az `agent_messages` postaláda „egyszer olvasható"
  működése önmagában kockázatos lenne (a `list-messages` olvasottnak jelöl; egy
  megszakadt futás „elhasználná" az üzenetet). Ezért az átadó üzenetet **nem** a
  `list-messages`-en kézbesítjük, hanem a karcsú eszköz **olvasottnak jelölés
  nélkül** mutatja az időablakon belüli üzeneteket. A kontextus feldagadását nem
  az olvasottnak jelölés akadályozza meg, hanem az „amióta utoljára befejeztem egy
  futást" időablak — ez újraindításkor sem mozdul (a megszakadt futás nem
  befejezett), így a retry ugyanazt látja.
- **Döntés — a `get-task` csonkítása helyett új, karcsú eszköz.** A `get-task`
  minden futásnál a teljes feladatot adta (a növekvő hozzászólás-előzményt is), de
  a legtöbb automatikus futásnak csak az kell, mi a dolga most. A `get-task`-ot
  **nem csonkítjuk** (marad a teljes kontextus eszköze — pl. promptban egy
  kérdéshez), hanem **új eszközt adunk** (`get-task-focus`), ami csak a definíciót
  + a neki szóló átadó üzenetet adja. Két tiszta szerep, nem egy megcsonkított
  eszköz.
- **Elvetve, átgondolásra vár — közös „munkamenet" skill + injektált seed.** Egy
  ideig a *hogyan dolgozz egy feladaton* egységes munkamenetet egy közös
  `working-on-tasks` skillbe akartuk tenni (minimális seed + a feladat
  injektálása). Ezt **egyelőre elvetettük** — a munkamenet a futtatási promptban
  marad (4.4). (Megőrzött részletek a rethinkhez: a futás `--agents` inline indul,
  a skilleket a `/workspace/.claude/skills` vagy a megosztott `claude-config`
  volume `/claude-config/skills` alól olvasná; nyitott kérdés, hogy a `claude -p`
  headless betölti-e a skilleket.)
- **Döntés — az ember instrukciói nem a worker-agent fókuszán át jönnek.** Az
  ember kétféleképpen irányít: (1) megkéri a **project-manager** agentet
  (üzenet/chat), aki rendesen megírt feladatokat hoz létre — az instrukció a
  feladat **leírásába** kerül, amit a worker a `get-task-focus`-ban lát; (2)
  közvetlenül **állítja a feladatok státuszát/mezőit** a weben, amivel a sorban
  futást vezérli. Ezért a `get-task-focus` = definíció + a neki szóló átadó üzenet
  **elég** — nincs szükség emberi hozzászólást a fókuszba húzni. A hozzászólás
  marad a beszélgetés/audit csatornája (4.6), nem átadó-utasítás.
- **Audit a feladat oldalán.** Mivel az átadó üzenet nem a hozzászólások közé
  kerül, a feladat web felületén külön meg kell jeleníteni a feladathoz tartozó
  üzeneteket — különben elvész a „ki mit adott át ezen a feladaton" láthatóság
  (4. fázis).
- **Agentek fegyelme.** A rövid, előre mutató üzenet megírása a prompton múlik.
  Ha egy agent mégis túl sokat ír, az egy üzenetbe kerül, nem a naplóba; a kár
  korlátozott, később szigorítható (pl. hosszkorlát az üzenetre).
- **Nincs nyitott akadály** — a fázisok sorban, egymástól függetlenül
  szállíthatók; a 2. fázis adja a fő nyereséget.
