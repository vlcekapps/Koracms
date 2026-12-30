# Blog Module Accessibility Conformance Pass

Stav: modulová příloha k hlavnímu WCAG/ACR draftu pro Kora CMS.

Tento dokument hodnotí Blog jako součást produktu Kora CMS podle WCAG 2.2 Level AA. Nejde o právní certifikaci. Cílem je prakticky popsat pokryté obrazovky, automatické důkazy, ruční scénáře a místa, kde odpovědnost přechází z CMS na autora obsahu.

## Kombinované filtry a adresy po RC.3

- WCAG 1.3.1, 2.4.2, 2.4.4, 3.2.3: název dokumentu odlišuje stránky výpisu. Odkaz „Číst článek“ doplňuje název článku i v seznamu odkazů odečítače. Archiv a série mají počty v textu. Každý filtr lze zrušit samostatně.
- WCAG 3.3.1, 3.3.2, 4.1.2: při neplatném hledání vede odkaz přímo k popsanému vstupu, který odkazuje na chybu. Formulář zachová ostatní filtry bez JavaScriptu.
- Důkaz: `build/rc_blog_public_selftest.php` ověřuje DOM, odkazy, únor, doslovné hledání, kombinace a přechod na druhou stranu včetně stejně pojmenovaných kategorií ve dvou blozích. `build/http_integration.php` doplňuje adresy po přejmenování blogu a nepřístupné cíle.
- Ručně s NVDA: zkontrolovat seznam odkazů, zrušení právě jednoho filtru, přechod na další stránku a návrat na chybné pole. Zopakovat při zvětšení 400 %.

## Termín vydání a výběr článků po RC.3

- WCAG 1.3.1, 2.4.4, 2.4.6, 3.3.2, 4.1.2: filtr stavu rozlišuje i plánované, veřejné a ukončené publikace. Stránkování v administraci má vlastní název. Popisek výběru všech článků i propojená nápověda vysvětlují rozsah aktuální stránky. Po změně blogu se nepoužije kategorie z původního blogu.
- Důkaz: `build/rc_article_integrity_http.php` ověřuje termín detailu před cronem, přístup autora, filtrování, stránkování 26 článků a návratovou adresu. `build/rc_module_state_selftest.php` pokrývá zpracování plánů. Čas poslední úpravy není totéž co plánovaný čas vydání.
- Ručně: bez myši změnit blog a stav, přečíst rozsah výběru u zaškrtávátka, přejít na druhou stranu a zkontrolovat fokus i přednes počtu výsledků. Ověřit shodu data článku s archivem po změně měsíce. Samotné HTTP nepotvrzuje přednes NVDA.

## Dlouhá editace po RC.3

- **3.3.1, 3.3.3, 4.1.3:** sdílený editor článku a stránky, Novinky, Vývěska, Události a Recepty zobrazují přetrvávající stav v `role="status"`. Po dvou výpadcích spojení čtečka dostane jednu zprávu, ne opakování každou minutu. Přihlášení, ověření a ztráta zámku mají vlastní pokyn. Upozornění nepřebírá fokus, nepřesměruje ani automaticky neodešle rozepsaný text.
- Důkaz: `build/rc_command_selftest.js` řídí skutečný skript editoru včetně opožděných odpovědí a změny tokenu, `build/rc_content_lock_mysql_selftest.php` měří vlastnictví a expiraci v dočasných tabulkách. Skutečné čtení během psaní a při zamknutém úložišti zůstává ruční kontrolou podle [protokolu](../manual-test-protocol.md).

Volitelná kontrola `node build/rc_command_selftest.js --browser` s Playwrightem ověřuje ve skutečném Chromu na izolovaném formuláři při šířce 320 px viditelnost a šířku upozornění, zachování hodnoty a fokusu pole i synchronizaci tokenu.

## Odkazy na blogy po RC.3

WCAG 2.4.4, 3.3.1: adresa `/aplikace` patří katalogu softwaru. Formulář blogu používá stávající chybu u pole pro vyhrazený slug. Import nevytváří konfliktní blog ani alias. Viz `build/rc_blog_transfer_selftest.php`, [RSS](feeds.md) a [mapa webu](sitemap.md). Ručně ověřit, že po zadání vyhrazeného slugu lze chybu přečíst u pole a opravit bez ztráty rozepsaného popisu.

## RC2-420: starší vložená videa

Kora při zobrazení článku nahradí samostatné značky `embed` s rozpoznanou adresou YouTube pojmenovanými přehrávači s nadpisy a odkazy pro samostatné otevření. Pokud chybí název, pořadové číslo rozliší více starších videí v jednom textu. `build/unit_tests.php` kontroluje dvě adresy v jednom článku, názvy, čas a zachování okolního textu i příkladů kódu. `build/runtime_audit.php` ověřuje skutečný HTML výstup článku. Výstižný název, titulky, přepis a popis obrazu musí ověřit autor. Přístupnost přehrávače třetí strany tím není potvrzena.

## Přenos blogů a stránek (26. 12. 2026)

RC2-245 až RC2-252. Rozsah: jádro administrace, Import / Export dat a kontrola před stažením JSON. Netýká se šablony ani přístupnosti importovaného autorského obsahu.

- **1.3.1, 3.3.1 až 3.3.4, 4.1.2:** nápověda u potvrzení upozorňuje na přepsání nastavení a omezení starších souborů. Formulář vyžaduje nové potvrzení. Chyba sestavení souboru je samostatné upozornění, nikoli chyba uživatele u zaškrtávacího pole.
- **4.1.3:** textový souhrn zahrnuje i přeskočené záznamy a vazby. Při chybě exportu není nabídnut soubor. Automatické důkazy: `build/http_integration.php` (nápověda, souhrn, termíny), `build/runtime_audit.php` (potvrzení a chybový stav), `build/rc_blog_transfer_selftest.php` (celistvost obsahu).
- **Zbývá ručně:** v NVDA a Firefoxu projít potvrzení, chybu i návrat k výběru souboru a najít výsledek po načtení stránky. Při 400 % zkontrolovat zalomení nápovědy. Samotná přítomnost role nezaručuje automatické přečtení po navigaci.

## Tým blogu a práva k zápisu (23. 12. 2026)

RC2-228 až RC2-234. Odpovědnost: jádro administrace, nikoli veřejná šablona nebo obsah autora. Rozsah: Tým blogu, výběr zakladatele, přehled blogů, změna účtu, přechod na nástěnku a informace o importu.

- **1.3.1, 2.4.6, 4.1.2:** skupina polí s legendou, tabulka s řádkovými záhlavími a názvy ovladačů rozlišujícími shodná jména. U účtu bez jména stačí jeden identifikátor. Místní správce má jediný odkaz zpět na články. Stav zápisu je vyjádřen textem i pro prázdný tým.
- **3.3.1 až 3.3.4:** kontrola dopadu a samostatná volba otevření zápisu. Chyba u volby je propojená s ovladačem. Obnova platného návrhu neobnovuje potvrzení; po souběžné změně se zobrazí aktuální data. Po odebrání vlastní role dostane správce zprávu na dostupné obrazovce.
- **Automatické důkazy:** `build/rc_blog_teams_http.php` v HTTP sadě ověřuje formulář, účty, kontrolu souběhu a změnu přístupu. `build/unit_tests.php` ověřuje kontrolní údaj, platnost výběru a přenos omezení. `build/rc_session_security_selftest.php` pokrývá odebrání účtu a návrat při chybě.
- **Ručně zbývá:** bez myši a s NVDA/Firefox vybrat a odebrat člena se shodným jménem, změnit roli, zkusit otevřít zápis s ponechaným členem a dohledat chybu. Ve druhé kartě vyvolat konflikt, ověřit čtení zprávy a nový výběr. Při zvětšení 200–400 % ověřit dostupnost všech polí i potvrzení a návrat na nástěnku. Nejde o potvrzení plné shody.

## Diskuse a hromadná moderace (2026-12-22)

Veřejný detail nabízí navigaci po 20 komentářích s návratem na nadpis diskuse a přeskočením na formulář. Chybný komentář zůstane ve formuláři s popisem chyby; úspěšný výsledek má vlastní stavovou zprávu. CMS odpovídá za pořadí, escapování a ochranu kontaktů, ne za srozumitelnost textu od návštěvníků.

Moderace zachovává hledání při přepnutí stavu. Výběr se týká jedné stránky, číslované popisky rozlišují i stejné autory. Odkaz za tabulkou vede zpět k akcím. Nevratné smazání je oddělené od ostatních akcí. Při změně výběru se v prohlížeči se skripty ruší potvrzení. Při konfliktu se dávka neprovede. Důkaz: `rc2_comment_moderation_http`, `rc2_comment_privacy_http` a runtime audit. Ručně ověřit NVDA, klávesnici, zvětšení a práci bez skriptů podle protokolu.

Při nedostupnosti článku se namísto odkazu a schválení zobrazí důvod v textu. Pokud nelze schválit žádný komentář na stránce, nenabízí se ani hromadné schválení. Změnu dostupnosti po načtení stránky ověřuje i server.

Test `build/rc_comment_selection_selftest.js` spouští skript z administrační šablony s náhradou prvků DOM. Ověřuje částečný výběr, počet vybraných řádků a zrušení potvrzení při změně výběru i návratu na stránku. Nenahrazuje zkoušku se čtečkou.

## Doplnění RC2: společná historie změn (22. 12. 2026)

Rozsah: historie polí článku i stránky a ostatní typy ze společného registru revizí. Text historie je zdrojový obsah, nikoli náhled veřejné šablony. Jádro administrace odpovídá za bezpečné zobrazení názvu, orientaci v historii a čitelnost hodnot.

- **1.3.1, 1.4.1, 1.4.3:** změny jsou seřazené v seznamu s nadpisy. Původní a nová hodnota mají vlastní textové označení. Barva není jediným rozlišením; zvýraznění používá dvojice barev pro oba režimy administrace.
- **2.4.2, 2.4.4, 2.4.6:** titulek a hlavní nadpis jsou prostý text. Stránkování má název a aktuální stránku, odkazy na porovnání identifikují pole i číslo změny. Detail má odkazy na existující rozdíly a návrat ke konkrétnímu nadpisu.
- **1.4.3, 1.4.10:** v Chrome (headless) na izolovaném vzorku se skutečným `admin/assets/layout.css` měly odstraněný a vložený text kontrast 7,80 : 1 a 6,38 : 1 ve světlém režimu, 7,63 : 1 a 6,96 : 1 v tmavém režimu. Při šířkách 320, 640, 768 a 1 280 CSS pixelů dokument ani hlavní obsah vodorovně nepřetékaly (název a rozdíl po 255 znacích bez mezer, hodnota v seznamu 180 znaků).
- **1.4.10, 2.1.1, 2.4.7:** ověřit ručně celou obrazovku při zvětšení, fokus po skoku a čtení delšího textu s NVDA podle [protokolu](../manual-test-protocol.md).

Automatické důkazy: `revisionComparisonHtml` v unit testech, `rc2_module_revisions_http`, kontrola společné hlavičky a výběru revizí v runtime auditu. Nejde o potvrzení plné shody.

## Doplnění RC2: převody článků a stránek (22. 12. 2026)

Rozsah: seznamy a editory článků a stránek, kontrola obou směrů převodu, návrat do editoru a přesun zdroje do Koše. Odpovídá jádro administrace, nikoli šablona nebo autor textu.

- **1.3.1, 2.4.4, 3.3.2:** přehled popisuje zdroj, cílový blog, obě adresy a stav zveřejnění. Pojmenovaný odkaz vrací k úpravě původního záznamu. Potvrzení uvádí název a přesun do Koše.
- **3.3.1, 3.3.3, 3.3.4, 4.1.3:** důvod odmítnutí je před přehledem. Chybějící souhlas má chybu u pole. Změněný nebo prošlý přehled vyžaduje nové nezaškrtnuté potvrzení; při překážce bez možnosti pokračovat se potvrzení vůbec nenabízí.
- **1.4.10:** v izolovaném přehledu `dl.admin-summary-list` se styly `admin/assets/layout.css` se cesta `/blog/stranka/` se slugem o 255 znacích bez mezer v Chrome (headless) zalomila na 8, 4 a 2 řádky při šířce 320, 640 a 1 280 CSS pixelů. Ve všech třech případech se šířka dokumentu rovnala šířce okna bez vodorovného posunu.
- **1.4.10, 2.1.1:** zvětšení celé administrace, pořadí fokusu a oznámení čtečkou vyžadují ruční průchod.

Důkazy: `content_conversion_error_prevention_http`, `content_conversion_error_prevention_guardrails`, `blog_static_pages_guardrails`. Ruční scénáře RC2-138 až RC2-143 jsou v [protokolu](../manual-test-protocol.md). Změna sama neprokazuje plnou shodu.

## Doplnění RC2: statické stránky blogu (21. 12. 2026)

Stejný editor slouží pro stránky blogů i globální stránky. CMS zodpovídá za označení polí, přístup k textovému poli při nedostupném editoru, přenos konceptu do zobrazeného editoru a vazbu chyby na konec publikace. Autor nadále odpovídá za sémantiku vloženého HTML. Přehled a řazení blogu odlišují časové stavy textem, aniž by nabízely nefunkční veřejný odkaz.

Automatické důkazy: `rc2_page_integrity_http`, `blog_static_pages_guardrails` a `rc_editor_autosave_selftest.js`. Ruční průchod RC2-131 až RC2-137 v [protokolu](../manual-test-protocol.md) zůstává otevřený.

## Doplnění RC2: cíle odkazů na články (21. 12. 2026)

RC2-130: přesun vysvětluje dopady před potvrzením přes `aria-describedby` a při kolizi uvádí konkrétní slug a možné opravy u cílového blogu (3.3.1, 3.3.3, 3.3.4). `rc2_article_integrity_http` kontroluje popis akce, chybové pole, vazby a přesměrování. Ručně ověřte přečtení nápovědy a chyby.

RC2-129: pro 2.4.2 a 2.4.4 je podstatné, aby odkaz z přehledu otevřel zamýšlený článek. `rc2_article_integrity_http` ověřuje dva veřejné detaily se stejným slugem, 404 po skrytí jednoho z nich a oddělení náhledů. Ručně ověřte v obou blozích název odkazu, titulek stránky a nadpis detailu včetně návratu do správného blogu. Směrování zajišťuje jádro; výstižnost názvu volí autor.

## Doplnění RC2: bezpečné úpravy článků (21. 12. 2026)

Rozsah: administrační přehled, editor, kopie, hromadná změna a přesun. Za rozhraní odpovídá jádro CMS, nikoli veřejná šablona ani autor textu.

| WCAG 2.2 | Pozorování a oprava | Automatický důkaz |
|---|---|---|
| 1.3.1, 2.4.6, 4.1.2 | Výběr článků má popis, názvy akcí odlišují článek. Vizuální editor má název a stav chyby, bez knihovny zůstává textové pole. | `article_write_integrity_guardrails`, `rc_editor_autosave_selftest.js` |
| 3.2.2, 3.3.1, 3.3.3, 3.3.7 | Po změně blogu se nemíchají výběry. Po chybě se vrací vyplněné hodnoty a chybějící titulek neoznačí správný text za chybný. | `rc2_article_integrity_http`, `rc_editor_autosave_selftest.js` |
| 3.3.4, 4.1.3 | Neplatný výběr se nezpracuje částečně, výsledek odlišuje vybrané a změněné články. Obnova formuláře neopakuje souhlas s odstraněním obrázku. | `rc2_article_integrity_http`, test obnovy konceptu |

Otevřeno: ověřit čtení názvů, chyb a výsledků ve skutečné čtečce a průchod klávesnicí při zvětšení. Automatická kontrola HTML a skriptů sama neprokazuje plnou shodu. Viz [ruční protokol](../manual-test-protocol.md), RC2-123 až RC2-130.

## Doplnění RC2: paleta v editoru článku (21. 12. 2026)

Opakované připnutí a odepnutí zkratky už nenechává editor a obnovu zámku se starým CSRF tokenem. Při změně členství se po novém načtení nenabízejí články mimo přístup autora. Automatické důkazy: `build/rc_command_selftest.js`, `admin_command_center_http` a `admin_command_blog_team_http`. Ruční návrat z palety a uložení článku s NVDA zůstává v protokolu RC2-119 až RC2-122.

## Doplnění RC2: komentáře a stránkování (12. 12. 2026)

Jméno je veřejné, e-mail slouží pouze k následné práci s komentářem. CMS předává veřejné šabloně schválené komentáře bez kontaktu. Vlastní předvyplněný formulář má soukromou odpověď bez ukládání. Výchozí šablona propojuje veřejnost jména a účel e-mailu s příslušnými poli, a to i při chybě. Za text napsaný do samotného komentáře nebo jména odpovídá jeho autor. Vlastní motiv musí zachovat tyto vazby i srozumitelnou navigaci.

Důkazy: `rc2_comment_privacy_http` porovnává moderaci s veřejným čtením a ověřuje tři varianty identity; `build/http_integration.php` kontroluje formulář a chybový stav. `build/unit_tests.php` kontroluje pojmenované stránky, aktuální číslo a omezenou délku navigace. Pro ruční test NVDA, klávesnice a zvětšení viz [protokol RC2-101 až RC2-106](../manual-test-protocol.md#jména-komentáře-a-dlouhé-výpisy-rc2-101-až-rc2-106). Nejde o nové potvrzení celkové shody.

## Scope

Veřejná část Blogu:

- index blogu včetně doporučeného článku, vyhledávání, filtrů a stránkování,
- detail článku včetně metadat, souvisejících článků, komentářů a kopírování odkazu,
- dlouhý článek s automatickou osnovou `V tomto článku`,
- landing stránky kategorií, štítků, sérií a měsíčních archivů včetně RSS discovery a taxonomy RSS kanálů,
- blogová statická stránka,
- veřejné externí odkazy v navigaci blogu,
- legacy redirecty a read-only chování starých URL.

Administrace Blogu:

- přehled článků a hromadné akce,
- editor článku včetně změny cílového blogu, kategorií, štítků, sérií a ručně souvisejících článků,
- správa blogů, kategorií, štítků, sérií, externích odkazů a blogových statických stránek,
- tým blogu a oprávnění,
- přesun článků mezi blogy,
- dlouhá editace s content lockem, autosave/recovery a návratem po re-auth.

Mimo přímou odpovědnost CMS:

- kvalita ručně vložených nadpisů, odkazů a tabulek v obsahu článku,
- alt texty a titulky médií dodané autorem,
- titulky, přepisy a popisy externích embedů,
- jazyk částí textu v author contentu.

Tyto body CMS podporuje redakčním checklistem a helpery, ale jejich správné použití musí ověřit editor obsahu.

## Automatické důkazy

Aktuální automatizované guardraily a HTTP scénáře pokrývají hlavně:

- `blog_article_series_http` pro série článků, cross-blog validaci a veřejný blok série,
- `blog_related_articles_http` pro ručně související články a field-level chyby editoru článku,
- `blog_taxonomy_landing_http` pro kategorie/štítky i měsíční archivy, čisté URL, SEO metadata, sitemapu, duplicitní slugy a pojmenované taxonomy RSS kanály s bezpečnými 404,
- `blog_static_pages_http` pro blogové statické stránky, kontextovou unikátnost slugu a zachování rozepsaného obsahu,
- `blog_management_validation_http` pro správu blogů, validační chyby a review-and-confirm mazání celého blogu,
- runtime blog guardraily v `build/runtime_audit.php` pro osnovu článku, série, taxonomie, redirecty, blogové stránky, výpisy a přístupné nadpisy,
- `public_error_suggestion_guardrails` pro sdílenou chybovou hlášku matematického ověření,
- field-level guardrail a HTTP scénář pro veřejný komentářový formulář včetně předvyplnění jména/e-mailu přihlášeného veřejného uživatele přes `currentUserContactDefaults()`,
- guardrail a HTTP scénář pro srozumitelné odebrání článku ze všech sérií v editoru článku,
- `article_delete_error_prevention_guardrails` a `article_delete_error_prevention_http` pro item-specific serverové potvrzení, autorský scope, vratný individuální přesun, veřejné 404 a obnovu všech článkových souborů i vazeb,
- `article_bulk_delete_error_prevention_guardrails` a `article_bulk_delete_error_prevention_http` pro serverové potvrzení, přesný autorský scope, vratný transakční přesun do Koše a zachování článkových souborů i vazeb,
- `blog_access_error_prevention_guardrails` a `blog_access_error_prevention_http` pro review-and-confirm změn týmu a zakladatele, odmítnutí cizího blogu/neplatné role/zastaralého formuláře a transakční auditované uložení,
- `article_preview_token_lifecycle_guardrails` a `article_preview_token_lifecycle_http` pro potvrzenou aktivaci, obnovu a zneplatnění sdíleného náhledu, field-level chyby, autorský scope a `no-store`/`noindex` ochranu veřejné preview URL.

## WCAG 2.2 A/AA Shrnutí

| Kritérium | Stav pro Blog | Důkaz | Zbývající práce |
|---|---|---|---|
| 1.1.1 Non-text Content | Partially Supports | Média, galerie a blog logo mají metadata a fallbacky. | Ručně ověřit reálné alt texty v publikovaných článcích. |
| 1.3.1 Info and Relationships | Supports | Veřejné sekce mají nadpisy, formuláře fieldset/legend a tabulkové/admin přehledy používají strukturální prvky. | Ručně projít dlouhé custom články s vlastním HTML. |
| 1.3.2 Meaningful Sequence | Supports | Šablony drží logické pořadí: nadpis, metadata, obsah, související obsah, komentáře. | Ručně ověřit mobilní pořadí doporučeného článku a dlouhého detailu. |
| 1.3.5 Identify Input Purpose | Partially Supports | Komentářový formulář používá `autocomplete="name"` a `autocomplete="email"` a HTTP integrace hlídá render. | Ručně ověřit chování autofillu v prohlížeči. |
| 1.4.10 Reflow | Partially Supports | Admin/mobile guardraily pokrývají dlouhé formuláře a veřejné šablony mají responzivní baseline; ruční NVDA průchod blogů a blogových stránek byl potvrzený 2026-07-09 bez nahlášené regrese. | Vizuálně ověřit Blog při 400% zoomu, zejména TOC, filtry, sticky prvky a editor článku. |
| 1.4.12 Text Spacing | Partially Supports | Core CSS neblokuje text spacing patterny. | Projít blogový index/detail s text-spacing override. |
| 2.1.1 Keyboard | Supports | Formuláře, odkazy, kopírování a admin ovládání jsou běžné klávesové prvky; ruční NVDA/keyboard průchod blogů, dlouhých formulářů a blogových stránek byl potvrzený 2026-07-09 bez nahlášené regrese. | Při změnách blog editoru, sérií, souvisejících článků nebo pickerů zopakovat NVDA/keyboard průchod. |
| 2.4.1 Bypass Blocks | Supports | Veřejný i admin layout zachovává skip link. | Ověřit ve všech aktivních theme variantách. |
| 2.4.4 Link Purpose | Supports | Odkazy kategorií, štítků, sérií a článků mají kontextový text; taxonomy landing stránky výslovně rozlišují vlastní RSS a RSS celého blogu; nové okno používá textové doplnění. | Ručně projít opakované odkazy ve výpisech. |
| 2.4.6 Headings and Labels | Supports | Blog index, detail, TOC, série a sidebar/footer widgety používají pojmenované sekce. | Ručně ověřit pořadí nadpisů v dlouhém článku s author contentem. |
| 2.4.11 Focus Not Obscured | Partially Supports | TOC a anchor cíle mají scroll offset; ruční NVDA průchod blogů a blogových stránek byl potvrzený 2026-07-09 bez nahlášené regrese. | Vizuálně ověřit skoky na kotvy při 400% zoomu a se sticky prvky. |
| 2.5.8 Target Size | Partially Supports | Sdílené CSS řeší tlačítka, akční řádky a mobilní baseline. | Ručně změřit malé tag/category/series odkazy v custom theme. |
| 3.1.2 Language of Parts | Partially Supports | HTML editor nabízí helper pro `lang`; blogové kategorie, štítky a série mají stejný helper u veřejně renderovaných popisů a runtime guardrail hlídá editor coverage. Checklist vysvětluje odpovědnost autora. | Ručně ověřit cizojazyčné citace v článcích i taxonomických popisech. |
| 3.3.1 Error Identification | Supports | Admin editory i veřejné komentáře mají form-level alert a field-level chyby. | Ručně projít kombinované chybové stavy editoru článku. |
| 3.3.3 Error Suggestion | Partially Supports | Blog admin formuláře a veřejný komentář používají konkrétní návrhy oprav. | Pokračovat copy passem u méně častých validačních větví. |
| 3.3.4 Error Prevention | Partially Supports | Kritické obecné akce mají review/confirm guardraily; mazání celého blogu i blogových taxonomií má item-level review, odebrání článků je vratné přes Koš, změny týmu i zakladatele jsou serverově potvrzené a sdílený náhled vyžaduje potvrzenou aktivaci, obnovu nebo zneplatnění. | Ručně projít přesuny článků, změny týmu/zakladatele a správu sdíleného náhledu s NVDA/keyboard-only; pokračovat v produktové inventuře mimo Blog. |
| 3.3.7 Redundant Entry | Partially Supports | Přihlášený veřejný uživatel dostane v komentářovém formuláři předvyplněné jméno a e-mail z profilu a POST chyba zachová ručně zadané hodnoty. | Ručně ověřit sdílená zařízení a širší custom komentářové workflow. |
| 4.1.2 Name, Role, Value | Supports | Pole, tlačítka, landmarky a dialogové/picker vzory mají pojmenování a stav; ruční NVDA průchod blogů a blogové administrace byl potvrzený 2026-07-09 bez nahlášené regrese. | Při změnách content/media pickeru nebo blog editoru zopakovat NVDA/keyboard průchod. |
| 4.1.3 Status Messages | Supports | Alerty/statusy používají textové role; copy akce oznamuje výsledek přes live region a ruční NVDA průchod dlouhé editace byl potvrzený 2026-07-09 bez nahlášené regrese. | Při změnách live regionů nebo autosave/content-lock chování zopakovat NVDA průchod. |

## Nález Opravený V Tomto Passu

### RSS odkaz na taxonomy landing stránce nepopisoval rozsah kanálu

Priorita: nízká.

Riziko: obecný text `RSS feed` neříkal, zda odkaz odebírá právě otevřenou kategorii nebo štítek, anebo celý blog. HTML discovery navíc vždy oznamovalo jen kanál celého blogu.

Oprava:

- kategorie a štítky mají vlastní RSS kanál se stejnou public visibility logikou jako jejich landing stránka,
- viditelné odkazy rozlišují `RSS této kategorie`, `RSS tohoto štítku` a `RSS celého blogu`,
- taxonomy feed je pojmenovaný také přes `<link rel="alternate">`,
- unit testy, runtime audit a HTTP integrace hlídají účel odkazu, scope obsahu i bezpečné 404.

Snížené riziko: WCAG `2.4.4 Link Purpose (In Context)` a `3.2.4 Consistent Identification`.

### Veřejný komentářový formulář neměl field-level chyby u jednotlivých polí

Priorita: střední.

Riziko: při chybné captche, prázdném jménu nebo prázdném komentáři čtečka oznámila souhrnný alert, ale konkrétní pole nebyla označená přes `aria-invalid` a `aria-describedby`.

Oprava:

- controller článku mapuje chyby na konkrétní pole,
- captcha používá sdílený text `publicCaptchaErrorMessage()`,
- šablona komentářů vykresluje field-level chyby pro jméno, e-mail, text komentáře a captchu,
- runtime audit a HTTP integrace hlídají návrat patternu.

Snížené riziko: WCAG `3.3.1 Error Identification`, `3.3.3 Error Suggestion` a `4.1.3 Status Messages`.

### Výběr sérií v editoru článku nebyl dostatečně zřejmý při odebrání všech sérií

Priorita: střední.

Riziko: editor článku technicky používal zaškrtávací políčka, ale správce neměl jednoznačný stavový text ani rychlou akci pro návrat na „bez série“. Při přepínání blogu mohlo působit matoucím dojmem, proč je v seznamu série a zároveň se pracuje s prázdným stavem.

Oprava:

- sekce sérií oznamuje textový stav `Článek není zařazený do žádné série` nebo počet vybraných sérií,
- tlačítko `Odebrat ze všech sérií` odškrtne všechny série a vrátí focus do seznamu,
- checkboxy sérií mají stavový text v `aria-describedby`,
- runtime audit a HTTP integrace hlídají návrat patternu.

Snížené riziko: WCAG `2.1.1 Keyboard`, `3.3.2 Labels or Instructions`, `4.1.2 Name, Role, Value` a `4.1.3 Status Messages`.

### Mazání celého blogu nemělo server-side review potvrzení

Priorita: střední.

Riziko: smazání blogu má dopad na veřejné URL, články, taxonomie, série a týmová přiřazení. Při více blozích se obsah přesouvá do fallback blogu, při posledním blogu jde o nevratné odstranění obsahu.

Oprava:

- přehled blogů zobrazuje počet dotčených článků, kategorií, štítků, sérií a týmových přiřazení,
- formulář vyžaduje `confirm_blog_delete_<id>` a chybějící potvrzení vrací atomický alert s field-level chybou,
- handler odmítá nepotvrzený POST před přesunem obsahu, smazáním sérií, zrušením týmu, smazáním blogu nebo audit logem,
- potvrzený databázový průchod běží v transakci a explicitně uklízí `cms_blog_members`,
- runtime audit a HTTP integrace hlídají render, odmítnutí i potvrzený cleanup.

Snížené riziko: WCAG `3.3.4 Error Prevention` a `4.1.3 Status Messages`.

### Hromadné mazání článků obcházelo Koš a serverové potvrzení

Priorita: vysoká.

Riziko: vlastní `admin/blog_bulk.php` po pouhém klientském `data-confirm` fyzicky odstranil článek, obrázek, štítky, série, související vazby a redirecty. Přímý POST tak obcházel Koš i obecný bulk guardrail a u podvrženého výběru mohl provést jen povolenou část akce.

Oprava:

- přehled článků popisuje zachovaná data a vyžaduje `confirm_article_bulk_delete`,
- odmítnutí používá atomický alert, field-level chybu a zachová viditelnou část výběru,
- tabulkové checkboxy jsou přes `form="bulk-form"` připojené k formuláři mimo řádkové akční formuláře,
- server pod transakčním zámkem vyžaduje přesnou shodu celého výběru s oprávněnými nesmazanými články,
- potvrzená akce nastaví pouze `deleted_at`; soubory, komentáře, štítky, série, související články, revize a redirecty zůstanou obnovitelné,
- runtime audit a HTTP integrace hlídají správce, autora, podvržené cizí ID, nulovou změnu bez potvrzení, PRG a zachování všech reprezentativních vazeb.

Snížené riziko: WCAG `1.3.1 Info and Relationships`, `3.3.4 Error Prevention`, `4.1.2 Name, Role, Value` a `4.1.3 Status Messages`.

### Individuální mazání článku předčasně zahazovalo obnovitelná data

Priorita: vysoká.

Riziko: řádkové `admin/blog_delete.php` spoléhalo jen na klientské `data-confirm`, po soft delete okamžitě odstranilo zařazení do série a redirecty a tím vytvářelo neúplnou obnovu z Koše. Přímý POST neměl serverové potvrzení ani transakční kontrolu autorského a blogového scope.

Oprava:

- řádkový formulář popisuje všechna zachovaná data a vyžaduje dynamický `confirm_article_delete_<id>`,
- odmítnutí používá atomický alert, field-level chybu a bezpečný návrat přes `internalRedirectTarget()`,
- server pod transakčním zámkem ověří nesmazaný článek i oprávnění a nastaví pouze `deleted_at`,
- běžný veřejný detail i preview URL přesunutého článku vrátí textovou 404 a obnova z Koše vrátí publikovaný obsah,
- obrázek, komentáře, štítky, série, související články, revize a redirecty zůstávají až do potvrzeného permanentního purge,
- permanentní purge pod zámkem transakčně uklidí řádek i databázové vazby a po commitu všechny varianty obrázku,
- runtime audit a HTTP integrace hlídají správce, autora, podvržené cizí ID, nulovou změnu bez potvrzení, 404/obnovu, úplný purge, PRG, audit log a zachování všech reprezentativních vazeb.

Snížené riziko: WCAG `1.3.1 Info and Relationships`, `3.3.4 Error Prevention`, `4.1.2 Name, Role, Value` a `4.1.3 Status Messages`.

### Správa týmu blogu mohla uložit nezkontrolovanou nebo částečnou změnu přístupu

Priorita: vysoká.

Riziko: tým se mazal a znovu vkládal bez transakce, neplatná role se tiše změnila na autora a podvržený `blog_id` mohl spadnout na jiný dostupný blog. Jednorázové doplnění zakladatele nemělo serverové potvrzení nevratného auditního údaje. U určitého pořadí členů s dalším blogovým přiřazením navíc kolize proměnné role ukončila render stránky serverovou chybou.

Oprava:

- oba formuláře popisují dopad a vyžadují samostatný serverově ověřený checkbox,
- při chybě potvrzení se zachovají navržené členství, role i vybraný zakladatel, pokud se mezitím nezměnily podklady; samotné potvrzení se neobnovuje,
- nepřístupný POST scope a neplatná role se odmítnou bez tichého fallbacku,
- snapshot aktuálního týmu odmítne zastaralý formulář místo přepsání novější změny,
- vykreslení role používá oddělenou proměnnou a víceblogový HTTP scénář hlídá úplný render všech členů,
- tým i zakladatel se ukládají pod databázovým zámkem v transakci a zapisují přesný audit log,
- runtime audit a HTTP integrace hlídají odmítnuté i potvrzené větve včetně nulové částečné změny.

Snížené riziko: WCAG `1.3.1 Info and Relationships`, `3.3.4 Error Prevention`, `4.1.2 Name, Role, Value` a `4.1.3 Status Messages`.

### Sdílený náhled článku neměl spravovatelný životní cyklus

Priorita: střední.

Riziko: náhledový token po prvním uložení článku platil bez omezení a správce jej nemohl obnovit ani zneplatnit. Případně uniklý odkaz proto zůstával funkční; běžné uložení navíc prázdný token automaticky znovu vytvořilo bez samostatného rozhodnutí.

Oprava:
- editor článku zobrazuje viditelně pojmenovanou sekci se stavem sdíleného náhledu,
- aktivace, obnova i zneplatnění mají vlastní `fieldset`, vysvětlení dopadu, povinné potvrzení a field-level chybu,
- obnova ruší staré URL, zneplatnění přežije běžné uložení článku a akce respektují autorský i blogový scope,
- veřejný náhled přijímá jen canonical 32znakový token a posílá `no-store`, `noindex` a `no-referrer`,
- unit testy, runtime audit a HTTP `article_preview_token_lifecycle_http` hlídají celý životní cyklus i cizí článek.

Snížené riziko: WCAG `3.3.1 Error Identification`, `3.3.4 Error Prevention`, `4.1.2 Name, Role, Value` a bezpečnost neveřejného obsahu.

## Ruční Evidence

2026-07-09: uživatel ručně zrevidoval blogy s NVDA bez nahlášené regrese. Evidence pokrývá veřejný i administrační blogový průchod včetně focus order, dlouhých formulářů, statických stránek a blogových stránek. Pro aktuální ACR draft tím už Blog nezůstává otevřený jen kvůli základnímu screen-reader/keyboard průchodu.

Po změnách z 2026-07-13 zbývá znovu projít individuální a hromadný přesun článků a změny týmu/zakladatele s NVDA/keyboard-only. Další blogové ruční oblasti jsou vizuální: 400% zoom, text-spacing override, sticky/anchor skoky, custom theme variace, kontrast malých štítků/focus stavů a kvalita reálného author contentu podle `author-content-checklist.md`.

## Ruční Scénáře Pro Blog

Veřejný Blog:

1. Projít index blogu bez myši: doporučený článek, vyhledávání, odkazy kategorií, štítků, sérií a stránkování.
2. Otevřít dlouhý článek s osnovou, projít TOC klávesnicí a ověřit, že skok na nadpis není zakrytý.
3. Odeslat komentář se špatnou captchou, prázdným jménem, neplatným e-mailem a prázdným textem; ověřit souhrnný alert i field-level chyby.
4. Ověřit článek se sérií, související články, blogovou statickou stránku a landing stránky kategorie, štítku i měsíčního archivu; aktuální měsíc musí být v navigaci označený textově přes `aria-current`.
5. Při 200-400% zoomu ověřit, že metadata, štítky, tlačítka a komentářový formulář zůstávají čitelné bez horizontálního scrollu hlavního obsahu.

Administrace Blogu:

1. Editor článku bez myši: titulek, slug, změna blogu, kategorie, štítky, série, tlačítko pro odebrání ze všech sérií, související články, publikace a uložení.
2. Vyvolat chyby: chybějící titulek/text, duplicitní slug, cizí kategorie, cizí série a cizí související článek.
3. Správa kategorií, štítků, sérií, externích odkazů a blogových stránek: ověřit labely, field-level chyby, zachování hodnot a focus po PRG.
4. Ve správě blogů zkusit smazání celého blogu bez `confirm_blog_delete_<id>`: čtečka má oznámit review dopadu, alert i field-level chybu, obsah/tým/audit log se nesmí změnit; potvrzený průchod má vrátit PRG stav.
5. U řádkového `Přesunout do Koše` odeslat vlastní publikovaný článek bez `confirm_article_delete_<id>`: ověřit review, alert, field-level chybu a nulovou změnu; po potvrzení ověřit veřejnou 404, Koš a obnovu souborů, komentářů, štítků, sérií, souvisejících vazeb, revizí i redirectů. Zopakovat jako autor a ověřit odmítnutí cizího článku.
6. V přehledu článků vybrat článek s reprezentativními vazbami a odeslat přesun do Koše bez `confirm_article_bulk_delete`: ověřit alert, field-level chybu, zachovaný výběr a nulovou změnu; po potvrzení ověřit PRG stav, Koš a obnovu všech vazeb. Zopakovat jako autor nad vlastním článkem.
7. Ve správě týmu odeslat změnu bez potvrzení, s neplatnou rolí a ze zastaralého druhého panelu. Ověřit oznámení chyby a nulovou změnu v databázi. Po chybě potvrzení očekávat zachovaný návrh, po konfliktu aktuálně uložené role. Potom potvrdit očekávaný tým a jako globální správce stejným způsobem projít jednorázové doplnění zakladatele bez automatické změny členství.
8. Dlouhá editace: nechat vypršet session, ověřit heartbeat live hlášku, návrat přes login a recovery koncept.
9. Ověřit content/media picker, HTML helper `Jazyk části textu` a author-content checklist pro reálný článek.

## Backlog

Střední priorita:

- Ručně ověřit Blog při 400% zoomu v kombinaci s TOC kotvami, sticky prvky a dlouhým editorem článku.
- Projít reálný publikovaný blogový obsah podle `docs/accessibility/author-content-checklist.md` a oddělit author-content nálezy od core/theme defektů.
- Ručně projít individuální i hromadný přesun článků do Koše s NVDA/keyboard-only a obnovit reprezentativní článek se všemi vazbami.
- Ručně projít změnu týmu blogu a jednorázové doplnění zakladatele s NVDA/keyboard-only, včetně chybějícího potvrzení a zastaralého formuláře.

Nízká priorita:

- Opakovat ruční NVDA/Firefox evidenci při změnách blogového detailu, komentářů, série, TOC, souvisejících článků nebo blogové administrace.
- Ověřit custom theme varianty blogového indexu a detailu, zejména kontrast malých štítků a focus stavů.
