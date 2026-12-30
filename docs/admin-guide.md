# Podrobný průvodce administrací – Kora CMS


Při změně oprávnění se zkratka řídí aktuálním přístupem k položce. Odkaz na médium otevře přímo editor daného souboru, zatímco akce **Nahrát média** vede na výběr souborů. Při nedostupnosti úložiště zkratek lze pokračovat v hledání bez připínání.
Tento dokument doplňuje [README.md](../README.md) o podrobnější informace k jednotlivým modulům a funkcím. README obsahuje vše potřebné pro instalaci, konfiguraci a provoz. Tento soubor je určený pro administrátory, kteří chtějí detailnější přehled o možnostech CMS.

Nový modul, který má v manifestu `admin_paths` a `admin_capability`, dostane automaticky základní zkratku v command centru a v případě chybějícího ručního zařazení také fallback položku v administrační navigaci v sekci `Další moduly`.

Veřejné PHP endpointy modulu se zapisují do `public_paths`. Modulový audit prochází i top-level PHP soubory ve veřejné složce modulu, takže nový detail, feed, souborový endpoint nebo formulář nezůstane mimo manifest, modulový guard a statickou kontrolu.

Vývoj nových modulů má vlastní návrhovou šablonu v [docs/module-proposal-template.md](module-proposal-template.md) a checklist v [docs/developer-modules.md](developer-modules.md). Ty shrnují povinné kroky pro schéma, migrace, administraci, veřejné routy, bezpečnost, WCAG 2.2, testy a dokumentaci před tím, než se začne psát nový modul. Modulová metadata se zapisují do centrálního manifestu `coreModuleDefinitions()`, ze kterého se odvozuje instalace, migrace, administrace modulů, veřejná navigace, widgetové popisky, modulové typy content pickeru, typy výsledků veřejného vyhledávání přes `search_result_types`, sekce XML sitemapu přes `sitemap_sections`, základní zkratka admin command centra přes `admin_paths` a `admin_capability` i obsahové trendy statistik přes `stats_page_types`; modulový audit zároveň hlídá platné defaulty, veřejné cesty, pořadí navigace, `public_paths`, `isModuleEnabled()` brány veřejných entrypointů a HTTP smoke pokrytí vypnutého i zapnutého stavu veřejně navigovatelných modulů. Hlavní administrační přehledy modulů jsou uvedené v manifestovém `admin_paths` a používají `requireModuleEnabled()`, takže přímá URL vypnutého modulu neskončí běžným přehledem; formulářové, detailové a stav měnící admin endpointy jsou navíc v jedné sdílené mapě `adminRouteModuleRequirements()`, kterou prochází unit testy i modulový audit. Content picker a jeho vyhledávací endpoint zároveň nesmí nabízet zdroje modulů, které jsou v nastavení vypnuté, a každý modulový picker zdroj musí mít odpovídající, jedinečný a pojmenovaný `content_reference_types` záznam v manifestu. Veřejné `search.php` bere popisky typů výsledků z manifestu a audit hlídá, že nový typ má i odpovídající URL větev. XML sitemap má pro modulové větve manifestové `sitemap_sections`, aby se nové veřejné URL nedaly přidat mimo centrální modulový kontrakt. Obsahové statistiky berou mapování `page_type` na modul z `stats_page_types`, takže nový veřejný detail měřený přes `trackPageView()` nesmí přidat vlastní ruční mapu ve statistikách. Pokud další kód potřebuje zjistit modul podle nastavovacího klíče, cesty, primární administrační cesty, administrátorské capability nebo měřeného typu obsahu, používá `moduleSettingKey()`, `modulePublicPathModuleMap()`, `moduleAdminPathModuleMap()`, `modulePrimaryAdminPath()`, `moduleAdminCapability()` nebo `moduleStatsPageTypeMap()` místo ručního seznamu. Modulový audit hlídá i dokumentační drift mezi tímto průvodcem, README, návrhovou šablonou a developer checklistem, aby se při přípravě dalšího modulu neztratily povinné integrační body. Pro větší modulové změny slouží kontrolní příkaz `composer ci:module-ready`.

Stejný checklist nově odkazuje i na accessibility conformance report v `docs/accessibility/wcag-22-aa-conformance.md`, `docs/accessibility/a11y-remediation-backlog.md`, `docs/accessibility/manual-test-protocol.md`, `docs/accessibility/a11y-impact-decisions.md`, `docs/accessibility/author-content-checklist.md` a modulové přílohy jako `docs/accessibility/modules/blog.md`. Při návrhu nového modulu se proto předem řeší, zda modul mění některý WCAG/ACR předpoklad, jestli potřebuje ruční test se čtečkou nebo klávesnicí a kde končí odpovědnost CMS a začíná ručně dodaný obsah autora. `build/accessibility_conformance_audit.php` tuto návaznost kontroluje nad diffem a vyžaduje i aktualizovaný automatizovaný důkaz.

Vlastní databázové tabulky modulů se zapisují do manifestového `database_tables`; společné lookupy poskytují `moduleDatabaseTables()` a `moduleDatabaseTableModuleMap()`. Module contract audit u každé deklarované tabulky ověřuje jednoznačného vlastníka a `CREATE TABLE IF NOT EXISTS` v `install.php` i `migrate.php`. Sdílené tabulky jádra, které modul jen používá, se do jeho vlastnictví nezařazují.

Obrazovky se sdíleným administračním řazením dávají po přesunu položky textovou zpětnou vazbu k uložení pořadí. Pokud AJAX uložení selže, správce dostane inline chybovou hlášku s doporučením zkontrolovat připojení a zkusit změnu znovu, ne prohlížečový dialog.

Redakční kvalitu ručně vloženého obsahu pokrývá [redakční checklist přístupného obsahu](accessibility/author-content-checklist.md). Používejte ho před publikací článků, stránek, médií a embedů: kontroluje alt texty, přepisy, titulky, jazyk částí, srozumitelné odkazy, nadpisy, tabulky, barvu, vlastní HTML a externí služby. Nález v ručním obsahu se zapisuje jako author-content issue, zatímco chyba výchozího UI, šablony nebo helperu patří do backlogu oprav CMS.

---

## Vkládání veřejného obsahu z webu

V HTML editoru otevřete **Vložit odkaz nebo HTML z webu**. Vyhledávač nabízí veřejné položky zapnutých modulů, včetně podcastových pořadů a epizod, Vývěsky a Anket. Koncept, Koš, plánovaná budoucí publikace ani ukončené zveřejnění do výsledků nepatří, a to ani při použití účtu správce. Fotografie musí být veřejná spolu se svým albem, epizoda spolu s pořadem a recept patřit do aktivní kategorie. Veřejný archiv Vývěsky a uzavřené Ankety jsou dál platnými cíli odkazů.

Blogové stránky se vkládají pod adresou příslušného blogu; stejné slugy v různých blozích se nezaměňují. Vypnutí blogu skryje jeho články i blogové stránky, nikoli globální stránky. Společné výsledky jsou řazené podle data před závěrečným omezením na 20 položek; jednotlivé zdroje mají i vlastní menší limity. Pro hledání soukromého konceptu použijte správu příslušného modulu, nikoli tento veřejný picker. Dialog, popisky polí a klávesové ovládání se touto opravou nemění.

## Které přihlášení zvolit

V patičce výchozí šablony najdete jako nepřihlášený uživatel **Přihlášení do administrace** (`/admin/login.php`). Tudy vstupují také autoři, editoři a další členové redakce. Pokud máte zapnuté dvoufázové ověření, pokračujte po zadání hesla druhým krokem.

Odkaz **Přihlášení pro návštěvníky** (`/public_login.php`) v patičce uvidíte, když je ve **Správě modulů** (`/admin/settings_modules.php`) zapnutý alespoň jeden z modulů **Rezervace** nebo **Digitální obchod**. Jsou-li oba vypnuté, je v patičce pro nepřihlášené jen vstup do administrace. Vypnutí veřejné registrace skryje registraci, ne přihlášení stávajících návštěvníků.

Obě možnosti rozlišíte už v seznamu odkazů čtečky. Pokud jste otevřeli nesprávnou stránku, přejděte na druhý formulář odkazem před polem E-mail. Údaje ani návratový cíl se nepřenášejí. Po přihlášení se místo přihlašovacích odkazů zobrazí buď **Můj profil** a **Odhlásit se**, nebo administrační lišta. Chcete-li v jednom prohlížeči změnit účet, nejprve se odhlaste.

Pro ukončení relace použijte tlačítko **Odhlásit se** v navigaci administrace nebo na redakční liště webu. Návštěvník má stejné tlačítko v patičce a v profilu. Funguje i bez JavaScriptu. Pokud otevřete starou záložku s odhlášením, můžete se vrátit volbou **Pokračovat bez odhlášení**. Při vypršení ověření formuláře zůstane platná relace zachovaná; před dalším pokusem zkontrolujte, který účet je právě přihlášen.

Na webu se **Upravit** nabízí podle oprávnění cílového editoru. Autor omezený na vlastní obsah nevidí tuto volbu u cizích novinek a článků ani u svých článků v blogu, do jehož týmu už nepatří. Právo upravovat stále ověřuje i samotná administrace.

## Hledání na veřejném webu

Na stránce **Vyhledávání** zadejte 2 až 200 znaků. Volbou **Typ obsahu** lze hledání zúžit například na články nebo fotografie. Nabídka závisí na zapnutých modulech. Při listování po deseti výsledcích zůstává zachovaný dotaz i filtr. Odkaz **Hledat ve všech typech obsahu** zachová výraz a zruší omezení. Pokud typ mezitím přestal být dostupný, vyberte jiný typ a odešlete formulář znovu.

## Široké tabulky a klávesnice

Při větším zvětšení přejděte klávesou Tab na oblast pojmenovanou podle tabulky. Levou a pravou šipkou posunete její obsah, dalším Tab přejdete na odkazy a ovládací prvky. Ve čtecím režimu odečítače lze nadále použít jeho příkazy pro tabulky. Bez JavaScriptu se zastávka nabízí i u tabulek, které se vejdou celé. Pět textových tabulek pro odečítače u grafů ve statistikách další zastávku nemá.

## Nápověda a podpora v administraci

Ve spodní části administrační navigace je stálý odkaz **Nápověda a podpora**. Nabídne jen agendy, ke kterým máte přístup, postup hlášení chyby a pojmenované odkazy na GitHub pro nainstalované vydání. Pokud verzi nelze určit, označí dokumentaci vývojové větve. Bez připojení otevřete v rozbaleném distribučním ZIPu soubor `docs/admin-guide.md` v textovém editoru.

**Když se akce nezdaří:**

- **Vypršelo přihlášení:** zavřete paletu klávesou Escape, přihlaste se v jiné kartě a před obnovením původní stránky si uložte kopii rozepsaného textu.
- **Neplatný bezpečnostní token (403):** formulář se neodeslal. Vraťte se zpět a pokud prohlížeč text zachoval, nejprve si ho zkopírujte. Otevřete formulář znovu, zkontrolujte aktuální obsah a vložte své změny. Hlášení o chybějícím oprávnění řešte se správcem, nikoli dalším odesíláním.
- **Příliš mnoho pokusů (429):** vyčkejte uvedený počet sekund. Doba se na stránce automaticky neodpočítává.
- **Chyba serveru (500):** poznamenejte si čas, obrazovku a kód požadavku. Před opakováním akce nejprve ověřte, zda se změna neuložila. Podpoře neposílejte heslo, kódy pro přihlášení ani celou adresu s neveřejnými parametry.
- **Stránka nenalezena (404):** návštěvník může přejít na úvod, hledat nebo kontaktovat provozovatele, pokud je Kontakt zapnutý. Při ruční aktualizaci webu nezapomeňte na nový soubor `themes/default/layouts/not-found.php`.

Ve veřejné šablonové vrstvě se stejný princip promítá do footeru jako navigace **Pomoc a kontakt**. Pokud je zapnutý modul Kontakt nebo Chat, patička nabídne příslušné odkazy na stejném místě napříč veřejnými stránkami. Bundled i importované portable/static theme varianty dědí sdílený PHP layout a footer; theme balíček může měnit assety a nastavení, ale nemá přepisovat PHP patičku, layout ani views mimo samostatný review.

Při odpovědi z detailu kontaktní zprávy, chat zprávy nebo odpovědi Form Builderu administrace kontroluje předmět i text e-mailu. Pokud některá část chybí, souhrnná chyba se doplní konkrétní field-level nápovědou u obou polí, aby bylo jasné, co před odesláním opravit.

V detailu odpovědi Form Builderu stejný princip platí i pro GitHub issue bridge. Pokud chybí repozitář, název nebo tělo nového issue, případně je neplatná adresa existujícího issue, souhrnný alert doplní konkrétní nápovědu přímo u dotčeného pole.

Stejný field-level pattern používají i další běžná administrační workflow: série článků, externí odkazy blogu, základní chyby rezervačního zdroje, podcastové pořady a newsletter composer. Při chybě má souhrnný text zůstat textový a atomický, dotčené pole má mít `aria-invalid`, `aria-describedby` jen na existující nápovědu nebo chybu a lokální text má správci říct konkrétní opravu.

Ve správě podcastu to platí také pro kapitoly, osoby a odkazy na platformy. Po chybě zůstanou rozepsané hodnoty ve formuláři; nápověda u dotčeného pole vysvětlí přijatelný formát času, nabídne příklad názvu, popíše bezpečný http/https nebo doménový tvar adresy a u duplicitní položky doporučí jiný čas nebo úpravu existujícího záznamu.

Smazání podcastové kapitoly, osoby nebo odkazu na platformu má vlastní review text a potvrzovací checkbox. Server nepotvrzený POST odmítne před změnou dat i audit logu, vrátí správce ke konkrétní položce a naváže textový atomický alert i lokální chybu na checkbox. Potvrzené smazání odstraní jen zvolenou vazbu: zdrojové audio a ostatní kapitoly, pořad či epizoda a externí profily nebo obsah na cílové platformě zůstávají zachované.

Ve správě strukturovaných jídelních lístků dostávají stejnou konkrétní nápovědu sekce, položky, datum/čas podávání, cena, výživové hodnoty a výběr obrázku. Smazání položky nebo sekce je trvalé, proto formulář před akcí popisuje dotčený obsah a metadata, u sekce počet položek, vyžaduje potvrzovací checkbox a server nepotvrzený požadavek odmítne. Potvrzené smazání zachová soubory v knihovně médií.

Stejný guardrail platí pro hlavní navigační externí odkazy, přesměrování, alba galerie, fotografie galerie a ruční vytvoření rezervace. Chyby mají správci poradit doplnění názvu, opravu interní cesty nebo URL, jiný slug, platné nadřazené album, platnou licenci, kalendářní datum pořízení, výběr zdroje nebo uživatele, doplnění údajů hosta, opravu času a řešení kolize rezervace.

Hlavní obsahové editory používají stejnou smlouvu pro editor článku, správu blogů, položky vývěsky, jídelní/nápojové lístky a ankety. Chyba má vždy říct, které pole opravit a jak: doplnit titulek nebo název, zvolit jedinečný slug, použít obsah z cílového blogu, vybrat existující kategorii, zadat datum vyvěšení, doplnit možnosti odpovědi nebo opravit limit vícevýběru.

Stejný pattern platí i mimo obsahové editory pro profil správce, správu uživatelských účtů, nastavení webu a správu šablon. Neplatný e-mail, krátké nebo neshodné heslo, TOTP kód, veřejný autor, název webu, veřejný název vývěsky, GitHub repozitář, branding uploady, aktivní šablona, theme settings i ZIP import/export mají mít atomický souhrnný alert, `aria-invalid`, existující `aria-describedby` a konkrétní radu, jak hodnotu opravit.

Ruční SQL záloha databáze používá stejný error-prevention přístup jako ostatní právně nebo datově dopadající akce. Správce má před stažením přečíst review citlivosti exportu, potvrdit oprávnění ke stažení a server má nepotvrzený požadavek odmítnout bez odeslání souboru nebo zápisu audit logu.

Hlavní JSON export CMS se také nestahuje přímo bez review kroku. Obrazovka nejdřív popíše citlivé části exportu, správce potvrdí oprávnění ke stažení a server bez potvrzení vrátí textový alert a chybu u checkboxu místo attachmentu.

CSV export odpovědí Form Builderu používá stejný princip. Přehled odpovědí nejdřív otevře review citlivosti exportu a aktuálního filtru, stažení vyžaduje potvrzení oprávnění a server bez potvrzení vrátí textový alert a chybu u checkboxu bez attachmentu i audit logu.

CSV export výsledků anket používá stejný princip pro agregovaná data. Kontrolní obrazovka ukáže téma ankety, typ hlasování, viditelnost výsledků, počet hlasujících a vybraných odpovědí; stažení vyžaduje potvrzení oprávnění a server bez potvrzení vrátí textový alert a chybu u checkboxu bez attachmentu i audit logu.

CSV export statistik obsahu používá stejný princip pro interní výkon obsahu. Kontrolní obrazovka ukáže období, filtr modulu, počet řádků a upozorní, že agregovaná data neobsahují raw identifikátory návštěvníků, ale mohou prozrazovat redakční a provozní priority; stažení vyžaduje potvrzení oprávnění a server bez potvrzení neodešle attachment ani nezapíše audit log.

CSV export audit logu používá stejný princip pro provozní a bezpečnostní záznamy. Kontrolní obrazovka ukáže aktuální filtr, počet záznamů a upozorní na citlivost detailů administračních akcí; stažení vyžaduje potvrzení oprávnění a server bez potvrzení neodešle attachment ani nezapíše audit log.

ZIP export šablony také vyžaduje kontrolu před stažením. Obrazovka připomíná, že balíček přenáší manifest, uloženou vizuální konfiguraci a statické assety šablony; správce musí potvrdit kontrolu vybrané šablony a oprávnění ke stažení, jinak server neodešle attachment ani nezapíše audit log.

V Galerii před přesunem alb do Koše nebo exportem ZIP potvrďte kontrolu výběru a zvolené akce. Server bez potvrzení akci neprovede.

Sdílené hromadné mazání v běžných administračních přehledech používá obecný `confirm_bulk_delete` guardrail. Přehled zobrazí review dopadu smazání, správce potvrdí kontrolu výběru a server bez potvrzení neprovede cleanup, nesmaže data ani nezapíše audit log.

Mazání jednotlivého přesměrování používá stejný review-and-confirm princip. Řádková akce zobrazí starou a novou cestu, vyžaduje potvrzení dopadu na veřejnou URL a server bez `confirm_redirect_delete_<id>` záznam nesmaže ani nezapíše audit log.

Tyto odkazy jsou součástí WCAG 2.2 `3.2.6 Consistent Help` evidence. Pokud nový modul zavádí vlastní podporu, inbox, kontaktní workflow nebo redakční pravidla, zvažte doplnění této stránky, veřejné patičky nebo dokumentace tak, aby správce ani návštěvník nemuseli hledat nápovědu na každé obrazovce jiným způsobem.

---

## Starší exporty JSON

U staršího článku bez kategorie, začátku nebo konce publikace nemusíte chybějící klíče do JSON dopisovat. Příslušné hodnoty zůstanou prázdné. Stejné pravidlo platí pro nepovinný konec události, nadřazené album a titulní fotografii, období platnosti lístku, začátek publikace epizody, kategorii FAQ a kategorii či datum sejmutí položky vývěsky. Stávající kontrola a potvrzení importu zůstávají povinné.

## Čtení exportů CSV

Exporty odpovědí formulářů, výsledků anket, výkonu obsahu a auditního logu používají UTF-8. Při ručním importu nastavte pro ankety čárku, pro ostatní tři soubory středník. Textovým oddělovačem jsou dvojité uvozovky.

Pokud text začíná znakem `=`, `+`, `-` nebo `@`, a to i za mezerami, CMS před něj v CSV přidá apostrof. U telefonu s mezinárodní předvolbou proto můžete v importu vidět například `'+420…`. Je to úprava exportu, nikoli změna odpovědi v databázi. Záporné číselné rozdíly návštěvnosti zůstávají čísly. Při zpracování nedůvěryhodných dat importujte textové sloupce jako text. Chování tabulkových procesorů se liší a po opětovném uložení nemusí ochrana zůstat zachována.

## Ověřovací otázky ve veřejných formulářích

U newsletteru se změna provede až po výslovném potvrzení. Pokud stránka hlásí vypršení formuláře, postupujte podle pokynu na stránce. Znovu otevřete odkaz z e-mailu a ověřte, jakou změnu potvrzujete. Samotné otevření odkazu odběr nezmění.

Při psaní zprávy v Kontaktu můžete na jiné kartě otevřít další formulář. Každý příklad má vlastní identifikátor. Po neúspěšném ověření odpovězte na příklad, který se zobrazí nyní. V Kontaktu vedou odkazy v souhrnu chyb přímo na pole k opravě. Platný text zprávy zůstane vyplněný.

Platí pro Kontakt, komentáře blogu, zprávu a odpověď v Chatu, odběr newsletteru a Vývěsky, vlastní Formuláře, rezervaci hosta, poptávku Food a poslední krok nákupu. Ověření platí jen v dané relaci a pro příslušný formulář či obsah. CMS ponechává nejvýše 32 posledních nevyužitých příkladů. Neprodlužuje tím relaci ani nemění samostatnou kontrolu CSRF.

**Před nasazením s vlastní šablonou:** pokud přebíráte formuláře z výchozího motivu, stačí aktualizovat celý CMS včetně šablon. Ve vlastních kopiích přeneste do stejného formuláře jako `name="captcha"` také následující pole. Do případné dílčí šablony předejte vedle `$captchaExpr` také `$captchaId`.

```php
<input type="hidden" name="captcha_id" value="<?= h((string)($captchaId ?? '')) ?>">
```

U vlastní kopie `modules/forms-show.php` převezměte z výchozího motivu i volání `publicFormInputName()` pro názvy polí, lokální chyby a podmíněné zobrazení. Pole s klíči `captcha`, `captcha_id`, `csrf_token` nebo `hp_website` se tak nepletou s technickými hodnotami. V historii odpovědí, exportech a podmínkách zůstávají původní klíče.

Spusťte `php build/theme_view_audit.php themes/nazev-motivu` ve vývojové kopii projektu. Po aktualizaci vyprázdněte případnou cache HTML a vyzkoušejte odeslání ze dvou karet. Formulář otevřený před aktualizací nový identifikátor nemá. Před jeho obnovením si zachovejte rozepsaný text.

## Moderace diskuse

V **Komentářích** můžete hledat podle jména, kontaktní adresy, textu nebo názvu článku. Počty u filtrů odpovídají hledání. Přepnutí stavu zachová dotaz, po akci se vrátíte ke stejnému filtru a stránce, pokud ještě existuje. Nejnovější komentáře jsou nahoře.

1. Vyberte jednotlivé řádky, případně se zapnutým JavaScriptem celou aktuální stránku (nejvýše 20 komentářů). Výběr se na další stránku nepřenáší.
2. Odkaz **Zpět k hromadným akcím** za tabulkou vede na začátek formuláře. Pro vratné odstranění zvolte **Přesunout do koše**. Jen trvalé smazání vyžaduje samostatné potvrzení. Při změně výběru ho JavaScript zruší.
3. Pokud jiný moderátor změnil stav některého vybraného komentáře nebo jej smazal, neprovede se žádná část dávky. Zkontrolujte aktuální seznam a proveďte nový výběr.

Schválit lze jen komentáře k právě veřejným článkům. U konceptu, článku v koši nebo mimo období publikace najdete v přehledu místo odkazu vysvětlení. Do fronty ke schválení se čekající komentář vrátí po zveřejnění článku. Pokud se dostupnost článku změní během práce, schválení celé dávky se zastaví a neodešle se oznámení.

Při výběru více komentářů sledujte údaj o počtu překážek schválení. S JavaScriptem se po návratu historií zruší souhlas s mazáním, výběr zůstane. Selhání e-mailového upozornění správci neruší přijetí komentáře. Při novém importu z WordPressu se schválené komentáře přenesou jako schválené, čekající zůstanou v moderaci. Dříve importované záznamy se nemění; případné nesrovnalosti zkontrolujte ručně.

Čtenáři procházejí schválené komentáře od nejstarších po 20 a mohou přeskočit k formuláři. Po odeslání se vrátí k nadpisu diskuse se zprávou o výsledku, při okamžitém schválení na poslední stránku. Komentář má limit 10 000 znaků. Při validační chybě zůstane text ve formuláři k opravě.

**Po nasazení** spusťte `migrate.php`. Doplní indexy pro diskusi u článku a pro moderaci podle stavu. Obsah komentářů ani formát exportu se nemění.

## Soukromí autorů a komentářů

Veřejný přehled nabízí jen účty s použitelnou adresou profilu. Při vypnutí modulu se starý filtr jeho obsahu vrátí na první stránku všech dostupných příspěvků. Z detailu novinky se lze vrátit na novinky autora. Číslo stránky se přenáší jen z výpisu samotných novinek, protože u smíšeného obsahu se pořadí liší.

V komentáři se zveřejní **jméno a text**. Lze použít přezdívku. Přihlášenému návštěvníkovi se může předvyplnit celé jméno, proto si ho má před odesláním zkontrolovat. Nepovinný e-mail je přístupný moderátorovi a slouží také k případnému oznámení o schválení. Do jména ani textu nepište adresu, kterou nechcete zveřejnit.

V nastavení komentářů volba **Automaticky schvalovat známé přihlášené autory** vyžaduje současně potvrzený přihlášený účet, jeho vlastní e-mail a alespoň jeden dříve schválený komentář s touto adresou. Hosté, lidé bez historie a přihlášení s jinou či prázdnou adresou čekají na schválení. Pravidla pro spam se uplatní před rozhodnutím o schválení. Režimy ručního schvalování všech komentářů a okamžitého zveřejnění se nemění.

**Po aktualizaci:**

1. Zkontrolujte jako nepřihlášený návštěvník starší článek s komentáři. Oprava platí i pro dříve schválené komentáře. Pokud stránku ukládá externí cache nebo CDN, obnovte její kopie. Již stažené kopie CMS změnit nemůže.
2. U vlastní šablony ověřte, že nevyžaduje `author_email` ve veřejném výpisu komentářů ani `email` v datech veřejného autora. V administraci kontakt zůstává.
3. V **Můj profil** nebo při úpravě uživatele zkontrolujte přezdívku, jméno a slug. Podpis upřednostní přezdívku před jménem. Prázdný slug se doplní z přezdívky, jména nebo slova `autor`. Dříve uložený slug může obsahovat část e-mailu před zavináčem. CMS staré adresy nepřejmenuje. Při ruční změně upravte odkazy a podle potřeby nastavte přesměrování.

U rozsáhlých výpisů nabízí společné stránkování první, poslední a okolní stránky. Výpustka není tlačítko. Čísla stránek mají pro čtečky také celkový počet stran. U Novinek a ve správě Anket vede **Starší** k vyššímu číslu stránky, **Novější** k nižšímu.

## Bezpečná změna vzhledu a kontrola souborů

Ve **Vzhledu a šablonách** vyberte šablonu a spusťte živý náhled. Vidíte jej jen vy v aktuálním přihlášení superadministrátora. Přes **Upravit náhled** můžete změnit například barvu. Zadejte ji jako text (například `#123456` nebo `#123`), případně použijte výběr barvy. Při chybě přejděte odkazem na pole a opravte původní hodnotu. Pokud některá varianta vyžaduje vypnutý modul, můžete ji ponechat uloženou na později.

- **Náhled se zadaným vzhledem** změny nezveřejní. Náhled není trvalá záloha. Po změně uložené konfigurace šablony může skončit. Při konfliktu se řiďte aktuálním formulářem.
- **Uložit vzhled** změní aktivní šablonu okamžitě. U jiné šablony uloží hodnoty pro pozdější aktivaci přes **Uložit šablonu**. Chcete-li neuložené změny zahodit, ukončete náhled.
- **Obnovit výchozí vzhled** přepíše i uložené volby vypnutých modulů. Nejprve zvažte export balíčku. Obnova vyžaduje samostatné potvrzení.
- Pro import použijte ZIP do 6 MiB s jednou kořenovou složkou, soubory `theme.json` a `assets/public.css`, bez PHP. Nejvýše 48 souborů po 2 MiB, celkem 5 MiB po rozbalení a nejvýše 48 záznamů složek. Import šablonu sám neaktivuje.

V **Integritě souborů** nejdřív spusťte kontrolu. Projděte změny proti uloženému snímku a porovnejte je s očekávaným nasazením. Nový snímek potvrďte jen u ověřené instalace. Když se soubory nebo snímek mezitím změnily, výsledek zkontrolujte znovu. Při nečitelném souboru zkontrolujte oprávnění úložiště. Poškozený snímek nenahrazujte bez nezávislé kontroly souborů. Snímek není záloha.

Změny jednotlivých verzí najdete na **/changelog**. Starší verze rozbalíte v přehledu. Na konkrétní verzi lze odkázat přímo, například `/changelog#changelog-3-3-1`.

## Provoz webu na přehledu

Časové údaje u cronu, zálohy a integrity čtěte samostatně. Nedostupný výsledek není potvrzením úspěchu. Pokud čas nesouhlasí s výsledkem posledního běhu nebo leží v budoucnosti, ověřte hodiny a časové pásmo PHP na hostingu. Čerstvé datum kopírování starého souboru samo nestačí jako doklad nové denní zálohy. Veřejný stav webu neukazuje seznam interních potíží cronu.

S oprávněním ke správě nastavení otevřete **Přehled → Provoz webu**. Podrobnosti rozbalíte klávesou Enter nebo mezerníkem. Když je potřeba něco prověřit, jsou rovnou otevřené. Čtěte zvlášť tyto tři údaje:

- **Plánované úlohy (cron).** Po prvním dokončeném běhu nové verze uvidíte vedle času také výsledek. Po více než 24 hodinách zkontrolujte plánování na hostingu. Pokud úloha hlásí potíže, otevřete **Záznamy cronu**. Chybu bankovní kontroly prověřte v nastavení plateb obchodu, nedoručené zprávy v přehledu objednávek. Panel popisuje jen poslední běh, ne stav všech objednávek. Další běh může na opakování pošty teprve čekat.
- **Záloha databáze.** Zobrazuje se čas poslední dokončené denní SQL zálohy, ne začátek zápisu ani ruční export. Pokud je starší než 48 hodin nebo chybí, prověřte cron a přístup do privátního úložiště. Ani čerstvá záloha nenahrazuje zkušební obnovu.
- **Integrita souborů.** Cron porovnává soubory s privátním snímkem zpravidla jednou za hodinu, podle četnosti spouštění. Výsledek starší než den je označený jako zastaralý. Odkaz **Zkontrolovat integritu souborů nyní** spustí samostatnou ruční kontrolu s podrobnostmi. Snímek se automaticky nepřepisuje. Po jeho výměně počkejte na další cron.

V části **Poslední aktivita** uvidíte bez oprávnění ke správě uživatelů jen čas, identifikátor uživatele a akci. Stejné omezení platí v Audit logu. Superadminovi se navíc může zobrazit **Dostupná aktualizace**. Kontrola stabilního vydání používá cURL a soukromou mezipaměť mimo web. Probíhá nejvýše jednou za 24 hodin i při chybě. Výsledek se může objevit až při další návštěvě. Chybějící oznámení nezaručuje, že je instalace aktuální; CMS samo nic neinstaluje.

Pokud záznam hlásí přeskočené připomínky rezervací nebo plánované publikování vývěsky, ověřte, že po poslední aktualizaci proběhla migrace a databázový účet může číst informace o sloupcích. Před opakováním migrace nejprve ověřte zálohu.

## Jak ověřit údržbu webu

V **Obecných nastaveních → Provoz webu** můžete vyplnit zprávu pro návštěvníky. Nové řádky zůstanou zachované, při prázdném poli se zobrazí výchozí zpráva. Po zapnutí údržby otevřete web také v anonymním okně. Zprávu má vidět jak anonymní návštěvník, tak přihlášený zákazník. Účet s přístupem do administrace dál uvidí náhled webu.

Během údržby jsou pro veřejnost dočasně nedostupné i mapa webu, oba druhy RSS a služby App Marketu včetně aktualizací a publikování. Odpověď 503 doporučuje opakovat požadavek za hodinu. Nejde o časovač vypnutí údržby. Po dokončení prací ji vypněte a v anonymním okně ověřte web i kanály. Cron se tímto přepínačem nezastaví.

## Instalace a kontrola výsledku migrace

Pro nový web použijte prázdnou databázi. Heslo administrátora má mít alespoň 8 znaků a nejvýše 72 bajtů. Po chybě v souhrnu zvolte odkaz na pole. Zkontrolujte zvolený profil a obě hesla zadejte znovu. Při neúplné instalaci nejprve prověřte databázi, nepřepisujte existující web novou instalací.

Při [aktualizaci](../README.md#aktualizace) nejprve ověřte zálohy databáze i souborů a pozastavte zápisy včetně cronu. Po potvrzení superadministrátorem přečtěte výsledek nad přehledem kroků. Při neúspěchu se číslo migrace nezapíše, ale jednotlivé kroky už mohou být dokončené. Uschovejte označení kroku a případný kód SQL pro podporu. Nezveřejňujte obsah databáze, soubory ani přihlašovací údaje.

V přehledu superadministrátora otevřete **Provoz webu → Stav aktualizace**. Systém porovnává údaj ze souboru `VERSION` s poslední zaznamenanou verzí databáze, nikoli celý obsah souborů nebo tabulek. Starší web bez záznamu verze může migraci spustit. Nezkoušejte měnit čísla ručně.

- **Migrace běží nebo nebyla dokončena:** vyčkejte, ověřte předchozí běh a PHP log. Ani stejné číslo verze nevylučuje přerušení. Před opakováním prověřte příčinu a původní zálohu.
- **Změna od otevření formuláře:** načtěte aktuální stav a znovu potvrďte zálohu. Web i CLI používají jeden zámek pro databázi. Pokud žádný běh neprobíhá a zámek nelze získat, ověřte s hostingem dostupnost databázových funkcí `GET_LOCK` a `RELEASE_LOCK`.
- **Novější databáze nebo neplatná verze:** ověřte použitý balíček včetně souboru `VERSION`. Při návratu ke staršímu vydání obnovte společně odpovídající databázi, soubory a soukromé úložiště.
- **Po úspěchu:** uchovejte původní zálohu a odstraňte instalační a migrační skripty. V jiném okně ověřte přihlášení bez ztráty stávající relace, navigaci s NVDA, chybovou hlášku formuláře, článek, fotky a stažení. Otestujte e-mail na vlastní adresu. Obnovte cron, zkontrolujte první běh a PHP log.

**Fotografie a média po obnově:** SQL záloha samotné soubory neobsahuje. Pokud zůstala jen miniatura, Galerie ji označí jako náhled. Při ztrátě obou souborů zůstane popis a odkaz na detail. Knihovna médií upozorní na nedostupný originál a případnou veřejnou kopii soukromého média. Nejdříve ověřte úložiště a oprávnění. Veřejnou kopii soukromého souboru zabezpečte mimo web; upozornění ji samo neodstraňuje. Obnovte správný originál ze zálohy nebo jej nahraďte v knihovně. Kontrola velikosti a obrazové hlavičky nezaručuje úplnou shodu se zálohou.

Editor nabídne jen dostupné veřejné soubory. U fotografie Galerie bez originálu lze dál vložit odkaz na detail. Recepty, kroky přípravy, jídelní lístky a App Market vynechají nedostupné obrázky, ale zachovají text. U jídelního lístku může chybějící miniaturu zastoupit originál. Vložený PDF dokument s ID média při výpadku zobrazí místo náhledu textové sdělení. Dříve ručně vložené HTML zkontrolujte zvlášť.

Pokud se liší stejnojmenné soubory v původním `uploads/forms` nebo `uploads/backups` a v odpovídající složce pod `KORA_STORAGE_DIR`, migrace je ponechá oba. Zabraňte veřejnému přístupu ke starým složkám. Zajistěte obě kopie mimo web, ověřte jejich obsah a vazbu na konkrétní záznam a ponechte v privátním cíli správný soubor. Teprve potom odstraňte konflikt a migraci zopakujte. Denní SQL zálohu cron do veřejné složky CMS nezapíše. U instalace v podadresáři ověřte i skutečný kořen webu na hostingu.

### Kontrola souborů po obnově

**Vývěska:** chybějící nebo neúplná příloha nezablokuje čtení dokumentu. Údaje v evidenci zveřejnění popisují stav v době záznamu. Po obnově ověřte stažení z detailu bez přihlášení.

**Formuláře:** přílohy v odpovědi si zachovávají původní čísla. U některých může být místo odkazu zpráva o nedostupnosti. Obnovte soukromé originály mimo web. Pouze starší záznamy bez soukromého názvu mohou odkazovat na původní umístění. Chybějící soukromou přílohu nenahrazujte stejnojmennou kopií ve veřejné složce.

1. V oddělené instalaci obnovte databázi, konfiguraci, složku `uploads/` i soukromé úložiště ze stejné zálohy. Zkontrolujte umístění soukromého adresáře mimo veřejný web a dokončete případnou migraci.
2. V administraci s oprávněním k importu a exportu otevřete **Záloha databáze**. Pod formulářem pro stažení SQL zvolte v části **Kontrola souborů po obnově** oblast a tlačítko **Zkontrolovat od začátku**. Export není třeba potvrzovat. Kontrola soubory nenahrává, neopravuje ani nemaže.
3. Zapište si čísla záznamů s nálezem a pokračujte tlačítkem **Zkontrolovat další dávku**. Výsledek platí jen pro zobrazenou dávku (nejvýše 50 záznamů). Při změnách během kontroly ověření zopakujte od začátku.
4. Projděte média, galerii, články, loga blogů, události, místa, obaly a epizody podcastů, vývěsku, soubory ke stažení, Appmarket, produkty, položky objednávek a přílohy formulářů podle toho, jaké údaje jste přenesli. Kontrolují se i uložené odkazy v konceptech a Koši. Neaktivní produkt bez dosud nahraného souboru se nehlásí jako chyba. U starší objednávky se musí obnovit původně prodaný soubor, ne dnešní verze produktu.
5. Chybějící či odlišné soubory porovnejte se zálohou originálů. Pokud je soukromý soubor také ve veřejné složce, nejprve zamezte jeho veřejnému vydávání, ověřte soukromý originál a prověřte případné další použití kopie. Nezpřístupňujte soukromé úložiště přes web.

Kontrola ověřuje dostupnost a nenulovou délku, známou velikost a u záznamů s kontrolním součtem také SHA-256 do celkového limitu 32 MiB na dávku. Neověřený součet, nečitelnou odpověď formuláře, odpověď větší než 256 KiB nebo více než 50 příloh jedné odpovědi je třeba zkontrolovat ručně. Neověřují se externí cíle, soubory bez záznamu, náhledy, odkazy ve volném HTML ani úplnost samotné databáze. Nakonec vyzkoušejte stažení veřejného souboru a přístup k soukromému médiu s oprávněním i bez něj.

**Ke stažení:** pokud místní soubor chybí, je prázdný, nečitelný nebo neodpovídá evidované velikosti, návštěvník uvidí vysvětlení místo nefunkční akce. Je-li zadán i platný externí odkaz, zůstává k dispozici a položku lze dohledat ve filtru externích zdrojů. Po obnovení originálu se při novém načtení místní stažení vrátí bez editace položky. Veřejný výpis nekontroluje celý obsah souboru podle SHA-256.

## Hromadné akce a obnova z Koše

Před obnovením ověřte název, typ a případné ID položky. Obnovená stránka se vrátí do pořadí příslušného menu podle svého nastavení. U fotografie nebo epizody nejdříve obnovte její nadřazené album či pořad. U chybějícího potvrzení trvalého smazání vede odkaz přímo k příslušnému políčku. Hlášení o neúplném výpisu neznamená, že je Koš prázdný.

U stránek, událostí, dokumentů Vývěsky, položek Ke stažení, jídelních lístků, anket, Galerie, FAQ a Novinek můžete odebraný obsah obnovit z Koše. Neplatí to pro všechny akce v CMS. Například odstranění kategorií blogu zůstává trvalé.

1. Vyfiltrujte seznam, vyberte položky a před přesunem do Koše potvrďte výběr. Při přesunu jednotlivé stránky nebo ankety použijte potvrzení u jejího názvu. Předchozí potvrzení se nepřenáší.
2. Po návratu zkontrolujte výsledek. Pokud některá položka už není dostupná, CMS nezmění ani zbytek výběru. Načtěte seznam znovu a výběr upravte.
3. Omylem odebranou položku obnovte v **Koši**. Obnovená položka si ponechá svůj stav, takže dříve publikovaný obsah může být ihned veřejný. Zkontrolujte termín, umístění v navigaci a případná přesměrování.

**Galerie:** s vybraným albem se do Koše přesunou jeho podalba i fotografie. Obnovujte jednotlivě: nejprve nadřazené album, potom podalba a nakonec zvolené fotografie. Obnova alba sama žádnou fotografii nezveřejní. Chcete-li album trvale odstranit, postupujte opačně, od fotografií a nejnižších podalb. Neprázdné album nelze trvale smazat. ZIP vynechá obsah Koše. Při výběru náhledové fotografie se nabízejí jen fotografie mimo Koš.

**Trvalé smazání** už nelze vrátit v administraci. Může odstranit také hlasy a možnosti ankety, položky lístku včetně objednávek nebo soubor ke stažení. U položek Ke stažení se soubor ponechá, pokud ho ještě používá jiná položka včetně položek v Koši. Při importu musí místní soubor odpovídat povolenému názvu a typu, nikoli cestě k souboru. Po importu zkontrolujte upozornění na neplatné zdroje.

**Publikovat** zapne i viditelnost, ale neruší plánované termíny. **Skrýt** není odeslání ke schválení. V Novinkách se publikovaný text vrátí do konceptu. U Vývěsky se změna ukládá spolu s evidencí zveřejnění a upozornění se odesílá až po uložení nově veřejného dokumentu. Ankety se hromadně nepublikují.

## Hledání pro návštěvníky

Ve widgetu a na stránce vyhledávání zadejte 2 až 200 znaků. Například `10%` hledá i znak procenta, `soubor_1` i podtržítko. Při chybném zadání stránka napoví, jak dotaz opravit. Výsledky jsou stránkované. U veřejných lístků můžete hledat také název nebo popis pokrmu. U receptů se prohledávají i suroviny, jejich skupiny, jednotky a poznámky. Výsledek otevře celý lístek nebo recept. Upozornění na neúplné hledání znamená, že se některý zdroj nepodařilo načíst. Správce jej dohledá v provozním logu podle `search source query failed`.

## Command centrum administrace

Tlačítko **Paleta** převezme text z pole v navigaci. Prázdný dotaz nabídne doporučené položky, od dvou znaků se hledá také v obsahu. Enter v poli otevře celou stránku výsledků pro právě zadaný výraz. Pokud chcete otevřít konkrétní výsledek, přejděte na jeho odkaz tabulátorem. Escape vrátí fokus na původní prvek.

Po připnutí zůstane fokus na témže tlačítku, které nyní nabízí odepnutí. Odečítač u tlačítka dostane i název položky. Lze pokračovat v úpravách článku bez obnovení stránky. Na běžné stránce výsledků a na dashboardu se po návratu zobrazí zpráva o výsledku akce.

U stejnojmenného obsahu rozlišíte záznamy podle typu a čísla také na přehledu **Moje zkratky**. Pokud vyhledávání ohlásí neúplné výsledky, zkuste ho později zopakovat. Zkratka k dočasně nedostupnému cíli se skryje, nikoli smaže.

Autor s oprávněním jen pro vlastní články uvidí v hledání, zkratkách, počtech a plánovaných článcích pouze své články z přístupných blogů. Po odebrání z výslovně určeného týmu se stará zkratka přestane nabízet, ale nesmaže se. Blogy bez vymezeného týmu zůstávají přístupné podle role.

Na každé administrační stránce je v hlavní navigaci pole **Hledat v administraci**. Po odeslání otevře běžnou stránku výsledků, takže funguje i bez JavaScriptu. Klávesová zkratka `Ctrl+K` otevře command paletu jako přístupný dialog s vlastním nadpisem, stavem `aria-expanded`, focus trapem, klávesou `Esc` pro zavření a nerušivým live regionem, který oznamuje až stav výsledků, ne každý napsaný znak.

Command centrum hledá v administračních obrazovkách, bezpečných rychlých akcích typu `Nový článek`, `Nová stránka`, `Nahrát média` nebo `Nastavení webu` a ve vybraném editovatelném obsahu. Výsledky se vždy filtrují podle role, capability a zapnutých modulů. Vypnutý modul ani obsah mimo oprávnění uživatele se v paletě ani ve fallback výsledcích nezobrazí.

Užitečné položky si administrátor může připnout. Připnuté položky jsou osobní a zobrazují se na dashboardu v bloku **Moje zkratky**. Pin endpoint nepřijímá libovolnou URL z formuláře; bere jen typ a klíč položky, znovu ji dohledá v interním registru a uloží pouze validní interní administrační cíl.

---

## Form Builder – typy polí a workflow

V přehledu odpovědí můžete hledat i doslovné znaky `%` a `_`. Export CSV respektuje stejné filtry, nejen právě zobrazenou stránku. Neplatný filtr zastaví výpis i export. Přes odkaz **Opravit filtr** se dostanete přímo k chybnému poli. Po opravě zkontrolujte počet odpovědí a znovu potvrďte export.

Při návratu z detailu se filtry zachovají. Pokud už původní řešitel není v nabídce, lze poznámku upravit bez změny přiřazení.

### Hledání a bezpečné úpravy

V přehledu hledejte část názvu, adresy či popisu, případně zadejte přesné číslo jako `#42`. Stav omezíte na aktivní nebo neaktivní formuláře. U každého řádku otevřete odpovědi, případně rovnou nové či rozpracované. Odkaz **Zpět na formuláře** zachová výběr. Před smazáním rozbalte podrobnosti a zkontrolujte počty polí, odpovědí a historie. Smažou se i přílohy odpovědí.

Pole může řídit zobrazení dalších otázek. Než je odstraníte, změňte v závislých otázkách **Zobrazit jen když**. Podmínky nesmějí vytvářet kruh. Ověřte i vnořené větve: návštěvník odesílá jen platné odpovědi z viditelných větví. Po chybě lze přejít z přehledu chyb přímo na pole. Souhlas, ověření proti spamu a přílohy je třeba zadat znovu.

Při chybě editor jednorázově obnoví běžné údaje, nikoli odebrání polí, odebrání klíče ani nový klíč. Pokud formulář mezitím změnil někdo jiný, porovnejte **Rozepsané hodnoty ke zkopírování** s aktuální verzí. Při hlášení neúplného požadavku ověřte u hostingu limit PHP `max_input_vars`. Zkrácený požadavek nic neuloží.

Uložený podpisový klíč webhooku se nezobrazuje. Prázdné pole ponechá klíč pro stávající adresu. Pro změnu adresy zadejte nový klíč nebo výslovně potvrďte odebrání původního. Při odebrání nezadávejte nový klíč.

U výběrového pole vyplňte alespoň jednu možnost, například `Ano|Ne`. U příloh výslovně povolte více souborů, pokud je chcete přijímat. Pole pro jediný soubor více příloh odmítne. Při neúspěšném ověření proti spamu se přílohy do úložiště CMS vůbec nepřesunou.

### Přenos definic mezi weby

Při zapnutém modulu a oprávnění pro přenos i správu sdíleného obsahu zvolte v exportu JSON **Přidat definice formulářů**. Zkontrolujte výchozí hodnoty, zejména skrytá pole: exportují se stejně jako popisky, možnosti, pořadí, podmínky, nápovědy a text potvrzení. Do definic nepatří přístupové údaje.

V importu samostatně zvolte **Přidat definice formulářů jako neaktivní**. Obsazené číslo nebo slug, osiřelé odpovědi, neúplná pole či neplatné vazby znamenají přeskočení celého formuláře. Číslo formuláře se zachová kvůli vložení do obsahu. Zkontrolujte proto i místa vložení. Přenos nenahrazuje zálohu odpovědí a souborů. Nastavte znovu e-maily, chování po odeslání a případné webhooky. Potom formulář aktivujte, vyzkoušejte a podle potřeby přidejte do navigace.

### Podporované typy polí

| Typ | Popis |
|-----|-------|
| `text` | Jednořádkový textový vstup |
| `email` | E-mailová adresa s validací |
| `tel` | Telefonní číslo |
| `url` | Webová adresa |
| `textarea` | Víceřádkový text |
| `select` | Rozbalovací výběr |
| `radio` | Výběr jedné z možností |
| `checkbox` | Zaškrtávací pole |
| `více voleb` | Výběr více možností najednou |
| `number` | Číselný vstup |
| `date` | Datum |
| `file` | Příloha (podporuje více souborů, omezení typu a velikosti) |
| `hidden` | Skryté pole |
| `consent` | Souhlas (GDPR apod.) |

Každé pole může mít nápovědu, placeholder a výchozí hodnotu.

Pole typu `url` ve veřejném formuláři vyžaduje úplnou adresu začínající na `http://` nebo `https://`. CMS tím odmítá interní cesty, holé domény, nebezpečná schémata, řídicí znaky a URL s přihlašovacími údaji. Pokud chcete od návštěvníka přijmout i volnější text typu interní cesty nebo poznámky k místu, použijte raději obyčejné textové pole.

### Sekce a rozložení

- Formulář lze rozdělit do sekcí s vlastním mezititulkem a úvodním textem.
- Pole se řadí do řádků s nastavitelnou šířkou.
- Podmíněné zobrazování: pole se zobrazí jen tehdy, když jiné pole splní podmínku (`je vyplněno`, `je prázdné`, `rovná se`, `nerovná se`, `obsahuje`, `neobsahuje`).

### Workflow odpovědí (helpdesk)

Odpovědi mají referenční kód a procházejí stavy:

1. **Nové** – čerstvě odeslané
2. **Rozpracované** – převzaté řešitelem
3. **Vyřešené** – vyřízené
4. **Uzavřené** – archivované

U každé odpovědi lze nastavit prioritu, štítky, přiřazení řešiteli a interní poznámku. Z detailu odpovědi je možné přímo odpovědět odesílateli. Před odesláním se zobrazí příjemce, zápis do interní historie a případný aktivní webhook `reply_sent`; server vyžaduje potvrzení kontroly příjemce, předmětu, textu a uvedených účinků. Chybný nebo neúspěšný pokus zachová rozepsaný předmět i text, ale potvrzení je potřeba provést znovu.

Rychlé kroky: `Převzít řešení`, `Označit jako rozpracované`, `Označit jako vyřešené`, `Uzavřít hlášení`.

Filtry: `Jen moje`, `Nepřiřazené`, `S GitHub issue`.

### Po odeslání formuláře

- Potvrzení na stejné stránce nebo interní přesměrování
- Až dvě navazující tlačítka po úspěšném odeslání
- Notifikační e-mail správci
- Potvrzovací e-mail odesílateli (volitelné, s vlastním předmětem a textem)
- CSV export odpovědí
- Hromadné změny stavu a mazání odpovědí s potvrzením kontroly

CSV export odpovědí může obsahovat osobní a provozní údaje z formuláře, interní poznámky, štítky a přiřazení. Administrace proto před stažením zobrazí review citlivosti exportu, počet odpovědí a aktuální filtr; soubor se odešle až po potvrzení oprávnění ke stažení.

Hromadné akce nad odpověďmi, například změna stavu nebo trvalé smazání vybraných odpovědí, vyžadují kontrolní checkbox potvrzující kontrolu výběru a zvolené akce. Bez potvrzení server akci odmítne ještě před změnou dat, odstraněním příloh/historie nebo zápisem audit logu.

Smazání celého formuláře je samostatně potvrzované v přehledu formulářů. Řádkový review text předem popíše veřejnou URL formuláře, počet polí, odpovědí, záznamů historie odpovědí a dopad na nahrané soubory v odpovědích; bez checkboxu `confirm_form_delete_<id>` server formulář, pole, odpovědi, historii ani audit log nezmění.

### GitHub issue bridge

Před přímým vytvořením zkontrolujte repozitář, název, tělo a štítky v upravitelných polích. Ve veřejném repozitáři se obsah zveřejní; z návrhu odstraňte údaje, které se nemají sdílet. Pokud má formulář zapnutou událost `github_issue_created`, kontrolní text upozorní i na webhook s daty celé odpovědi do nastavené externí služby. Potvrďte kontrolu checkboxem, potom použijte **Vytvořit GitHub issue**. Server bez potvrzení nic nevytvoří.

Při validační chybě, vypnutém bridge nebo chybě API se zachovají všechny čtyři hodnoty a u chybného pole se zobrazí konkrétní nápověda. Potvrzení je potřeba znovu zaškrtnout. Po přerušení spojení nejdřív ověřte, zda issue na GitHubu už nevzniklo, a případně připojte jeho adresu; CMS neumí odvolat odeslání ani oznámení GitHubu. Otevření návrhu a zkopírování zůstávají samostatné akce bez přímého vytvoření a tento checkbox nevyžadují.

Z detailu odpovědi lze:

- vytvořit nové GitHub issue
- otevřít připravený návrh na GitHubu
- ručně napojit existující issue URL

**Otevřít, nebo zkopírovat?** Otevření návrhu už předá název, tělo a štítky GitHubu v adrese nové karty. Ta může zůstat v historii prohlížeče. Pokud chcete návrh nejdřív zpracovat mimo GitHub, použijte kopírování do schránky.

**Připojit existující issue.** Správce s oprávněním `settings_manage` zadá např. `https://github.com/vlastnik/projekt/issues/123`. CMS ověří tvar adresy, ne existenci issue. Uloží ji bez parametrů a fragmentu. Bez webhooku pro `github_issue_linked` jde pouze o místní zápis, i bez GitHub tokenu. Při chybě lze adresu opravit, potvrzení se neobnovuje.

**Co odchází webhookem?** Události `github_issue_linked` a `github_issue_created` předávají data původní odpovědi včetně vyplněných kontaktů a údajů o přílohách, i když je odstraníte z návrhu issue. Před potvrzením zkontrolujte cíl a obsah odpovědi. Po změně cíle nebo zapnutí webhooku v jiné kartě je potřeba nová kontrola.

**Po chybě:** Pokud issue vzniklo, ale vazbu se nepodařilo uložit, zkontrolujte nabídnutou adresu a připojte ji místo dalšího vytváření. Pokud je odkaz již uložen a selhalo jen doručení webhooku, ověřte příjem v cílové službě. Další odeslání nepřepíše vazbu ani nezopakuje webhook.

**Neplatná vazba na GitHub issue** ve filtru **S GitHub issue** znamená, že některý údaj chybí nebo adresa neodpovídá uloženému repozitáři a číslu. CMS místo odkazu ukáže upozornění. Správce by měl porovnat historii hlášení s repozitářem, nikoli vytvářet další issue.

### Webhooky

Formulář může po odeslání, změně workflow, odpovědi odesílateli nebo po vytvoření/napojení GitHub issue poslat JSON payload na vlastní endpoint.

**Změna pro integrace:** žádná z těchto událostí neposílá pole `submission.internal_note` ani `submission.ip_hash`. Pokud je příjemce vyžadoval, upravte jej před aktualizací. Vyplněná data formuláře se předávají dál. Událost `reply_sent` obsahuje i adresu, předmět a text e-mailu, zatímco do interní historie se zapisují jen příjemce a předmět. Při chybě webhooku neopakujte již provedenou akci, ověřte doručení v cílové službě.

Webhook URL musí být zadaná jako explicitní veřejná `https://` adresa. CMS z bezpečnostních důvodů nebere holou doménu jako webhook, odmítá interní nebo lokální hosty, jiné schéma než HTTPS, řídicí znaky i URL s uživatelským jménem nebo heslem. Ostatní běžná externí URL pole v administraci mohou holou doménu doplnit na `https://`, ale používají stejný zákaz nebezpečných schémat, protocol-relative adres a přihlašovacích údajů v URL.

### Výběr, souběžná práce a export odpovědí

Odkaz s počtem odpovědí v seznamu formulářů otevře **Všechny** stavy. Při smazání celého formuláře zkontrolujte počet polí, odpovědí a záznamů historie. Pokud od zobrazení přehledu přibyla odpověď, CMS smazání zastaví. Projděte nové odpovědi a teprve poté případně potvrďte smazání znovu. Uložení formuláře i jeho polí proběhne společně. Pokud se nastavení během zpracování veřejné odpovědi změnilo, návštěvník uvidí pokyn zkopírovat si rozepsaný text před obnovením stránky.

Při vstupu z editoru se jako první zobrazí stav **Nové**. Odkaz **Všechny** ponechá ostatní filtry a zahrne i vyřízené odpovědi. Počty u stavů odpovídají právě těmto filtrům. Přehled má nejvýše 25 odpovědí na stránce. Hromadná akce mění jen označené odpovědi na této stránce. Bez JavaScriptu označte řádky jednotlivě a použijte odkaz **Zpět k hromadným akcím**. Po změně výběru znovu potvrďte kontrolu. **CSV zahrne všechny stránky aktuálního filtru**, bez ohledu na zaškrtnuté řádky, včetně interních poznámek.

Pokud někdo odpověď mezitím upravil, obnovte výběr. Při konfliktu se neprovede ani část hromadné akce. V detailu porovnejte neuloženou poznámku a štítky s aktuálními poli, než stránku opustíte. Při změně adresáta nebo cíle webhooku zkontrolujte rozepsaný e-mail a znovu potvrďte odeslání. Pokud nelze ověřit, zda e-mail již odešel, nejprve ověřte doručení, abyste neposlali kopii.

### Hotové šablony formulářů

- Nahlášení chyby
- Návrh nové funkce
- Žádost o podporu
- Obecný kontaktní formulář
- Nahlášení problému s obsahem

Po vytvoření formuláře se editor vrací zpět na detail formuláře se stavovou hláškou `Formulář byl uložen.`. U šablony **Nahlášení chyby** se navíc všechna předpřipravená pole založí už při prvním uložení, takže je formulář po zveřejnění okamžitě použitelný i na veřejném webu bez nutnosti mezikroku typu „uložit znovu“.

---

## Validace dat a časů v administraci

U obsahových modulů Kora CMS platí, že datumy a časy zadané ve formulářích musí mít přesný formát. Pokud je hodnota neplatná, CMS ji nově neuloží „tiše jako prázdnou“, ale vrátí správce zpět do formuláře s chybovou hláškou.

Týká se to hlavně těchto oblastí:

- stránky: `Plánované zrušení publikace`
- blogové články: `Plánované publikování` a `Plánované zrušení publikace`
- podcast epizody: `Plánované zveřejnění`
- ankety: datum a čas začátku a konce
- jídelní a nápojové lístky: `Platí od` a `Platí do`
- zdroje rezervací: otevírací doba, předdefinované sloty a blokovaná data
- veřejný rezervační formulář: datum rezervace musí být nejen ve správném formátu, ale i skutečně existovat v kalendáři

U rezervací se navíc celý save workflow zapisuje transakčně. Když selže některý krok při ukládání otevíracích hodin, slotů nebo blokovaných dat, změna se vrátí zpět jako celek a v databázi nezůstane jen část nového nastavení.

Veřejný booking flow nově používá stejnou přísnější logiku i pro samotný den rezervace. Datum typu `2026-02-31` se už nepřevede na jiný existující den, ale formulář návštěvníka vrátí zpět s validační chybou.

Editor zdrojů rezervací používá i u existujících a dynamicky přidávaných blokovaných dnů skutečné skryté popisky polí (`label` + `id`) pro datum a důvod, takže čtečka obrazovky nepřijde o kontext ani po přidání řádku JavaScriptem.

Klientské chyby v hromadném generátoru slotů a při přidání blokovaného dne bez data se zobrazují jako inline text u dané části formuláře, ne jako prohlížečové modální okno. Text radí, co opravit, a focus se vrací na pole, které vyžaduje zásah.

To je důležité hlavně po ručních úpravách nebo importech, kdy se nejčastěji objeví překlep v datu, obrácený rozsah nebo neplatný čas.

---

## Import / Export dat a UTF-8

Obrazovka **Import / Export** pracuje s JSON soubory v UTF-8.

**Přenos blogů a stránek (JSON 12).** Před importem zazálohujte databázi a soubory. Použijte vlastní důvěryhodný export. Volba nastavení může přepsat pouze název a popis webu, označení vývěsky a počty položek na stránku u blogu, novinek, událostí a vývěsky. Přístupové údaje, údaje prodávajícího, adresy webu a přepínače modulů zůstanou místní. Platí i pro starší JSON.

1. Na zdrojovém webu vytvořte čerstvý export. Články, stránky a komentáře v koši se nepřenesou. U stránek zůstanou oba publikační termíny a redakční poznámka. Selže-li čtení některé části nebo sestavení JSON, soubor se nestáhne. Zkontrolujte migrace a protokol chyb.
2. Na cílovém webu zkontrolujte čísla a adresy blogů. Existující blog přijme obsah jen při shodě ID a slugu a bez oslabení týmového omezení. Neznámý blog se nenahradí hlavním webem. Starý soubor bez seznamu blogů může použít původní výchozí blog s ID 1 a slugem `blog`.
3. Po importu přečtěte souhrn. Počty zahrnují i vazby. Import neslučuje existující články podle čísla. Komentáře, štítky, díly série a související články se připojí jen k nově vloženým záznamům ve stejném blogu. Při neplatné vazbě na kategorii může obsah zůstat bez zařazení.
4. U nových blogů ručně přiřaďte tým a zakladatele. U souborů starších než verze 11 mohly chybět údaje o koši nebo termínech. Není-li možné získat nový export, ověřte viditelnost nejdřív na neveřejné kopii webu.

**Rozsah přenosu.** Export i import vyžadují vlastní potvrzení. JSON může obsahovat soukromé dotazy z chatu, e-mailové adresy, komentáře, historii newsletteru a metadata médií. Uchovávejte ho mimo veřejné složky. Pro Appmarket je třeba oprávnění k jeho správě. Katalog obchodu včetně čísel účtů přenese jen hlavní správce samostatnou volbou. Import vypíše výsledky po jednotlivých sekcích. Zkontrolujte přeskočené záznamy a zvlášť přeneste soubory.

**Odběratelé.** Na obou webech zvlášť zaškrtněte přenos odběrů, pouze pokud máte oprávnění použít adresy i na cílovém webu. Přenášejí se jen potvrzené odběry. Čekající, nejednoznačné a kolidující záznamy se přeskočí. Výběr kategorií vývěsky musí jít přenést celý. Import nevytváří rozesílku: nové záznamy dostanou nové tokeny, staré odkazy proto platí jen na původní instalaci. Místní odběry včetně jejich odkazů zůstanou zachované.

CSV export odpovědí Form Builderu pracuje stejně: review obrazovka popíše citlivost odpovědí, aktuální filtr a počet exportovaných odpovědí. Bez potvrzovacího checkboxu se soubor neodešle a nevznikne audit log; po potvrzení se CSV stáhne přes bezpečné no-store/noindex/nosniff hlavičky.

Samostatné importy z WordPressu a eStránek pracují s XML/WXR soubory. Před parsováním používají sdílenou upload validaci pro stav PHP uploadu, ověření dočasného souboru a odmítnutí prázdného souboru; WordPress náhled si dočasnou kopii ukládá přes stejný bezpečný helper do `uploads/tmp`. Downloader fotografií z eStránek vyžaduje cURL a přijímá jen konečnou veřejnou http/https URL na standardním portu. Před stažením ověří veřejné DNS adresy, připne spojení na ověřenou IP, blokuje interní a rezervované cíle, nepovoluje redirecty, kontroluje TLS, velikost odpovědi i skutečný obrazový formát JPEG, PNG, GIF nebo WebP.

Náhled WordPressu patří přihlášenému správci a platí 30 minut. V jednom přihlášení může být připraven jediný náhled, i když máte otevřeno více karet. Akcí **Zrušit import** odstraníte dočasnou kopii. Po změně souboru, vypršení platnosti nebo zániku cílového blogu nahrajte export znovu a zkontrolujte cíl. Import se nepřepne na výchozí blog. Při chybě zápisu se vrátí celá dávka včetně nového blogu a správcovského členství.

**Vytvořit nový blog z importu** převezme název a popis webu, při obsazené adrese přidá číselnou příponu. U existujícího blogu rozhoduje o přepsání názvu a popisu samostatné políčko. Články se stejným názvem a datem se přeskakují jen v cílovém blogu. Volba stránek se týká globálních stránek webu, nikoli stránek blogu. Koncept zůstane neveřejný.

Chyby importních formulářů se mají ozvat nahoře jako alert a současně u konkrétního pole. JSON import radí neupravený export z Kora CMS v platném UTF-8, WordPress import radí WXR/XML export z administrace WordPressu, eStránky import radí XML zálohu z eStránek a downloader fotek odděleně označí XML soubor i základní URL webu.

Importy, které zapisují obsah, nastavení, galerie nebo soubory, vyžadují před spuštěním potvrzovací checkbox. Server bez něj odmítne JSON import, finální WordPress WXR import, XML import z eStránek i dávkové stahování fotografií z eStránek ještě před datovou změnou.

Ruční SQL záloha databáze je také citlivý export. Obrazovka **Záloha databáze** popíše, že SQL soubor obsahuje kompletní strukturu a data CMS včetně účtů, e-mailů, zpráv, objednávek a dalších provozních údajů. Stažení je povolené až po potvrzení oprávnění; bez něj se vrátí field-level chyba u checkboxu a soubor se neodešle.

Platí tato pravidla:

- export z Kora CMS zapisuje JSON s českou diakritikou v UTF-8
- import nově odmítne JSON soubor s neplatným UTF-8, aby se poškozené texty neuložily do databáze
- UTF-8 BOM na začátku souboru nevadí; import si ho automaticky odstraní
- import obnovuje i historii odeslaných newsletterů včetně předmětu, obsahu, počtu příjemců a času odeslání
- ruční SQL restore mimo administraci musí používat klientské spojení `utf8mb4`, jinak se české znaky mohou změnit na `?`

Prakticky to znamená, že běžný export a následný import přes administraci je bezpečný i pro české texty. Největší riziko poškození diakritiky vzniká až při ručním importu SQL dumpu přes nástroj nebo klienta, který nepoužívá `utf8mb4`.

---

## Nastavení webu a správa modulů

Ve správě přesměrování opravte neplatný dotaz nebo hledání zrušte. Při souběžné úpravě pravidla porovnejte své zadání s aktuální verzí. Pokud mezitím pravidlo zmizelo, formulář pro úpravu ho sám znovu nezaloží.

Při práci ve dvou záložkách má přednost první uložená změna. Pokud mezitím někdo upraví dotčená nastavení nebo formulář nedorazí celý, CMS odmítne zápis a zobrazí aktuální hodnoty. Porovnejte je s požadovanou změnou a zadejte ji znovu. Běžné uložení nepřepíše skrytá nastavení vypnutého Chatu nebo Blogu. Obsah domovské stránky upravíte ve **Widgetech**.

Pro výpisy novinek, článků a akcí zadejte 1 až 100 položek na stránku. Pro uzavření komentářů a mazání vyřízených zpráv Chatu zadejte 0 až 3650 dní; nula vypíná příslušnou automatickou akci. Souhrn chyb odkazuje na pole. Po opravě znovu vyberte případné soubory. Použití doporučených nastavení profilu zaškrtněte znovu pouze tehdy, chcete-li přepsat moduly, navigaci, vzhled a další předvolby. Samotný výběr profilu je nepoužije.

## Nastavení webu – logo a favicona

V sekci **Logo, favicon a sdílení webu** dostane každý nový obrázek vlastní název. Dosavadní soubor zůstane dostupný i po výměně. Před případným ručním úklidem starých obrázků v `uploads/site/` zkontrolujte odkazy v obsahu.

Platí tato pravidla:

- nové SVG soubory se pro logo ani faviconu nepřijímají
- favicona musí respektovat backend limit `256 KB`
- logo musí respektovat backend limit `2 MB`
- kontrola uploadu používá sdílenou validační vrstvu pro stav PHP uploadu, typ souboru a finální uložení
- při chybě uploadu nebo neplatném dočasném souboru se formulář vrátí s čitelnou chybovou hláškou
- ukládání běží přes PRG workflow, takže refresh po uložení neopakuje POST
- validovaná pole nově vracejí i lokální field-level chyby s `aria-invalid` a zachováním zadaných hodnot po redirectu
- Apache `uploads/.htaccess` současně blokuje běžné skriptové přípony v upload adresáři, například `.php`, `.phtml`, `.phar`, `.cgi`, `.pl`, `.py`, `.rb`, `.sh`, `.asp`, `.aspx` a `.jsp`; release ZIP obsahuje jen tento ochranný soubor bez lokálních médií a runtime audit hlídá, že se pojistka neztratí.

To snižuje riziko, že se do veřejně servírovaných assetů dostane aktivní obsah nebo nepřiměřeně velký soubor.

---

## Domovská stránka – úvodní text jako widget

Úvodní text domovské stránky se nově nespravuje v **Obecných nastaveních**, ale pouze přes widget **Úvodní text**.

Platí tato pravidla:

- homepage intro má jediný zdroj pravdy ve widgetech
- widget `Úvodní text` umí HTML a stejné snippety jako ostatní obsahové bloky
- pokud obsah widgetu zůstane prázdný, na webu se vůbec nevykreslí
- na homepage má widget skrytý nadpis pro čtečky obrazovky, takže se dá najít i navigací po nadpisech bez vizuální změny stránky
- při prvním vytvoření tabulky widgetů převede `migrate.php` původní nastavení domovské stránky včetně `home_intro`. U existujících widgetů se starý obsah patičky převádí jen při doložené verzi migrace před 3.3.0 a úvod před 3.3.1.
- Opakovaná aktualizace nevrátí odebrané widgety ani nezaplní prázdné zóny. Pokud má velmi starý web tabulku widgetů, ale neznámou verzi migrace, zkontrolujte po aktualizaci úvod a patičku ve správě widgetů. Přednost má vaše nastavení.

Prakticky to znamená, že stejného výsledku jako dřívější pole v nastavení webu nově dosáhnete tím, že intro widget umístíte na homepage na požadovanou pozici.

---

## Podcasty – feed metadata

Každý podcastový pořad má vlastní nastavení feedu pro podcastové aplikace a katalogy.

V přehledu pořadů i epizod je dostupná akce `Kontrola RSS`. Diagnostika upozorní na chybějící metadata pořadu, artwork, audio soubor a neúplné enclosure údaje veřejných epizod. Chyby je vhodné opravit před odesláním feedu do podcastového katalogu.

Pořad i epizoda mají interní neměnný RSS GUID. GUID se nemění při úpravě názvu nebo slugu a je součástí exportu/importu. U externě hostovaného audia vyplňte vedle přímé URL také MIME typ, například `audio/mpeg`, a přesnou velikost souboru v bajtech. U lokálně nahraného audia CMS tyto údaje zjistí automaticky.

Přehledy pořadů a epizod rozlišují stavy `Koncept`, `Čeká na schválení`, `Naplánováno`, `Publikováno` a podle typu záznamu také `Skrytý`; koncepty lze samostatně filtrovat.

U uložené epizody je dostupná akce `Spravovat kapitoly`. Začátek kapitoly lze zadat jako počet sekund, `MM:SS` nebo `H:MM:SS`; název je povinný a související odkaz i obrázek jsou volitelné veřejné `http://`/`https://` adresy. Kapitoly se automaticky řadí podle času, zobrazují se na veřejném detailu epizody a podcastovým aplikacím se poskytují přes Podcasting 2.0 JSON endpoint.

Vyplněný přepis epizody zůstává viditelný na detailu a RSS feed na něj navíc odkazuje značkou `podcast:transcript`. Samostatný HTML přepis i JSON kapitol podporují jen `GET`/`HEAD`, kontrolují veřejnost epizody a pořadu a používají cache validátory; koncept ani skrytý obsah přes ně nelze načíst.

Na samostatném přepisu lze přeskočit na hlavní obsah a přejít na konkrétní epizodu. Před opětovným použitím uloženého RSS, kapitol a přepisu má klient ověřit jejich aktuálnost. Náhled RSS nezveřejněného pořadu je pouze pro přihlášenou redakci s oprávněním ke správě sdíleného obsahu. Náhled se neukládá do mezipaměti. Dostupnost pořadu pro odběratele ověřte bez přihlášení.

U pořadu lze přes `Spravovat tvůrce pořadu` evidovat moderátory, producenty a další stálé členy týmu. U epizody slouží `Spravovat hosty a tvůrce` pro hosty i osoby, které se podílely jen na daném dílu. Každá osoba má jméno, normalizovanou roli, skupinu `Účinkující` nebo `Tvůrčí tým`, volitelný veřejný profil, obrázek a pořadí.

Osoby pořadu a epizody se zobrazují v samostatných sekcích s viditelnými nadpisy. RSS feed je publikuje pomocí Podcasting 2.0 `podcast:person`; změna osoby zároveň změní cache validátory feedu. Export/import zachovává osoby a při trvalém odstranění epizody nebo pořadu CMS jejich vazby uklidí.

### Nastavení pořadu

- Počet epizod ve feedu (nastavitelný per pořad)
- Krátký podtitul pro katalogy
- Vlastník feedu a kontaktní e-mail
- Režim `explicit`
- Typ pořadu: `episodic` / `serial`
- Příznak `complete` (uzavřený pořad)

### Nastavení epizody

- Vlastní podtitul
- Číslo série
- Typ: `full` / `trailer` / `bonus`
- Vlastní explicit režim (přepíše nastavení pořadu)
- Možnost skrýt epizodu z RSS feedu
- Přepis epizody jako textová alternativa audia

### Generované iTunes značky

`itunes:summary`, `itunes:subtitle`, `itunes:owner`, `itunes:type`, `itunes:explicit`, `itunes:season`, `itunes:episodeType`

Přepis epizody vyplňujte u audio obsahu, který nemá jinou textovou alternativu. Veřejný detail epizody ho zobrazí v samostatné sekci **Přepis epizody**, takže je dostupný pro čtečky obrazovky, uživatele bez možnosti poslouchat audio i vyhledávání v obsahu. Přepis se ukládá do revizí epizody a zachovává se v JSON exportu/importu.

---

## Podcasty – artwork

Každý podcastový pořad může mít vlastní cover obrázek a každá epizoda svůj samostatný artwork.

- Formát: čtvercový `JPG` nebo `PNG`
- Minimální rozměr: `1024 × 1024 px`
- Maximální rozměr: `3000 × 3000 px`
- Pokud epizoda nemá vlastní obrázek, použije se cover pořadu.

Tyto rozměry odpovídají požadavkům Apple Podcasts a dalších katalogů.

---

## Podcasty – viditelnost, historie a veřejný výstup

Při otevření epizody ze sezóny zůstanou předchozí a další díl v této sezóně. Návrat na pořad zachová sezónu i stránku epizod. Odkaz na katalog vrátí také hledaný výraz, kategorii a stránku katalogu. Vyplníte-li přepis, bude k němu u přehrávače přímý odkaz. Zkontrolujte, že přepis skutečně zachycuje obsah audia. Knihovna médií počítá i soubory použité pouze v přepisu epizody.

Při úpravě publikované položky bez práva schvalovat zvolte čekání na schválení nebo koncept. Uložením přestane být položka veřejná, u pořadu to platí i pro všechny jeho epizody. Po chybě znovu vyberte případný soubor a znovu potvrďte jeho případné odstranění. Při výměně či trvalém odstranění se smaže jen soubor nepoužívaný jiným záznamem, včetně koše.

Přesun pořadu do koše skryje celý pořad včetně RSS. Před potvrzením zkontrolujte počet epizod mimo koš. Změní-li se jejich seznam, zkontrolujte ho a potvrďte znovu. Obnovte nejprve pořad; epizody přesunuté do koše samostatně se obnovují jednotlivě. U pořadů smazaných starší verzí mohly být označeny jako smazané všechny epizody. Trvalé smazání pořadu odstraní také epizody v koši.

**JSON přenos:** Importujte pořad spolu s epizodami a vazbami. Existující místní ID nejsou cílem doplnění z jiné instalace. Zkontrolujte souhrn přidaných a přeskočených řádků a vynechaných souborů. JSON neobsahuje binární soubory. Starší export nerozlišující koš obnoví publikované záznamy jako koncepty; po kontrole u pořadu zapněte i viditelnost a ověřte RSS.

U uloženého podcastového pořadu lze přes odkaz `Spravovat platformy` přidat jeho bezpečné veřejné adresy na Spotify, Apple Podcasts, YouTube Music a dalších službách. Volba `Jiná platforma` vyžaduje vlastní viditelný název; každá adresa musí používat `http://` nebo `https://`. Odkazy se na veřejném detailu zobrazí jako pojmenovaná navigace a při exportu/importu zůstávají svázané s pořadem.

Číslo sezóny u epizody je volitelné. Jakmile pořad obsahuje veřejné epizody s číslem sezóny, jeho veřejná stránka nabídne filtr `Všechny epizody` a jednotlivé sezóny. Detail epizody současně nabídne předchozí a další veřejnou epizodu podle sezóny, čísla epizody a data publikování; koncepty ani budoucí epizody se v této navigaci neobjeví.

Veřejný katalog podcastů nabízí hledání v názvu, autorovi, popisu a kategorii a samostatný filtr kategorií, které používá alespoň jeden veřejný pořad. Zvolené hodnoty zůstávají zachované při stránkování. Také administrační přehled epizod umožňuje vedle textu a publikačního stavu omezit výpis na konkrétní sezónu; sezóny bez epizod se ve výběru nenabízejí.

- Pořad nově může být skrytý z veřejného webu i při zachování rozpracované administrace.
- Změna slugu pořadu i epizody ukládá redirect ze staré URL na nový canonical tvar.
- Editor pořadu i epizody má odkaz na historii revizí.
- Seznam pořadů i epizod v administraci používá stránkování a drží návrat do stejného filtrovaného kontextu.
- Veřejné audio, cover a obrázky epizod už nejdou přímo z `/uploads/podcasts/...`, ale přes kontrolované endpointy.
- Pokud se nahrávka neobjeví v přehrávači, otevřete kontrolu RSS pořadu. Chybějící, prázdný, nečitelný nebo velikostně odlišný soubor se nenabídne ani v RSS, ani jako zvuk ve výběru obsahu. Epizoda si zachová identifikátor, text a případný přepis. Obnovte originál nebo nahrajte náhradu; úprava textu nestačí. Po obnovení souboru není nutné epizodu znovu ukládat.
- Pro změnu z místní nahrávky na externí zvolte **Odebrat stávající audio soubor**, vyplňte **Externí audio odkaz**, typ a velikost externí nahrávky. Ověřte adresu před uložením. Při chybě formuláře se odebrání nepotvrdí automaticky. Výpadek místní kopie sám o sobě dřívější externí adresu nezveřejní.
- RSS feed pořadu publikuje přesnější metadata pro katalogy včetně správného `managingEditor` a délky lokálního `enclosure`.
- RSS feed pořadu je čtecí veřejný endpoint a podporuje jen metody `GET` a `HEAD`.
- Veřejný detail pořadu i epizody doplňuje structured data a epizody respektují i veřejnou viditelnost samotného pořadu.

---

## Multiblog – týmy, metadata a veřejný výstup

Multiblog je určený pro situace, kdy má jeden web více samostatných blogů s vlastní identitou, RSS feedem a týmem autorů.

### Co patří do README a co sem

- [README.md](../README.md) popisuje, že Kora CMS multiblog umí a jak zapadá do celého systému.
- Tento dokument popisuje, jak se multiblog skutečně spravuje v administraci a co jednotlivé volby dělají.

### Bezpečnostní audit před RC (září 2026)

#### Nasazení 5.0.0-rc.3

RC je kandidát k ověření, ne stabilní vydání ani potvrzení úplné WCAG shody. Pokud je jediným dostupným prostředím ostrý hosting, ověření se provede po nahrání a je podmínkou přijetí nasazení. Nulová aktuální návštěvnost nezaručuje, že během kopírování nepřijde požadavek návštěvníka, bota nebo cronu.

1. Uložte rozepsané editory a pořiďte odpovídající zálohu celé databáze, souborů webu a soukromého úložiště `KORA_STORAGE_DIR`, pokud je mimo webroot. Připravte si i původní balíček a přístup pro obnovu nezávislý na administraci CMS.
2. Pro krátké nahrávání a migraci je vhodné pozastavit cron a použít údržbu hostingu, aby návštěvník nenarazil na kombinaci starých a nových souborů. Při přímém nahrávání za provozu nelze bezvýpadkový průběh zaručit.
3. Použijte instalační asset `koracms-5.0.0-rc.3.zip` a ověřte jeho `.sha256`. Zachovejte vlastní `config.php`, obsah uploadů, soukromé úložiště a úpravy vlastní šablony; nahrajte také ochranné `.htaccess` soubory z balíčku. Lokální agentní metadata, cache formátovače a integrity snapshot do distribuce nepatří.
4. Znovu se přihlaste jako superadmin a spusťte `migrate.php`. Po dokončení zkontrolujte výsledek migrace i zobrazenou verzi. Desetiminutová platnost se týká jen nedokončeného 2FA, ne psaní obsahu.
5. Ověřte homepage, blogový výpis/detail/stránku, přístup do administrace, uložení editoru, upload a stažení souboru, privátní náhled, formulář a newsletter. Podle používaných modulů vyzkoušejte i rezervaci nebo Appmarket. Zkontrolujte sitemap a feed.
6. Ověřte skutečné doručení e-mailu, obnovte cron a sledujte PHP log i log aplikace. Lokální `smtp_connectivity = SKIP` není důkazem funkčního ani nefunkčního SMTP na hostingu. Zkontrolujte s NVDA alespoň login, chybu formuláře a opětovné uložení editoru; širší ruční ACR scénáře zůstávají otevřené.
7. Při zásadní chybě zamezte novým zápisům a obnovte společně soubory i databázi ze stejné zálohy, nikoli pouze starý PHP kód nad novým schématem. Obnova DB zahodí nová data přijatá po záloze; před návratem je podle situace bezpečně uchovejte.

RC3 oproti RC2 nemění schéma databáze. I při přechodu z RC2 spusťte migraci kvůli evidenci verze. Po ní jako superadministrátor v přehledu **Provoz webu** porovnejte verzi souborů s poslední dokončenou verzí databáze. Obě mají odpovídat `5.0.0-rc.3`. Při nesouladu nejdřív zkontrolujte výsledek migrace a logy. Po obnovení cronu ověřte alespoň jeden skutečný běh. Testovací sady vývojářů na ostrém webu nespouštějte.

Po aktualizaci obnovte stránku bez mezipaměti (Ctrl+F5). V patičce porovnejte odsazení copyrightu, RSS a odkazu na verzi s přihlášením. Klávesou Tab projděte i vyhledávání a odběr novinek, pokud jsou zapnuté. Zaměření musí být zřetelné i na tmavém pozadí.

Nový Digitální obchod je ve výchozím stavu vypnutý. Samotná aktualizace nepřenáší produkty ani objednávky z jiného obchodu. Před zahájením prodeje samostatně ověřte nastavení, přístup k soukromému úložišti, doručení dokladu i stažení z testovací objednávky.

#### Výsledky auditu

Podrobný stav je v [RC registru](../docs/rc-audit-2026-09.md). Před nasazením nových souborů zálohujte databázi i uploady a poté spusťte `migrate.php`: rate-limity nově evidují vlastní expiraci, takže krátká ochrana ani cron nezruší delší limit. Existující počítadla se neruší; staré neznámé expirace dostanou konzervativní sedmidenní okno.

Veřejné články a stránky respektují konec i začátek publikace přímo při čtení, nejen po běhu cronu. Záložní koncept vizuálního editoru zachovává samostatný perex a vícenásobný výběr. Odmítnutá změna média nebo podcastu nesmí odstranit původní soubor. Ke stažení se sdílí přes veřejný detail nebo kontrolovaný download endpoint, nikoli přímou cestou do `uploads/downloads/`.

Po nasazení projděte neúspěšné i úspěšné uložení dlouhého formuláře, přístupnost chyb se čtečkou, soukromá/smazaná média a potvrzení rezervace ze starší otevřené záložky. Automatizované testy nenahrazují ruční NVDA/Firefox a vizuální reflow. Pokud není k dispozici testovací hosting, proveďte hostingový smoke test až po kontrolovaném nahrání balíčku a migraci; předem připravte zálohu souborů i databáze pro společný návrat při závažné chybě. Ověřte také e-maily a PHP log, protože dostupnost lokálního prostředí není důkazem stejného chování hostingu.

Před aktualizací uložte rozepsané změny. Staré přihlášené relace budou vyžadovat nový login. Každý další požadavek kontroluje existenci a potvrzení účtu, heslo, roli a nastavení 2FA; změna těchto údajů zneplatní dosavadní přihlášení. Rozpracovaný druhý faktor platí deset minut a po vypršení nabídne srozumitelný návrat k přihlášení. Nejde o desetiminutový limit editace obsahu. Administrátor starší instalace bez pole potvrzení účtu se může přihlásit k migraci; výjimka neplatí pro veřejné účty ani pro účet s výslovně vypnutým potvrzením.

#### Navazující modulový audit pro RC.2

Historie revizí je dostupná jen tomu, kdo může upravovat daný obsah. Autor vidí vlastní články v dostupném blogu a vlastní novinky; samotné přihlášení nestačí pro cizí ani sdílený obsah. Vypnutí modulu blokuje také jeho revize. Historie je funkční i u Anket a Míst.

Při chybě licence, data nebo slugu fotografie zůstanou vyplněná metadata ve formuláři. Stejně se zachová odmítnutá anketa včetně odpovědí a časů, i bez JavaScriptu. Návratové hodnoty patří konkrétnímu editoru a záznamu a načtou se jednou; nejsou dlouhodobou zálohou ani historií.

Food přijímá pouze celé množství 0–99. Pokud vybraná položka mezitím přestane být dostupná, nic z poptávky se neuloží a návštěvník musí výběr zkontrolovat. U neoceněné položky se nevytváří zdánlivě úplný součet; položkové ceny zůstávají ve snapshotu. Selže-li po uložení poptávky či kontaktní zprávy e-mailové oznámení, návštěvník uvidí upozornění i referenční kód a nemá formulář posílat znovu. Správce najde původní podání v administraci.

Tento blok nemění databázi. Audit a ruční scénáře jsou v `docs/rc2-module-audit-2026-09.md`; před dalším vydáním zbývá vyhodnotit skutečný cron a logy na hostingu.

### Správa blogu

U každého blogu lze nastavit:

- název, slug a krátký popis
- volitelné logo blogu
- volitelný alternativní text loga pro čtečky obrazovky
- rozšířený úvod blogu nad výpisem článků
- `meta title` a `meta description`
- RSS podtitulek
- výchozí stav komentářů pro nové články
- počet položek v RSS feedu daného blogu
- zobrazení blogu v hlavní navigaci

Pokud blog změní slug, Kora CMS si uloží starý slug jako redirect a staré URL i RSS feed se přesměrují na nový tvar.

Veřejná landing stránka kategorie nebo štítku oznamuje svůj vlastní RSS kanál také v HTML hlavičce pro čtečky feedů. Viditelné odkazy rozlišují `RSS této kategorie`, `RSS tohoto štítku` a `RSS celého blogu`, takže jejich účel zůstává jasný i mimo vizuální kontext.

Pokud je u loga vyplněný alternativní text, veřejný index blogu ho použije jako `alt` obrázku. Když pole zůstane prázdné, logo se bere jako dekorativní a čtečky obrazovky ho přeskočí. Po odebrání loga se alternativní text automaticky vyprázdní, aby v administraci nezůstal viset bez obrázku.

Create i edit formulář blogu jsou nově rozdělené do srozumitelných sekcí `Základní údaje blogu`, `Obsah a metadata blogu` a `Logo a zobrazení blogu`. Pomocné texty jsou napojené přes skutečné `aria-describedby`, takže formulář lépe funguje i pro čtečky obrazovky.

### Týmy blogů

Na obrazovce **Tým blogu** zkontrolujete, kdo smí do vybraného blogu psát. Výchozí blog po čisté instalaci je otevřený všem interním autorům. Když vytvoříte další blog v administraci, dostanete v něm roli správce blogu a zápis se omezí na tým.

Role v blogu:

- `Autor blogu` – může psát a upravovat články ve svých přidělených blogech
- `Správce blogu` – navíc může spravovat kategorie a štítky daného blogu

Uložení týmu mění přístup okamžitě, proto obrazovka před odesláním popisuje dopad a vyžaduje potvrzení kontroly všech přidávaných a odebíraných uživatelů i jejich rolí. Bez potvrzení server nic neuloží. Pokud tým mezitím změnil jiný správce v druhém panelu nebo požadavku, starší formulář novější stav nepřepíše; administrace vyžádá novou kontrolu aktuálního týmu.

U starších blogů bez historicky evidovaného zakladatele může globální správce jednorázově doplnit interní účet. Jde o trvalý auditní údaj, nikoli o roli: formulář vyžaduje samostatné potvrzení a doplněním se uživatel automaticky nepřidá do týmu ani nezíská přístup. Členství je případně potřeba nastavit zvlášť v tabulce týmu.

**Kdo může psát:** rozhoduje konkrétní blog. Otevřený blog je dostupný všem autorům. Přidáním členů omezíte zápis na tým. Členství nenahrazuje systémové oprávnění psát články. Globální správci článků mají přístup i bez členství. Čtenářů veřejného webu se tato nastavení netýkají.

**Prázdný tým není totéž co otevřený blog.** Po odebrání posledního člena, smazání účtu nebo změně na veřejný účet zůstane dříve omezený blog omezený. Pro návrat k otevřenému zápisu musí globální správce týmů zrušit všechna přiřazení, zvolit **Povolit zápis všem autorům**, potvrdit kontrolu změn a uložit. Místní správce po odebrání vlastní správcovské role přejde na nástěnku.

Po běžné chybě zkontrolujte návrh znovu a opakujte potvrzení. Pokud se mezitím změnil tým nebo seznam účtů, formulář načte aktuální údaje místo starého návrhu. Neúplný formulář nikoho neodebere.

**Aktualizace a import:** po záloze spusťte `migrate.php`. Migrace označí blogy s členy jako omezené. U původních blogů bez členů zkontrolujte, zda měly zůstat otevřené. Import JSON zachová omezení nového blogu i ze staršího exportu s členy, nikoli vazby na čísla účtů zdrojové instalace. Na cílovém webu znovu sestavte tým a zakladatele doplňte jen po ověření totožnosti. Týmy již existujících blogů import nemění.

### Přehled přiřazení

Správa týmů je teď viditelná i z více míst:

- **Tým blogu** rozliší uživatele se stejným jménem číslem účtu. Další přiřazení vidí pouze globální správce týmů, e-maily jen uživatel s oprávněním spravovat účty.
- **Uživatelé a role**: hledejte podle části jména, přezdívky či e-mailu. Vyhledávání lze kombinovat s rolí a stavem potvrzení. Výpis má 25 účtů na stránku. Sloupec `Blogy` ukazuje členství a při zapnutém Blogu a odpovídajícím oprávnění také odkaz na každý tým. Po uložení nebo smazání zůstává výběr zachován.
- Pokud se údaje účtu změnily v jiné kartě, zkontrolujte aktuální hodnoty a změny zadejte znovu. Před smazáním se navíc kontroluje aktuální členství v týmech. Převod na veřejný účet zruší členství, uvolní redakční zámky a vrátí přidělené odpovědi formulářů mezi nepřiřazené.
- Před smazáním ověřte v Rezervacích termíny zákazníka. Čekající i potvrzené rezervace s dnešním nebo pozdějším datem je nutné nejprve vyřešit, i když je modul vypnutý. Mazání účtu neznamená smazání objednávek, historie rezervací ani obsahu. Odebere také osobní zkratky. Vlastní účet upravujte přes **Můj profil**.
- **Správa blogů** zobrazuje i počet členů týmu u každého blogu
- **Upravit blog** funguje i bez JavaScriptu a z odkazu v knihovně médií. Při chybě zůstane návrh v samostatném formuláři. Soubor s logem vyberte znovu, případné odebrání znovu potvrďte. Když někdo mezitím blog změní, před načtením aktuálního nastavení si zkopírujte rozepsaný text. Pouhé přejmenování existujícího blogu nezmění jeho adresu.
- **Správa blogů** zároveň nově nabízí rychlé odkazy `Články blogu`, `Série článků`, `Kategorie blogu`, `Štítky blogu` a `Stránky a odkazy blogu`, takže lze z jednoho přehledu přejít rovnou na správu konkrétního blogu
- **Správa blogů** používá pro formulář vytvoření blogu, dialog úprav a náhled loga sdílené admin CSS třídy bez lokálního `<style>` bloku a bez lokálních `style` atributů, takže méně zatěžuje CSP reporty a drží konzistentní modální chování

To je užitečné hlavně ve chvíli, kdy jeden autor spravuje více blogů nebo když chcete rychle zkontrolovat, zda má nový redaktor přístup opravdu jen tam, kam patří.

### Úpravy statických stránek

Číslo ve sloupci **Pořadí** u globální stránky odkazuje na její pozici ve správě **Navigace webu** včetně formulářů a externích odkazů. Hledáním ani filtrem se nemění. Nejde o pořadové číslo mezi právě viditelnými odkazy na webu.

V přehledu **Statické stránky** lze vyfiltrovat i **Naplánováno** a **Publikace skončila**. Při vypnutém modulu Blog nejsou jeho stránky veřejně dostupné. Čas ukončení musí být pozdější než začátek. Příklad: při nastavení od 8:00 do 12:00 je stránka v 8:00 již veřejná a ve 12:00 už ne, pokud má stav Publikováno a zapnutou viditelnost.

Po odmítnutí změn opravte označené pole v otevřeném formuláři. Náhled i veřejný odkaz dál míří na uloženou verzi, ne na odmítnutou adresu. Návrat po chybě je jednorázový a oddělený pro každé odeslání. Relace drží nejvýše pět takových návratů po dobu 15 minut. Nejde o dlouhodobou zálohu. Pokud se vizuální editor nenačte, zůstane dostupné textové pole s HTML.

Kopie je skrytý koncept ve stejném blogu nebo mezi globálními stránkami. Dlouhý název a slug se zkrátí tak, aby se vešla přípona. Stránku v koši před úpravou nebo kopírováním nejprve obnovte.

Při nasazení zálohujte databázi a spusťte `migrate.php`. Úklid historie odstraní výhradně technické řádky pole `preview_token` u stránek. Nemění aktuální náhledové odkazy ani dřívější znění stránky. Odkazy na neveřejné náhledy nesdílejte veřejně.

### Články v rámci blogu

Stejný slug článku lze použít v různých blozích. Pro sdílení zkopírujte veřejnou adresu s názvem blogu, nikoli samotný parametr `?slug=`. Pokud v daném blogu není článek veřejný, jeho běžná adresa neukáže stejnojmenný článek jiného blogu.

Při hromadném přesunu kontrolujte i slugy ve výběru a v koši cílového blogu. Kolizi vyřešíte změnou slugu, výběru nebo cíle. Přesun vyřadí články z původních sérií a zruší ruční vazby mezi blogy. Chcete-li zachovat vzájemné vazby, přesuňte související články najednou. U veřejných článků CMS přesměruje staré adresy na nové. Při přesunu zpět odstraní opačné přesměrování; pokud cílová adresa vede jinam, přesun odmítne. Zkontrolujte pak přesměrování s administrátorem.

Při změně blogu v otevřeném editoru si formulář pamatuje výběr kategorie, štítků, sérií a souvisejících článků pro každý blog zvlášť. Články po skončení publikace se už nenabízejí k novému propojení. Autor bez práva schvalovat může při úpravě svého veřejného článku zvolit **Ponechat publikováno**. Tím nezískává možnost zveřejňovat koncepty.

Po chybě uložení zkontrolujte hlášení a opravte označená pole. Editor jednorázově obnoví rozepsaný text i údaje formuláře. Nový soubor je nutné vybrat znovu a odstranění obrázku znovu potvrdit. Pokud se vizuální editor nenačte, text lze upravit v běžném textovém poli. Samotné čtení článku zvýší počítadlo, nikoli datum poslední úpravy.

Kopie je nový koncept. Obrázek může dál používat originál i kopie, včetně článku v koši. Při hromadné akci musí být celý výběr stále přístupný. Pokud se mezitím změní členství v týmu nebo někdo článek přesune do koše, obnovte přehled a zvolte výběr znovu. Po změně stavu hlášení rozlišuje počet vybraných a skutečně změněných článků.

Editor článku respektuje vybraný blog:

- nabídne jen kategorie a štítky tohoto blogu
- horní odkazy vedou na správný veřejný blog, jeho RSS feed a správu taxonomií
- nové články mohou převzít výchozí komentáře z blogu
- jeden článek v blogu lze označit jako `Doporučený článek blogu`
- článek lze zařadit do jedné nebo více sérií článků stejného blogu
- u článku lze ručně vybrat související články ze stejného blogu; na veřejném detailu se ruční výběr zobrazí před automaticky doplněnými články
- náhledový obrázek používá sdílenou upload validaci a při výměně nebo odebrání uklízí i staré miniatury, WebP a responsive varianty
- individuální i hromadné odebrání článku je vratný přesun do Koše, nikoli fyzické smazání
- řádková akce vyžaduje potvrzení konkrétního článku, hromadná akce samostatné potvrzení celého výběru
- před přesunem musí správce potvrdit kontrolu výběru; obrázky, komentáře, štítky, série, související články, revize a redirecty zůstanou zachované pro obnovu
- server ověřuje celý výběr včetně autorského a blogového oprávnění a při jediném nepovoleném nebo změněném článku neprovede žádnou část akce
- uložený článek má samostatnou sekci `Sdílený náhled článku` pro aktivaci, obnovu nebo zneplatnění tajného odkazu

Náhledový odkaz zpřístupňuje koncept nebo naplánovaný článek bez přihlášení každému, kdo adresu zná. Aktivace, obnova i zneplatnění proto vyžadují potvrzení dopadu. Obnova vytvoří nový token a všechny staré náhledové URL okamžitě přestanou fungovat. Zneplatnění je trvalé až do samostatné aktivace; běžné uložení článku náhled potají znovu nezapne. Veřejný náhled posílá `Cache-Control: no-store`, `X-Robots-Tag: noindex` a `Referrer-Policy: no-referrer`.

Na veřejném indexu blogu se pak bez aktivních filtrů zobrazí právě jeden doporučený článek.

Checkbox potvrzení se vztahuje jen k tlačítku `Přesunout vybrané do Koše`; běžné hromadné změny stavu a přesun mezi blogy jej nevyžadují. Chybějící potvrzení vrátí textový alert a chybu přímo u checkboxu, zachová viditelnou část výběru a nezmění článek ani audit log. Potvrzená změna běží v jedné transakci, nastaví pouze datum smazání a vrátí stav s odkazem na možnost obnovy v Koši.

Řádkové `Přesunout do Koše` má vlastní checkbox pro konkrétní článek. Bez něj server vrátí textový alert a chybu přímo u potvrzení, aniž změní článek, vazby, soubory nebo audit log. Po potvrzení se běžný publikovaný detail i dříve vytvořená preview URL skryjí textovou 404 odpovědí a článek se objeví v Koši; obnova vrátí obě URL, obrázek, komentáře, štítky, série, související články, revize i redirecty. Samostatně potvrzené trvalé smazání v Koši pod zámkem odstraní databázová data a po commitu původní obrázek, miniaturu, WebP i responsive varianty.

### Série článků

Každý blog má vlastní správu sérií v odkazu **Série článků**. Série má název, slug, volitelný popis, aktivní stav a ručně seřazené články daného blogu. Článek lze v první verzi zařadit do více sérií, ale vždy jen do sérií blogu, do kterého článek patří.

Při mazání blogové kategorie, štítku nebo série článků administrace nejdřív ukáže dopad na navázané články, u kategorií i podkategorie, a vyžaduje potvrzovací checkbox. Bez potvrzení server akci odmítne, obsah i vazby zůstanou beze změny a nezapíše se audit log.

V editoru článku se série vybírají zaškrtávacími políčky. Pokud článek nemá být v žádné sérii, nechte všechna políčka nezaškrtnutá nebo použijte tlačítko `Odebrat ze všech sérií`; není potřeba hledat zvláštní volbu `Žádná`. Editor zároveň textově oznamuje, zda článek není v žádné sérii, nebo kolik sérií je vybraných.

Veřejně se série zobrazí jen tehdy, když je aktivní a obsahuje alespoň jeden publikovaný, nesmazaný a nebudoucí článek. Index blogu zobrazí blok `Série článků` nad výpisem článků, detail článku zobrazí blok `Tento článek je součástí série` s aktuálním dílem označeným přes `aria-current="page"` a samostatná stránka série má tvar `/{blog-slug}/serie/{series-slug}`.

Server při ukládání článku znovu ověřuje, že vybraná série patří do cílového blogu. Podvržené ID série z jiného blogu uložením neprojde a článek se nepřesune do cizí série.

Ručně vybrané související články se validují proti právě vybranému blogu. Editor nabídne jen publikované články stejného blogu a server při uložení znovu ověří, že podstrčené ID nepatří do jiného blogu. Pokud autor nic nevybere, veřejný detail článku dál použije automatické související články podle kategorie, štítků a novosti.

### Veřejné stránky kategorií a štítků

Kategorie i štítky každého blogu mají vlastní veřejné landing stránky. Ve správě **Kategorie blogu** a **Štítky blogu** lze kromě názvu vyplnit slug, popis, `Meta title` a `Meta description`. Když slug necháte prázdný, CMS ho vygeneruje z názvu a v rámci daného blogu ho automaticky odliší číselnou příponou.

Veřejné adresy mají tvar:

- `/{blog-slug}/kategorie/{category-slug}`
- `/{blog-slug}/stitky/{tag-slug}`

Landing stránka zobrazuje stejné publikované články jako původní filtry `?kat=` a `?tag=`, ale má vlastní nadpis, popis nad výpisem článků a canonical/SEO metadata z vyplněných polí. Staré query odkazy zůstávají funkční kvůli starším sdíleným odkazům a kombinovaným filtrům. Sitemap do XML přidá jen ty kategorie a štítky, které mají alespoň jeden veřejně publikovaný článek.

Když změníte slug kategorie nebo štítku, Kora CMS automaticky uloží trvalé `301` přesměrování ze staré čisté URL na novou. Stejně se chrání publikované články při změně slugu nebo přesunu do jiného blogu a aktivní série při změně slugu. Vzniklé redirecty jsou uložené ve společné správě **Přesměrování (301/302)** a počítají přístupy stejně jako ručně založené redirecty.

### Stránky a odkazy blogu

Každý blog může mít vlastní horní navigaci nad výpisem článků. Do stejného pořadí lze přidat statické stránky blogu i externí nebo interní odkazy. Odkaz má název, cílovou adresu, volitelný přístupný popis pro čtečky obrazovky, přepínač zobrazení a volbu otevření v novém okně. Přístupný popis se ve veřejném výstupu přidává jako skrytý text za viditelný název odkazu, takže čtečka nehlásí jiný název než ten, který je vidět na stránce. Pokud se odkaz otevírá v novém okně, veřejný výstup automaticky přidá bezpečné atributy `target="_blank"` a `rel="noopener noreferrer"` a stejným skrytým textem oznámí otevření v novém okně.

Statická stránka přiřazená k blogu má veřejnou adresu `/{blog-slug}/stranka/{page-slug}`. Slug tak musí být jedinečný jen v daném blogu; stejný slug lze použít v jiném blogu, protože výsledná URL je jiná. Globální statické stránky mimo blog zůstávají unikátní mezi globálními stránkami.

Globální hlavní navigace v **Navigace webu** používá stejný model pro odkazy napříč celým webem. Blogové odkazy jsou ale oddělené od globální navigace a řadí se jen v kontextu konkrétního blogu.

**Změna pořadí:** otevřete Navigaci webu nebo pořadí stránek konkrétního blogu. Tlačítka Nahoru a Dolů posouvají položku o jednu pozici. Bez JavaScriptu se po každém přesunu načte náhled. S JavaScriptem lze použít také Ctrl se šipkou nahoru či dolů, když je fokus na ovládacím prvku položky, nebo přetahování myší. Po posledním přesunu zvolte **Uložit pořadí**. Před odchodem do editoru odkazu nejprve uložte pořadí.

První otevření hlavní navigace respektuje i původní řazení stránek před moduly. Staré odkazy na pozice modulů vedou sem. Skryté položky jsou v editoru kvůli své budoucí pozici, na webu se neukážou. Při změně seznamu v jiné kartě zkontrolujte aktuální pořadí a opakujte přesun. Neúplný seznam se neuloží.

**Úpravy odkazu:** název a popis mají nejvýše 255 znaků, adresa 1 000 znaků. Po chybě opravte označené pole. Při konfliktu se v jiném okně změnila uložená data. Znovu otevřete aktuální odkaz z přehledu a porovnejte jej s rozepsanými hodnotami. Smazání se nabízí jen u načtených uložených údajů, nikoli u chybně vyplněného formuláře.

Trvalé smazání odkazu otevřete přes jeho editaci. Kontrolní blok ukáže název, cílovou adresu, stav a dopad na příslušné pořadí a vyžaduje samostatné potvrzení; bez něj server akci odmítne a zobrazí chybu přímo u checkboxu. Globální endpoint nemůže odstranit odkaz blogu ani blogový endpoint globální odkaz. Potvrzené smazání proběhne transakčně, uklidí `nav_order_unified` nebo znovu očísluje pořadí konkrétního blogu a oznámí výsledek textovým PRG stavem.

V přehledech `Statické stránky` a `Články` se pro převod obsahu dál zobrazuje šipka jako vizuální vodítko, ale pro čtečky obrazovky je nově skrytá. Asistivní technologie tak hlásí jen samotnou akci `Článek` nebo `Stránka`, ne dekorativní symbol před ní.

### Fronta ke schválení

Na nástěnce zvolte v části **Co potřebuje pozornost** příslušný seznam, nebo otevřete **Ke schválení**. Počty v hlavičce, na nástěnce i ve frontě vycházejí ze zapnutých modulů a vašich oprávnění. Přehled **Vše** ukazuje první stranu každé dostupné části. Další strany se otevírají v dané části po 20 záznamech.

- **Obsah webu:** nejnověji vytvořené položky jsou první. Odkaz v rychlém přehledu vybere jen jeden typ, například fotografie nebo epizody. Položky alba či pořadu v koši se nenabízejí. U receptů otevře **Zkontrolovat a zveřejnit** editor, kde ověříte údaje a uložíte stav publikace.
- **Komentáře:** před rozhodnutím lze přečíst celý text a otevřít článek v novém okně. Pokud mezitím jiný moderátor změnil stav, jednotlivá akce ho nepřepíše. Zkontrolujte aktuální seznam.
- **Rezervace:** nejbližší termíny jsou první. Odkaz **Zkontrolovat a rozhodnout** otevře detail, kde si přečtete údaje a potvrdíte schválení či zamítnutí. Volba **Zpět do fronty ke schválení** zachová původní filtr i stránku.

### Historie revizí

V editoru otevřete **Historii revizí** (u některých modulů **Historii změn**). Najdete zde změny jednotlivých polí, nikoli souhrnné verze celého záznamu. Když současně upravíte název a text článku, uvidíte dvě změny. Přehled řadí nejnovější změny nahoru a zobrazuje jich dvacet na stránce. Odkaz **Starší změny** vede dál do historie.

- Krátké hodnoty můžete přečíst přímo v seznamu. U dlouhých se místo zkrácené ukázky zobrazí počty znaků před úpravou a po ní.
- **Porovnat celé hodnoty** otevře obě znění včetně případných HTML značek jako text. Nadpisy **Původní hodnota** a **Nová hodnota** lze procházet čtečkou. Odkazy nad nimi vedou na začátek změněného úseku. Zvýraznění sahá od prvního do posledního rozdílu, takže mezi více úpravami může zahrnout i shodná slova.
- **Zpět na přehled změn** vrátí na původní stránku ke konkrétní změně. Historie slouží ke čtení, nikoli k automatickému přepsání záznamu. Pokud je záznam v Koši, nevede z historie odkaz do jeho editoru.

Účet bez vyplněného jména poznáte podle čísla místo e-mailové adresy. Přístup k porovnání vyžaduje stejná oprávnění jako zobrazení historie daného záznamu. Pokud načtení selže, zobrazí se možnost zkusit to znovu, nikoli zpráva o prázdné historii.

### Převod článku a stránky

Nejdřív uložte úpravy. Převádí se **poslední uložená verze**, nikoli rozepsaný text. Potřebujete zapnutý Blog, oprávnění spravovat sdílený obsah a možnost zapisovat do cílového blogu. U globální stránky je cílem výchozí blog.

1. Spusťte převod ze seznamu nebo editoru. Zkontrolujte název, cílový blog, obě veřejné adresy, stav a termíny zveřejnění. Při shodě slugu se přidá přípona; počítají se i záznamy v Koši.
2. Pokud cílovou adresu zabírá přesměrování, prověřte jej nebo upravte slug zdroje. Převod se zastaví i při prázdném textu budoucího článku nebo příliš dlouhém obsahu stránky včetně perexu. Odkaz na původní záznam vede přímo do editoru.
3. Zaškrtněte potvrzení a odešlete. Kontrola platí 15 minut a pro jediné potvrzení. Pokud se mezitím změní zdroj, výsledná adresa či dopady, CMS nic nepřevede a nabídne nový přehled. Bez oprávnění schvalovat cílový obsah se publikovaný zdroj převede ke schválení, stejně jako skrytá stránka ve stavu publikováno.

**Z článku na stránku:** perex se vloží před text. Komentáře, štítky, série, související články a další článková metadata zůstanou u původního článku. Po zveřejnění se stránka zobrazí mezi stránkami blogu, nikoli v hlavní nabídce webu.

**Ze stránky na článek:** autorem se stane přihlášený uživatel. Nový článek bude mít povolené komentáře, ale nezařadí se automaticky do kategorie ani série. Původní stránka zmizí z navigace.

V obou směrech se přenese název, obsah, plánování, interní poznámka a časové údaje. Nový záznam dostane vlastní odkaz na náhled. Původní veřejná adresa se automaticky nepřesměruje, proto zkontrolujte odkazy. Vytvoření cíle a přesun zdroje do Koše se uloží společně. Po úspěchu se otevře editor cíle. Obnovení zdroje z Koše nově vytvořený záznam neodstraní.

### Přesun článků mezi blogy

Z přehledu článků lze nově hromadně přesouvat články mezi blogy. Funkce je dostupná jen tehdy, když má uživatel přístup alespoň do dvou blogů, do kterých smí zapisovat.

Přesun respektuje tato pravidla:

- autor může přesouvat jen své vlastní články
- cílový blog musí patřit mezi blogy, do kterých má aktuální uživatel write přístup
- celý přesun běží v jedné databázové transakci
- po dokončení se uloží revize změny blogu, kategorie i štítků

### Jak fungují kategorie a štítky při přesunu

Nejprve se CMS pokusí použít existující shodu:

- kategorie podle stejného názvu v cílovém blogu
- štítky podle stejného slugu, případně názvu

Jen pokud shoda neexistuje, nabídne převod další možnosti.

Pro správce taxonomií cílového blogu jsou dostupné tři strategie:

- `Bez kategorizace` / `Bez štítků`
- `Vytvořit chybějící kategorie` / `Vytvořit chybějící štítky`
- `Mapovat na existující`

Varianta `Mapovat na existující` zobrazí pro každou chybějící zdrojovou kategorii a každý chybějící zdrojový štítek samostatný výběr. V něm lze rozhodnout:

- použít konkrétní existující kategorii nebo štítek cílového blogu
- nebo položku explicitně zahodit jako `Bez kategorie` / `Bez štítku`

Běžný autor bez práva spravovat taxonomie cílového blogu dostane jen bezpečné varianty `Bez kategorizace` a `Bez štítků`.

Server zároveň ověřuje, že ručně zvolená cílová kategorie nebo štítek opravdu patří do vybraného cílového blogu. Podvržené ID z jiného blogu proto přesun neprojde.

### Veřejný blog index

Lze kombinovat kategorii, štítek, autora, měsíc a hledání. Počty u měsíců odpovídají ostatním podmínkám. Odkazy **Všechny štítky**, **Všechny kategorie** a **Všechny měsíce** ruší vždy jednu podmínku. **Zobrazit celý blog** ruší všechny. Hledaný text může mít nejvýše 200 znaků, procento a podtržítko se hledají doslovně.

Ve vyhledávání celého webu můžete vybrat také **Kategorie blogu**, **Štítek blogu** nebo **Série článků**. Shoda se hledá v názvu a popisu. Prázdné rozcestníky ani neaktivní série se nenabízejí. U epizod podcastu se prohledává i přepis.

Každý blog může mít na svém indexu:

- název a volitelné logo
- krátký popis
- rozšířený intro blok
- přímý odkaz na RSS feed celého blogu; na landing stránce kategorie nebo štítku také vlastní pojmenovaný RSS kanál
- vlastní vyhledávání jen v rámci daného blogu
- archiv po měsících
- filtr podle autora, kategorie a štítků

Pokud je nastavený doporučený článek blogu a návštěvník je na první straně bez filtrů, default šablona ho zobrazí nad výpisem článků jako samostatný blok. Nejprve je vidět nadpis `Doporučený článek`, pod ním název článku jako hlavní odkaz a až potom metadata článku: datum, přibližná doba čtení, počet přečtení a autor.

Na detailu článku může být blok `Související články`. Pokud autor v editoru vybral konkrétní související články, zobrazí se jako první; pokud jich je méně než limit bloku, Kora CMS doplní další položky automaticky. Díky tomu lze u důležitých článků vést čtenáře přesněji, ale běžné články dál fungují bez ruční práce.

Pokud má blog aktivní série s publikovanými články, veřejný index nad výpisem článků nabídne blok `Série článků`. Detail článku potom vedle souvisejících článků ukáže i kontext série, pořadí dílů a odkazy na předchozí nebo další díl.

U delších blogových článků default šablona automaticky vytvoří osnovu `V tomto článku`, pokud veřejně vyrenderovaný obsah obsahuje alespoň dva viditelné nadpisy `h2` nebo `h3`. Nadpisy dostanou stabilní kotvy, ručně zadaná `id` se zachovají a osnova se zobrazí nad samotným obsahem článku jako rychlá navigace pro čtenáře i čtečky obrazovky.

### Veřejní autoři

Veřejný profil autora na `/author/slug-autora` zobrazuje medailonek autora a sekci `Obsah autora`. Ta sdružuje veřejně publikované články a novinky autora podle toho, které moduly jsou zapnuté. Návštěvník může použít filtry `Vše`, `Články` a `Novinky`; neplatný parametr `typ` se bezpečně chová jako `Vše`. Odkaz „Články autora“ zahrnuje všechny blogy. Po změně filtru nebo stránky pokračujete u nadpisu výsledků. Pro veřejný profil je potřeba potvrzený redakční účet, zapnutý profil a platný slug. Odkaz na takový profil se objeví také v mapě webu.

Přehled `/authors/` u každého autora ukazuje souhrn dostupného obsahu, například `3 články, 2 novinky`. Pokud je modul Novinky vypnutý, novinky se nezapočítávají ani nezobrazují. Stránka novinek podporuje filtr `news/index.php?autor=slug-autora`, takže z autorského profilu lze přejít rovnou na novinky konkrétního autora.

### Per-blog RSS

Každý blog má vlastní feed:

- `feed.php?blog=slug-blogu`

Feed respektuje:

- název a metadata blogu
- RSS podtitulek
- počet epizod/položek nastavený pro konkrétní blog
- aktuální slug blogu i staré redirecty

---

## Blog – přehled a termíny vydání

V přehledu článků lze kombinovat text, blog, kategorii a stav. **Naplánované** jsou články s budoucím termínem, **Veřejné** již vyšly a **Po skončení publikace** mají za sebou čas stažení. Tento poslední filtr je přechodný: po zpracování cronem najdete tyto články mezi koncepty. Koncepty a články čekající na schválení mají vlastní filtry. Kategorie patří konkrétnímu blogu: po přepnutí blogu vyberte případnou kategorii znovu.

Na jedné stránce je nejvýše 25 článků. Volba „Vybrat všechny články na této stránce“ nevybere výsledky na jiných stránkách. Hromadnou akci dokončete před přechodem dál. Zkontrolujte souhrn skutečně změněných položek.

U konceptu založeného v lednu a naplánovaného na únor se po vydání veřejně zobrazí únorový termín i před dalším během cronu. Do února patří také v archivu blogu. Obdobně se řídí datum novinek a epizod podcastů. Cron ponechte zapnutý.

## Kontrola veřejných modulů

- **Chat:** dotaz s přidělenou soukromou referencí spravujte jako soukromý i při chybném označení v přenesených datech. Nelze ho připnout ani zveřejnit. Když moderátor skryje vlákno během psaní, návštěvník si může zkopírovat svou odpověď, ale odpověď se neuloží.
- **Vývěska:** při neplatném období vyberte měsíc z nabídky nebo všechna období. Návrat z detailu ponechá filtry a stránku. Pro sdílení dokumentu použijte trvalý veřejný odkaz, nikoli náhled.
- **Podcasty:** ověřte dostupnost přehrávače, přímého odkazu na zvuk a přepisu. Prázdný odstavec ani nedělitelná mezera nejsou textový přepis. Označení přepisu za neprázdný neověřuje jeho věcnou úplnost.

---

## Blog – měsíční archiv

Veřejný přehled blogu vytváří pro měsíce s publikovanými články sekci `Archiv blogu`. Odkazy používají stabilní adresu `/{slug-blogu}/archiv/RRRR/MM`, například `/snd/archiv/2026/07`, mají vlastní canonical URL a neprázdné měsíce se zapisují do sitemap. Starší odkazy s parametrem `?archiv=RRRR-MM` zůstávají funkční; při změně slugu blogu se čistá archivní URL přesměruje na aktuální slug stejně jako ostatní blogové adresy.

### Kolize blogu s katalogem aplikací

Adresa `/aplikace` je vyhrazena pro katalog softwaru. Existující blog se stejným slugem se automaticky nepřejmenuje. Ve správě blogů mu zvolte jiný slug, upravte ručně vložené odkazy a čtenářům nabídněte novou adresu RSS. Nespoléhejte na přesměrování z adresy, kterou už používá katalog. Takový blog přejmenujte také před přenosem na nový web: import konfliktní nový blog ani jeho starou adresu nezaloží.

## Blog RSS feedy

Kora CMS poskytuje globální RSS feed i samostatné feedy jednotlivých blogů. Ve společném odběru se články a novinky řadí podle data vydání od nejnovějších, nejvýše 20 položek z každého modulu. Nepoužité filtry vynechte: prázdný parametr neznamená odběr celého webu.

- Globální feed: `feed.php`
- Feed konkrétního blogu: `feed.php?blog=slug-blogu`
- Blogový feed používá vlastní název, popis a self odkaz.
- V blogovém feedu jsou jen články daného blogu.
- RSS feedy jsou čtecí veřejné endpointy a podporují jen metody `GET` a `HEAD`.

---

## Jídelní a nápojové lístky

### Vyhledání nabídky a výběr lístků

**Pouze dostupné** vyžaduje dostupnou položku a u položky s variantami alespoň jednu dostupnou variantu. Neplatné datum opravte nebo vymažte. Na detailu odkaz **Celý lístek** zruší pouze den, ne ostatní volby. Nabídky jídel a nápojů lze procházet i bez JavaScriptu a vytisknout z prohlížeče.

V archivu můžete kombinovat výraz, den podávání, dietní štítky, vyloučené alergeny a dostupnost. Například při hledání veganského salátu na úterý nestačí úterní nabídka masa a veganský salát ve středu. Jestliže hledaný výraz odpovídá celému lístku, musí i tak alespoň jedna položka splnit zvolené podmínky. Filtry vycházejí z údajů zadaných provozovatelem. Z detailu se vrátíte ke zvolenému výpisu včetně čísla stránky.

V administraci lze lístek najít i podle jeho položek. Hromadný výběr v záhlaví označí pouze řádky příslušné tabulky, celkový počet zahrnuje i výběr ve druhé tabulce. Změníte-li výběr, musíte přesun do koše znovu potvrdit.

### Kontrola poptávek a přenos lístků

- Archivní nabídku lze číst, nikoli objednat. Chcete-li přijímat předobjednávky z připravovaného lístku, povolte příjem poptávek i zadání termínu. Termín musí být v budoucnu, v době platnosti lístku a v době podávání všech vybraných položek. Pro různé dny odešlete samostatné poptávky. Bez volby termínu se čas převzetí nesjednává.
- Změní-li se při vyplňování například cena nebo dostupnost, starý výběr se neuloží. Před dalším odesláním zkontrolujte aktuální nabídku a termín.
- V přehledu poptávek můžete stránkovat po 25 se zachováním filtrů. Odkazy na detail odlišuje pro čtečku referenční kód. Při změně stavu je třeba nové potvrzení. Pokud mezitím stav změnil jiný správce, zkontrolujte nynější stav, než se rozhodnete pro další změnu.
- JSON nepřenáší poptávky ani lístky v koši. Import přidává nové lístky, neaktualizuje existující. Shodnou adresu i s celým obsahem přeskočí, a to i při kolizi s místním košem. Pro stejný typ ponechá místní aktuální lístek. U fotografie ověřte, že se na cílovém webu našlo odpovídající veřejné médium. Soubory se JSONem nepřenášejí.
- Po importu zkontrolujte souhrn. Starší export bez informace o koši nebo lístek s odmítnutou položkou vyžaduje ruční kontrolu: ověřte úplnost sekcí, variant, alergenů, cen, termínů a adresy pro příjem poptávek. Až poté zapněte zveřejnění a případně příjem poptávek. Opakování importu chybějící údaje do existujícího lístku nedoplní.

Modul jídelních a nápojových lístků je vhodný pro restaurace, kavárny, spolkové klubovny i provozy, které potřebují rozlišovat aktuální, připravované a archivní menu.

Při chybě uložení se vrátíte do stejného editoru se zadaným názvem, obsahem, daty, objednávkovými pokyny, způsoby převzetí a stavem běžných checkboxů. Jiný otevřený lístek tento koncept nepřevezme. Neúspěšné označení nového aktuálního lístku nezmění původní aktuální nabídku; změna lístku, historie revizí a případný redirect se ukládají společně.

Přesun do Koše v přehledu vyžaduje checkbox `Potvrzuji přesun tohoto lístku do Koše`. Bez něj server akci odmítne a vysvětlí chybu u konkrétního lístku. Potvrzení je nutné provést znovu, neobnovuje se z konceptu ani po předchozí chybě. Položky a poptávky zůstávají v Koši zachované. Pokud někdo během editace lístek přesune do Koše, uložení se odmítne; formulář ponechá texty k záchraně, ale tlačítko uložení je nedostupné. Obnovu řešte přes Koš, nikoli opakovaným ukládáním staré stránky.

### Co se nastavuje u lístku

Každý lístek může mít:

- typ `Jídelní lístek` nebo `Nápojový lístek`
- název, slug a krátkou poznámku
- plný obsah v HTML editoru
- datum `Platí od` a `Platí do`
- příznak `Použít jako aktuální lístek`
- zveřejnění na webu
- volitelné nezávazné objednávkové poptávky, cílový e-mail a instrukce pro zákazníka
- povolené způsoby převzetí: osobní vyzvednutí, konzumace na místě nebo doručení
- volitelné vyžádání budoucího data a času v objednávkové poptávce

Pokud je u typu označený nový aktuální lístek, předchozí aktuální lístek stejného typu se při uložení automaticky odznačí.

### Strukturované položky lístku

Z přehledu lístků i z editoru konkrétního lístku vede odkaz `Položky lístku`. Tam lze spravovat:

- sekce lístku, například polévky, hlavní jídla nebo nápoje
- den podávání sekce, čas od/do a poznámku k podávání pro denní nabídky
- položky v sekcích
- cenu, měnu a volitelnou poznámku k ceně
- cenové a porční varianty položky, například malou a velkou porci nebo objem 0,3 a 0,5 l
- alergeny podle číselníku 1-14
- dietní štítky, například vegetariánské, veganské, bez lepku, bez laktózy, pikantní nebo alkohol
- volitelné výživové údaje položky: porce, energie v kJ/kcal, bílkoviny, sacharidy, tuky a sůl
- volitelný obrázek z veřejných obrázků knihovny médií a vlastní alt text obrázku
- dostupnost položky a pořadí v sekci

Správa položek nabízí i rychlé bezpečné akce: sekce a položky lze posouvat nahoru/dolů, položku lze duplikovat a vybrané položky lze hromadně označit jako dostupné nebo nedostupné.

Obrázek přiřazený položce je v knihovně médií evidovaný jako použitý, včetně neveřejného nebo archivovaného lístku. Před smazáním či převedením média na soukromé je nejprve odpojte nebo nahraďte v položce; akce „smazat nepoužitá“ jej sama neodstraní.

### Cenové a porční varianty

Z řádku konkrétní položky otevřete odkaz `Varianty`. Každá varianta má vlastní název, volitelnou porci nebo objem, cenu, měnu, poznámku, dostupnost a pořadí. Pokud položka nemá žádnou variantu, používá svoji základní cenu a porci. Jakmile varianty přidáte, veřejný lístek, JSON-LD i objednávková poptávka používají jejich údaje místo základní ceny položky.

Varianty lze ovládat pouze klávesnicí a řadit tlačítky `Nahoru` a `Dolů`. Při duplikaci položky se zkopírují také její varianty. Smazání varianty vyžaduje kontrolu dopadu; starší objednávkové poptávky si ponechají snapshot původního názvu, porce a ceny.

Pokud lístek žádné strukturované položky nemá, veřejný web dál použije původní HTML obsah lístku. Pokud má lístek strukturované položky i HTML obsah, položky se zobrazí jako hlavní menu a HTML obsah jako doplňkové poznámky k lístku. Alergeny, dietní štítky a nedostupnost se zobrazují textově, ne jen barvou. U zobrazených strukturovaných položek se doplní také alergenová legenda, aby návštěvník nemusel význam čísel hádat.

### Denní nabídky a nutriční údaje

Denní nabídka se nastavuje u sekce lístku, ne u každé položky zvlášť. Pokud má sekce vyplněné datum podávání, veřejný detail lístku nabídne přepínání dnů přes filtr `den=YYYY-MM-DD`; dnešní sekce se zvýrazní jako `Dnešní nabídka`. Archiv při aktivním denním filtru zobrazí jen lístky, které mají odpovídající datovanou strukturovanou sekci.

Výživové údaje jsou volitelné. Nevyplněná pole se veřejně nezobrazí. Pokud jsou u položky zadané, zobrazí se textově v přehledu položky a JSON-LD data detailu lístku doplní `NutritionInformation`, aby informace nebyly závislé jen na vizuálním stylu.

### Veřejné filtry strukturovaných položek

Veřejný index, archiv i detail konkrétního lístku podporují položkové filtry:

- dietní štítky, například `Veganské` nebo `Bez lepku`
- alergeny, které má výpis vynechat
- volbu `Pouze dostupné položky`

Více dietních štítků se vyhodnocuje současně, takže položka musí splnit všechny vybrané štítky. Filtr `Bez alergenu` znamená, že se zobrazí jen položky, které vybrané alergeny neobsahují. Pokud je aktivní položkový filtr, starší HTML-only lístky se v archivu nezobrazují, protože jejich položky nejde bezpečně filtrovat.

### Nezávazné objednávkové poptávky

Objednávkové poptávky jsou volitelné a slouží jako nezávazný kontakt zákazníka, ne jako platební nebo skladový systém. Pokud je u lístku zapnete a lístek je veřejně viditelný, návštěvník se dostane na formulář `food/order.php?slug=...`, vybere dostupné položky nebo jejich varianty, množství a vyplní kontaktní údaje.

U lístku lze nabídnout jeden nebo více způsobů převzetí. Pro doručení formulář vyžaduje adresu; při vyzvednutí nebo konzumaci na místě ji neukládá. Volba `Vyžadovat požadovaný termín` doplní povinné budoucí datum a čas, který provozovatel teprve potvrdí. Server přijme jen možnosti povolené u konkrétního lístku.

Formulář je chráněný CSRF tokenem, honeypotem, captchou a rate-limitem. Uložená poptávka drží snapshot názvu položky, varianty, porce, ceny a měny, takže pozdější změna lístku nepřepíše historický požadavek a návštěvník nemůže podstrčit vlastní cenu. Notifikace se posílá na e-mail objednávek vyplněný u lístku, případně na kontaktní nebo administrační e-mail webu. V administraci je samostatný přehled `Objednávkové poptávky` s filtrem podle stavu a způsobu převzetí a detail se stavy `Nová / Potvrzená / Odmítnutá / Vyřízená / Zrušená`. Detail ukazuje také požadovaný termín, doručovací adresu a přesný snapshot variant. Před změnou detail zobrazí referenční kód, aktuální stav, interní dopad a informaci, že se zákazníkovi automaticky neodesílá e-mail; uložení vyžaduje potvrzovací checkbox. Nepovolený stav nebo chybějící potvrzení vrátí textový alert a field-level chybu bez změny poptávky či auditního logu.

### Jak funguje platnost na webu

- Stránka `Jídelní a nápojový lístek` zobrazuje jen lístky, které jsou zároveň označené jako aktuální a časově právě platí.
- Archiv nově rozlišuje scope:
  - `Platí nyní`
  - `Připravujeme`
  - `Archivní`
  - `Všechny lístky`
- Scope vychází z polí `Platí od / do`.
- Pokud pole platnosti nejsou vyplněná, lístek se bere jako časově neomezený a spadá do scope `Platí nyní`.

### Co je nové v admin workflow

- Přehled lístků nově umí hledání, workflow stav, filtr podle typu i filtr podle časové platnosti.
- Odkaz `Položky lístku` otevře samostatnou správu strukturovaných sekcí, cen, alergenů a dietních štítků.
- Odkaz `Varianty` u položky otevře správu samostatných porcí, objemů, cen, dostupnosti a pořadí.
- Odkaz `Objednávkové poptávky` otevře administraci nezávazných objednávek Food modulu.
- Z detailu i ze seznamu vede odkaz na historii revizí.
- Revize zachycují změny typu, názvu, slugu, popisu, obsahu, platnosti, stavu aktuálnosti i zveřejnění.
- Při změně slugu se automaticky uloží redirect ze staré adresy na novou.

### Veřejný archiv a detail

Veřejný archiv nově podporuje:

- fulltextové hledání
- hledání podle názvů a popisů strukturovaných položek
- filtrování podle typu
- přepínání scope `Platí nyní / Připravujeme / Archivní / Všechny lístky`
- filtrování strukturovaných položek podle dietních štítků, alergenů a dostupnosti
- filtrování podle dne podávání strukturovaných sekcí
- stránkování

Detail lístku nově:

- ukazuje jasný stav `Platí nyní / Připravujeme / Archivní`
- zobrazuje strukturované sekce a položky, pokud jsou vyplněné
- zvýrazňuje dnešní nabídku, zobrazuje čas podávání a volitelné nutriční údaje položek
- zachovává aktivní položkové filtry i při návratu zpět do archivu
- zachovává návrat do původního archivního kontextu
- nabízí odkaz na nezávaznou objednávkovou poptávku, pokud je u lístku povolená
- nabízí akci `Vytisknout`
- vkládá structured data typu `Menu`; u strukturovaných položek doplňuje i `MenuSection`, `MenuItem`, cenu, obrázek z veřejné knihovny médií a nutriční údaje, pokud jsou vyplněné

### Co patří do README a co sem

- [README.md](../README.md) stručně říká, že modul podporuje platnost, strukturované položky, archiv, hledání a revize.
- Tento dokument popisuje konkrétní redakční workflow, chování scope filtrů a pravidla viditelnosti aktuálních lístků.

---

## Recepty

Chybná volba filtru nezobrazí neomezené výsledky. U alergenů závisí výsledek na údajích zadaných autorem. Přepočet porcí se zachová při návratu z nákupního seznamu na recept. Nezmění slovní pokyny ani původní uložený recept. Pokud recept nemá suroviny, nelze jej do seznamu přidat. Skryté recepty se nevypisují; i seznam obsahující pouze takové recepty lze po potvrzení vyprázdnit.

V přehledu **Recepty** lze samostatně najít naplánovaná vydání a recepty skryté kvůli kategorii. Veřejný odkaz se nabízí jen u viditelného receptu. Pokud při úpravě někdo recept odstraní, zkopírujte si rozepsané hodnoty z formuláře. Uložení je v takovém případě zablokované. Datum v konceptu se uchová, ale samo o sobě nezveřejňuje. Adresa `nakupni-seznam` je vyhrazena seznamu.

### Přenos receptů

JSON export vynechá koš včetně ingrediencí a postupu. Při importu se stejný slug kategorie použije jako vazba, místní nastavení se nepřepíše. Shoda adresy receptu znamená přeskočení celého receptu, nikoli doplnění stávajícího. Bez platné kategorie se recept nepřevezme. Účty autorů se nepřenášejí. Odkaz na obrázek vyžaduje odpovídající veřejné médium v obou sadách dat; soubory přeneste zvlášť.

Po importu zkontrolujte souhrn, koncepty, přiřazení obrázků a úplnost přísad, alergenů i postupu. Publikovaný recept bez ingrediencí nebo kroku, s neplatným termínem či ve vypnuté kategorii import nezveřejní. Neznámé alergeny či dietní štítky, chybné vazby a neplatné rozsahy množství vyžadují kontrolu před ručním vydáním. Pořadí i uložená data vytvoření a poslední změny jednotlivých částí se při přenosu zachovají.

Modul **Recepty** je volitelný a po migraci zůstává vypnutý, dokud jej správce nezapne v **Obecných nastaveních → Správa modulů**. Veřejná část potom používá katalog `/recipes`, čisté adresy kategorií `/recipes/kategorie/{slug}` a detail `/recipes/{slug}`.

### Kategorie receptů

Správa kategorií obsahuje praktické výchozí položky, například `Předkrmy`, `Polévky`, `Hlavní jídla`, `Dezerty`, `Saláty`, `Přílohy`, `Pečivo`, `Nápoje` a `Snídaně a svačiny`. Každá kategorie může mít:

- název a automaticky nebo ručně zadaný unikátní slug,
- veřejný popis,
- `meta title` a `meta description`,
- pořadí,
- aktivní nebo neaktivní stav.

Aktivní kategorii s publikovanými recepty nelze deaktivovat. Nejdřív recepty přesuňte do jiné kategorie nebo je převeďte na koncept; veřejné katalogy, hledání, content picker a sitemapa tím nemohou omylem ukázat recept z neaktivní kategorie.

### Založení a publikace receptu

Správa receptu je rozdělená do dvou kroků, aby dlouhý formulář zůstal přehledný:

1. Uložte základní údaje. Nový recept vždy vznikne jako koncept.
2. Otevřete `Ingredience a postup`, vytvořte skupiny ingrediencí a doplňte řazené kroky.

Základní údaje zahrnují kategorii, název, slug, krátké shrnutí, poznámky, počet porcí, čas přípravy, čas tepelné úpravy, náročnost, dietní vlastnosti, alergeny, volitelnou energii na porci, hlavní obrázek, alt text, zdroj a SEO metadata. Vyplňujte jen ověřené hodnoty. Kora CMS neodhaduje čas, porce, kalorie, množství ani alergeny.

Publikovaný stav lze uložit jen tehdy, když má recept aktivní kategorii, alespoň jednu ingredienci a alespoň jeden krok. Naplánovaný čas v budoucnosti recept do té doby nezpřístupní. Změna slugu veřejného receptu uloží trvalý redirect ze staré adresy na nový canonical tvar.

### Ingredience a postup

Ingredience lze členit do skupin, například `Těsto`, `Náplň` nebo `Na dokončení`. Každá ingredience má název, jednotku, poznámku a příznak `Volitelné`. Množství lze zadat dvěma způsoby:

- `Přesné množství od` a volitelné `do` slouží pro číselnou hodnotu nebo rozsah, který lze bezpečně přepočítat podle porcí.
- `Slovní množství` slouží pro údaje jako `podle chuti`, `1/2` nebo `jeden svazek`; veřejný přepočet tento text nikdy nemění.

Přesné a slovní množství nelze u jedné ingredience kombinovat. Modul nepřevádí jednotky, nezaokrouhluje podle domnělých balení a ze staršího volného textu automaticky převede jen jednoznačné celé nebo desetinné číslo.

Každý krok má volitelný krátký nadpis, povinnou instrukci a volitelný veřejný obrázek z knihovny médií s vlastním alt textem. Skupiny, ingredience i kroky se řadí přístupnými tlačítky nahoru a dolů, nikoli ovládáním závislým na myši. Smazání je serverově chráněné CSRF a výslovným potvrzením dopadu.

Před přidáním, úpravou, odstraněním nebo přesunem skupiny, ingredience či kroku CMS automaticky uloží snapshot celé struktury. Odkaz `Historie struktury` umožní vybranou verzi obnovit; před obnovou se znovu uloží současný stav, akce vyžaduje samostatné potvrzení a obrazovka upozorní na případnou souběžnou editaci. Historie je provozní ochrana konkrétní instalace a není součástí JSON exportu.

Záloha a vlastní strukturální změna jsou jedna transakce, včetně obou kroků přesunu pořadí. Pokud zápis selže, CMS vrátí předchozí data a zobrazí chybu se zachovanými hodnotami; stejně chrání založení receptu s výchozí skupinou a uložení základních údajů s revizí. Návratové hodnoty se nepromítnou do editoru jiného receptu otevřeného ve stejné relaci. Publikace kontroluje aktuální ingredience a postup pod zámkem a koš znovu ověřuje stav před odstraněním vazeb, takže mezitím obnovený recept nejde trvale smazat starým požadavkem. Upozornění na souběžnou editaci zůstává důležité: transakce není obecné slučování textových změn dvou správců.

V přehledu receptů lze recept po výslovném potvrzení duplikovat. Kopie dostane unikátní slug, stav konceptu a vlastní kopii skupin, ingrediencí i kroků, takže další úpravy originál neovlivní.

### Veřejný katalog a vložení do obsahu

Veřejný katalog umí hledat podle názvu, popisu, poznámek, kategorie, skupiny i ingredience a filtrovat podle kategorie, náročnosti, více současně platných dietních vlastností, maximálního celkového času a alergenů, které se ve výsledku nesmějí objevit. Recept bez zadaného celkového času se při aktivním časovém limitu nezobrazí. Detail zobrazuje:

- přehled přesně zadaných hodnot,
- textové dietní vlastnosti a alergeny,
- ingredience v logických skupinách,
- číslovaný pracovní postup,
- poznámky a bezpečný externí zdroj,
- Recipe JSON-LD,
- akci `Vytisknout recept`.

Pokud má recept zadaný výchozí počet porcí a alespoň jednu ingredienci s přesným číselným množstvím, detail nabídne formulář `Přepočítat ingredience`. Přepočet přijímá 1 až 100 porcí, u většího receptu až původní počet (nejvýše 10 000), mění jen přesné hodnoty a u každého slovního množství zachová původní text. Při návratu z detailu zůstanou aktivní filtry a stránka katalogu. EPUB obsahuje celý veřejný katalog nebo kategorii bez dalších filtrů.

Do seznamu lze zařadit nejvýše 50 různých receptů. Po dosažení limitu lze upravit stávající recept nebo jeden odebrat. Chybný počet porcí ani nepotvrzené vyprázdnění seznam nezmění.

Tlačítko `Přidat do nákupního seznamu` uloží recept a zvolený počet porcí pouze do session aktuálního prohlížeče. Stránka `/recipes/nakupni-seznam` seskupuje ingredience podle receptů, dovolí upravit porce, jednotlivé řádky odškrtávat, recept odstranit nebo seznam vymazat a nabízí tisk. Ingredience různých receptů se záměrně neslučují a jednotky se nepřevádějí, aby CMS nevytvářel nepřesné součty. Seznam používá `no-store`/`noindex` a neukládá osobní údaje do databáze.

Recept lze vložit do jiného podporovaného obsahu přes content picker nebo shortcode `[recipe]slug-receptu[/recipe]`. Nabízí se pouze skutečně veřejný recept z aktivní kategorie.

### Kuchařka EPUB

Odkaz `Stáhnout kuchařku EPUB` vytvoří z aktuálně veřejných receptů textově zaměřený EPUB 3. Celá kuchařka používá `/recipes/kucharka.epub`; kategoriová varianta `/recipes/kucharka/{slug}.epub`. Export vyžaduje PHP rozšíření `zip`, které patří mezi požadavky Kora CMS.

EPUB deklaruje češtinu, obsahuje navigaci na kategorie i jednotlivé recepty, sémantické nadpisy, seznamy ingrediencí, číslovaný postup a přístupnostní metadata. Obrázky se do exportu nevkládají, takže kuchařka nezávisí na vzdálených souborech ani na vizuální informaci. Výsledek je potřeba před vydáním konkrétní kuchařky ručně projít v používaných EPUB čtečkách; jejich podpora metadat se liší.

Veřejný tisk lze uložit jako PDF funkcí prohlížeče, ale takový soubor Kora CMS bez samostatné kontroly neoznačuje za přístupné tagované PDF.

### Export, import a accessibility

Hlavní JSON export přenáší kategorie, recepty, skupiny, přesná i slovní množství ingrediencí a kroky, ale ne provozní historii struktury, session nákupní seznam ani statistiky. Import mapuje vazby podle skutečně vytvořených cílových ID a starší export bez Receptů nebo bez přesných číselných množství zůstává kompatibilní.

Modulová příloha [accessibility/modules/recipes.md](accessibility/modules/recipes.md) rozlišuje odpovědnost CMS a správce obsahu, automatizované důkazy i ruční scénáře pro klávesnici, NVDA, zoom, mobilní šířku a EPUB čtečky.

---

## Galerie

Při procházení podalb a fotografií se můžete přes nadřazené album vrátit na původní stránku i k původnímu hledání. Filtr rodičovského alba se na obsah podalba nepřenáší. Pokud fotografie už hledání neodpovídá, lze se vrátit k původním výsledkům nebo pokračovat celým albem. V detailu snímku je pod volbou **Ruční kopírování odkazu** adresa bez vyhledávacích údajů.

**Návrat k výsledkům.** Hledání alb a hledání snímků uvnitř alba mají vlastní dotaz a stránkování. Znakům `%` a `_` se nepřisuzuje zvláštní význam. Z detailu se vrátíte na odpovídající stránku alba. Odkaz „Celé album“ zruší jen hledání fotografií.

**Úpravy alba.** Při chybě zkontrolujte označené pole. Obálkou může být jen dostupná fotografie upravovaného alba. Pokud mezitím někdo album změnil, rozepsané hodnoty zůstanou čitelné. Poznamenejte si vlastní úpravy, zvolte „Načíst aktuální údaje“ a porovnejte je s novější verzí. Stará karta změny nepřepíše.

**Přenos galerie.** JSON přenáší údaje a stav zveřejnění, ne soubory ani koš. Při kolizi čísla nebo adresy alba se přeskočí celá dotčená větev. Shodný název souboru se nepoužije pro další fotografii. Chybí-li přenesená obálka, album použije automatický náhled. Po importu zkontrolujte souhrn, přeneste odpovídající soubory bez přepisování místních obrázků a ověřte viditelnost alb i fotografií. U starších exportů bez stavu zveřejnění obsah zůstane skrytý. Zveřejněte jen zkontrolované položky, starý export mohl zahrnovat i koš.

### Jak projít výsledky a změnit pořadí

Na webu se předchozí a další fotografie i okolní snímky vybírají ze stejného hledání. Návrat do alba otevře stránku s právě prohlíženou fotografií. Pokud se veřejný snímek po úpravě už neshoduje s dotazem ve starém odkazu, detail to vysvětlí a nabídne procházení celého alba. Pro zobrazení odkazu na licenci stačí vyplnit její adresu.

V administraci je na stránce nejvýše 25 fotografií. Hromadný výběr se týká jen zobrazené stránky. Chcete-li použít **Nahoru** nebo **Dolů**, přejděte na úplný seznam alba bez filtrů seřazený podle pořadí. Poslední snímek na stránce můžete přesunout i na začátek další stránky a naopak. Po přesunu odkaz míří na nový řádek fotografie.

Editor si pamatuje výběr a stránku přehledu. Do **Pořadí** zadejte celé číslo od nuly. Změnil-li mezitím fotografii někdo jiný, editor místo přepsání zobrazí aktuální údaje. Porovnejte je a potřebnou úpravu zadejte znovu. Pokud se při přesunu změnila sousední fotografie, zkontrolujte aktuální seznam a teprve poté přesun zopakujte.

Pokud má prohlížeč koncept ke stejné verzi snímku, lze ho obnovit. U jiné nebo neznámé verze zvolte **Zobrazit starší texty**. Do pole pouze pro čtení se vypíší původní texty k porovnání a zkopírování. Pořadí ani zveřejnění se z takového konceptu nepřenesou.

Při nahrání více fotografií se každý soubor zpracovává samostatně. Pokud uspěje jen část dávky, zkontrolujte počet uložených fotografií a názvy neuložených souborů u výběru fotografií. Opravte a vyberte znovu **jen neuložené soubory**, jinak vzniknou kopie. Nezdaří-li se vytvoření miniatury, snímek se neuloží.

### Jak dočasně skrýt celou větev

U nadřazeného alba zrušte volbu **Publikováno**. Fotografie a podalba zůstanou v administraci, jejich vlastní nastavení se nezmění. V přehledu je najdete mezi skrytými. Text „Skryto kvůli nadřazenému albu“ nebo „Skryto kvůli albu“ odlišuje tuto situaci od vlastního skrytí položky. Veřejný odkaz se v takovém případě nenabízí.

Po opětovném zveřejnění rodiče se vrátí jen položky, které samy splňují podmínky zveřejnění a mají veřejnou celou cestu k hlavnímu albu. Čekající, smazané a jednotlivě skryté fotografie se tím nezveřejní. Chybějící nebo zacyklená návaznost se nepovažuje za veřejnou.

Veřejný web kontroluje i přímou adresu fotografie, originál a miniaturu. Prohlížeč má před dalším použitím nové odpovědi ověřit její platnost. Náhled správce není veřejný. Dostupnost ověřujte také v anonymním okně. Dříve stažené kopie a staré odpovědi v mezipaměti nelze takto zpětně odstranit.

V nastavení widgetu **Galerie** najdete u neveřejného alba poznámku „neveřejné“ nebo „v Koši“. Pokud původní album už neexistuje, zvolte jiné album. Dokud zůstane vybrané nedostupné album, widget se nezobrazí. Pro výběr napříč alby zvolte výslovně **Všechny veřejné fotografie**.

**Alternativní text** popište podle obsahu fotografie, ne podle názvu souboru. Využije ho i widget, galerie vložená do článku a výběr fotografie v editoru. Při vložení samostatného obrázku zkontrolujte popis v kontextu článku. Pozdější změna v Galerii nepřepisuje již vložené HTML.

### Co se nastavuje u alba

Každé album může mít:

- název, slug a popis
- volitelné nadřazené album
- náhledovou fotografii alba
- zveřejnění na webu
- výchozí kredit a licenci pro nově nahrané fotografie

Formulář alba nově obsahuje i odkaz na historii revizí.

### Co se nastavuje u fotografie

Každá fotografie může mít:

- titulek
- slug
- alt text, popisek a delší popis
- kredit autora, licenci, datum a místo pořízení
- pořadí v albu
- zveřejnění na webu

Fotografie lze rychle přesouvat i přímo v přehledu alba pomocí tlačítek `Nahoru` a `Dolů`, bez nutnosti ručně přepisovat pořadí.

Přehled fotografií obsahuje filtr `Chybí alt text`, který pomáhá dohledat snímky s neúplnými popisnými metadaty. Výchozí kredit a licence z alba se použijí jen při novém uploadu; existující fotografie se tím zpětně nepřepisují.

### Veřejná viditelnost a bezpečnost

- Veřejné stránky alba i fotografie nově zobrazují jen publikovaná alba a publikované fotografie.
- Skrytá alba a skryté fotografie se nevracejí ani ve vyhledávání a nejsou ani v sitemapě.
- Obrázky se nově zobrazují přes serverový endpoint `gallery/image.php`, takže veřejný HTML výstup už neodkazuje přímo do `/uploads/gallery/`.
- Přímý přístup do `/uploads/gallery/` je zablokovaný na úrovni serveru.
- Hromadné nahrávání fotografií používá sdílenou upload validaci pro stav uploadu, velikost, MIME typ a finální uložení souboru.
- Reference souboru musí být jednoduchý název JPEG, PNG, GIF nebo WebP; veřejné čtení, ZIP export a hromadné mazání kontrolují i skutečné umístění souboru a odmítají symlinky. Chybějící miniatura může použít pouze bezpečný originál.

Při JSON importu se fotografie s neplatným názvem souboru přeskočí a výsledek uvede jejich počet. Běžné názvy z dřívějšího exportu se nemění a import dál nepřenáší samotné obrazové soubory. Starší vadná reference již uložená v databázi nezpřístupní ani nesmaže soubor mimo galerii; metadata je potřeba opravit nebo fotografii znovu nahrát. ZIP export neplatné či chybějící zdroje vynechá a zapíše varování do logu.

Názvy alb v ZIPu jsou bezpečné části relativní cesty: česká diakritika zůstává, lomítka, řídicí znaky a nebezpečné názvy jako `..` se normalizují. Tato úprava mění jen pojmenování uvnitř archivu, ne název alba v CMS ani veřejnou URL. Review výběru a nové potvrzení exportu/mazání zůstávají povinné.

To znamená, že „skryté“ už neznamená jen „není v přehledu“, ale skutečně se neukazuje ani přes detail, vyhledávání a běžné veřejné odkazy.

### Veřejný výpis a detail

Veřejná galerie nově podporuje:

- hledání v přehledu alb
- hledání uvnitř konkrétního alba
- stránkování přehledu i alba
- zachování filtračního kontextu při návratu z detailu fotografie
- související fotografie v detailu
- sekci `Informace o fotografii` s datem, místem, kreditem a licencí, pokud jsou vyplněné
- akci `Kopírovat odkaz`
- structured data `ImageGallery` a `ImageObject`

Veřejný obrázek používá alt text v pořadí: ručně vyplněný alt text, potom popisek nebo titulek a nakonec bezpečný název fotografie. Metadata fotografie se ukládají i do exportu/importu CMS, takže se při přenosu obsahu neztratí.

### Revize a změny slugů

- Změny alba i fotografie se zapisují do historie revizí.
- Pokud se změní slug alba nebo fotografie, stará veřejná adresa se uloží jako redirect na nový canonical tvar.

### Co patří do README a co sem

- [README.md](../README.md) stručně říká, že galerie podporuje detailová URL, hledání, stránkování, revize, fotografická metadata a bezpečný media endpoint.
- Tento dokument popisuje konkrétní workflow galerie, pravidla veřejné viditelnosti, práci s pořadím fotografií, popisná/licenční metadata a bezpečnostní model doručování obrázků.

---

## Chat

**Potvrzení soukromého dotazu:** návštěvník si má poznamenat referenční kód, ne adresu stránky. Ve stejné relaci prohlížeče lze potvrzení obnovit deset minut od odeslání (nejvýše pět posledních dotazů). V jiné relaci odkaz kód neukáže. Odkaz zpět z veřejného vlákna zachová hledání, řazení a stránku. Vypnutí tématu odstraní jeho veřejný odkaz, nikoli schválené zprávy. Chcete-li skrýt i zprávu, změňte její viditelnost.

**Správa témat Chatu a Kontaktu:** pokud někdo téma mezitím změnil nebo odstranil, starý formulář změnu neuloží ani téma nesmaže. Při úpravě si ponechte vlastní rozepsané hodnoty, otevřete aktuální seznam v další kartě a porovnejte je s novým stavem. Automatický slug včetně číselné přípony se vejde do 150 znaků.

**Přenos JSON:** nové téma dostane místní číslo. Stávající téma se stejným slugem se použije pouze při shodě údajů včetně příjemce u Kontaktu. Zkontrolujte počty přeskočených záznamů. Zprávy bez tématu lze přenést, nejasná vazba se ale nepřiřadí odhadem. Číslo vlákna je součástí veřejné adresy: pokud je obsazené, přeskočí se celé přenášené vlákno včetně odpovědí a historie. Místní správci nezdědí autorství cizích zásahů. Export s chatem může obsahovat soukromé zprávy, chraňte ho stejně jako zálohu webu.

Modul chatu funguje jako moderovaná veřejná nástěnka, ne jako okamžitě publikovaný shoutbox. Každá nová veřejná zpráva nejdřív přijde do administrace a veřejně se zobrazí až po schválení. Nově lze chat členit do témat, připínat důležité schválené zprávy a u veřejných zpráv povolit moderované odpovědi ve vlákně.

Stejný formulář umí také soukromý podpůrný dotaz správci. V tom režimu je povinný e-mail pro odpověď, CMS vygeneruje referenční kód ve tvaru `CHT-YYYYMMDD-XXXX` a zpráva se nikdy nezobrazí ve veřejném chatu, v detailu veřejné zprávy ani v sitemapě.

Veřejná zpráva i odpověď se ukládají společně s historií v jedné transakci. Pokud zápis selže, formulář zachová zadané hodnoty a zobrazí textovou chybu; nehlásí přijetí částečně uložené zprávy. Odpověď znovu ověří aktuální veřejnou dostupnost vlákna pod zámkem. Při odmítnutí touto závěrečnou kontrolou rozepsaná odpověď zůstane čitelná, ale odesílání se zakáže a původní obsah vlákna se nezobrazí. Již nedostupný detail při počátečním načtení dál vrací 404. Nová odpověď aktualizuje aktivitu vlákna, takže jej retenční úklid nepovažuje za staré neaktivní. Cron před smazáním znovu ověří stav `Vyřízené` a datum poslední aktivity; nedávno aktivní nebo znovu otevřená zpráva zůstane zachovaná.

### Co se zobrazuje veřejně

Veřejný chat ukazuje jen:

- jméno autora
- datum odeslání
- text zprávy
- případné téma
- stav připnutí u důležitých zpráv
- odkaz na detail veřejného vlákna

E-mailová adresa zůstává jen pro administraci a veřejně se nikdy nezobrazuje. Pole `web` už veřejný formulář vůbec nenabízí.

### Témata a veřejná vlákna

V administraci je u chatu odkaz **Témata chatu**. U každého tématu lze nastavit:

- název a slug
- krátký popis pro veřejnou stránku tématu
- aktivní/vypnutý stav
- pořadí ve veřejné navigaci témat

Aktivní téma má čistou veřejnou adresu `/chat/tema/{slug}`. Bez témat se chat chová jako dříve a všechny veřejné zprávy se zobrazují v jednom proudu.

Každá schválená veřejná zpráva má detail `/chat/zprava/{id}`. Návštěvník na něm vidí zprávu a schválené odpovědi; nová odpověď se po odeslání uloží jako `Ke schválení` a veřejně se zobrazí až po ruční moderaci.

### Jak funguje moderace

Typ zprávy volí návštěvník a správce ho nemění. Soukromý dotaz vyžaduje e-mail, je vždy skrytý a nelze ho připnout. U veřejné zprávy je e-mail volitelný. Při chybě zkontrolujte souhrn nad formulářem a označená pole. Po zrušení tématu vyberte jiné nebo pokračujte bez tématu.

Nová veřejná zpráva se po odeslání uloží jako:

- inbox stav `Nové`
- veřejná viditelnost `Ke schválení`

Teprve po ručním schválení se objeví na veřejném webu. Administrace umí zprávu i znovu skrýt, aniž by se ztratila z interní historie.

### Veřejný formulář a ochrana proti spamu

Formulář chatu používá:

- CSRF ochranu
- rate limiting
- honeypot pole
- CAPTCHA
- zákaz vkládání URL do textu zprávy

To znamená, že veřejný chat je použitelnější i na ostrém webu a neukazuje spam nebo odkazy hned po odeslání.

### Inbox workflow v administraci

Přehled chat zpráv nově umí:

- fulltextové hledání
- stránkování
- filtr podle inbox stavu `Nové / Přečtené / Vyřízené / Všechny`
- filtr podle veřejné viditelnosti `Ke schválení / Zveřejněné / Skryté / Vše`
- filtr podle typu `Veřejná zpráva / Soukromý dotaz`
- filtr podle tématu
- filtr jen na připnuté zprávy
- filtr na zprávy s odpověďmi ke schválení
- hromadné akce `Schválit`, `Skrýt`, `Označit jako přečtené`, `Označit jako vyřízené`, `Smazat`

Detail zprávy přidává:

- interní poznámku
- historii změn
- rychlé workflow akce
- typ zprávy a případný referenční kód
- téma zprávy
- připnutí veřejné zprávy včetně volitelného času konce
- moderaci odpovědí ve veřejném vlákně
- odpověď odesílateli e-mailem, pokud je k dispozici platná adresa

E-mailová odpověď se odešle až po kontrole příjemce, předmětu a textu a po zaškrtnutí samostatného potvrzení. Bez něj server nezmění metadata odpovědi, historii ani audit log; validační chyba nebo selhání doručení zachová rozepsaný obsah pro opravu a nový kontrolovaný pokus.

Otevření ani obnovení detailu nemění stav. Použijte **Označit jako přečtené**, případně **Označit jako nové**. Přehled na začátku zahrnuje i soukromé dotazy. Výběr se týká aktuální stránky; jednotlivá zaškrtávací pole a tlačítka fungují i bez JavaScriptu. Schvalování a skrývání platí jen pro veřejná vlákna. Skrytím zprávy se ruší její připnutí.

Pokud se mezitím změní vlákno (například přijde odpověď nebo správce odstraní téma), staré potvrzení už nestačí. Při hromadné akci se nezmění ani část výběru. Znovu zkontrolujte aktuální obsah a výběr. Při střetu poznámek porovnejte svůj neuložený návrh s aktuální poznámkou. U e-mailu je nutné nové potvrzení; při nejistém výsledku odeslání nejprve ověřte doručení, neopakujte akci naslepo.

**Aktualizace:** spusťte `migrate.php` a otevřené formuláře po uložení rozepsaného textu obnovte. Revize vlákna je místní provozní údaj. JSON export naopak obsahuje i citlivou korespondenci, adresy a interní poznámky. Uchovávejte ho neveřejně. Import připojí historii jen k nově vloženým zprávám, veřejné odpovědi jen k veřejným vláknům. Shodné ID již existující zprávy není pokynem ke sloučení.

### Automatický úklid přes cron

V nastavení webu lze nově zadat počet dní, po kterých se mají automaticky mazat staré vyřízené chat zprávy. Hodnota `0` znamená, že se automatický úklid nepoužije.

Cleanup provádí `cron.php` a maže jen:

- zprávy se stavem `Vyřízené`
- starší než nastavený limit
- související historii a veřejné odpovědi vlákna

### Co patří do README a co sem

- [README.md](../README.md) stručně říká, že chat je moderovaný, stránkovaný, má témata, veřejná vlákna a podpůrný inbox.
- Tento dokument popisuje konkrétní redakční workflow, veřejnou viditelnost zpráv, témata, připnutí, moderaci odpovědí, soukromé dotazy a automatický cleanup.

---

## Kontakt

Pokud správce během psaní změní název, popis nebo příjemce vybraného tématu, návštěvník zkontroluje novou nabídku a vybere téma znovu. Pokud nabídku nelze načíst, formulář nesměruje zprávu na náhradní adresu. Při chybě zápisu lze text opravit a odeslání zopakovat. Jestliže už návštěvník dostal referenční kód, zpráva je v administraci i při selhání e-mailového upozornění. Nemá ji odesílat podruhé.

Při úpravě tématu zkontrolujte zejména cílovou adresu. Pokud se téma změnilo v jiné kartě, postupujte podle [správy témat Chatu a Kontaktu](#chat). Přenos konfigurace nepřepisuje místní příjemce a nezahrnuje kontaktní zprávy.

Modul Kontakt směruje dotazy podle témat a umožňuje odpovídat přímo z administrace. **Po aktualizaci spusťte `migrate.php`** pro doplnění čísla revize a indexu přehledu. Dříve otevřené formuláře znovu načtěte; neodeslané texty si předtím ponechte stranou.

### Témata dotazů

V administraci kontaktních zpráv je odkaz **Témata kontaktu**. U každého tématu lze nastavit:

- název a slug
- popis, který se zobrazí u veřejného formuláře
- volitelný cílový e-mail
- aktivní stav
- pořadí

Pokud existuje alespoň jedno aktivní téma, veřejný formulář vyžaduje výběr tématu. Notifikace správci se pošle na e-mail tématu; když není vyplněný nebo není platný, použije se globální kontaktní e-mail z nastavení webu.

Zrušíte-li téma během psaní, návštěvník o změně dostane zprávu a může svůj text odeslat po nové volbě, případně bez tématu. Smazání tématu ponechá starším zprávám původní název, ale zruší vazbu a zneplatní dříve otevřené akce nad těmito zprávami. Ve starém odkazu na schránku použijte **Zrušit pouze filtr tématu**. Stav a hledaný text zůstanou zachované.

### Veřejné odeslání

Veřejný formulář dál používá CSRF ochranu, honeypot, rate limiting a captchu. Návštěvník může nově vyplnit i jméno. Po úspěšném odeslání CMS zobrazí referenční kód zprávy ve tvaru `KNT-YYYYMMDD-XXXX`, který se uloží i do administrace.

Bez aktivních témat se výběr tématu nezobrazí. Po přijetí zprávy se otevře potvrzení. Obnovení stránky neopakuje odeslání. Reference není v adrese a potvrzení je dostupné jen ve stejné relaci po dobu deseti minut, nejvýše pro pět posledních odeslání. Další dotaz začněte odkazem **Napsat další zprávu**. Pokud selže pouze e-mailové oznámení správci, je zpráva už uložená a není potřeba ji posílat znovu.

### Přehled a stav zpráv

Hledat lze podle jména, adresy, referenčního kódu, původního názvu tématu, předmětu i textu. Počty u stavů odpovídají hledání a zvolenému tématu. Přepnutí stavu zachová obě podmínky, návrat z detailu i stránku seznamu. Přehled **Všechny** řadí nové zprávy před přečtené a vyřízené, v každé skupině od nejnovější.

Pouhé otevření zprávy ji neoznačí jako přečtenou. Změnu proveďte v řádku, v detailu nebo hromadně. Výběr se týká právě zobrazené stránky (nejvýše 20 zpráv). Po výběru řádků použijte odkaz **Zpět k hromadným akcím**. Jednotlivé řádky lze vybírat i bez JavaScriptu. Se skripty lze vybrat celou stránku a změna výběru zruší předchozí souhlas se smazáním.

Trvalé smazání vyžaduje samostatné potvrzení. Pokud mezitím někdo některou z vybraných zpráv změnil nebo smazal, neprovede se žádná část dávky. Zkontrolujte aktuální seznam a výběr opakujte.

### Odpověď z administrace

V detailu vidíte poslední odeslanou odpověď odděleně od prázdného pole pro novou odpověď. Zkontrolujte příjemce, předmět (jeden řádek, nejvýše 255 znaků) a text. Bez potvrzení server e-mail neodešle. Při chybě nebo konfliktu s novější změnou se vrátí rozepsaný text, nikoli souhlas s odesláním. Před novým pokusem si přečtěte poslední uloženou odpověď, abyste neodpověděli dvakrát.

Po úspěšném předání e-mailu CMS uloží předmět, text, čas a uživatele a změní stav na **Vyřízené**. Uchovává se jen poslední odpověď. Při odmítnutí odeslání zůstává předchozí záznam beze změny. Pokud byl e-mail předán, ale zápis nelze potvrdit, nejprve ověřte odeslání u poskytovatele pošty. Neopakujte ho automaticky. Předání serveru není potvrzením doručení do schránky.

### Import a export

JSON export/import přenáší konfiguraci témat kontaktu, ale nepřenáší samotné kontaktní zprávy. Ty jsou soukromou komunikací návštěvníků a nemají se zbytečně kopírovat mezi instalacemi.

---

## Vývěska / Úřední deska

Vývěska při kontrole příloh, evidence zveřejnění a upozornění používá čas databáze stejně jako její veřejný výpis. Hosting s odlišným pásmem PHP proto nemá kolem půlnoci odmítat právě zveřejněný dokument. Toto sjednocení nemění globální časové pásmo instalace ani publikační data uložená správcem.

Přílohy se stahují pouze přes `board/file.php?id=...`, který kontroluje viditelnost dokumentu; oprávněný správce může stáhnout i neveřejnou přílohu. Přímý přístup do `uploads/board/` je zablokovaný, proto starý přímý odkaz nahraďte odkazem na detail dokumentu nebo download endpoint. Veřejné archivní přílohy dál fungují. Ilustrační obrázky v `uploads/board/images/` zůstávají veřejné, neukládejte tam soukromý obsah. Při nasazení aktualizujte oba `.htaccess`; na Nginx doplňte pravidlo z README. Bez těchto serverových pravidel samotná PHP kontrola nezabrání přímému přístupu.

Názvy příloh a obrázků se kontrolují i při importu a mazání. Cesty, nepovolené přípony a odkazy na soubory mimo úložiště nejsou platnou referencí; chybná reference se nesmí zkrátit na název jiného souboru. JSON import zachová platné starší názvy včetně diakritiky a vypíše počet vynechaných neplatných referencí. Nepřenáší soubory a nemaže hromadně starší data. Používáte-li CDN nebo proxy cache, vyprázdněte při nasazení také její uložené přímé přílohy; již stažené kopie nelze touto opravou odvolat.

Uložení položky a související evidence zveřejnění je atomické. Chyba uploadu nebo zápisu zachová původní data, přílohu i obrázek; editor obnoví zadané texty a běžné checkboxy pouze pro danou položku. Nový lokální soubor je po chybě potřeba vybrat znovu. Neplatné datum/čas plánovaného publikování nebo sejmutí se odmítne s vysvětlením u konkrétního pole, nikoli tiše změní na okamžitou dostupnost.

Odebrání obrázku i přesun položky do Koše vyžadují čerstvé potvrzení ověřené serverem. Souhlas se nikdy neobnovuje z konceptu ani validačního návratu. Koš zachovává přílohu i obrázek pro obnovu; obrázek používaný další položkou nebo kopií včetně Koše se nemaže. Při úspěšném trvalém smazání poslední reference se nepoužité soubory uklidí. Evidence smazání či obnovy se ukládá ve stejné transakci jako změna položky. E-mailové oznámení se odesílá až po uložení; SMTP a databáze nejsou jednou atomickou operací.

Modul vývěsky je určený pro oznámení, dokumenty a další veřejné položky, které se mají zobrazit od určitého data a případně po čase spadnout do archivu.

### Co se nastavuje u položky

Každá položka může mít:

- typ položky
- kategorii
- datum vyvěšení
- datum sejmutí
- krátký perex a plný text
- volitelný obrázek
- kontaktní osobu, telefon a e-mail
- volitelnou přílohu
- připnutí mezi důležité položky
- zveřejnění na webu

Formulář nově zobrazuje i kontextovou nápovědu podle typu položky a odkaz na historii revizí.

### Jak funguje veřejné zobrazení

- Položka se na veřejném webu zobrazí až od data vyvěšení.
- Pokud má datum sejmutí a to už uplynulo, přesune se do archivu.
- Veřejný výpis nově umí hledání, filtr podle kategorie, filtr podle období vyvěšení a přepínání `aktuální / archiv / vše`.
- Veřejný detail archivní položky vrací návštěvníka zpět rovnou do archivního výpisu.
- Detail veřejné položky může zobrazit sekci **Evidence zveřejnění**, kde návštěvník uvidí důležité veřejné události položky: zveřejnění, změnu URL, změnu přílohy, sejmutí, skrytí, smazání nebo obnovu. U přílohy se ukládá i název, velikost a SHA-256 otisk souboru.

### Kategorie vývěsky

Kategorie vývěsky mají vlastní veřejné landing stránky. Ve správě kategorií lze kromě názvu vyplnit slug, popis, `Meta title` a `Meta description`. Když slug necháte prázdný, CMS ho vygeneruje z názvu a pohlídá jeho jedinečnost.

Veřejná adresa kategorie má tvar `/board/kategorie/slug-kategorie`. Zobrazuje stejný typ výpisu jako filtr vývěsky, ale s vlastním nadpisem, popisem, canonical URL a SEO metadaty. Starý filtr přes parametr kategorie zůstává funkční kvůli kompatibilitě.

Když mezitím kategorii upraví jiný správce, starý formulář ji nepřepíše. Rozepsané hodnoty si můžete porovnat s aktuálními v jiné kartě. Při změně adresy se přesměrování uloží společně s kategorií. Konflikt přesměrování vrátí úpravu zpět.

Původní adresa po přejmenování dál vede na stejnou kategorii. Nové kategorii nebo dokumentu proto dejte jiný slug. U nové kategorie můžete pole Slug nechat prázdné: CMS vybere volnou adresu, v případě potřeby s číselnou příponou. Stejnou kontrolu používá i import. Kvůli nové položce není nutné rušit funkční přesměrování.

Před smazáním kategorie zkontrolujte počty dokumentů mimo koš, v koši a dotčených odběrů. Změní-li se jejich vazby, potvrďte nový stav až po kontrole. Dokumenty zůstanou bez kategorie. Po smazání poslední vybrané kategorie odběratel nedostává žádná upozornění; přehled Vývěsky takové odběry počítá samostatně. Odběr všech kategorií se nemění.

Při přenosu JSON se historie připojí jen k nově vloženému dokumentu a bez čísla původního správce. Odkazy pro neveřejný náhled se nepřenášejí. Dokument bez přenesené kategorie zůstane nezařazený. Import nepřidává předvolby k místním odběrům. Nelze-li obnovit celý výběr z nově přidaných kategorií, odběr přeskočí. Zkontrolujte počty v souhrnu importu.

### Odběr vývěsky

Odběr vývěsky je oddělený od běžného newsletteru. Na stránce `/board/subscribe.php` návštěvník vyplní e-mail a zvolí buď jednu či více konkrétních kategorií, nebo všechny včetně budoucích a položek bez kategorie. Bez výběru, při kombinaci obou možností nebo po smazání vybrané kategorie se nic neuloží. Formulář zachová e-mail a platné volby. Návštěvník vyřeší ověřovací otázku, otevře odkaz z e-mailu a zvolí „Potvrdit odběr vývěsky“. Teprve potvrzený odběratel může dostávat upozornění.

**Vlastní motiv:** pokud přepisuje `views/modules/board-subscribe.php`, porovnejte jej s výchozí šablonou. Pro všechny položky přidejte samostatný, předem nezaškrtnutý checkbox `all_categories` s hodnotou `1`, i když zatím nejsou žádné kategorie. Výběr jednotlivých kategorií dál používá `category_ids[]`. Stav obnovte z `$allCategories` a `$selectedCategoryIds`; chybu `$scopeError` přiřaďte ke skupině voleb.

Opakování přihlášení zachová původní potvrzovací odkaz, datum i vybraný rozsah odběru. Již potvrzeného odběratele nevrací do čekajícího stavu. Pro změnu kategorií se návštěvník nejprve přes odkaz v upozornění a tlačítko „Odhlásit odběr vývěsky“ odhlásí a potom se znovu přihlásí. Zápis odběru i jeho kategorií je atomický; při databázové chybě se ukáže chyba se zachovanými údaji. U matematické otázky zadávejte jen celé číslo, nikoli desetinnou hodnotu nebo číslo s připojeným textem.

Upozornění se posílá jen při první veřejné publikaci položky nebo při přechodu položky z neveřejného stavu do veřejného. Běžná editace už veřejné položky e-maily znovu neposílá, aby vývěska odběratele nespamovala.

### Přílohy a přístupová práva

- Veřejně publikovaná položka může nabídnout přílohu ke stažení přes bezpečný serverový endpoint.
- Neveřejné přílohy už nejsou dostupné každému přihlášenému účtu.
- Přístup k neveřejné příloze má jen správce obsahu nebo schvalovatel.
- Nahrání přílohy používá sdílenou upload validaci pro stav uploadu, MIME typ a finální uložení, takže se pravidla ukládání neliší od ostatních modulů.

### Revize a změny slugů

- Úpravy položek se zapisují do historie revizí stejně jako u dalších obsahových modulů.
- Pokud se změní slug položky, stará veřejná adresa se uloží jako redirect na nový canonical tvar.

### Co patří do README a co sem

- [README.md](../README.md) stručně říká, že vývěska podporuje datum vyvěšení, připnutí, filtrování a archiv.
- Tento dokument popisuje konkrétní workflow modulu, veřejné chování a přístupová pravidla příloh.

---

## Ke stažení – katalog verzí a veřejné filtry

U kategorie bez zveřejněných položek se místo odkazu na web zobrazí „Bez veřejných položek“. Po zveřejnění první položky se odkaz nabídne automaticky. V katalogu i u dalších verzí se dostupnost souboru posuzuje odděleně od externího odkazu. Návštěvník tak může použít funkční externí zdroj i při chybějícím souboru. Počty stažení a přechodů nemění datum redakční úpravy.

Z detailu i série se odkazem „Zpět na přehled ke stažení“ vrátíte ke svému hledání, kategorii, typu, platformě, zdroji, doporučení a stránce. Odkazy v kartách čtečka rozliší podle názvu a vyplněného čísla verze.

**Publikace a změny zařazení.** Aktuální může být jen viditelná publikovaná položka. Koncept, skrytí ani čekání na schválení neoznačí novou verzi. Skrytím nebo přesunem aktuální verze do koše její označení zanikne; po obnově ho nastavte znovu. Bez práva schvalovat se při úpravě publikované položky nabídne čekání na schválení. Uložením bude položka do schválení neveřejná. Když mezitím zanikne kategorie nebo série, údaje v editoru zůstanou a formulář vysvětlí, co změnit.

**Mazání a aktualizace.** Počet dotčených položek zahrnuje i koš, jeho podíl se uvádí zvlášť. Změní-li se před potvrzením zařazení, název či slug nebo u série aktuální verze, znovu zkontrolujte přehled a potvrďte smazání. Samotné soubory se nemažou. Po záloze spusťte při aktualizaci obvyklé `migrate.php`. Opraví klíče spravovaných sérií a označení aktuální verze. Pouze při prvním převodu starých textových skupin založí kategorie a série a vybere nejnovější veřejnou verzi v sérii.

**Přenos JSON.** Nové exporty zachovávají stav koše. Dříve publikované záznamy bez informace o smazání a položky bez platného zdroje se uloží jako neveřejné koncepty. Při shodě ID s místní kategorií nebo sérií se závislé záznamy přeskočí, nepřipojí se k ní. Ze starého samotného `series_key` vznikne skrytá série. Zkontrolujte souhrn, zdroje a koncepty před publikací: JSON neobsahuje binární soubory a použitá místní příloha ani náhled se nepřevezmou.

Modul **Ke stažení** už neslouží jen jako jednoduchý seznam souborů. Je připravený i pro katalog dokumentů, aplikací a instalačních balíčků, kde je potřeba držet verze, kompatibilitu a bezpečnější download workflow.

### Kategorie a série

Kategorie ke stažení mají vlastní správu metadat. Kromě názvu lze nastavit slug, popis, `meta title` a `meta description`; veřejná adresa má tvar `/downloads/kategorie/slug-kategorie`. Při změně slugu CMS uloží redirect ze staré adresy na novou a starý filtr `downloads/index.php?kat=ID` zůstává funkční kvůli kompatibilitě.

Série ke stažení slouží pro vydání jedné aplikace, dokumentu nebo balíčku. Správce vytvoří sérii s názvem, slugem, popisem, aktivním stavem a pořadím. Položka se pak v editoru zařadí do série výběrem ze seznamu a může být označená jako `Aktuální verze`; pokud se jako aktuální označí jiná položka stejné série, ostatní se automaticky odznačí. Veřejná stránka série má tvar `/downloads/serie/slug-serie` a zobrazuje jen publikované položky. Starší importy a data se starým textovým `series_key` zůstávají podporované jako fallback, ale nové UI používá primárně spravované série.

Při chybě u názvu, slugu nebo meta title se správa kategorií a sérií nezastaví jen na obecné hlášce. Souhrnný alert ukáže, že je potřeba opravit konkrétní pole, a field-level text poradí doplnění krátkého názvu, použitelný nebo jiný unikátní slug, prázdné slug pole pro automatické vytvoření, případně zkrácení meta title na 160 znaků.

Smazání kategorie nebo série je samostatně potvrzované. Řádkový formulář nejdřív ukáže, kolika položek ke stažení se změna dotkne, u série také kolik položek přijde o označení aktuální verze. Bez potvrzovacího checkboxu server smazání odmítne, položky zůstanou zachované a nezmění se ani audit log.

Validační chyba nebo selhání ukládání zachová rozepsané údaje pouze pro konkrétní editor. Běžné checkboxy se obnoví, potvrzení odebrání souboru či obrázku nikoli: po kontrole je nutné udělit nový souhlas. Vybraný lokální soubor nelze z bezpečnostních důvodů znovu vložit do file inputu za uživatele; případnou nutnost nového výběru formulář vysvětlí. Samostatný přesun do koše také vyžaduje potvrzovací checkbox ověřovaný serverem; přílohy v koši zůstávají pro obnovu.

### Co se nastavuje u položky

Každá položka může mít:

- typ položky
- kategorii
- krátký perex a plný popis
- lokální soubor, externí odkaz nebo obojí zároveň
- domovskou stránku projektu
- verzi a datum vydání
- platformu a licenci
- požadavky a kompatibilitu
- SHA-256 checksum
- spravovanou sérii/verzi pro propojení více vydání stejné aplikace nebo dokumentu
- příznak `Aktuální verze` v rámci vybrané série
- volitelný náhledový obrázek
- příznak `Doporučená položka`
- zveřejnění na webu

Upload souboru není povinný, pokud je vyplněný bezpečný externí odkaz ve tvaru `http://`/`https://` adresy nebo domény bez schématu, kterou CMS uloží jako `https://`. Hodí se to pro software a dokumenty hostované mimo CMS, například na GitHub Releases nebo jiné oficiální stránce projektu. Pokud vyplníte lokální soubor i externí odkaz, veřejný výpis i detail nabídnou obě akce. Veřejné otevření externího zdroje prochází interním read-only endpointem, který cíl vždy načte z databáze a nepřijímá cílovou URL z požadavku.

### Co je nové v admin workflow

- Přehled `Ke stažení` umí hledání i filtry podle stavu, kategorie, typu, zdroje, platformy a doporučených položek.
- Položky bez lokálního souboru se v přehledu označují jako externí zdroj, aby bylo jasné, že nejde o chybu uploadu.
- Správa kategorií nabízí veřejný odkaz, popis a SEO pole.
- Správa sérií/verzí nabízí veřejný odkaz na sérii a základní přehled počtu položek i aktuální verze.
- U detailnějších položek lze otevřít historii revizí stejně jako u dalších obsahových modulů.
- Při změně slugu se stará veřejná adresa uloží jako redirect na nový canonical tvar.
- Přehled ukazuje odděleně počet lokálních stažení a otevření externího zdroje spolu s praktickými metadaty, takže správce nemusí otevírat každou položku zvlášť.

### Veřejný katalog

- Veřejný výpis podporuje hledání a filtry podle kategorie, typu, platformy, zdroje a doporučených položek.
- Odkazy na kategorie vedou primárně na čisté URL `/downloads/kategorie/{slug}`; staré query filtry zůstávají kompatibilní.
- Veřejná stránka série `/downloads/serie/{slug}` zobrazuje vydání v pořadí aktuální verze, datum vydání a novost.
- Výsledky jsou stránkované a řadí se přirozeně: doporučené položky výš, pak novější vydání.
- Detail položky zobrazuje i praktické informace jako verzi, datum vydání, velikost souboru, checksum, požadavky a kompatibilitu.
- Pokud je položka součástí série, detail ukáže další dostupné verze. U starší položky navíc nabídne odkaz na aktuální verzi.

### Přílohy a přístupová práva

- Veřejně viditelné položky lze stahovat přes serverový download endpoint.
- Neveřejné nebo neschválené soubory nestáhne libovolný přihlášený účet.
- Přístup k neveřejným souborům má jen správce obsahu nebo schvalovatel.
- Lokální stažení se započítá až po ověření, že soubor existuje a je čitelný; chybějící soubor čítač nezvýší.
- Otevření externího zdroje se počítá odděleně. Jde o klik a přesměrování z Kora CMS, nikoli o potvrzení dokončeného stažení na vzdáleném webu. Veřejný odkaz používá `nofollow`, aby jej běžné vyhledávací roboty zbytečně neotevíraly; jiné automatizované požadavky však nelze zcela vyloučit.
- Detailní administrační statistiky zobrazují dosavadní lokální stažení, externí otevření a jejich součet u aktuálně zveřejněných položek, odděleně od návštěv detailu položky za zvolené období.
- Lokální soubory ke stažení používají sdílenou upload validaci pro stav uploadu, bezpečnou příponu, finální uložení a automatický výpočet SHA-256 checksumu.

### Co patří do README a co sem

- [README.md](../README.md) jen stručně říká, že modul `Ke stažení` umí katalog verzí, metadata a veřejné filtrování.
- Tento dokument popisuje, jak správce pracuje s položkami, verzemi, revizemi a přístupem k neveřejným souborům.

---

## Appmarket – katalog softwaru a správa verzí

Po přesunu webu ověřte, že soukromé soubory vydání existují, jsou čitelné a mají původní velikost. Veřejný katalog při výběru aktuální verze rozlišuje platformu a kanál. Vydání s nedostupným souborem nenabízí ke stažení. U detailu v podadresáři ověřte i odkazy na další verze.

**Kdy je aplikace na webu?** Uložený stav a počet veřejně dostupných vydání jsou dvě různé informace. Pokud u zveřejněné aplikace chybí odkaz na web, zkontrolujte v její správě dostupnost vydání. Při zveřejňování se podmínky ověřují znovu při zápisu. V případě chyby použijte odkazy v souhrnu nad formulářem. Zůstanou zachované i volby doporučení a snímků. Prázdný slug se doplní z názvu.

**Přenos aplikací.** Import JSON neslouží k doplnění nových verzí místních aplikací. Při shodě adresy nebo identifikátoru balíčku přeskočí aplikaci i její související záznamy. Nové aplikace a vydání se uloží jako koncepty, bez instalačních souborů. Certifikáty budou neaktivní. Vydání bez odpovídajícího certifikátu téže aplikace a shodného otisku zůstane bez vazby. Po importu zkontrolujte počty přeskočených záznamů a nepropojených vydání.

Appmarket nabízí libovolný počet aplikací pro Windows, Linux, macOS, Android a další platformy. Základní ruční publikování nevyžaduje Android SDK, certifikát ani publisher klíč. Licence, podpisy a ověření bezpečnosti souborů jsou odpovědností správce; CMS balíčky neanalyzuje jako antivirus.

### Základní workflow

1. V **Obecných nastaveních → Správa modulů** zapněte `Appmarket`. Po aktualizaci kódu nejdříve zálohujte databázi a spusťte `migrate.php`.
2. Založte aplikaci s názvem a krátkým popisem. Slug se může vygenerovat automaticky. Ikonu a snímky vyberte z veřejných médií; snímky potřebují výstižný alt text.
3. V přehledu použijte **Aktualizovat verzi**. Zadejte číslo verze, platformu, případné požadavky na systém a changelog, vyberte soubor a stabilní/beta kanál.
4. Uložte koncept, nebo jako superadmin zvolte **Zveřejnit**. Zveřejněné vydání současně zpřístupní aplikaci v katalogu.
5. Další **Aktualizovat verzi** vytvoří nové vydání podle posledního. Číslo změňte a přiložte nový soubor; předchozí verze i jejich odkazy zůstanou v historii.
6. **Upravit verzi** v historii opravuje konkrétní ruční vydání: lze změnit číslo, changelog, systémové požadavky i soubor. Bez uploadu zůstane dosavadní soubor. Zveřejněná vydání upravuje jen superadmin. Současnou editaci jiným správcem CMS rozpozná a odmítne přepsat jeho změny.

Stejná verze je povolená pro různé platformy, ne dvakrát v téže platformě jedné aplikace. Číslo může mít tvar `1.2.0` nebo `2026.09-beta`; CMS neodhaduje jeho význam ani nevyžaduje Android versionCode. Veřejné adresy vydání používají stabilní interní pořadí, takže oprava čitelného čísla nerozbije odkaz. Při validaci zůstanou texty ve formuláři; výběr souboru je kvůli pravidlům prohlížeče potřeba opakovat.

Povolené jsou ZIP/7z, EXE/MSI/MSIX/MSIXBUNDLE, RPM/DEB, DMG/PKG, TAR včetně gzip, xz, bzip2, zstd, lzip a lzma variant, TGZ/TXZ/TBZ/TBZ2/TZST, AppImage, Flatpak/Flatpakref, Snap, APK/AAB a RUN/SH. Přesný seznam uvádí upload pole. Soubory se **nikdy nespouštějí ani nerozbalují na hostingu**. Ukládají se do soukromého `KORA_STORAGE_DIR` mimo webroot a stahují jako příloha po kontrole velikosti a SHA-256. Upload omezuje nastavení CMS a nezávisle také PHP či hosting. Součástí zálohy musí být i toto soukromé úložiště.

Historická vydání ponechávají své soubory. Při náhradě jsou soubory neměnné a obsahově adresované; původní soubor se uklidí až po úspěšném zápisu a jen pokud jej nepoužívá žádné jiné vydání. Ukládání i úklid sdílejí soukromý zámek, aby souběžný upload nepřišel o data. Záznam konceptu lze smazat potvrzenou akcí; veřejné vydání lze stáhnout z nabídky.

### Kompatibilita původních Android aktualizací

Volitelné `Android applicationId` je skryté mezi pokročilými nastaveními aplikace. Pro běžný katalog jej nevyplňujte. U existující aplikace s původními Android vydáními jej nelze změnit. Původní APK data a URL zůstávají zachované. Staré update API V1/V2/V3 nikdy nenabídne ruční katalogové vydání; automatické aktualizace původních Android klientů vyžadují původní podepsaný publisher postup níže.

Pouze v této kompatibilní cestě superadmin spravuje podpisové certifikáty a tokeny, ověřuje koncept a publikuje jej přes samostatnou kontrolní obrazovku. Zneplatnění certifikátu stáhne příslušná původní vydání. Ruční katalog nemá tuto závislost.

### Lokální publisher

Publisher je obecný PowerShell skript pro libovolný Android Git projekt a je součástí instalačního ZIPu spolu s podpisovým helperem `tools/appmarket-attest.php`. Vyžaduje lokální PHP s OpenSSL, čistý pracovní strom, produkční release APK a Android SDK nástroje `apkanalyzer` a `apksigner`. Odmítne debug/QA/androidTest, nepodepsané, nezarovnané nebo debug certifikátem podepsané artefakty. Z APK navíc načte seznam nativních ABI a zahrne jej do podepsaného manifestu V3. APK i případný soubor s poznámkami k vydání musí ležet uvnitř ověřovaného repozitáře.

Nejprve mimo zdrojový repozitář aplikace vytvořte samostatný RSA publisher klíč:

```powershell
php .\tools\appmarket-attest.php generate `
    'C:\bezpecne-klice\publisher-private.pem' `
    'C:\bezpecne-klice\publisher-public.pem'
```

V administraci **Publikační tokeny** vložte obsah `publisher-public.pem`. CMS ukáže bearer token pouze jednou. Obě lokální hodnoty pak předejte jen procesními proměnnými:

```powershell
$env:KORA_APPMARKET_TOKEN = 'token-zobrazeny-pri-vytvoreni'
$env:KORA_APPMARKET_SIGNING_KEY = 'C:\bezpecne-klice\publisher-private.pem'
.\tools\appmarket-publish.ps1 `
    -ProjectPath 'C:\cesta\k\android-projektu' `
    -PublishApiUrl 'https://vas-web.cz/api/appmarket/v1/releases' `
    -ReleaseNotesPath 'CHANGELOG.md'
Remove-Item Env:KORA_APPMARKET_TOKEN
Remove-Item Env:KORA_APPMARKET_SIGNING_KEY
```

Publisher odešle APK, přesně podepsaný manifest a poznámky k vydání, ale na serveru vždy vznikne pouze `Koncept`. Hosting bez Android SDK ověří přes PHP OpenSSL, že manifest podepsal klíč svázaný s použitým tokenem, že není starší než 24 hodin a že velikost, SHA-256 i seznam změn odpovídají uploadu. Pokud má server Android SDK, provede navíc vlastní analýzu APK. Přibalený Apache `.htaccess` zachovává Bearer hlavičku i pod FastCGI; u Nginx musí PHP location předávat `fastcgi_param HTTP_AUTHORIZATION $http_authorization`. Publisher nemůže sám schválit certifikát ani vydání zveřejnit. Token je po vytvoření zobrazený jen jednou, v databázi se ukládá pouze jeho hash a správce jej může kdykoli odvolat. Starší tokeny vytvořené před zavedením publisher klíčů je nutné nahradit. Zdrojový Git repozitář může zůstat soukromý; uživatelé získají výsledné APK, nikoli zdrojové kódy.

Pokud hosting nepřijímá přímé API volání nebo chcete vydání přenést ručně, token není na příkazové řádce lokálního publisheru potřeba. Veřejný publisher klíč ale musí být v administraci stále svázaný s aktivním tokenem, aby měl server čím podpis ověřit. Lokálně vytvořte přenosný balíček:

```powershell
$env:KORA_APPMARKET_SIGNING_KEY = 'C:\bezpecne-klice\publisher-private.pem'
.\tools\appmarket-publish.ps1 `
    -ProjectPath 'C:\cesta\k\android-projektu' `
    -ReleaseNotesPath 'CHANGELOG.md' `
    -OutputBundlePath 'C:\vydani\moje-aplikace.kora-app-release.zip' `
    -SkipUpload
Remove-Item Env:KORA_APPMARKET_SIGNING_KEY
```

Balíček obsahuje právě APK, `release.json`, `release.sig` a `release-notes.md`. Přenosný balíček je pozůstatek původního publisher workflow. Nový ruční editor ho neanalyzuje: ZIP uloží jako obyčejný soubor ke stažení. Pro stávající automatické Android aktualizace používejte přímé publikační API s podpisem, nikoli upload tohoto ZIPu v obecném katalogu.

### Update API

Produkční aplikace může anonymně volat:

```text
GET /api/appmarket/v1/update?package_id=cz.example.mojeaplikace&version_code=12
```

Odpověď nevyžaduje účet ani identifikátor zařízení. Vrací stabilní JSON informaci, zda existuje novější zveřejněné vydání, jeho verzi, poznámky, SHA-256 a bezpečnou URL ke stažení. Debug a QA varianty update kontrolu používat nemusí; doporučené je zapojit ji jen do produkční release varianty.

Pro nové produkční klienty je určen kontrakt V2:

```text
GET /api/appmarket/v2/update?package_id=cz.example.mojeaplikace&version_code=12&sdk_int=35
```

V2 vybere pouze vydání kompatibilní s uvedenou verzí Androidu. Vedle základních údajů vrací `update_priority`, `update_required`, `required_below_version_code` a změny oprávnění proti známé aktuální verzi. Klient má povinnou aktualizaci zobrazit jen tehdy, když je `update_required` skutečně `true`; běžné a důležité aktualizace mohou zůstat odmítnutelné podle návrhu konkrétní aplikace. API V1 zůstává zachované pro starší klienty.

Pro nové klienty s beta kanálem, kontrolou ABI nebo postupným nasazením použijte V3:

```text
GET /api/appmarket/v3/update?package_id=cz.example.mojeaplikace&version_code=12&sdk_int=35&channel=stable&abi=arm64-v8a&rollout_bucket=37
```

`channel` může být `stable` nebo `beta`; beta klient smí obdržet stabilní i beta vydání, stabilní klient jen stabilní. `abi` je primární ABI zařízení. `rollout_bucket` je číslo 0–99, které si aplikace náhodně vytvoří při prvním spuštění a uchová je lokálně. Není to hash Android ID, e-mailu ani jiného identifikátoru a server podle něj nedokáže návštěvníka identifikovat. U 25% rolloutu dostanou vydání buckety 0–24. Hodnota rolloutu 0 aktualizaci pozastaví, 100 ji nabídne všem kompatibilním klientům. Vydání bez důvěryhodných ABI metadat se přes V3 nenabídne odhadem. API V1 a V2 zůstávají konzervativní a vracejí jen stabilní vydání se 100% rolloutem.

### Přenos dat a přístupnost

JSON export/import přenáší konfiguraci aplikací, platformu, systémové požadavky, changelogy a metadata souboru, u původních Android vydání i ABI, distribuční kanál, rollout, politiku aktualizací a veřejné fingerprinty certifikátů. Nepřenáší soubory, publikační tokeny, veřejné publisher klíče ani jejich vazby. Importované aplikace a vydání zůstávají koncepty bez souboru; u ručních vydání jej doplníte přes Upravit verzi. Starší exporty bez obecných polí zůstávají kompatibilní s původními Android metadaty.

Veřejný katalog i administrace používají skutečné nadpisy, pojmenované oblasti, tabulkové popisky, field-level chyby a serverově ověřená potvrzení rizikových akcí. Seznam změn podporuje bezpečný Markdown, ale vložené HTML se nevykonává. CMS zajišťuje strukturu a technické popisky, správce obsahu odpovídá za srozumitelný název aplikace, popis, poznámky k vydání a případné odkazy. Podrobný modulový report je v [docs/accessibility/modules/appmarket.md](accessibility/modules/appmarket.md).

---

## Zajímavá místa – bezpečná editace a obrázky

Ve veřejném adresáři se při návratu z detailu zachovají platné filtry a stránka. Neplatnou volbu opravte v označeném poli nebo zrušte filtry. Hledání chápe i znaky `%` a `_` doslova. U neplatných kontaktů detail ponechá čitelný text bez nefunkčního odkazu.

Při validační nebo databázové chybě editor zachová rozepsaný název, slug, popis, kontakty, souřadnice, SEO i stav zveřejnění. Návratové hodnoty patří jen konkrétnímu místu a spotřebují se jednou. Souborový vstup nelze automaticky obnovit: nový obrázek případně vyberte znovu. Pokud někdo místo mezitím přesunul do Koše nebo odstranil, editor nabídne zadané texty k záchraně a vysvětlí, proč je uložení nedostupné; položku potichu nezaloží znovu.

Volba **Potvrzuji odebrání aktuálního obrázku** vyžaduje novou kontrolu náhledu. Toto potvrzení se nikdy neobnovuje po chybě ani ze starého autosave konceptu. Nahraný nový obrázek má přednost před odebráním. Uložení místa, jeho revize a redirectu probíhá v jedné databázové transakci; při chybě zůstane původní obrázek i uložená data zachovaná a nový nepřiřazený upload se uklidí.

Obrázek, který sdílí více míst, se nesmaže, dokud jej potřebuje jiná položka včetně Koše. Poslední reference dovolí úklid originálu i generované WebP varianty. Starší importy se společným základem názvu obrázků se posuzují konzervativně, aby se nesmazala sdílená WebP varianta; nejde o hromadný úklid historických osiřelých souborů. Čtení a mazání nepřijímá cestu místo jednoduchého názvu podporovaného obrázku ani symlink mimo úložiště.

## Události – typy, místa a opakované termíny

Při filtrování podle období se počítá i průnik termínů. Například akce od neděle do úterý patří i do výpisu následujícího týdne. Hledání místa zahrnuje i názvy připojených veřejných míst. Při přechodu na jiný termín téže akce se zachovají filtry pro návrat do výpisu. Pokud u staršího záznamu chybí platný termín, opravte ho v editoru, než návštěvníkům nabídnete kalendářový soubor.

Modul **Události** slouží pro veřejný kalendář akcí. Vedle původního výpisu, detailu a ICS exportu umí spravované typy akcí, napojení na modul Místa a jednorázové vytvoření opakovaných termínů.

Odkaz **Přidat do kalendáře (stáhnout ICS)** rozlišuje i stejně pojmenované termíny. Pozvánka obsahuje veřejný odkaz, poznámku k přístupnosti a adresu veřejného místa, pokud jsou k dispozici. Skrytím místa se nesmaže ruční upřesnění v události. Při opravě soukromé adresy tedy zkontrolujte také toto pole. Změny na webu neupraví již stažený soubor.

### Typy akcí

Typy akcí se spravují v administraci událostí přes odkaz **Typy akcí**. U každého typu lze nastavit název, slug, popis, `meta title`, `meta description`, aktivní stav a pořadí. Veřejná adresa typu má tvar `/events/typ/slug-typu` a zobrazuje jen publikované události daného typu. Starší interní hodnota `event_kind` zůstává kompatibilní fallback pro importy a starší data.

Výchozí typy se doplní při instalaci nebo při prvním přechodu na spravované typy. Opakovaná migrace je znovu nezakládá. V editoru můžete zvolit **Bez přiřazeného typu**. Prázdný výběr se zachová při dalším otevření i při přenosu. Automatické přiřazení podle staršího klíče se při importu použije jen tehdy, když export ještě neobsahuje pole `event_type_id`.

Pokud jiný správce mezitím typ změnil, otevřete aktuální údaje v nové kartě a změny porovnejte. Před smazáním zkontrolujte zvlášť počet přiřazených akcí mimo koš a v koši. Smazáním typu se neruší samotné akce. Když se od zobrazení přehledu změnil typ nebo dotčené akce, je potřeba nová kontrola a nové potvrzení.

### Schvalování a přenos dat

Čas stažení z webu musí následovat po čase zveřejnění. Po chybě opravte označená pole přímo ve formuláři. Bez práva schvalovat lze uložit koncept nebo požádat o schválení. Uložení tím skryje i dosud veřejnou akci, časový plán se nezmění. Schvalující zkontroluje stav **Publikováno**, volbu **Zveřejnit na webu** i oba časy. Oznámení o čekající akci se neopakuje při každém dalším uložení.

Nový JSON export rozlišuje i události v koši. Starší soubory bez údaje `deleted_at` nerozlišovaly smazané a veřejné akce. Import proto u takových řádků s publikovaným stavem a zapnutou viditelností uloží skrytý koncept. Po importu přečtěte souhrn, ověřte obsah, místa, typy a časový plán a teprve poté požadované akce zveřejněte.

Shodné místní číslo není důkazem stejného místa či vlastního typu. Pro obnovení vazeb přenášejte akce s místy i typy; existující řádky se nepřepisují. Výchozí typy se párují podle stálého klíče, opakované termíny dostanou novou společnou skupinu. Souhrn uvádí také nepřenesené vazby, vynechané odkazy na obrázky a neúplné či chybné souřadnice.

### Místo konání

Událost může mít pořád ručně vyplněné textové pole `Místo konání`. Pokud je ale zapnutý modul **Zajímavá místa**, editor události nabídne i spravované místo. Veřejný detail pak zobrazí kartu místa s názvem, adresou, odkazem na detail místa a odkazem do mapy, pokud má místo souřadnice.

Textové místo zůstává vhodné pro doplnění sálu, patra nebo jiné praktické poznámky i v případě, že je vybrané spravované místo.

Dočasné vypnutí modulu Místa při editaci události dříve vybrané místo neodpojí.

### Opakované termíny

Při vytváření nové události lze zvolit opakování: žádné, denně, týdně nebo měsíčně. Nastavuje se interval a počet termínů v rozsahu 2 až 52. CMS při uložení vytvoří skutečné samostatné události s posunutým začátkem i koncem, unikátním slugem a společným `recurrence_group_id`.

Důležité: opakování je jednorázový generátor, ne živé kalendářové pravidlo. Pozdější úprava jednoho termínu se automaticky nepropíše do celé série. Detail opakované události zobrazí sekci **Další termíny této akce** a aktuální termín označí pro čtečky obrazovky přes `aria-current`.

Celá opakovaná série se uloží atomicky. Pokud zápis některého termínu selže, žádný její nový termín nezůstane uložený a editor zachová zadané hodnoty s textovým upozorněním. Opakování posouvá začátek a zachovává původní délku akce; každý měsíční termín vychází z prvního dne série. Pokud stejný den v cílovém měsíci není, použije se jeho poslední den. Po 31. lednu tedy přijde 28. nebo 29. únor a pak 31. březen. Dříve uložené termíny se nepřepočítávají. Náhledový obrázek mohou sdílet kopie nebo jednotlivé termíny: přesun do koše jej nesmaže, odpojení či výměna odstraní soubor jen bez další reference včetně koše. Po trvalém smazání poslední reference se soubor uklidí. Přesun do koše i odpojení obrázku vyžadují čerstvé potvrzení, které se neobnovuje z konceptu.

### Veřejný výstup a SEO

- Detail události nabízí odkaz na stránku typu jen u aktivního typu.
- Výběr **Všechny typy** (`?typ=all`) se liší od stránky konkrétního typu `/events/typ/all`. Formulář tuto výjimku rozliší automaticky. Vlastní typ zahrnuje jen přímo přiřazené akce.
- Landing stránka typu používá vlastní nadpis, popis a SEO metadata, pokud jsou vyplněná.
- Sitemap obsahuje jen aktivní typy akcí, které mají alespoň jednu veřejně publikovanou událost.
- ICS export zůstává kompatibilní se stávajícími URL a u místa používá nejlepší dostupný veřejný popis.

---

## Rezervace – připomínky, kalendář a historie

Odkazy na sousední měsíce uvádějí i rok a vedou zpět na nadpis kalendáře. Při zvětšení se vodorovně posouvá pouze tabulka. V přehledu „Moje rezervace“ je název prostoru záhlavím řádku. Kontrola adresy metodou HEAD nespotřebuje jednorázovou zprávu; starý odkaz na chybu storna nezmění úspěšné vytvoření rezervace na chybové hlášení.

Modul **Rezervace** kromě zdrojů, kategorií, lokalit, veřejného booking flow a storna přes token umí kalendářové `.ics` pozvánky, e-mailové připomínky a provozní historii změn rezervace.

### Dostupnost a správa rozvrhu

- V kalendáři znamená „Po uzávěrce“, že na rezervaci už nezbývá potřebný předstih. „Plno“ označuje vyčerpanou kapacitu. Pro volný rozsah vyberte začátek i konec ve stejném volném intervalu. Krok je 30 minut od otevření, i když se otevírá například v 9:15. Konec se může shodovat se začátkem další rezervace.
- Generátor v editoru zdroje doplní časy pro každý den, ale nesmaže ruční úpravy ani nezmění limit u shodného času. Zavřené dny zůstávají zavřené. Zrušení již přidaného času proveďte samostatným tlačítkem Odebrat.
- U běžné validační chyby se po návratu obnoví hodnoty formuláře. Pokud se mezitím změnila sada blokovaných dnů, zkontrolujte aktuální seznam. Při překročení limitu počtu polí zkraťte rozsah generování, zvyšte délku slotu nebo požádejte poskytovatele o zvýšení PHP `max_input_vars`. Z neúplného požadavku se rozvrh neukládá ani neobnovuje.
- JSON přenáší kategorie, lokality, zdroje včetně nastavení připomínek, otevírací dobu, časy a blokované dny. Nepřenáší rezervace, zákazníky, jejich odkazy ani historii. Kategorie se párují podle názvu, lokality podle názvu a adresy, ne podle čísla ve zdrojové databázi. Při nejednoznačné vazbě, vadném rozvrhu nebo shodném slugu se zdroj přeskočí včetně jeho časů a blokací. Po importu zkontrolujte souhrn, předstih a dostupnost přidaných zdrojů.

### Nastavení zdroje

V editoru zdroje rezervací je část **Připomínky a kalendář**. Správce zde může zapnout kalendářovou pozvánku, připomínky před termínem, určit počet hodin před začátkem rezervace a doplnit vlastní text připomínky. Nastavení platí vždy pro konkrétní zdroj, takže různé provozy mohou mít jiné chování.

Kalendářová pozvánka se přikládá k e-mailu při vytvoření potvrzené rezervace nebo při pozdějším schválení čekající rezervace. Připomínky zpracovává běžný `cron.php`: pošle je jen potvrzeným budoucím rezervacím, jen jednou, a výsledek uloží k rezervaci.

Cron znovu ověří aktuální rezervaci pod zámkem a po dobu odesílání blokuje druhý pokus i souběžné storno stejného termínu. Již dokončené storno připomínku nedostane. Pád mezi přijetím e-mailu SMTP serverem a potvrzením databáze však není atomický: před ručním opakováním ověřte doručení a log. Během pomalého SMTP může administrativa téhož zdroje/rezervace krátce čekat.

### Administrace rezervací

U dlouhého přehledu nabízí stránkování první, poslední a okolní stránky místo odkazu na každou stránku. Čtečka oznámí i celkový počet stran. Odkazy zachovají hledání, zdroj, stav, připomínku i období.

V přehledu rezervací můžete filtrovat zdroj, stav, připomínku i období. Hledání chápe znaky `%` a `_` doslova. Chybný rozsah dat opravte u označeného pole. Filtry se zachovají i na další stránce.

- **Odeslána** a **Odeslání selhalo** popisují výsledek minulého pokusu, i pokud připomínky později vypnete. Po chybě ověřte doručení a provozní log, další běh e-mail sám neopakuje.
- **Čeká** označuje budoucí potvrzený termín se zapnutou připomínkou. **Vypnuto** znamená, že zdroj připomínky neposílá. **Neplánuje se** zahrnuje například nepotvrzený nebo už zahájený termín bez pokusu o odeslání.

#### Potvrzení rezervace a storna

Po vytvoření rezervace návštěvník uvidí, zda je potvrzená, nebo čeká na schválení. Pokud nelze ověřit odeslání e-mailu, řiďte se stavem v přehledu. Rezervaci nezadávejte znovu. Když host nedostal odkaz na storno, pomozte mu po ověření totožnosti přímo ve správě rezervací.

V **Moje rezervace** vyberte správný termín, zaškrtněte **Potvrzuji zrušení** a použijte **Zrušit**. Při stornu z osobního odkazu zkontrolujte údaje, zaškrtněte potvrzení a použijte **Zrušit rezervaci**. Samotné otevření odkazu stav nemění. Storno i vytvoření se ukládají společně se záznamem historie, e-mail se odesílá až poté.

#### Konec termínu a smazání zdroje

Spouštějte `cron.php` pravidelně, například po pěti minutách, se stejným časovým pásmem PHP jako na webu. Po konci termínu cron dokončí potvrzenou rezervaci a zruší neschválenou. Jeden běh zpracuje nejvýše 250 záznamů, další pokračuje. Automatické uzavření neposílá e-mail. Pokud selže zápis historie, ověřte migraci a stav **Provoz webu → Plánované úlohy** a po nápravě nechte cron doběhnout.

Mezi koncem termínu a zápisem cronem už v **Moje rezervace** uvidíte proběhlou nebo zrušenou rezervaci. Přehled správce tento mezistav označí textem, detail ukazuje uložený stav a vysvětluje, co následuje. Starý otevřený formulář nedovolí prošlý termín dodatečně schválit.

Při smazání zdroje zkontrolujte počet otevřených rezervací. Zruší se jen čekající a potvrzené, které ještě neskončily, **včetně právě probíhajících**. Informujte zákazníky předem, hromadné smazání jim neposílá e-mail. Pokud se mezitím změní název zdroje nebo dotčené rezervace, přehled vyžádá novou kontrolu. Historii zákazník najde v účtu pod označením „Odstraněný zdroj“, bez nefunkčního odkazu.

#### Změny stavu

Detail rezervace obsahuje sekci **Historie rezervace**. Zapisuje vytvoření, schválení, zamítnutí, zrušení, dokončení, no-show, automatické dokončení a odeslání nebo chybu připomínky. Historie je provozní audit pro administraci; není to veřejná časová osa.

Změny stavů v detailu rezervace mají ochranu před nechtěným dopadem na zákazníka. Schválení, zamítnutí, zrušení, dokončení i označení no-show zobrazují review text, vyžadují potvrzovací checkbox a server nepotvrzený požadavek odmítne dřív, než změní stav, zapíše historii nebo odešle e-mailovou notifikaci.

U čekajícího řádku přehledu použijte `Zkontrolovat a rozhodnout`, které otevře tuto rekapitulaci. No-show je možné pouze pro termín před dnešním dnem, stejně v rozhraní i při přímém POSTu. Ruční rezervace dovoluje volitelné prázdné kontakty a blokovaný den nevyžaduje vyplněný důvod. Interval lze ukončit přesně tam, kde začíná sousední obsazená rezervace; překryv dál ověřuje server.

### Veřejný kalendářový soubor

Stažení je osobní a funguje jen do začátku potvrzené rezervace. Pozvánka může obsahovat jméno i odkaz na storno. Nepřeposílejte ji do veřejných kalendářů. Dříve uložený soubor nelze zneplatnit zpětně. Při prvním importu po této aktualizaci může kalendář rozlišit starou a novou pozvánku jako dvě položky. Poté identifikátor nezávisí na výměně tokenu.

V části **Moje rezervace** se u budoucích potvrzených rezervací zobrazí odkaz **Stáhnout do kalendáře**. Odkaz vede na tokenový endpoint `/reservations/calendar.php?token=...`, který vrací `.ics` soubor s názvem zdroje, datem, časem, lokalitou, jménem zákazníka a bezpečným storno odkazem, pokud existuje.

Tokenové kalendářové URL se neposílají do canonical URL, sitemapy ani SEO metadat a odpověď používá `no-store`, `noindex` a `no-referrer`, aby se osobní rezervační odkaz zbytečně neukládal v cache nebo náhledech sociálních sítí.

### Import a export

JSON export/import přenáší konfiguraci rezervačních kategorií, zdrojů, otevíracích hodin, slotů, blokovaných dnů a lokalit včetně nastavení připomínek a kalendáře. Neexportují se osobní rezervace, kalendářové tokeny ani historie změn.

---

## Znalostní báze – FAQ workflow

Návrat z otázky vede na výsledky se stejnou kategorií, hledáním a stránkou. Pokud se odpověď během hodnocení změnila, návštěvník ji musí znovu posoudit. Rozepsaná poznámka zůstane ve formuláři. Poděkování za odeslané hodnocení patří konkrétní otázce i při práci s několika kartami.

### Hledání a hodnocení

Kategorie zahrnuje i otázky v podkategoriích. Hledání prochází otázku, shrnutí, odpověď a název její kategorie. Znaky `%` a `_` se hledají doslova. Přepnutí na **Rozbalené odpovědi** zachová stránku výsledků. Z detailu i souvisejících otázek se můžete vrátit k výběru. Nadřazená kategorie s veřejnými otázkami jen v podkategoriích se také objeví v mapě webu.

U hodnocení je povinná volba, nikoli poznámka. Při překročení limitu 1 000 znaků se poznámka nezkrátí potichu. Pokud se odpověď od otevření formuláře změnila, přečtěte ji před opětovným odesláním. Poděkování se ukáže jednou po úspěšném zápisu.

### Schválení, kategorie a přenos

Úpravou zveřejněné odpovědi bez práva schvalovat ji skryjete do dalšího schválení. Při shodě názvů kategorií sledujte i cestu nebo slug. Před smazáním kategorie ověřte počet přímo přiřazených otázek včetně Koše a počet přesouvaných podkategorií. Změní-li se mezitím vazby, zkontrolujte nový stav a potvrďte smazání znovu.

JSON přenáší otázky včetně pořadí, stavu a Koše. Nepřenáší hodnocení návštěvníků. Pokud u publikované otázky ve starším souboru chybí `deleted_at`, nelze poznat, zda byla v Koši. Import ji proto uloží jako neveřejný koncept. V přehledu vyberte **Stav → Koncept**, zkontrolujte obsah a před zveřejněním i volbu **Zveřejnit na webu**. Import při konfliktu ID nepřepisuje místní záznamy ani k nim nepřipojuje cizí otázky. V souhrnu zkontrolujte počet přeskočených záznamů, zejména u neúplných nebo cyklických větví.

### Bezpečné úpravy a Koš

Koncept najdete přes filtr **Stav → Koncept**. Zaškrtnutí „Zveřejnit na webu“ samo o sobě nepublikuje koncept. Je-li slug prázdný, vytvoří se z otázky. Při chybě zůstávají zadané hodnoty v editoru. Pokud někdo mezitím otázku odstranil, zkopírujte si rozepsanou odpověď z formuláře. Ukládání je v takovém případě vypnuté. Když se vizuální editor nenačte, odpověď lze upravit v textovém poli.

Kategorie nesmí být podřízena sama sobě ani vlastnímu potomku. Volbou kořenové kategorie lze rozpojit i starší chybnou vazbu. Smazání kategorie zachová otázky i podkategorie, ale odpojí jejich vazbu včetně otázek v Koši.

U jednotlivé otázky potvrďte přesun přímo u jejího názvu. Při hromadné akci zkontrolujte výběr a potvrďte přesun do Koše. U FAQ a Novinek se neplatný nebo již nedostupný výběr neprovede ani zčásti. Obnova z Koše zachová historii a u FAQ i hodnocení. Teprve potvrzené trvalé smazání odstraní tyto údaje i přesměrování mířící na danou adresu.

### Co se nastavuje u otázky

V editoru FAQ položky se nově nastavuje:

- otázka, slug a krátké shrnutí
- odpověď v HTML editoru
- kategorie FAQ
- `meta title` a `meta description` pro detail otázky
- publikační stav a zveřejnění na webu

Při změně slugu se automaticky uloží redirect ze staré adresy na novou, takže veřejné odkazy nepřestanou fungovat.

### Co je nové v admin workflow

- Přehled nabízí 20 otázek na stránku. Filtr kategorie zahrnuje podkategorie. Hledání rozlišuje i doslovné znaky `%`, `_` a `!`. Návrat z editoru zachová hledání, stav, kategorii, filtr zpětné vazby i stránku, pokud ještě existuje.
- Když někdo mezitím změní otázku, odpověď, kategorii, metadata nebo stav, starší formulář změnu nepřepíše. **Nezavírejte jej:** zkopírujte rozepsaný text, odkazem „Otevřít aktuální verzi otázky“ otevřete nový panel, porovnejte obě verze a změny uložte tam. Opakované schválení, přesun do Koše i hromadná akce vyžadují aktuální výběr. Při konfliktu se neprovede ani část dávky.
- Pokud se odpověď od načtení změnila nebo ve formuláři chybí její verze, návštěvník ji musí před hodnocením znovu zkontrolovat. Poznámku nemusí psát znovu.
- Revize ukládají nejen text otázky a odpovědi, ale i kategorii, SEO metadata a publikační stav.
- FAQ export a import drží stejná pole jako aktuální editor, takže se metadata neztratí při migraci obsahu.
- Kategorie FAQ se spravují samostatně: mají editovatelný slug, popis, `meta title`, `meta description` a veřejný odkaz `/faq/kategorie/{slug}`. Při změně slugu CMS uloží redirect ze staré URL.
- Přehled FAQ umí filtr `Potřebuje doplnit`, který vychází ze zpětné vazby návštěvníků na detailu odpovědi. Editor ukáže až pět posledních neprázdných poznámek zvlášť pro každou volbu. Změna hlasu nahradí i původní poznámku.

### Veřejný výpis a detail

Veřejná znalostní báze nově podporuje:

- fulltextové hledání
- filtr podle kategorie
- stránkování
- přepínání `Přehled karet / Rozbalené odpovědi`
- zachování kontextu při návratu z detailu otázky
- související otázky na detailu
- veřejné landing stránky kategorií `/faq/kategorie/{slug}` s popisem a SEO poli
- přístupnou zpětnou vazbu `Pomohla vám tato odpověď?` na detailu otázky
- zpětná vazba funguje i přes starý endpoint `faq/item.php?id=...`; odeslání se ověří a zpracuje před přesměrováním, chybný formulář zachová poznámku
- `FAQPage` strukturovaná data pro vyhledávače

Detail otázky umí použít vlastní `meta title` a `meta description`. Pokud nejsou vyplněné, použije se otázka a shrnutí FAQ.

Zpětná vazba na odpověď je neveřejná redakční pomůcka. CMS ukládá hlas `pomohlo / nepomohlo`, volitelnou poznámku a anonymní hash návštěvníka pro deduplikaci opakovaného hlasu u stejné otázky; neukládá IP adresu ani e-mail.

### Co patří do README a co sem

- [README.md](../README.md) jen stručně říká, že znalostní báze umí hledání, stránkování, SEO a strukturovaná data.
- Tento dokument popisuje konkrétní práci správce s kategoriemi, SEO poli, revizemi a veřejným výpisem FAQ.

---

## Novinky – rychlé zprávy, plánované skrytí a SEO

U plánované novinky se po dosažení termínu zobrazuje datum vydání i před nejbližším průchodem cronu. Platí také pro pořadí na úvodní stránce, ve widgetu, na profilu autora, v hledání a RSS. Nedostupný autor nerozšíří výběr na všechny zprávy. Z detailu se vrátíte ke stejnému hledání, autorovi a stránce, pokud jsou filtry stále platné. Neveřejný náhled je označený a nenabízí kopírování veřejného odkazu.

Autor smí hromadně přesunout do Koše vlastní novinky. Hromadné publikování a skrývání vyžaduje oprávnění ke schvalování. Společná schvalovací fronta nepočítá obsah v Koši. Pokud se stav od načtení seznamu změnil, schválení už nečekající položky se neprovede a zobrazí se vysvětlení.

### Co se nastavuje u novinky

Editor novinky teď pokrývá:

- titulek a slug
- plný HTML obsah
- publikační stav
- `Plánované zrušení publikace`
- interní poznámku pro administraci
- `meta title` a `meta description` pro detail novinky

Pokud `meta title` nebo `meta description` nevyplníte, veřejný detail použije bezpečný fallback z titulku a výtahu obsahu.

### Co je nové v admin workflow

- Přehled `Novinky` nově umí fulltext, stavový filtr a stránkování.
- **Před aktualizací:** zkontrolujte naplánované články, novinky a podcasty. Aby vyšly, musí mít stav Publikováno. U stránek a událostí musí být zároveň zapnutá volba Zveřejnit na webu. Datum samo neschválí ani koncept, ani obsah ve frontě. Vývěska má vlastní plánování s upozorněním.
- Filtr Veřejné ukáže právě dostupné novinky, Naplánované budoucí. Po skončení publikace je přechodný filtr do zpracování cronem. Cron pak vymaže oba termíny a článek nebo novinku vrátí do konceptů. U stránek, událostí a vývěsky vypne zveřejnění.
- Kopie je samostatný koncept bez časového plánu s vlastním náhledem. Autor s přístupem jen k vlastním novinkám nemůže kopírovat cizí. Při nové úpravě dosud skryté novinky bez práva schvalovat zvolte koncept nebo požádejte o nové schválení.
- Odkaz na web vede na uloženou veřejnou verzi, i když se po chybě vrátí změněný slug do editoru. Čtenář se z detailu vrátí na původní stránku výsledků a může zrušit filtr autora nezávisle na hledání.
- JSON přenáší termíny i stav koše, ne oprávnění k náhledu. Import nepřiřazuje místní účty podle čísla autora. U starších exportů s neúplnou informací o publikaci zkontrolujte koncepty, termíny a autorství. Přehled importu uvádí počet přeskočených záznamů, například při kolizi ID, existující historii nebo chybě data.
- Koncepty mají vlastní filtr a v tabulce se neoznačují jako publikované. Autor bez schvalovacího oprávnění může zachovat publikovaný stav své již zveřejněné novinky; nový nebo dosud neveřejný obsah dál vyžaduje schválení.
- Filtrovaný seznam si drží stabilní návrat i po bulk akci nebo schválení položky.
- Revize nově zachycují nejen text, ale i `unpublish_at`, interní poznámku a SEO pole.
- Revize zahrnují také `publish_at`. Obsah, náhledový token, revize a případný redirect se zapisují společně; při selhání některého zápisu se změny vrátí a editor zachová zadané hodnoty jen pro tuto novinku. Chyba je vysvětlena textovým hlášením. Pokud novinka mezitím zmizí, skončí v Koši nebo k ní ztratíte oprávnění, můžete zachránit zadané texty, ale uložení je nedostupné.
- Při změně slugu se stará adresa uloží jako redirect na nový canonical tvar.
- Jednotlivý přesun do Koše vyžaduje zaškrtnout potvrzení u konkrétní novinky. Potvrzení se neobnovuje z konceptu; chybějící potvrzení má vlastní propojenou chybu. Opakovaná nebo neoprávněná akce se neoznačí jako nové úspěšné smazání.

### Veřejný výpis a detail

Veřejný modul novinek nově podporuje:

- fulltextové hledání nad `title + content`
- stránkování i při aktivním hledání
- tvrdou public visibility logiku: zobrazí se jen publikované novinky bez `deleted_at` a bez expirovaného `unpublish_at`
- `NewsArticle` structured data na detailu

To znamená, že novinka s již uplynulým `Plánovaným zrušením publikace` se neukáže:

- na veřejném indexu novinek
- v detailu
- ve veřejném vyhledávání
- ani v sitemapě

### Export / import a kompatibilita

Export i import nově drží stejnou sadu polí jako aktuální editor novinky, včetně:

- `author_id`
- `unpublish_at`
- `admin_note`
- `meta_title`
- `meta_description`
- `deleted_at`

Starší exporty zůstávají kompatibilní; chybějící novější pole se při importu doplní rozumnými výchozími hodnotami.

### Co patří do README a co sem

- [README.md](../README.md) jen stručně říká, že modul Novinky umí veřejné hledání, plánované skrytí a SEO fallbacky.
- Tento dokument popisuje konkrétní workflow editoru, plánované zrušení publikace, revize, redirecty a veřejné chování modulu.

---

## Provozní bezpečnost a vývojové nástroje

**Audit log:** pro výpis potřebujete správu nastavení. Neplatný filtr zastaví výpis i export; opravte označené pole. Znaky `%` a `_` v názvu akce se hledají doslova. CSV po potvrzení zahrne všechny stránky odpovídající filtrům, nejen zobrazených 50 řádků. Export vyžaduje oprávnění k importu a exportu. Bez správy uživatelů se zobrazí jen ID místo jmen a podrobnosti zůstanou skryté i v CSV. S oprávněním obsahuje CSV celé podrobnosti i při zkráceném náhledu.

V **Záznamech cronu** lze dlouhé podrobnosti dočíst i bez CSV. Ve sloupci **Podrobnosti akce** rozbalte tlačítkem Enter nebo mezerníkem **Další údaje cronu** nebo **Celý záznam cronu**. Číslo v popisku odpovídá číslu záznamu. Platí i pro dříve uložené běhy.

**Plánovač:** preferujte PHP z příkazové řádky. Pokud hosting nabízí jen HTTP, nastavte HTTPS POST na `/cron.php` s hlavičkou `X-Kora-Cron-Token` odpovídající hodnotě `CRON_TOKEN`. Starší GET s tokenem v URL je kompatibilní, ale URL se může zaznamenat do logů. Kontrola dostupnosti přes HEAD nedokládá provedení úloh. Ověřte čas posledního běhu i výsledek konkrétní úlohy.

**Kontrola po aktualizaci:** nahrajte celý balíček včetně skrytého souboru `.htaccess` a adresáře `lib/`. Při chybě cronu `Failed opening required` nejprve porovnejte soubory včetně velikosti písmen se ZIPem téže verze. Neodstraňujte `require_once`. Ověřte další běh cronu podle času, ne podle data stažení logu. Ve společném logu hostingu rozlišujte doménu, cestu a číslo úlohy. Chyby jiného webu neřešte změnou limitů CMS.

**Záznamy CSP:** `disposition: report` označuje zdroj hlášení, nikoli výsledek načtení. Porovnejte skutečnou hlavičku `Content-Security-Policy` a vykreslený HTML prvek. Při výskytu `eval` bez zdroje nebo `sandbox eval code` nejdřív zkuste čistý profil prohlížeče bez doplňků, porovnejte síťové požadavky a případné vlastní skripty. Nepovolujte kvůli hlášení `unsafe-eval`. Kora nechává taková hlášení v logu pro ověření.

Kora CMS drží produkční běh bez Composer závislostí. Adresář `vendor/` vzniká po `composer install` jen pro lokální vývojové nástroje a CI, například PHPStan a PHP-CS-Fixer; `node_modules/`, `.codex/`, `.cursor/` a podobná lokální editorová metadata patří také jen do pracovního checkoutu. Release balíček `dist/koracms-*.zip` záměrně neobsahuje ani `vendor/`, ani `node_modules/`, ani lokální AI/editor metadata, ani vývojové metadata soubory jako `composer.json`, `composer.lock`, `phpstan.neon.dist` nebo `.php-cs-fixer.dist.php`. Root `.htaccess`, testovací PHP router i Nginx ukázka navíc tyto lokální složky blokují i při přímém webovém požadavku, takže se nemají dát omylem stáhnout ani z pracovního webrootu. Instalační ZIP i source archive naopak povinně obsahují root `.htaccess`, `README.md`, `CHANGELOG.md`, `VERSION`, `LICENSE`, `NOTICE.md`, `config.sample.php`, `install.php`, `migrate.php`, `docs/admin-guide.md`, základní default šablonu, kritické CSS assety a ochranný `uploads/.htaccess` se stabilním casingem názvů. ZIP se vytváří explicitním `ZipArchive` průchodem souborů včetně dotfiles, aby ochranný `.htaccess` nevypadl z artefaktu na Linux runneru. Release skript před vytvořením nové verze spouští statický release package audit i `composer ci:basic`; přepínačem `-FullCi` lze vyžádat i `composer ci:full` s runtime a HTTP integrací. Self-test release package auditu v základní CI nad dočasnou kopií release guardů ověřuje, že audit opravdu selže na návratu `vendor`, `node_modules`, lokálních AI metadat, `Compress-Archive`, rozbitých release smoke kontrolách a chybějících pravidlech `.gitattributes` nebo `.gitignore`. Přepínač `-DryRun` projde stejný preflight a vytvoří ZIP se `.sha256` otiskem a náhledem nové verze, ale nemění pracovní `VERSION`, `CHANGELOG.md` ani ACR draft, nevytváří commit/tag/push a nezakládá GitHub release; náhled changelogu i ostrý release ponechá nahoře novou prázdnou sekci `Unreleased` pro další změny. `composer ci:basic` navíc spouští izolovaný release smoke test nad dočasným snapshot repozitářem, takže kontroluje i skutečné chování dry-run režimu bez zásahu do vašeho pracovního stromu i reálný `git archive` source balíček podle `.gitattributes`; oba artefakty musí zůstat bez lokálních IDE/AI metadat, `dist`, `vendor`, `node_modules`, citlivých konfigurací a uživatelských uploadů mimo `uploads/.htaccess`. Soubor `VERSION` je jediný zdroj pravdy pro runtime `KORA_VERSION` i release artefakty; `build/version_metadata_audit.php` hlídá, aby se lokální verze, dry-run ZIP a source archive nerozjely. Release preflight ještě před změnou souborů ověří budoucí hodnotu `Version evaluated` v ACR draftu; ostrý release ji synchronizuje a přidává do stejného release commitu jako `VERSION` a changelog. Vedle ZIPu vzniká i `.sha256` soubor se SHA-256 otiskem artefaktu.

Kora CMS je licencovaný pod `GPL-3.0-or-later`. Plné znění licence je v root souboru `LICENSE` a krátké projektové oznámení v `NOTICE.md`; oba soubory jsou povinnou součástí instalačního ZIPu i source archivu. Licence se vztahuje na zdrojový kód CMS, přibalené šablony, skripty, styly a runtime assety distribuované s projektem, pokud konkrétní soubor neuvádí jinak. Obsah webu, nahraná média, databázová data a texty vložené správci nebo návštěvníky zůstávají pod licencí vlastníka webu nebo autora obsahu.

Veřejný changelog Kora CMS je dostupný na `/changelog`. Jde o read-only systémovou stránku, která vykresluje celý `CHANGELOG.md` včetně `Unreleased` v běžné veřejné šabloně. CMS ji záměrně nepřidává automaticky do hlavní navigace ani sitemapu; pokud ji má konkrétní web ukazovat návštěvníkům, přidejte odkaz ručně do menu, patičky nebo obsahu.

**Obnova hesla a profil.** Odkaz pro veřejný účet platí jednu hodinu od první žádosti. Přesný konec platnosti je v e-mailu. Další žádost během této doby odešle stejný odkaz. Otevření odkazu heslo nezmění. Po úspěšném nastavení hesla už nelze použít další kopii ani druhou otevřenou kartu. Po změně hesla, adresy účtu nebo role je třeba případně požádat o nový odkaz. Veřejný formulář neslouží k obnově hesel administrátorů. Potvrzení přijetí žádosti neprozrazuje existenci účtu ani negarantuje doručení zprávy.

Nová hesla vyžadují nejméně osm znaků a nejvýše 72 bajtů v UTF-8. Znak s diakritikou může zabrat více bajtů. Po chybě opravte označená pole, hesla zadejte znovu a případnou změnu role znovu potvrďte. Po změně hesla se znovu přihlaste. Odkazy na účet v patičce a na objednávky či rezervace v profilu se řídí zapnutými moduly.

**Dvoufázové ověření v administraci.** V části Můj profil rozbalte Nastavení dvoufázového ověření. V autentizační aplikaci naskenujte místně vytvořený QR kód nebo ručně zadejte textový klíč. Pokud hosting nevytvoří obrázek, použijte klíč. Klíč ani obrázek nesdílejte. Zadejte aktuální šestimístný kód, zaškrtněte aktivaci a uložte profil. Na dokončení máte 15 minut. Po vypršení použijte nový klíč z profilu. Tato lhůta se netýká již aktivního ověřování. Po chybě znovu zadejte aktuální kód a potvrďte aktivaci.

Telefon je v registraci a veřejném profilu povinný pouze se zapnutým modulem Rezervace. Samotný Obchod ho nevyžaduje. Vypnutí Rezervací již uložená čísla nemaže.

Přihlašování a obnova hesla používají kombinovaný rate limiting:

- limit podle IP adresy
- limit podle hashovaného účtu nebo reset tokenu
- bez ukládání e-mailu nebo tokenu v čitelné podobě do tabulky `cms_rate_limit`

To chrání nejen proti opakovaným pokusům z jedné adresy, ale i proti útokům rozloženým přes více IP adres na stejný účet.
Výchozí 429 odpověď při překročení limitu posílá `Retry-After`, explicitní HTML typ a necacheovací/noindex/no-referrer hlavičky, takže se odpověď neukládá v cache ani indexu a klient dostane srozumitelný čas pro opakování požadavku. HTML odpověď má skutečný nadpis a kód požadavku pro podporu, stejně jako globální chybová stránka.

Návrat po administrátorském přihlášení zachovává původně otevřenou stránku jen tehdy, když jde o bezpečný interní cíl v administraci nebo `migrate.php`. Cíle mimo administraci, externí URL, protocol-relative adresy a návrat zpět na `admin/login.php` nebo `admin/login_2fa.php` se ignorují a uživatel skončí na dashboardu. Tuto ochranu hlídají unit testy i runtime audit, aby se login flow nestal otevřeným redirectem.

V **Přesměrováních** vyhledejte část staré nebo nové adresy, případně omezte seznam na trvalá (301) nebo dočasná (302) pravidla. Přehled nabízí 25 řádků na stránku. Odkaz **Upravit** otevře vybrané pravidlo ve formuláři nad seznamem. Chybnou hodnotu opravte přímo u označeného pole. **Zrušit úpravu** vrátí přehled se stejnými filtry.

Stará cesta musí být interní, bez domény a bez části za `#`. Rozlišujte velikost písmen. Například `/cenik?rok=2025` má přednost před `/cenik` jen při přesné shodě parametrů včetně pořadí a kódování. Na `/cenik?rok=2024` se použije obecné pravidlo `/cenik`, pokud existuje. K cíli se žádné parametry návštěvníka automaticky nepřipojují. Do pravidel nezadávejte soukromé údaje ani jednorázové odkazy.

Cílem může být interní cesta nebo úplná adresa `http://` či `https://` bez přihlašovacích údajů. Zadejte pokud možno konečnou adresu. CMS kontroluje návaznost místních pravidel bez kontaktování cizích serverů. Přesměrování se provádí při čtení veřejných stránek (GET, HEAD), nikoli při odesílání formulářů metodou POST, ve správě nebo u chráněných systémových cest. Počet přístupů zvyšuje jen GET.

Smazání potvrďte u konkrétního řádku až po kontrole obou adres. Pokud se mezitím změnila cesta, cíl nebo typ, úpravu ani smazání nelze dokončit ze staré karty. Zkontrolujte aktuální pravidlo a zopakujte akci. Běžné přístupy návštěvníků úpravu nezablokují.

Koš v administraci funguje jako review krok před nevratným odstraněním. Běžné mazání přesune obsah do koše, trvalé smazání v koši zobrazuje typ, název a datum smazání v řádku, vyžaduje samostatné potvrzení checkboxem u konkrétní položky a server odmítne purge bez tohoto potvrzení. Chybějící potvrzení se vrátí na konkrétní položku s textovým alertem, `aria-invalid` a field-level chybou u checkboxu. HTTP integrace zároveň ověřuje, že nepotvrzené trvalé smazání položku neodstraní, nezapíše audit log a potvrzené smazání projde s PRG stavem.

U Míst je vratný i řádkový a hromadný přesun do Koše. Před odesláním správce kontroluje zachování obrázku, revizí, redirectů a vazeb událostí a server vyžaduje `confirm_place_delete_<id>` nebo `confirm_place_bulk_delete`. Potvrzený přesun nastaví v transakci pouze `deleted_at`; místo zmizí z veřejného webu, administračních přehledů, nových výběrů událostí a veřejné prezentace existujících událostí. Interní vazba existující události zůstane zachovaná a její editor ji označí jako položku v Koši, takže obnovení místa vrátí veřejný vztah bez další editace. Potvrzený trvalý výmaz v Koši odpojí události, smaže revize, redirecty a databázový řádek a po commitu odstraní obrázek. JSON export/import zachovává `deleted_at`.

Stejný princip se používá i při změně role uživatelského účtu. Editační formulář ukazuje aktuální a novou roli, změna oprávnění vyžaduje potvrzovací checkbox a server nepotvrzenou změnu odmítne bez uložení nové role. Běžné úpravy profilu, které roli nemění, tímto potvrzením blokované nejsou.

Mazání uživatelského účtu má podobný řádkový review krok ve správě uživatelů. Formulář popíše dopad na přístup do CMS a osobní administrační zkratky, vyžaduje potvrzovací checkbox u konkrétního účtu a server bez potvrzení nesmaže účet, zkratky ani nezapíše audit log. Potvrzené smazání současně uklidí osobní zkratky daného uživatele.

Mazání nepoužitého média má stejný review krok v kartě souboru. Správce před odesláním vidí, že se odstraní fyzický soubor, metadata a odvozené miniatury, musí potvrdit `confirm_media_delete_<id>` a server bez potvrzení nesmaže databázový záznam, soubor ani audit log.

Mazání kategorií a sérií Ke stažení používá stejný princip v řádkových akcích. Správce vidí dopad na navázané položky, musí potvrdit kontrolu checkboxem a server bez `confirm_download_category_delete_<id>` nebo `confirm_download_series_delete_<id>` nezruší vazby, nesmaže taxonomii ani nezapíše audit log.

Mazání kategorií vývěsky a typů akcí používá stejný review krok. Správce vidí počet navázaných položek vývěsky a odběrů nebo počet událostí, musí potvrdit kontrolu checkboxem a server bez `confirm_board_category_delete_<id>` nebo `confirm_event_type_delete_<id>` nezmění vazby, nesmaže taxonomii ani nezapíše audit log.

Mazání témat kontaktu a chatu používá stejný review krok. Správce vidí dopad na veřejný kontaktní formulář nebo chat a na existující zprávy, musí potvrdit kontrolu checkboxem a server bez `confirm_contact_topic_delete_<id>` nebo `confirm_chat_topic_delete_<id>` nezmění vazby zpráv, nesmaže téma ani nezapíše audit log.

Mazání rezervačních kategorií a míst používá stejný review krok. Správce vidí počet navázaných rezervačních zdrojů a dopad na existující zdroje/rezervace, musí potvrdit kontrolu checkboxem a server bez `confirm_res_category_delete_<id>` nebo `confirm_res_location_delete_<id>` nezmění vazby zdrojů, nesmaže číselník ani nezapíše audit log.

Mazání rezervačního zdroje má samostatný review krok. Správce vidí počet budoucích nezrušených rezervací, vazeb na místa, pravidel otevírací doby, slotů a blokovaných dnů, musí potvrdit kontrolu checkboxem a server bez `confirm_res_resource_delete_<id>` nezruší budoucí rezervace, nesmaže dostupnost, zdroj ani nezapíše audit log.

Mazání blogových kategorií, štítků a sérií článků používá stejný review krok. Správce vidí počet navázaných článků a u kategorie i počet podkategorií, musí potvrdit kontrolu checkboxem a server bez `confirm_blog_category_delete_<id>`, `confirm_blog_tag_delete_<id>` nebo `confirm_blog_series_delete_<id>` nezmění vazby, nesmaže taxonomii ani nezapíše audit log.

Mazání FAQ kategorií používá stejný review krok. Správce vidí počet navázaných otázek a podkategorií, musí potvrdit kontrolu checkboxem a server bez `confirm_faq_category_delete_<id>` neodpojí otázky, nepřesune podkategorie na kořen, nesmaže kategorii ani nezapíše audit log.

Mazání celého blogu má samostatný review krok. Správce vidí počet článků, kategorií, štítků, sérií a týmových přiřazení, musí potvrdit kontrolu checkboxem a server bez `confirm_blog_delete_<id>` nepřesune obsah, neodstraní série, nezruší týmové vazby, nesmaže blog ani nezapíše audit log.

Odebrání widgetu ve správě widgetů používá stejný review-and-confirm pattern. Správce před odesláním vidí název widgetu, typ, zónu a dopad na veřejné zobrazení; server bez `confirm_widget_delete_<id>` widget nesmaže ani nezapíše audit log.

Newsletter composer před odesláním rozesílky ukazuje počet potvrzených a čekajících odběratelů. Odeslání vyžaduje potvrzovací checkbox; pokud správce odešle formulář bez potvrzení, server rozesílku odmítne a nevytvoří záznam v historii newsletteru.

Zprávu pište jako prostý text i při nastaveném vizuálním editoru webu. Předmět má nejvýše 255 znaků na jednom řádku, zpráva 65 535 bajtů v UTF-8. Každý otevřený formulář má jednorázovou kontrolu příjemců. Při změně seznamu, i když počet zůstane stejný, zkontrolujte znovu příjemce a historii. Když už nezůstane žádný potvrzený odběr, můžete si rozepsaný text zkopírovat.

Přehled stránkuje po 25 odběratelích. Hromadný výběr se týká jen zobrazené stránky. Bez JavaScriptu označte jednotlivé řádky a potvrďte akci. Pokud se některý vybraný odběr mezitím změnil, vyberte odběratele znovu. Ruční aktivaci používejte jen po ověření zájmu odběratele.

Bezprostředně po rozesílce se zobrazí výsledek včetně případných chyb a přeskočených změněných odběrů. Počet příjemců v historii znamená předání poštovnímu systému, nikoliv doručení do schránky. Bez záznamu o dokončení mohla být rozesílka přerušena i po odeslání některých zpráv. Při přerušení nebo částečné chybě neopakujte rozesílku naslepo.

Po chybě zůstane zachovaný předmět i text rozesílky, ale potvrzení kontroly obsahu a příjemců musíte udělit znovu. Ani starší uložená relace nezaškrtne potvrzení automaticky. Jednotlivé i hromadné znovuodeslání potvrzovacího e-mailu čekajícímu odběrateli používá jeho stávající token; původní potvrzovací odkaz proto zůstane platný i při neúspěšném doručení opakovaného e-mailu.

Při přihlášení návštěvník uvidí potvrzení přijetí žádosti, nikoli zprávu o stavu adresy nebo záruku doručení. Hledání v přehledu bere znaky podtržítka a procenta doslova. Počty u filtrů odpovídají hledání. Filtr nemění příjemce nové rozesílky. Z detailu se vrátíte ke stejnému hledání.

Před hromadnou akcí zkontrolujte vybrané adresy a potvrďte kontrolu. Ruční aktivace navíc vyžaduje ověření zájmu odběratelů. Pokud část potvrzovacích e-mailů nešlo předat k odeslání, přehled nabídne k opakování jen nezměněné neúspěšné adresy. Výběr před dalším pokusem znovu zkontrolujte. Potvrzení se neobnovují.

Individuální mazání odběratele newsletteru má stejný review krok v přehledu i detailu odběratele. Formulář popisuje, že se odstraní e-mail z aktivních odběrů a historie odeslaných rozesílek zůstane zachovaná; bez `confirm_newsletter_subscriber_delete_<id>` server odběratele nesmaže ani nezapíše audit log.

Hromadné akce nad odpověďmi Form Builderu navazují stejným principem. Před změnou stavu nebo trvalým smazáním vybraných odpovědí musí správce potvrdit, že zkontroloval výběr i zvolenou akci; bez potvrzení se odpovědi, přílohy, historie ani audit log nezmění.

Individuální mazání odpovědi Form Builderu používá stejný review krok v přehledu odpovědí i detailu odpovědi. Správce vidí referenci, stav, počet záznamů interní historie a počet nahraných souborů uložených v odpovědi; bez `confirm_form_submission_delete_<id>` server nesmaže odpověď, historii, přílohy ani nezapíše audit log.

Mazání celého Form Builder formuláře používá stejný review-and-confirm pattern přímo v přehledu formulářů. Formulář popíše veřejnou URL, počet polí, odpovědí, záznamů historie odpovědí a dopad na nahrané soubory; bez `confirm_form_delete_<id>` server nesmaže formulář, pole, odpovědi, historii ani nezapíše audit log.

Hromadné akce nad alby galerie používají stejný review-and-confirm pattern. Před smazáním vybraných alb nebo ZIP exportem fotografií musí správce potvrdit, že zkontroloval výběr i zvolenou akci; bez potvrzení se alba, fotografie a revize nesmažou a ZIP export se neodešle ani nezapíše do audit logu.

ZIP export šablony používá podobný review-and-confirm pattern pro přenos vzhledu mezi instalacemi. Před stažením musí správce potvrdit, že zkontroloval vybranou šablonu a má oprávnění balíček sdílet; bez potvrzení se ZIP neodešle ani nezapíše audit log.

CSV export statistik obsahu používá review-and-confirm pattern pro interní metriky výkonu obsahu. Před stažením musí správce zkontrolovat období, filtr modulu a počet řádků, potvrdit oprávnění a server bez potvrzení neodešle CSV ani nezapíše audit log.

CSV export audit logu používá review-and-confirm pattern pro provozní a bezpečnostní záznamy administrace. Před stažením musí správce zkontrolovat aktuální filtr, počet záznamů a citlivost detailů akcí, potvrdit oprávnění a server bez potvrzení neodešle CSV ani nezapíše audit log.

Sdílený helper hromadných akcí pro běžné administrační moduly používá pro smazání obecný review-and-confirm pattern. Před `delete` akcí musí správce zaškrtnout `confirm_bulk_delete`; bez něj `admin/bulk.php` požadavek odmítne ještě před module-specific cleanupem, smazáním záznamů a zápisem audit logu. Publikování a skrývání zůstává bez tohoto potvrzení, protože nejde o trvalé smazání.

Přehled blogových komentářů má vlastní obdobný pattern. Individuální trvalé smazání vyžaduje checkbox `confirm_comment_delete_<id>`, hromadné trvalé smazání `confirm_comment_bulk_delete`; review upozorňuje na odstranění textu, údajů autora a stavu moderace při zachování článku. Bez potvrzení se formulář vrátí na stejný filtr a hledání s textovým alertem a chybou u checkboxu, komentáře ani audit log se nezmění. Ochrana platí i pro historický `comment_delete.php`, takže starší přímý POST nemůže potvrzení obejít.

Kontaktní a chatové zprávy používají stejný pattern v přehledu, detailu, hromadné akci i historickém přímém endpointu; samostatné serverové potvrzení vyžaduje také smazání chatové odpovědi. Chybějící checkbox vrátí atomický alert a field-level chybu ke konkrétní položce nebo bulk formuláři bez změny zprávy, odpovědí, chatové historie či audit logu. Potvrzené smazání celé chatové zprávy odstraní zprávu, její odpovědi a historii v jedné transakci. Návrat do detailu nebo filtrovaného přehledu prochází přes `internalRedirectTarget()`.

Recoverable chyby v administraci a souborových cleanupech se postupně převádějí na strukturovaný `koraLog()` formát. Globální neošetřené chyby ukládají jen název souboru a hash cesty, ne plnou lokální cestu; chybová stránka návštěvníkovi ukáže bezpečný kód požadavku pro podporu a odpověď je necacheovatelná. Ukládání článků, přesun článků mezi blogy, ukládání anket, cleanup šablon, mazání prezentačních souborů, import fotek z eStránek i dílčí selhání přehledů na administračním dashboardu tak v technickém logu nespoléhají na surové `error_log()` zprávy, ale přidávají `request_id`, metodu, cestu a omezený kontext bez dumpu celé žádosti nebo plných lokálních cest. Dashboard u počítadel používá jen sekci, počet parametrů a krátký hash dotazu, ne celý SQL text.

Přepínač veřejné registrace v obecném nastavení blokuje registrační formulář a zároveň schovává odkazy na registraci ve veřejné přihlašovací obrazovce i ve společné patičce webu. Pokud jsou zapnuté rezervace, zůstane návštěvníkům dostupný odkaz na přihlášení, ale nové účty může při vypnuté registraci zakládat jen oprávněný správce.

Veřejná registrace a žádost o obnovu hesla nevyžadují matematickou CAPTCHA ani jiný kognitivní test. Ochranu proti automatizovaným pokusům zajišťují CSRF tokeny, rate limiting a skrytý honeypot, takže auth flow zůstává použitelnější pro správce hesel, čtečky obrazovky i uživatele s kognitivní zátěží. Přihlašovací pole používají `autocomplete="username"` a `current-password`, nová hesla `new-password` a 2FA kód `one-time-code` s numeric patternem; chybové stavy admin loginu a 2FA se oznamují jako textové alerty.

Veřejný kontakt, objednávkové poptávky ve Food modulu, guest rezervace, veřejný chat, odpovědi v chatu, blogové komentáře a formuláře vytvořené přes Form Builder používají `autocomplete` metadata pro běžná osobní pole. Form Builder automaticky nastavuje účel pro pole typu e-mail, telefon a URL a u zjevně pojmenovaných krátkých textových nebo datumových polí také pro jméno, křestní jméno, příjmení, organizaci, pracovní pozici, datum narození a adresní údaje jako ulice, PSČ, město, kraj nebo země. Pokud nový formulář sbírá další specializované údaje, například platební údaje, je potřeba doplnit explicitní návrh a ověření podle accessibility protokolu.

Veřejný kontakt, Food objednávka, veřejný chat, odpověď v chatu a blogový komentář zároveň u přihlášeného veřejného uživatele předvyplňují známé jméno a e-mail z profilu přes `currentUserContactDefaults()`; kontakt a Food navíc předvyplňují telefon. Pokud návštěvník hodnotu ve formuláři ručně změní a formulář spadne na validační chybě, CMS zachová odeslanou hodnotu a nepřepíše ji znovu profilem. Přihlášené veřejné rezervace kontaktní údaje znovu nevyžadují; při uložení vytvoří snapshot jména, e-mailu a telefonu ze stejného profilového helperu.

Veřejné formuláře s matematickou ověřovací otázkou mají u chybné odpovědi sdílenou field-level hlášku, která kromě identifikace chyby radí přepočítat příklad a zadat jen číslo. Týká se kontaktu, newsletter subscribe, odběru vývěsky, objednávkových poptávek ve Food modulu, guest rezervací a Form Builder formulářů.

Veřejná custom pole ve Form Builderu mají konkrétní návrhy oprav i mimo ověřovací otázku. Povinná textová, výběrová, souhlasová a souborová pole říkají, co má návštěvník doplnit; e-mail radí úplnou adresu ve tvaru `jmeno@example.cz`, URL radí http/https adresu bez přihlašovacích údajů, nepovolená výběrová hodnota vede uživatele zpět k nabízeným možnostem a upload připomíná povolený typ a velikost souboru.

Validační hlášky v administraci mají u známých oprav říkat, jak pokračovat. URL pole u zajímavých míst a podcastů proto vysvětlují povolený `http://`/`https://` tvar, doménu bez schématu s automatickým uložením jako `https://` a kdy je bezpečné volitelné pole nechat prázdné.

Editor Form Builderu se drží stejného pravidla u názvu, slugu, notifikačního e-mailu, potvrzovacího e-mailového pole a webhook URL. Chyba má správci říct konkrétní další krok: doplnit název, zvolit jiný nebo prázdný slug, zadat úplnou e-mailovou adresu, přidat/vybrat e-mailové pole formuláře nebo použít veřejně dostupný HTTPS webhook endpoint.

Editor statických stránek používá stejný field-level pattern pro název, slug, přiřazený blog a plánovaná data publikování/skrytí. Souhrnný alert upozorní, které pole potřebuje opravu, a lokální text poradí konkrétní další krok.

Editor FAQ používá stejný field-level pattern pro povinnou otázku, odpověď a slug veřejné stránky. Souhrnný alert je atomický a lokální text poradí, jak otázku formulovat pro návštěvníka, doplnit odpověď nebo zadat unikátní slug z malých písmen, číslic a pomlček.

Editor FAQ kategorií navazuje u názvu, slugu a meta title. Chyba má správci poradit krátký název kategorie, slug s použitelným písmenem nebo číslem, jiný unikátní slug nebo zkrácení meta title na 160 znaků.

Mazání FAQ kategorií má vlastní kontrolu dopadu. Před odesláním správce vidí počet otázek, které zůstanou bez kategorie, a počet podkategorií přesouvaných na kořen; bez potvrzení `confirm_faq_category_delete_<id>` server akci odmítne.

Blogové kategorie a štítky používají stejný princip u povinného názvu a duplicitního slugu. Chyba má správci poradit krátký srozumitelný název, jiný unikátní slug nebo prázdné slug pole pro automatické vytvoření.

Kategorie a série ke stažení stejný princip používají u prázdného názvu, nepoužitelného nebo duplicitního slugu a u příliš dlouhého meta title kategorie. Chyba má být napojená na existující text přes `aria-describedby`, pole má být označené jako neplatné a text má správci říct, jakou hodnotu zkusit nebo že může slug nechat prázdný.

Stejný field-level pattern používají kategorie vývěsky, typy akcí, témata kontaktu/chatu a rezervační kategorie/místa. U povinného názvu, nepoužitelného nebo duplicitního slugu a příliš dlouhého meta title má souhrnný alert upozornit na dotčené pole, lokální text poradit konkrétní opravu a `aria-describedby` mířit jen na existující nápovědu nebo chybový text. Rezervační kategorie a místa navíc po chybě zachovávají rozepsané hodnoty.

Hlavní navigační externí odkazy, přesměrování, alba galerie, fotografie galerie a ruční vytvoření rezervace navazují na stejný pattern. U navigace a redirectů má chyba vysvětlit povinný název, interní cestu začínající lomítkem nebo úplnou http/https adresu bez přihlašovacích údajů. U galerie má poradit jedinečný slug, platné nadřazené album, úplnou URL licence nebo skutečné kalendářní datum pořízení. U ruční rezervace má správce dostat konkrétní informaci k výběru zdroje, uživatele nebo hosta, data, času a konfliktu rezervace.

Editor článku, správa blogů, položky vývěsky, jídelní/nápojové lístky a ankety už u hlavních chyb nemají zůstat u obecného „povinné“ nebo „neplatné“. Souhrnný alert má být atomický a lokální text má poradit konkrétní opravu: doplnit titulek/název/text, zvolit jedinečný slug, vybrat položky ze stejného cílového blogu, opravit kategorii, datum vyvěšení, možnosti odpovědi nebo limit vícevýběru.

Editory novinek, událostí, míst, položek ke stažení a podcastových epizod navazují na stejný vzor. Chyba má správci poradit doplnění názvu nebo textu, jedinečný slug, opravu termínů a opakování akce, výběr existujícího typu/místa/série, souřadnice v platném rozsahu nebo vhodný čtvercový obrázek epizody.

GitHub issue bridge v detailu odpovědi Form Builderu používá stejný field-level pattern. Chybějící repozitář, název nebo tělo issue a neplatná URL existujícího issue mají vedle souhrnného alertu konkrétní opravu přímo u pole.

E-mailová pole ve vývěsce, událostech, jídelních lístcích, Form Builderu, tématech kontaktu, místech, podcastech, nastavení, profilu a správě uživatelů nepoužívají pouze obecný „platný formát“. Chyba má správci poradit úplnou adresu ve tvaru `jmeno@example.cz`; u volitelných polí možnost pole vynechat a u přihlašovacího e-mailu jedinečnost adresy.

Běžná datumová pole ve vývěsce, jídelních lístcích a položkách ke stažení nepředpokládají ruční znalost formátu. Chyba má správci poradit výběr kalendářního data, prázdné volitelné pole nebo opravu pořadí od/do; datum vydání u downloadů má field-level chybu napojenou přes `aria-describedby`.

Položky ke stažení mají stejný field-level pattern i pro zdroj a metadata souboru. Pokud chybí lokální soubor i externí odkaz, formulář vysvětlí obě použitelné cesty. Neplatná externí URL nebo domovská stránka projektu radí `http://`/`https://` adresu nebo doménu bez schématu a u volitelné domovské stránky i možnost nechat pole prázdné. SHA-256 checksum radí přesných 64 znaků `0-9` a `a-f`, připomíná ignorování mezer a automatický dopočet u lokálního souboru.

Obrazové uploady v článcích, vývěsce, událostech, místech a položkách ke stažení mají správci poradit povolené formáty JPEG, PNG, GIF nebo WebP, zákaz SVG a možnost volitelné pole neměnit. Náhledový obrázek u downloadů používá stejné field-level `aria-describedby` napojení jako ostatní validační chyby.

Přílohy vývěsky a audio soubory podcastových epizod mají podobně konkrétní field-level nápovědu. Příloha vývěsky radí povolené formáty PDF, Office/OpenDocument, ZIP a TXT; audio epizody radí MP3, OGG, WAV, M4A nebo AAC a připomíná, že při použití externího audio odkazu má upload pole zůstat prázdné.

Knihovna médií používá stejný princip pro hromadný upload i náhradu existujícího souboru. Chyba zůstává nahoře jako alert, ale po redirectu se současně napojí na file input přes `aria-describedby`; text správci připomene podporovaný formát do nastaveného limitu uploadu, zákaz SVG, u náhrady stejnou MIME rodinu a u veřejného souboru zachování přípony. Limit běžných uploadů se nastavuje v obecných nastaveních webu v MB; hosting zároveň musí povolit odpovídající hodnoty `upload_max_filesize` a `post_max_size`.

U plánování publikace, ukončení publikace, rezervační dostupnosti a časových rozsahů CMS nepředpokládá ruční znalost formátu. Pokud prohlížeč pošle neplatnou hodnotu, chyba má správci poradit, aby znovu vybral datum a čas v ovládacím prvku, volitelné plánování nechal prázdné, odstranil prázdný řádek nebo opravil pořadí začátku a konce.

Vývojové kontroly:

- `composer ci:basic` spustí PHP lint včetně self-testu `build/lint_php_selftest.php` pro syntakticky rozbité PHP soubory a ignorování `vendor`, `dist` a `uploads`, `composer validate --strict`, repository guardrails audit včetně self-testu rezervovaných DB připojovacích proměnných i nechtěně verzovaných lokálních konfigurací, `.env` souborů, `vendor`, `node_modules`, `dist`, IDE/AI metadat a reálných uploadů, config sample audit `build/config_sample_audit.php` včetně self-testu `build/config_sample_audit_selftest.php` pro sladění `config.sample.php` s hlavní runtime konfigurací, bezpečnými výchozími hodnotami, prázdnými tokeny a SMTP defaultem `localhost:25`, version metadata audit `build/version_metadata_audit.php` včetně self-testu `build/version_metadata_audit_selftest.php` pro `VERSION` a release artefakty, schema parity audit `build/schema_parity_audit.php` včetně self-testu `build/schema_parity_audit_selftest.php` pro kritické sloupce sdílené mezi `install.php`, `migrate.php` a veřejným kódem, redirect guardrails audit včetně self-testu pro bezpečnou validaci návratových cílů z requestu a formulářů, audit GitHub Actions workflow včetně self-testu připnutých actions a zakázaných write/secrets vzorů, source encoding audit platného UTF-8 včetně self-testu `build/source_encoding_audit_selftest.php`, mojibake audit typických zkomolených českých znaků včetně self-testu `build/mojibake_audit_selftest.php`, whitespace audit koncových mezer a finálního nového řádku včetně self-testu `build/whitespace_audit_selftest.php`, release package audit včetně self-testu `build/release_package_audit_selftest.php` pro ochranu release skriptu, release smoke kontrol, `.gitattributes` a `.gitignore`, úzký PSR-12 smoke check přes PHP-CS-Fixer včetně build/test helperů, PHPStan na levelu 6 včetně self-testu `build/phpstan_bootstrap_selftest.php` pro bezpečný bootstrap bez databáze, autentizace, session a runtime konfigurace, statický release package audit a unit testy; PHPStan používá bezpečný bootstrap `build/phpstan_bootstrap.php` a symbol scan, takže zná sdílené helpery bez načítání databáze nebo session a hlídá i release/testovací nástroje
- Self-test `build/http_server_router_selftest.php` ověřuje vestavěný router pro Full CI nad dočasnou mini-instalací bez databáze: clean URL routy, statické soubory, blokování chráněných cest, zachování query parametrů a 404 fallback.
- Self-test `build/http_test_helpers_selftest.php` ověřuje HTTP test helpery nad dočasným PHP serverem: GET/POST/raw/multipart požadavky, redirecty, cookies, parser skrytých polí i refresh testovací CSRF session pro integrační scénáře.
- Self-test `build/test_run_lock_selftest.php` ověřuje sdílený lock DB auditů ve dvou procesech: druhý proces nesmí pokračovat, dokud první neuvolní zámek, takže paralelní ruční spuštění `runtime_audit` a `http_integration` nevyrábí falešné pády nad stejnou lokální databází.
- Theme view audit `build/theme_view_audit.php` běží v `composer ci:basic` a chrání default šablonu před tím, aby se do PHP view souborů vrátila přímá práce s request inputem, session/server stavem, databází, změnou hlaviček, souborovými zápisy, runtime časem, inline styly, inline event handlery nebo script tagy bez CSP nonce. Navíc hlídá statická duplicitní `id`, statické odkazy `aria-labelledby` / `aria-describedby` / `aria-controls` na neexistující prvky, statické `label for` bez cílového pole, veřejné `<section>`, `<nav>`, `<aside>`, `role="search"` a všechny veřejné `<article>` prvky bez `aria-labelledby`, veřejné `<figure>` bloky bez `aria-labelledby` nebo `figcaption`, formulářová pole bez labelu nebo ARIA názvu, `<fieldset>` bez `<legend>`, obrázky bez `alt`, iframe bez `title`, tlačítka bez explicitního `type`, veřejné tabulky bez `<caption>` nebo `aria-labelledby` a odkazy s `target="_blank"` bez `rel="noopener noreferrer"` nebo bez skrytého textu přímo uvnitř odkazu, který výslovně oznamuje otevření v novém okně. U veřejných šablon už audit netoleruje atributové `aria-label` jako náhradu tohoto dovětku, jediný název tabulky, jediný název landmarku ani náhradu fieldset legendy, aby se přístupný název neodpojil od viditelného nebo dohledatelného textu. Společné hodnoty jako přihlášený administrátor, aktuální datum a aktuální URL šablona dostává přes view data z `renderPublicPage()`. Self-test `build/theme_view_audit_selftest.php` na dočasných fixtures ověřuje, že audit umí projít čistou šablonu a selhat na zakázaných vzorech i rozbitých ARIA/formulářových vazbách.
- Runtime audit stejná pravidla ověřuje i ve zdrojích a na reálně vyrenderovaných veřejných a administračních odpovědích. Vedle duplicitních `id`, rozbitých ARIA vazeb, chybějících labelů a `alt` textů nově hlídá také POST formuláře bez `csrf_token`, iframe bez `title` a odkazy s `target="_blank"` bez `rel="noopener noreferrer"` nebo bez přístupného oznámení nového okna.
- Runtime audit vícerádkově hlídá explicitní `type` u `<button>` a `<input>` v PHP zdrojích `admin/`, `lib/` a `themes/` a stejný požadavek ověřuje i na reálně vyrenderovaném HTML. Cílem je, aby tlačítka bez záměru neodesílala formulář implicitním výchozím chováním a aby formulářová sémantika zůstala stabilní i při zalomení atributů na více řádků.
- Runtime audit u administrace hlídá také odkazy otevírané v novém okně. Pokud má `admin/*.php` odkaz `target="_blank"`, musí používat `rel="noopener noreferrer"` a informaci o novém okně jako skrytý text přímo uvnitř odkazu, ne samostatný `aria-label`. Stejná kontrola pokrývá i dynamicky vytvořené `_blank` odkazy v JavaScriptu a `window.open()`, které musí oddělit nové okno přes `noopener,noreferrer`.
- `composer ci:basic` navíc obsahuje i izolovaný `test:release-smoke`, který v dočasném snapshot repozitáři skutečně provede `build/release.ps1 -DryRun -SkipCi`, ověří čistý git stav po doběhu, zkontroluje výsledný ZIP i checksum a navíc ověří, že `git archive` opravdu respektuje `export-ignore` pravidla pro `build/`, `docs/`, `dist/`, `vendor/`, `node_modules/`, lokální metadata a citlivé konfigurace; ZIP i source archive zároveň musí obsahovat kritické instalační soubory včetně root `.htaccess`, `config.sample.php`, `install.php`, `migrate.php`, default šablony a `uploads/.htaccess`
- `composer ci:full` navíc po `ci:basic` sekvenčně spustí `php build/runtime_audit.php` a `php build/http_integration.php`, takže je vhodný hlavně pro lokální ověření většího balíku změn nebo před releasem; při ručním paralelním spuštění nad stejnou lokální databází sdílený lock v `build/test_run_lock.php` druhý běh pozdrží, protože tyto kontroly používají dočasná testovací nastavení; release skript ho umí spustit přepínačem `-FullCi` a bezpečnou zkoušku release bez zápisu do gitu přes `-DryRun`
- Vypnutý modul se blokuje i v administraci. Hlavní přehledy modulů hlídá manifest `admin_paths` a přímé formulářové, detailové a stav měnící admin endpointy chrání centrální mapa `adminRouteModuleRequirement()` v `auth.php`; HTTP integrace ověřuje i přímý POST na vypnutý modul.
- U registrace a odběrů Newsletteru i Vývěsky `GET` pouze představí požadovanou akci. Změnu provede až tlačítko (`POST` s CSRF). Příjemce nepotřebuje účet ani JavaScript, musí ale povolit cookies relace. Pokud potvrzovací stránka vyprší (po 30 minutách, při změně údajů nebo po otevření více než 12 takových formulářů), znovu otevře původní platný odkaz. Po úspěchu se zobrazí výsledek na adrese bez tokenu. Odhlášení návštěvníka i redakce vyžaduje `POST` s ověřením CSRF. Starý odkaz (`GET`) pouze nabídne potvrzení.
- Vypnutí Newsletteru zastaví i nové aktivace. Z dříve doručeného newsletteru se ale příjemce může dál odhlásit: otevře odkaz a zvolí „Odhlásit odběr novinek“.
- Když poštovní služba nepřijme registrační zprávu, formulář oznámí chybu. Po opravě nastavení pošty lze registraci zopakovat se stejnou adresou. Nový pokus nemění údaje ani heslo čekajícího účtu a neprodlužuje dosud platný odkaz. Prošlý odkaz nahradí novým na 24 hodin. Přijetí e-mailu k odeslání není dokladem doručení.
- Při úpravě článku, stránky, novinky, události, vývěsky nebo receptu se redakční zámek obnovuje každou minutu bez rotace hlavního CSRF tokenu. Platí 15 minut od poslední úspěšné obnovy. Je to upozornění pro spolupracovníky, nikoli zákaz uložení. Otevření stejného záznamu jiným redaktorem platný zámek nepřevezme.
- Po dvou výpadcích spojení editor zobrazí upozornění a zkouší obnovu dál. Při ztrátě zámku, vypršení přihlášení nebo neplatném ověření nenechá zmizet rozepsaný text. **Nezavírejte kartu.** Zkopírujte si změny, podle potřeby se znovu přihlaste v jiné kartě a před uložením porovnejte aktuální verzi. Na lokální koncept se nespoléhejte, například při zakázaném ukládání v prohlížeči nemusí být dostupný.
- GitHub Actions drží dva oddělené workflow: `.github/workflows/ci.yml` pro běžné `push`/`pull_request` s `composer ci:basic` a `.github/workflows/full-ci.yml` pro ruční a noční běh plného `composer ci:full`; plný workflow si připraví MySQL, `config.php`, vestavěný PHP server a čerstvou instalaci CMS, takže runtime audit a HTTP integrace mají vzdálený guardrail bez zpomalení každého commitu
- Oba GitHub Actions workflow používají minimální `contents: read` oprávnění, řízení souběhu a job timeouty, aby se kvalita hlídala s menším oprávněním a bez visících běhů
- `composer format:fix` umí stejnou úzkou sadu helperů lokálně dorovnat do PSR-12 bez zásahu do širšího historického kódu; momentálně pokrývá lint/bootstrap helpery a první stabilní várku sdílených knihoven (`backup`, `comments`, `content`, `definitions`, `filedownloads`, `gallery`, `github`, `mail`, `media_library`, `messages`, `pagination`, `presentation`, `revisions`, `stats`, `theme`, `totp`, `ui`, `uploads`, `webhooks`, `widgets`)
- `composer analyse:strict` už na levelu 6 vedle základních helperů pokrývá 245 stabilizovaných souborů napříč veřejnými entrypointy, sdílenými knihovnami, workflow auditem, redirect guardraily a rozšiřovanou sadou admin workflow pro blogy, stránky, média, formuláře, podcasty, FAQ, události, ankety, místa, rezervace, widgety, komentáře, kontakty, chat, novinky, soubory ke stažení, jídelní a nápojové lístky, kategorie, newsletter, uživatele, galerii, převod obsahu, reorder endpointy a jednoduché akční endpointy; ta část kódu proto nově drží přesnější array kontrakty i bez baseline a bez ignore pravidel
- Veřejné i administrační požadavky dostávají `X-Request-ID`; globální neošetřené chyby a vybrané technické chyby se zapisují jako JSON záznamy se stejným `request_id`, metodou a cestou. Při dohledávání produkční chyby tak stačí porovnat ID z odpovědi nebo monitoringu s PHP logem; u neošetřené chyby se stejný kód zobrazí i na chybové stránce. Strukturovaný zápis se používá i pro dílčí obnovitelné chyby veřejného blogu, detailu článku, vyhledávání, sitemapy, veřejných formulářů, chatu, kontaktu, stažení souboru a newsletterových potvrzovacích akcí, kde má stránka pokračovat ve vykreslení, ale log musí ukázat selhaný zdroj nebo sekci. Stejný bezpečný zápis používají i vybrané administrační přehledy, například media picker/content reference search, formuláře a statistiky, bez ukládání hledaných výrazů, obsahu zpráv nebo tokenů do kontextu logu. Sdílené helpery pro zámky obsahu, revize, widgety, použití médií, formulářové webhooky, e-mailové notifikace, souborové operace a cron cleanup logují jen technický kontext typu operace, entity, zóny, interní tabulky, webhook eventu, hostu endpointu, HTTP stavu, domény příjemce, SMTP fáze, hashe cesty nebo přípony souboru; celé webhook URL, tělo odpovědi protistrany, celé e-mailové adresy, surové SMTP odpovědi ani fyzické cesty k souborům se do logu neukládají.
- `health.php` kromě databáze, privátního úložiště a orientačního stavu záloh uvádí i čas poslední denní SQL zálohy se značkami začátku a konce a čerstvost posledního běhu cronu. Podporuje jen `GET` a `HEAD`; ostatní metody vrací sdílenou JSON `405` odpověď s `Allow: GET, HEAD`, bezpečnostními/no-store hlavičkami a `request_id`. Cron při každém běhu uloží `cron_last_run_at`; health check ho hlásí jako `ok`, `stale` nebo `unknown`, aniž by čerstvá instalace bez prvního cronu hned spadla do chyby. Monitoring odpověď dostává s `Cache-Control: no-store`, aby se nevyhodnocoval starý stav z cache.
- CSP se na veřejných odpovědích posílá i v režimu `Content-Security-Policy-Report-Only`. Prohlížeče tak mohou hlásit podezřelé nebo chybějící zdroje na `csp-report.php`, aniž by se návštěvníkovi rozbil legitimní obsah; běžné inline styly jsou v politice výslovně povolené přes `style-src-elem` a `style-src-attr` a starší inline-style reporty endpoint přijme bez zápisu do JSONL, aby log neplnil očekávaný šum z historických admin šablon. Endpoint přijímá jen `POST`, nepovolené metody odmítá sdílenou JSON `405` odpovědí s `Allow: POST`, chybové JSON odpovědi doplňuje o `request_id`, neposílá cacheovatelný obsah, ukládá jen očištěné JSONL záznamy do privátního úložiště `logs/csp_reports-YYYY-MM-DD.jsonl`, má vlastní rate limit proti zahlcení logů a cron čistí report soubory starší než 30 dní.
- JSON provozní endpointy pro monitoring a CSP reporty posílají vedle `Content-Type: application/json` také `X-Content-Type-Options: nosniff`, aby prohlížeč ani mezilehlá vrstva nehádaly jiný typ obsahu.
- CSP allowlist výslovně obsahuje jen externí zdroje, které CMS samo vkládá pro Google Analytics a volitelný Quill editor. Externí GA/Quill skripty dostávají nonce a runtime audit hlídá, aby se nové CDN skripty v administraci nepřidávaly bez nonce.
- Veřejné theme CSS proměnné se vykreslují přes `<style>` blok s CSP nonce; runtime audit hlídá jak helper v `lib/theme.php`, tak reálný výstup homepage.
- Sdílené UI helpery v `lib/ui.php` používají pro cookie lištu, veřejný admin bar a klávesnicový fallback řazení CSS třídy a `hidden` místo lokálních `style` atributů nebo JS `element.style` mutací; veřejný admin bar je zároveň pojmenovaný skutečným skrytým nadpisem přes `aria-labelledby`. Runtime audit hlídá, aby se starý vzor nevrátil.
- Logo v hlavičce default šablony má název webu jako skutečný skrytý text přímo uvnitř odkazu, ne jako samostatný `aria-label`; čtečky obrazovky tak dostávají stejný název odkazu z DOM obsahu a runtime audit hlídá návrat starého vzoru.
- Pomocné navigace v administraci, například dashboardové rychlé odkazy, sekce nastavení, filtry komentářů, kontaktních a chatových zpráv, odpovědí formulářů, newsletteru, fronty ke schválení a stránkování rezervací, používají heading-backed `aria-labelledby` místo samostatného `aria-label` na navigačním landmarku.
- Číselné odznaky v levé administrátorské navigaci používají viditelné číslo jen vizuálně a úplný stav jako skrytý text uvnitř odznaku, například `3 nových chat zpráv`; nepoužívají samostatný `aria-label`, takže je popisek ověřitelný jako běžný DOM obsah.
- Skupinové prvky mimo navigační landmarky, například jídelní taby, rezervační časové sloty, výsledky anket, veřejný chat a souhrny návštěvnosti, používají `aria-labelledby` napojené na skutečný nadpis nebo legendu místo samostatného `aria-label`.
- Grafy návštěvnosti a provozních statistik v administraci používají nativní `<progress>` prvky pojmenované přes `aria-labelledby` na skutečný text dne/měsíce a hodnoty; pokud je ve sloupci vidět jen číslo, kontext typu `rezervací` nebo `komentářů` je doplněný skrytým textem uvnitř stejné hodnoty.
- Živý náhled šablony používá text v banneru jako název stavové oblasti a veřejný rezervační kalendář má skrytý `<caption>`, takže i tyto výstupy mají skutečný textový popisek místo samostatného `aria-label`.
- Stavová potvrzení ve veřejné autentizační, účtové, newsletterové, formulářové, komentářové, anketní a rezervační části používají `role="status"` nebo `role="alert"` s `aria-atomic="true"` a vlastním textovým uzlem přes `aria-labelledby`, aby potvrzení, chyby a informační stavy nebyly pro čtečky obrazovky anonymní.
- Veřejné chybové alerty u přihlášení, registrace, obnovy hesla, profilu, komentářů, chatu, kontaktu a Form Builderu mají skrytý textový nadpis přímo uvnitř hlášky. U vložitelných formulářů se ID hlášky odvozuje od konkrétního formuláře, aby se při více embedech na jedné stránce neduplikovalo.
- Sdílené veřejné stavové stránky, například potvrzení e-mailu nebo newsletterové potvrzení a odhlášení, používají stejný princip: pokud mají být oznámeny čtečce obrazovky, stavová zpráva má `aria-atomic="true"` a `aria-labelledby` napojené na první textový odstavec zprávy.
- Dostupné dny ve veřejném rezervačním kalendáři mají plný text data a dostupnosti jako skrytý text přímo uvnitř odkazu; viditelné číslo dne a stav zůstávají vizuálně stejné, ale odkaz už nespoléhá na samostatný `aria-label`.
- Pole `Max. rezervací` v editoru rezervačních zdrojů má skutečný skrytý `label` i pro dynamicky přidané sloty; nepoužívá tooltipový `title` jako náhradu popisku pole.
- V přehledu fotografií galerie vypnutá tlačítka `Nahoru` / `Dolů` doplňují důvod vypnutí skrytým textem přímo uvnitř tlačítka; nespoléhají na tooltipový `title`.
- V knihovně médií vypnuté tlačítko `Smazat` u použitého média doplňuje důvod blokace skrytým textem přímo uvnitř tlačítka; nespoléhá na tooltipový `title`.
- Slug pole ve správě blogů a v editoru statických stránek popisují pravidla povolených znaků viditelnou nápovědou přes `aria-describedby`; nepoužívají tooltipový `title` jako jediný nosič instrukcí.
- Časy poslední aktivity na dashboardu zobrazují relativní čas viditelně a přesný čas jako skrytý text přímo uvnitř `<time>`; přesný čas není dostupný jen přes tooltipový `title`.
- Runtime audit plošně hlídá administrační PHP výstupy proti návratu tooltipových `title` atributů; nápovědy, důvody stavů a kontext ovládání patří do viditelného textu, skutečných labelů nebo skrytého textu přímo uvnitř ovládání.
- Hromadné checkboxy `Vybrat vše` i jednotlivé řádkové checkboxy v administračních tabulkách používají skrytý `label` navázaný přes `for` / `id` místo samostatného `aria-label`; runtime audit hlídá zachování těchto popisků, jedinečné řádkové identifikátory i to, aby se starý aria-only vzor nevrátil.
- Ikonová, řadicí a dialogová akční tlačítka v administraci používají viditelný text doplněný skrytým kontextem přímo uvnitř tlačítka: dialogová tlačítka zavření mají skrytý text `Zavřít dialog`, tlačítko `Upravit` v přehledu blogů přidává název konkrétního blogu a tlačítka `Nahoru` / `Dolů` v řazení přidávají název řazené položky bez samostatného `aria-label`. Stejný vzor používají i dynamicky vytvářená tlačítka v content/media pickeru, fallback šipky pro řazení a tlačítka `Odebrat` u voleb anket; fallback šipky zároveň nepoužívají tooltipový `title` jako náhradu názvu tlačítka.
- Seznam widgetů v administraci popisuje každou řazenou položku přes její skutečný název a metadata pomocí `aria-labelledby` / `aria-describedby`; tlačítka `Nastavení` a `Odebrat` mají kontext konkrétního widgetu jako skrytý text uvnitř tlačítka, takže se přístupný název neliší od viditelného ovládání.
- Dynamická tlačítka `Odebrat` ve formuláři anket a v editoru zdrojů rezervací mají kontext akce jako skrytý text uvnitř tlačítka, takže nově přidané možnosti, sloty i blokované dny zůstávají čitelné pro čtečky obrazovky bez samostatného `aria-label`.
- Editor zdrojů rezervací používá skutečné skryté `label` prvky i pro checkboxy zavřených dnů v otevírací době a pro existující i dynamicky přidané blokované dny; čtečky obrazovky tak dostanou stabilní název pole bez samostatného `aria-label`.
- Content/media picker v administraci načítá sdílený statický stylesheet `admin/assets/content-reference-picker.css` místo generovaného inline `<style>` helperu v `lib/ui.php`; runtime audit hlídá návrat lokálních stylů i zachování tříd pro dialog, překryv a výsledky vyhledávání.
- Veřejný layout default šablony používá pro fallback kopírování odkazu a obsahu do schránky sdílenou třídu `.clipboard-fallback-control` místo JS `element.style` mutací; runtime audit hlídá návrat inline stylování do layoutu.
- Tlačítka `Kopírovat odkaz` na veřejných detailových stránkách včetně detailu fotografie galerie používají viditelný text doplněný skrytým kontextem uvnitř tlačítka místo samostatného `aria-label`; layoutový clipboard skript si před potvrzením ukládá původní HTML a po oznámení `Zkopírováno!` ho obnoví, aby skrytý kontext zůstal zachovaný.
- Veřejné šablony načítají styly pro skip link, `.sr-only`, cookie lištu a veřejný admin bar ze sdíleného `assets/public-core.css` místo generovaného inline a11y `<style>` helperu.
- Samostatné systémové obrazovky `install.php`, `migrate.php` a `maintenance.php` načítají společný statický stylesheet `assets/standalone.css` místo lokálních inline `<style>` bloků; maintenance stránka má zároveň skip link na hlavní obsah.
- Nouzová chybová stránka načítá `assets/error.css` a antispamový honeypot používá sdílenou třídu `.honeypot-field` ve veřejném i administračním CSS, takže ani tyto pomocné výstupy nepotřebují lokální inline styly.
- Přihlašovací obrazovky administrace včetně 2FA načítají sdílený statický stylesheet `admin/assets/login.css` místo generovaného inline `<style>` helperu v `lib/ui.php`; runtime audit hlídá návrat lokálních stylů i zachování tříd pro skip link, focus stav, TOTP pole a sekundární akci. Kontrastní tokeny loginu a administračního layoutu jsou zároveň měřené přes `contrast_focus_guardrails`, včetně focusu, skip linku, informačních panelů, inline štítků, hranic inputů/tlačítek, forced-colors fallbacku a disabled ovládacích prvků bez průhlednostního dimmingu.
- Runtime audit `text_spacing_guardrails` hlídá core CSS proti vzorům, které mohou při uživatelském zvětšení řádkování, mezer mezi písmeny a mezer mezi slovy schovat text: záporné `letter-spacing`, `text-overflow: ellipsis`, line clamp a `!important` zámky na text-spacing vlastnostech. SEO preview v administraci proto dlouhé titulky a popisy zalamuje místo ořezu.
- Sdílený admin stylesheet má mobilní baseline pro 320 px / 400 % scénáře: navigace se skládá nad obsah, hlavní obsah má menší padding, tabulky používají lokální horizontální scroll přes `.table-responsive`, komplexní gridy v médiích, statistikách, Form Builderu, odpovědích formulářů, správě šablon, checkbox skupinách a souhrnných kartách padají do jednoho sloupce, flex řádky s daty/volbami se na malé šířce skládají pod sebe, dlouhé fieldsety nesmí roztahovat hlavní obsah přes min-content šířku a malé řadicí ovladače, běžná tlačítka, checkbox/radio ovladače, sekundární action odkazy i přímé akční odkazy v odstavcích mají minimální target size. Browser ověření při 320 px pokrylo media, widgets, statistics, Form Builder, přehled formulářů, comments, contact, chat, reservations, food, downloads, gallery, importy, content picker, reprezentativní dlouhé formuláře a podcastové přehledy; tabulkové moduly mají doplněné responzivní wrappery tabulek a skryté datové tabulky grafů jsou schované přes wrapper, aby neroztahovaly stránku. Runtime audit `admin_mobile_reflow_guardrails` hlídá, aby se tento baseline neztratil.
- Administrace profilu používá pro sekce hesla, TOTP 2FA, veřejného autora, avatar a odesílací akci sdílené utility třídy a atribut `hidden` místo lokálních `style` atributů nebo JS `element.style` mutací; runtime audit hlídá, aby se starý vzor nevrátil.
- Správa vzhledu a šablon v administraci používá sdílené utility třídy pro katalog šablon, barevné náhledy, theme settings a import/export balíčků místo lokálního `<style>` bloku a inline `style` atributů; barevné tečky se vykreslují přes SVG `fill` bez inline CSS.
- Import portable ZIP balíčku šablony používá sdílenou upload validaci pro stav PHP uploadu, ověření dočasného souboru a prázdný soubor ještě před tím, než začne vlastní package kontrola manifestu, povolených statických assetů a velikostních limitů.
- Statistiky v administraci používají sdílené utility třídy pro filtr období, souhrnné karty a grafy místo lokálních `style` atributů; grafy se vykreslují přes sémantický `<progress>`, takže runtime audit hlídá, aby se nevrátily staré inline výšky sloupců.
- Souhrnné karty v administraci používají stejné popisky jako veřejný widget statistik: `Online`, `Dnes`, `Měsíc` a `Celkem`, vždy s popiskem před hodnotou.
- Podrobné statistiky obsahují blok `Nejčtenější statické stránky`. Zahrnuje zveřejněné globální i blogové stránky za vybrané období. Historické dny používají denní souhrny, dnešek živá data. Filtr modulu se týká jen výkonu obsahu a jeho exportu.
- Měsíční grafy zahrnují běžný měsíc do dneška a pět předchozích kalendářních měsíců, nezávisle na filtru období. U rezervací rozhoduje termín konání, u komentářů se započítávají jen schválené a čekající příspěvky. Čtečka nabízí hodnoty v samostatných tabulkách.
- Při zapnutém modulu Ke stažení obsahují podrobné statistiky také blok `Ke stažení`. Ukazuje dosavadní lokální stažení, otevření externích zdrojů a jejich součet u aktuálně zveřejněných položek; filtr období se na tyto čítače nevztahuje, návštěvy detailů jsou v bloku `Výkon obsahu` a externí otevření neprokazuje dokončené stažení na cílovém webu.
- Podrobné statistiky obsahují blok `Výkon obsahu`. Ten kombinuje dlouhodobé denní agregace a dnešní živá raw data, ukazuje souhrn podle modulů, nejčtenější obsah, největší nárůsty proti předchozímu stejně dlouhému období a filtr podle modulu. Agregace neukládají IP hashe, user-agenty ani raw referrery, takže mohou zůstat dostupné i po vyčištění krátkodobých raw návštěv.
- Při částečném úklidu se menším zbytkem podrobných návštěv nepřepisují uložené denní počty. Nové záznamy jiných stránek s vlastním ID se zpracují i při shodě celkového počtu za den. Z chybějících podrobností nelze zpětně obnovit už ztracené součty ani spolehlivě rozlišit nové a původní návštěvy téže položky. Tyto tabulky neupravujte ručně.
- Výchozí období je posledních 30 dní včetně dneška, nejvýše lze vybrat 3650 dní. Neplatné datum nebo nedostupný modul nejdřív opravte ve filtru. U záznamů s ID se změna adresy nepočítá jako nový obsah. U nedostupné položky se neukazuje historický titulek ani odkaz. Unikátní návštěvníci jsou součet po dnech a u modulů také po položkách, nikoli počet různých osob za celé období.
- V části **Správa modulů** nastavíte uchování podrobností na 1 až 3650 dní. Zkrácení může být nevratné. Úklid nemaže podrobnosti za první nedopočtený den ani za novější dny.
- Cron i otevření statistik zpracují v jedné dávce nejvýše sedm nedopočtených dnů od nejstaršího. Počítají se dny s chybějícími součty, nikoli návštěvy. Do dokončení se místo neúplného přehledu **Výkon obsahu** i jeho CSV zobrazí vysvětlení. Po dokončení otevřete statistiky znovu.
- **Přepočet probíhá:** v **Záznamech cronu** srovnejte počty zbývajících dní, například 9 a při dalším běhu 2. Pokud počet klesá, nechte cron pracovat. **Provoz webu** ukazuje stav ke konci posledního běhu cronu, nikoli živé počítadlo. Dokončení dříve hlášeného přepočtu zaznamená cron jednou, i když poslední dny mezitím zpracovala administrace.
- **Přepočet nepostoupil:** ověřte, zda se počet zbývajících dní sníží při dalším běhu. **Přepočet selhal:** v provozním logu PHP vyhledejte podle času záznam `statistics aggregation failed`. Po chybě se místo neznámého počtu dní nezobrazuje nula. Starší záznamy cronu se zpětně nemění.
- CSV export v bloku `Výkon obsahu` je pouze pro přihlášenou administraci a před stažením vyžaduje review interních metrik, období, filtru modulu, počtu řádků a potvrzení oprávnění. Potvrzený export posílá bezpečné no-store/noindex/nosniff hlavičky a obsahuje jen agregovaná pole: modul, název obsahu, typ, veřejnou URL, zobrazení, unikátní návštěvníky, předchozí období a změnu.
- Podrobné statistiky obsahují blok `Odkud návštěvníci přišli`. Zobrazuje externí odkazující stránky za zvolené období z raw návštěvnických dat, tedy jen v rámci nastavené retence. Referrer se ukládá bez query stringu a fragmentu, aby se do statistik zbytečně nedostaly tokeny nebo jiné citlivé parametry URL; interní přechody v rámci vlastního hostu se nezobrazují.
- Dashboard administrace používá sdílené panely, souhrnné karty, metadata tabulek a sémantický `<progress>` pro mini graf návštěvnosti místo lokálních `style` atributů; runtime audit hlídá, aby se do přehledu nevrátily inline barvy, výšky nebo starý vizuální graf.
- JSON-LD strukturovaná data pro veřejné moduly se vykreslují přes sdílený helper s CSP nonce. Runtime audit hlídá, aby se structured-data výstupy nevracely k surovým non-nonced `<script type="application/ld+json">` blokům.
- Veřejná default šablona obsluhuje potvrzení akcí přes `data-confirm` a tisk přes `js-print-page` v nonce skriptu layoutu. Runtime audit zároveň hlídá, aby se do veřejných view souborů nevracely inline `onclick` handlery.
- Jednoduché destruktivní formuláře v administraci používají `data-confirm` i na úrovni formuláře; globální nonce skript poslouchá událost `submit`, takže potvrzení zůstává funkční i při klávesnicovém odeslání a nemusí se psát jako inline `onsubmit`.
- Dlouho běžící administrační formuláře používají `data-submit-once`, aby se po odeslání změnil text tlačítka a zabránilo se opakovanému kliknutí bez inline `onclick` handlerů.
- Editor anket v administraci používá pro přidávání a odebírání možností odpovědi datové atributy a delegovaný listener v nonce skriptu formuláře, ne inline `onclick` handlery.
- Editor formulářů v administraci používá sdílené admin CSS třídy pro základní nastavení, potvrzovací e-mail, webhooky, editor polí a náhled potvrzení místo lokálních `style` atributů; runtime audit hlídá, aby se čistě prezentační inline styly do form builderu nevracely. Checkboxy v části pro přidání nového pole používají přímo svůj viditelný label a kontext skupiny z legendy; checkboxy existujících polí přidávají kontext konkrétního pole skrytým textem uvnitř stejného labelu, aby se přístupný název nelišil od textu, který vidí uživatel.
- Formulář anket v administraci používá sdílené utility třídy pro časová pole, editor možností, SEO sekci, akční odkazy a výsledky ankety místo lokálních `style` atributů. Výsledky jsou vykreslené nativním `<progress>`, takže dynamická šířka proužku už není uložená v inline CSS.
- Veřejné výsledky anket v default šabloně používají nativní `<progress>` pojmenovaný přes `aria-labelledby` na viditelný text odpovědi a viditelný výsledek hlasování místo vnořeného prvku s dynamickým inline `width`; runtime audit hlídá, aby se starý CSS-only proužek ani samostatný `aria-label` nevrátil.
- Veřejný přehrávač podcastové epizody je pojmenovaný skrytým textem v DOM přes `aria-labelledby`, ne samostatným `aria-label`, takže čtečky obrazovky dostanou stabilní název a audit může ověřit existující cílový prvek.
- Nastavení webu v administraci používá sdílené admin CSS třídy pro navigaci sekcí, profil webu, komentáře, notifikace, vlastní kód, náhled loga a favicon i akční tlačítko místo lokálního `<style>` bloku a lokálních `style` atributů; runtime audit hlídá návrat starého vzoru.
- Rezervační formuláře v administraci používají datové atributy a nonce skripty pro přepínání polí, práci se sloty a blokovanými dny. Runtime audit zároveň hlídá, aby se do admin PHP souborů nevracely inline `onclick`, `onchange`, `onsubmit` ani `oninput` atributy.
- WordPress/eStránky importy v administraci používají sdílené panelové a formulářové utility pro výsledky, náhled importu, informační boxy, výběr cílového blogu a downloader fotografií místo lokálních `style` atributů; runtime audit hlídá, aby se tyto styly do importních nástrojů nevracely.
- Záloha databáze, hlavní JSON export, CSV export odpovědí Form Builderu, CSV export výsledků anket, hromadné akce galerie, sdílené generic bulk mazání a Koš v administraci používají sdílené utility třídy pro popisy a akční formuláře místo lokálních `style` atributů; runtime audit hlídá, aby se čistě prezentační inline styly do těchto obrazovek nevracely. Koš zároveň slouží jako review krok pro WCAG `3.3.4`: trvalé smazání zobrazuje konkrétní typ, název a datum smazání, vyžaduje potvrzovací checkbox u položky a server odmítne purge bez potvrzení. Ruční SQL záloha, JSON export, CSV export odpovědí, CSV export výsledků anket i ZIP export galerie mají obdobný review krok pro citlivý nebo interně dopadající export, vyžadují potvrzení oprávnění ke stažení a server odmítne nepotvrzený download bez attachmentu i audit logu. Sdílené `bulkActions()` mazání vyžaduje `confirm_bulk_delete` a server odmítne nepotvrzenou `delete` akci před cleanupem, smazáním nebo audit logem.
- Přehled vývěsky a FAQ v administraci používá sdílené utility třídy pro rychlé odkazy, filtry, metadata, malé štítky a akční formuláře místo lokálních `style` atributů; runtime audit hlídá, aby se čistě prezentační inline styly do těchto přehledů nevracely.
- Přehledy novinek, událostí a míst v administraci používají sdílené utility třídy pro filtry, vyhledávací pole, metadata v tabulkách a akční formuláře místo lokálních `style` atributů; runtime audit hlídá, aby se čistě prezentační inline styly do těchto přehledů nevracely.
- Přehledy stažení a jídelních lístků v administraci používají sdílené utility třídy pro filtry, rychlé odkazy, skupinové nadpisy, metadata a akční formuláře místo lokálních `style` atributů; runtime audit hlídá, aby se čistě prezentační inline styly do těchto přehledů nevracely.
- Přehledy podcastů a epizod v administraci používají sdílené utility třídy pro filtry, vyhledávací pole, metadata v tabulkách, pager a akční formuláře místo lokálních `style` atributů; runtime audit hlídá, aby se čistě prezentační inline styly do těchto přehledů nevracely.
- Přehled alb a fotografií galerie v administraci používá sdílené utility třídy pro filtry, hromadné akce, cesty v tabulkách, náhledy fotografií a akční formuláře místo lokálních `style` atributů; runtime audit hlídá, aby se čistě prezentační inline styly do těchto přehledů nevracely.
- Přehled uživatelů a pozice modulů v administraci používají sdílené utility třídy pro autorské štítky, kompaktní seznamy blogů a řadicí seznam modulů místo lokálních `style` atributů; runtime audit hlídá, aby se čistě prezentační inline styly do těchto menších přehledů nevracely.
- Detaily kontaktních a chatových zpráv v administraci používají sdílenou třídu pro zachování řádků dlouhého textu místo lokálního `style` atributu; runtime audit hlídá, aby se čistě prezentační inline styly do těchto detailů nevracely.
- Import, historie newsletteru a 2FA přihlášení v administraci používají CSS třídy pro odsazení akcí, zalomení dlouhého obsahu newsletteru a vzhled 2FA kódu místo lokálních `style` atributů; runtime audit hlídá, aby se tyto drobné prezentační styly nevracely přímo do HTML atributů.
- Kategorie vývěsky, FAQ a stažení v administraci používají sdílené utility třídy pro přidání, inline editaci a mazání kategorií místo lokálních `style` atributů; runtime audit hlídá, aby se čistě prezentační inline styly do těchto menších taxonomií nevracely.
- Kategorie a lokality rezervací v administraci používají sdílené utility třídy pro filtry, přidávací formuláře, inline editaci a mazání místo lokálních `style` atributů; runtime audit hlídá, aby se čistě prezentační inline styly do těchto rezervačních číselníků nevracely.
- Přehled rezervací, ruční vytvoření rezervace, detail rezervace a editor zdrojů rezervací v administraci používají sdílené admin CSS třídy a atribut `hidden` pro přepínané části formulářů místo lokálního `<style>` bloku, lokálních `style` atributů nebo JS `element.style` mutací; runtime audit hlídá návrat starého vzoru i u dynamicky přidávaných slotů a blokovaných dnů. Detail rezervace zároveň používá pro stavové změny review text a serverově ověřený potvrzovací checkbox, aby nepotvrzený POST nezměnil stav ani historii.
- Knihovna médií v administraci používá sdílené admin CSS třídy pro upload, filtry, grid médií, hromadné akce, individuální delete review, detail metadat a přehled použití místo lokálních `style` atributů; runtime audit hlídá návrat starého vzoru.
- Kategorie a štítky blogu v administraci používají sdílené utility třídy pro výběr blogu, inline editaci taxonomií, tlačítka a mazací formuláře místo lokálních `style` atributů. Stejný směr drží i sdílený helper hromadných akcí, který používá `admin-fieldset-card` a `field-help--flush`.
- Pořadí stránek a odkazů blogu v administraci používá sdílené utility třídy pro popis, řadicí seznam, stavové poznámky, formulář externího odkazu a tlačítkový řádek místo lokálních `style` atributů. Stav přetahování se přepíná CSS třídou a runtime audit hlídá, aby se inline styly do obrazovky nevracely.
- Přehledy chatu, kontaktních zpráv a komentářů v administraci používají sdílené utility třídy pro filtry, hledání, hromadné akce, stavové poznámky a akční formuláře místo lokálních `style` atributů; runtime audit hlídá, aby se čistě prezentační inline styly do těchto přehledů nevracely.
- Audit log v administraci používá sdílené utility třídy pro popis stránky, filtry a zalomení dlouhých detailů akce místo lokálních `style` atributů; runtime audit hlídá, aby se čistě prezentační inline styly do přehledu nevracely. CSV export audit logu je dostupný přes kontrolní obrazovku s aktuálním filtrem, povinným potvrzením oprávnění a bezpečnými no-store/noindex/nosniff download hlavičkami.
- Kontrola integrity v administraci používá sdílené administrační CSS třídy pro stavové panely, výsledky kontroly, akční řádek a informační blok místo lokálního `<style>` bloku nebo `style` atributů. Důvěryhodná baseline se ukládá atomicky do privátního úložiště, její vytvoření i obnova vyžaduje výslovné serverové potvrzení a chyba zápisu nezničí předchozí snapshot. Scan zahrnuje také PHP šablony v `themes/` a PHP či ochranné `.htaccess` soubory v `uploads/`; runtime audit hlídá návrat prezentačních i bezpečnostních regresí.
- Přehled článků blogu v administraci používá sdílené utility třídy pro filtry, hromadné akce, náhledové tlačítko a poznámku pod tabulkou místo lokálních `style` atributů; runtime audit hlídá, aby se čistě prezentační inline styly do přehledu nevracely.
- Editor článku blogu v administraci používá sdílené utility třídy pro zámek obsahu, převod na stránku, informace o autorovi, taxonomie, plánování publikace, SEO, interní poznámku, stav článku, akční řádek a WYSIWYG wrapper místo lokálních `style` atributů nebo JS `element.style` mutací; runtime audit hlídá, aby se čistě prezentační inline styly do formuláře nevracely.
- Přehled newsletteru v administraci používá sdílené utility třídy pro rozložení, fieldset, poznámky a stav čekajícího odběratele místo lokálních `style` atributů; runtime audit hlídá, aby se čistě prezentační inline styly do tohoto přehledu nevracely.
- Přehled formulářů, správa přesměrování a compose obrazovka newsletteru používají sdílené utility třídy pro filtry, metadata, inline editaci a pomocné texty místo lokálních `style` atributů; runtime audit hlídá, aby se čistě prezentační inline styly do těchto obrazovek nevracely.
- Detail odpovědi formuláře v administraci používá sdílené administrační CSS třídy pro workflow pole, GitHub issue návrh, odpověď odesílateli, historii a mazací formulář místo lokálního `<style>` bloku nebo `style` atributů; runtime audit hlídá návrat obou starých vzorů.
- Správa modulů a tým blogu v administraci používají sdílené utility třídy pro checkbox labely, výběr blogu, odsazené fieldsety, akční řádky a kompaktní seznamy dalších blogů místo lokálních `style` atributů; runtime audit hlídá, aby se tyto prezentační styly nevracely.
- Historie revizí, přehled zdrojů rezervací a editor alba galerie používají sdílené utility třídy pro diff, filtry, metadata a akční řádky místo lokálních `style` atributů; runtime audit hlídá, aby se čistě prezentační inline styly do těchto obrazovek nevracely.
- Přehled statických stránek a odpovědí formulářů v administraci používá sdílené utility třídy pro filtry, hromadné akce, metadata a akční formuláře místo lokálních `style` atributů; runtime audit hlídá, aby se čistě prezentační inline styly do těchto přehledů nevracely.
- Navigace webu a přehled anket v administraci používají sdílené utility třídy pro řadicí seznam včetně stavu přetahování, popisy, filtry, metadata a stavové štítky místo lokálních `style` atributů nebo JS `element.style` mutací; runtime audit hlídá, aby se čistě prezentační inline styly do těchto obrazovek nevracely.
- Přesun článků mezi blogy v administraci používá sdílené utility třídy pro cílový blog, přehled vybraných článků, mapování kategorií a štítků a akční řádky místo lokálních `style` atributů; runtime audit hlídá, aby se čistě prezentační inline styly do této obrazovky nevracely.
- Editor FAQ v administraci používá sdílené utility třídy pro popis formuláře, kompaktní SEO textareu, WYSIWYG odpověď, zveřejnění a akční odkazy místo lokálních `style` atributů; runtime audit hlídá, aby se čistě prezentační inline styly do tohoto formuláře nevracely.
- Editor jídelních a nápojových lístků v administraci používá sdílené utility třídy pro popis formuláře, datumová pole, zveřejnění, aktuálnost, WYSIWYG rám a akční odkazy místo lokálních `style` atributů nebo JS `style` mutací; runtime audit hlídá, aby se čistě prezentační inline styly do tohoto formuláře nevracely.
- Editor položek ke stažení v administraci používá sdílené utility třídy pro popis formuláře, WYSIWYG popis, checkboxy, náhled obrázku, stav publikace a akční odkazy místo lokálních `style` atributů; runtime audit hlídá, aby se čistě prezentační inline styly do tohoto formuláře nevracely.
- Editor vývěsky v administraci používá sdílené utility třídy pro upozornění na zámek obsahu, popisy, WYSIWYG detail, plánované publikování, checkboxy, náhled obrázku a akční odkazy místo lokálních `style` atributů; runtime audit hlídá, aby se čistě prezentační inline styly do tohoto formuláře nevracely.
- Editor událostí v administraci používá sdílené utility třídy pro upozornění na zámek obsahu, termín konání, WYSIWYG popis, checkboxy, náhled obrázku, stav publikace a akční odkazy místo lokálních `style` atributů nebo JS `style` mutací; runtime audit hlídá, aby se čistě prezentační inline styly do tohoto formuláře nevracely.
- Editor novinek v administraci používá sdílené utility třídy pro upozornění na zámek obsahu, informaci o autorovi, plánované publikování, interní poznámku, SEO sekci a akční odkazy místo lokálních `style` atributů; runtime audit hlídá, aby se čistě prezentační inline styly do tohoto formuláře nevracely.
- Editor statických stránek v administraci používá sdílené utility třídy pro upozornění na zámek obsahu, převod stránky na článek, popis formuláře, checkboxy, plánované publikování, interní poznámku, WYSIWYG rám a akční odkazy místo lokálních `style` atributů nebo JS `style` mutací; runtime audit hlídá, aby se čistě prezentační inline styly do tohoto formuláře nevracely.
- Blogové administrační obrazovky, základní obsahové administrace pro vývěsku, novinky, události a znalostní bázi, galerie, jídelní či nápojové lístky, statické stránky, podcasty, ankety, zajímavá místa, rezervace, chat, dashboard, profily autorů, fronta ke schválení, soubory ke stažení, knihovna médií a formuláře u odkazů otevíraných v novém okně nepřepisují viditelný text přes `aria-label`; informaci o novém okně přidávají jako skutečný skrytý text uvnitř odkazu, takže čtečky i audity pracují se stejným názvem jako vidící uživatelé.
- Editor fotografií galerie v administraci používá sdílené utility třídy pro náhled fotografie, viditelnost, pomocný text hromadného uploadu a akční odkazy místo lokálních `style` atributů; runtime audit hlídá, aby se čistě prezentační inline styly do tohoto formuláře nevracely.
- Editor zajímavých míst v administraci používá sdílené utility třídy pro popis formuláře, WYSIWYG detail, souřadnice, náhled obrázku, checkboxy, stav publikace a akční odkazy místo lokálních `style` atributů; runtime audit hlídá, aby se čistě prezentační inline styly do tohoto formuláře nevracely.
- Editor uživatelských účtů v administraci používá sdílené utility třídy pro heslo, veřejného autora, avatar, checkboxy, veřejný profil a akční odkazy místo lokálních `style` atributů nebo JS `style` mutací; runtime audit hlídá, aby se čistě prezentační inline styly do tohoto formuláře nevracely.
- Editory podcastového pořadu a epizody v administraci používají sdílené utility třídy pro popisy formulářů, gridy metadat, checkboxy, WYSIWYG popis, náhledy artworku, stav publikace a akční odkazy místo lokálních `style` atributů; runtime audit hlídá, aby se čistě prezentační inline styly do těchto formulářů nevracely.
- Editor newsletterové rozesílky v administraci používá sdílené utility třídy pro WYSIWYG wrapper místo JS `style` mutací; runtime audit hlídá, aby se čistě prezentační inline styly do tohoto formuláře nevracely.
- Fronta ke schválení v administraci používá sdílené utility třídy pro filtrační navigaci, rychlý přehled, souhrnné karty, inline akční formuláře a náhled komentáře místo lokálních `style` atributů; runtime audit hlídá, aby se čistě prezentační inline styly do této obrazovky nevracely.
- Společný layout administrace používá statický stylesheet `admin/assets/layout.css` s verzovanou URL podle `filemtime()` pro navigaci, informaci o přihlášeném uživateli, autosave banner, počítadlo editoru, SEO náhled, patičku a sdílené utility třídy místo velkého generovaného inline `<style>` bloku v `admin/layout.php`. Runtime audit hlídá link, cache-busting i návrat starých inline fragmentů, aby se CSP postupně méně opírala o historický inline fallback a aby se nové přístupnostní CSS neblokovalo starou cache prohlížeče.
- Hlavní administrativní navigace ve společném layoutu je pojmenovaná skutečným nadpisem `Administrace` přes `aria-labelledby` a klientský live region už nekopíruje ani nemaže serverem vyrenderované stavové nebo chybové hlášky. Veřejná administrační lišta je také pojmenovaná skrytým nadpisem a dekorativní ikony v jejích odkazech jsou skryté před čtečkami obrazovky.
- `robots.txt` se generuje přes `robots.php`, podporuje jen `GET` a `HEAD`, zakazuje indexaci administrace a citlivých upload adresářů a odkazuje na aktuální sitemapu. Stejné čtecí omezení metod používají také XML sitemapa, globální, blogové i podcastové RSS feedy, ICS export událostí, veřejné souborové/media endpointy a read-only administrační endpointy včetně agregovaných statistik CSV, příloh formulářů a vyhledávání obsahu pro media picker. Hlavní JSON export CMS, CSV export odpovědí Form Builderu a CSV export výsledků anket používají samostatný GET review krok a potvrzený POST download. Discovery výstupy jako `robots.txt`, sitemapa, RSS feedy a ICS posílají `Content-Type`, `X-Content-Type-Options: nosniff`, případný `Content-Disposition` a `HEAD` odpovědi přes sdílený helper, aby je prohlížeč neinterpretoval mimo deklarovaný textový, XML, RSS nebo kalendářový typ. Statické inline soubory, například thumby, galerie, místa a podcastové obrázky nebo obaly, používají sdílený souborový helper pro MIME typ, cache, `Content-Disposition` s ASCII fallbackem i UTF-8 `filename*`, `ETag`, `Last-Modified`, podmíněné `304 Not Modified`, `nosniff` a `HEAD` odpovědi; chráněné souborové downloady i PDF preview posílají stejný formát názvu souboru a `nosniff` přes download helper. Podcastové audio zůstává specializované kvůli podpoře `Range`, ale používá stejný UTF-8 `Content-Disposition`, `ETag`, `Last-Modified`, `nosniff`, `HEAD` odpovědi a pro nerange veřejné požadavky také podmíněné `304 Not Modified`. U souborů `HEAD` posílá jen hlavičky, bez těla souboru. Nepodporované metody u těchto read-only endpointů procházejí stejným `requireHttpMethods()` jako citlivé tokenové akce a vrací jednotnou `405` odpověď s `Allow: GET, HEAD`, `Cache-Control: no-store, max-age=0`, `X-Robots-Tag: noindex, nofollow, noarchive`, `Referrer-Policy: no-referrer`, `X-Content-Type-Options: nosniff` a textovým typem odpovědi. Canonical URL v SEO metadatech přijímají jen bezpečné interní cesty nebo platné `http://` / `https://` adresy bez přihlašovacích údajů, řídicích znaků a protocol-relative tvaru.
- Pokud read-only discovery endpoint nemůže vrátit požadovaný výstup, například chybějící blogový RSS feed, podcastový RSS feed nebo ICS export události, používá sdílený `sendReadOnlyNotFoundResponse()`. Odpověď zůstává textová, necacheovaná, neindexovaná, neposílá referrer, má `nosniff` a u `HEAD` vrací jen hlavičky.
- Chybějící nebo nepřístupné soubory z veřejných souborových a media endpointů vrací textovou `404` odpověď se stejnými `no-store`, `noindex`, `no-referrer` a `nosniff` hlavičkami, aby se podvržené nebo soukromé souborové URL neukládaly v cache ani indexu.
- Chybějící nebo nepřístupné přílohy formulářových odpovědí v administraci používají stejný bezpečný souborový fallback: odpověď zůstává textová, necacheovatelná, neindexovaná, neposílá referrer, má `nosniff` a u `HEAD` vrací jen hlavičky. Stažení přílohy zároveň sdílí UTF-8 `Content-Disposition` helper s ostatními downloady, takže české názvy souborů zůstávají čitelné i v administračních exportech.
- Běžné veřejné HTML 404 stránky pro chybějící obsah používají sdílený `renderPublicNotFoundPage()`. Detailové moduly tak posílají jednotné `Content-Type: text/html; charset=UTF-8`, `Cache-Control: no-store`, `X-Robots-Tag: noindex, nofollow, noarchive`, `Referrer-Policy: no-referrer`, `X-Content-Type-Options: nosniff` a přístupný nadpis z veřejné `not-found` šablony.
- Interní administrační JSON akce, které mění stav přes AJAX, jsou POST-only. Při jiné metodě procházejí sdíleným `requireJsonHttpMethods()` a vrací `405` s `Allow: POST`, JSON tělem, `request_id` a stejnými `Content-Type`, `no-store`, `noindex`, `no-referrer` a `nosniff` hlavičkami jako běžné administrační JSON odpovědi. Vlastní JSON odpovědi provozních a administračních endpointů používají sdílený `sendJsonResponse()`, takže status code, `request_id`, UTF-8 bezpečné kódování a ukončení odpovědi zůstávají konzistentní. Malé AJAX akce pro obnovu zámku obsahu a řazení obsahu tak zůstávají dohledatelné a nechávají chybu v administraci spárovat s technickým logem.
- Read-only JSON endpoint pro vyhledávání obsahu v media pickeru používá stejný administrační JSON helper a vrací stejné diagnostické `request_id` i u prázdných výsledků, takže lze dohledat konkrétní hledání bez ukládání hledaného textu do logového kontextu.
- Provozní JSON endpointy `health.php` a `csp-report.php` posílají přes sdílené helpery vedle `Cache-Control: no-store` a `X-Content-Type-Options: nosniff` také `X-Robots-Tag: noindex, nofollow, noarchive`, `Referrer-Policy: no-referrer` a jednotné JSON `405` odpovědi s `request_id`, aby monitoring a CSP reporty neputovaly přes cache, index nebo referrer a pravidla se časem nerozjela.
- Session vrstva používá strict mode, cookies-only režim a vypnuté session ID v URL. Přihlašovací flow regeneruje session ID a runtime audit hlídá i bezpečné cookie atributy `HttpOnly` a `SameSite=Strict` včetně sladěného mazání cookie při odhlášení, aby se snížilo riziko session fixation.
- Dlouhé administrační formuláře používají lokální autosave a při odeslání ukládají také recovery kopii konceptu. Pokud během editace vyprší session, content-lock heartbeat vrátí JSON 401 a zapíše do live regionu textové upozornění, že rozepsaný obsah se dál ukládá lokálně a před odesláním je potřeba znovu se přihlásit. Standalone admin login při návratu z chráněné administrační URL zobrazí status navázaný na formulář, po přihlášení vrátí uživatele zpět a připomene možnost obnovit lokální záložní koncept.
- Běžné administrační HTML odpovědi včetně loginu, 2FA a potvrzení migrace posílají `Cache-Control: no-store, max-age=0`, `Pragma: no-cache`, `Expires: 0`, `X-Robots-Tag: noindex, nofollow, noarchive` a `Referrer-Policy: no-referrer`, aby se citlivé administrační obrazovky zbytečně nevracely z cache po odhlášení nebo na sdíleném počítači, neměly se indexovat a jejich URL se neposílala dál jako HTTP referer.
- Citlivé veřejné tokenové a odhlašovací endpointy, například potvrzení e-mailu, potvrzení nebo odhlášení newsletteru, reset hesla, zrušení rezervace přes e-mailový token a veřejné odhlášení, posílají stejné `no-store`, `noindex` a `Referrer-Policy: no-referrer` hlavičky. Sociální crawler cache výjimka pro sdílený obsah se u těchto URL výslovně nepoužije; běžné sociální náhledy dostávají krátce cacheovatelnou odpověď s `Vary: User-Agent`, aby sdílená cache nemíchala crawler variantu s běžným návštěvníkem. Rezervační token se nepropíše do SEO metadat a tokenová URL se neposílá dál jako HTTP referer. Nepovolené metody u těchto citlivých endpointů procházejí sdíleným `requireHttpMethods()` a vrací jednotnou `405` odpověď s přesným `Allow`, `Cache-Control: no-store, max-age=0`, `X-Robots-Tag`, `Referrer-Policy: no-referrer`, `X-Content-Type-Options: nosniff` a textovým typem odpovědi.
- Stejnou necacheovatelnou ochranu používá také historický endpoint newsletter widgetu. Kvůli kompatibilitě zůstává dostupný, ale už neukládá odběratele ani neposílá potvrzovací e-mail; pouze přesměruje na zabezpečenou stránku odběru s captchou.
- Akce **Obnovit** u lokálního konceptu zachová obsah a běžné datové volby, ale zruší zaškrtnutí potvrzení kritických akcí v obnovovaném formuláři. Platí to i pro staré koncepty a záložní kopii z posledního odeslání. Je-li potřeba nové potvrzení, čtečka dostane stavové oznámení. Před odesláním proto znovu zkontrolujte dopad a vědomě potvrďte akci; běžné automatické ukládání aktuální zaškrtnutí neruší. **Zahodit** odstraní koncept bez změny aktuálních hodnot formuláře.
- Odhlášení posílá `Clear-Site-Data: "cache"`, takže prohlížeč po ukončení session zahodí cache webu. CMS záměrně nemaže storage ani všechny cookies, aby se neztratily neuložené autosave koncepty nebo cookie preference; session cookie se maže cíleně.
- Veřejné i administrační odpovědi posílají `Permissions-Policy`, `Cross-Origin-Opener-Policy: same-origin`, `Origin-Agent-Cluster: ?1`, `X-XSS-Protection: 0`, `X-Download-Options: noopen` a `X-Permitted-Cross-Domain-Policies: none`, takže CMS zakazuje nepoužívaná prohlížečová API, izoluje top-level okna i runtime podle originu, vypíná zastaralý XSS auditor ve starších prohlížečích, omezuje otevírání stažených souborů v kontextu webu a odmítá staré cross-domain policy soubory. CMS záměrně neblokuje clipboard, fullscreen ani legitimní externí iframe/audio/video embedy, proto nezavádí COEP/CORP.
- Administrační stažení citlivějších exportů, například potvrzený JSON export CMS, potvrzený CSV export odpovědí formulářů, potvrzený CSV export výsledků anket, přílohy formulářových odpovědí, SQL záloha databáze, potvrzený ZIP export galerie nebo potvrzený ZIP export šablony, posílají přes sdílený attachment/download helper `Cache-Control: no-store, max-age=0`, `Pragma: no-cache`, `X-Robots-Tag: noindex, nofollow, noarchive`, `Referrer-Policy: no-referrer`, `X-Content-Type-Options: nosniff` a jednotný `Content-Disposition` s ASCII fallbackem i UTF-8 `filename*`, aby se exporty zbytečně necachovaly, neindexovaly, neposílaly administrační URL jako referrer, české názvy souborů zůstaly čitelné a prohlížeč je neinterpretoval mimo deklarovaný typ. JSON export, CSV export odpovědí Form Builderu, CSV export výsledků anket, SQL záloha, ZIP export galerie a ZIP export šablony navíc před odesláním attachmentu vyžadují review citlivosti nebo dopadu exportu a potvrzení oprávnění.
- Ruční SQL záloha v administraci a automatická denní záloha z cronu používají stejný exportní helper. Ten exportuje jen CMS tabulky s bezpečným názvem, ověřuje výsledek `SHOW CREATE TABLE` a čte explicitní seznam zapisovatelných sloupců v jednom snímku InnoDB. Například `cms_pages.slug_scope_id` zůstane v definici, ale hodnoty dopočítá databáze. Ruční administrační stažení navíc před odesláním attachmentu vyžaduje potvrzení review textu o citlivosti exportu. Hlavní JSON export používá obdobný review text, který upozorňuje na obsah, nastavení, metadata, zprávy, komentáře, volitelně přenášené potvrzené odběratele bez tokenů; CSV export odpovědí Form Builderu stejným způsobem upozorňuje na osobní údaje, interní poznámky, štítky, přiřazení a aktuální filtr. ZIP export galerie upozorňuje na fotografie a názvy alb nebo souborů a sdílí potvrzení s hromadným mazáním alb; ZIP export šablony upozorňuje na přenos manifestu, uložené vizuální konfigurace a statických assetů.
- Pro stažení potřebujete na serveru volné místo na dočasný SQL soubor. Při chybě se místo přílohy vrátí formulář; po nápravě znovu potvrďte stažení. U cronu není soubor `.part` hotová záloha. Po přerušení nechte cron zápis zopakovat. Starší zálohy mohou mít správné zakončení, ale přesto chybné vkládání počítaných sloupců. Po aktualizaci pořiďte novou ruční zálohu.
- **Zkouška obnovy:** SQL obsahuje příkazy pro nahrazení tabulek. Importujte jej jen do prázdné oddělené testovací databáze. Ověřte počty záznamů, adresy stránek a znaky s diakritikou. Webové soubory, konfiguraci i soukromé přílohy musíte zajistit samostatně. Kopie s osobními údaji po ověření bezpečně odstraňte.
- `php build/runtime_audit.php` ověřuje runtime guardrails včetně release ZIP pravidel, rate limitingu a přístupnosti; u veřejných vyhledávacích formulářů, filtračních navigací, drobečkové navigace, stránkování, obsahových embed bloků a dalších pomocných navigací hlídá i skutečné nadpisy napojené přes `aria-labelledby`, přes `contrast_focus_guardrails` měří baseline kontrast textu, focusu, skip linku a hranic ovládacích prvků, přes `text_spacing_guardrails` hlídá CSS proti text-spacing blokátorům a přes `admin_mobile_reflow_guardrails` hlídá mobilní baseline administrace
- `php build/accessibility_conformance_audit.php` kontroluje všech 55 kritérií WCAG 2.2 A/AA, shodu matice s ACR, traceability částečně podporovaných kritérií a povinný accessibility impact review s automatizovaným důkazem u citlivých změn; běží i v `composer ci:module-ready`
- `php build/http_integration.php` ověřuje důležité HTTP scénáře

---

## Kompletní seznam widgetů

U widgetů článků zkontrolujte po přesunu obsahu také zvolený blog. Neplatný výběr nemá nahrazovat obsah jiného blogu. U galerie se odkaz na vybrané album liší od odkazu na celou galerii. Chybějící náhled nemusí znamenat ztrátu fotografie: ověřte odkaz na detail a dostupnost souborů.

Widgety lze přidávat do tří zón: `homepage`, `sidebar`, `footer`.

**Přidání a změna zóny.** Nejdříve vyberte cílovou zónu, potom použijte tlačítko Přidat pro zvolený typ. Pro přesun do jiné zóny otevřete Nastavení widgetu, změňte zónu a uložte. Widget se zařadí na konec cílové zóny. Bez JavaScriptu otevře Nastavení běžný formulář.

**Pořadí.** Tlačítka Nahoru a Dolů jsou dostupná pro každou zónu s více položkami. Se zapnutým JavaScriptem lze použít i Ctrl a šipky nebo přetažení. Bez něj se po přesunu načte náhled. Před jinou akcí použijte **Uložit pořadí** u dané zóny. Stejný postup platí pro přehled ve Správě blogů: po uložení bude první blog výchozí. Vlastní pořadí v hlavním menu upravujte v Navigaci webu.

**Chyby a souběžné úpravy.** Neplatný počet nebo odkaz opravte u označeného pole. Při návratu z chyby se jednorázově obnoví rozepsané nastavení, nikoli souhlas s odebráním. Nedostupný zdroj lze ponechat, nebo výslovně zvolit jiný. Widget s omezením na již smazaný zdroj se automaticky nerozšíří na veškerý obsah. Když někdo mezitím změnil widget, blog nebo pořadí, otevřete aktuální přehled a zkontrolujte ho znovu. Po aktualizaci CMS obnovte staré otevřené karty.

| Widget | Popis |
|--------|-------|
| Úvodní text | Hlavní textový blok pro domovskou stránku s podporou HTML a snippetů |
| Nejnovější články | Články z vybraného blogu; pod odkazem zobrazuje datum publikace, přibližnou dobu čtení a počet přečtení |
| Novinky | Poslední novinky |
| Doporučený obsah | Výběr z blogu, vývěsky, ankety nebo newsletteru |
| Vývěska | Poslední oznámení |
| Nadcházející události | Nejbližší plánované akce |
| Anketa | Aktivní hlasování |
| Newsletter | Odkaz na zabezpečenou stránku pro přihlášení k odběru novinek |
| Ke stažení | Poslední položky ke stažení |
| FAQ | Často kladené otázky |
| Zajímavá místa | Výběr z turistického adresáře |
| Nejnovější epizody podcastu | Poslední epizody |
| Vybraný formulář | Konkrétní veřejný formulář (jen pokud existuje alespoň jeden aktivní) |
| Náhled galerie | Výběr posledních veřejných fotografií jako responzivní náhledový grid |
| Vyhledávání | Vyhledávací pole a tlačítko `Hledat` |
| Kontaktní údaje | Adresa, telefon, e-mail |
| Sociální sítě | Odkazy na vyplněné profily Facebook / YouTube / Instagram / X |
| Statistiky návštěvnosti | Přehled `Online / Dnes / Měsíc / Celkem` |
| Vlastní HTML | Libovolný HTML kód |

Widgety respektují stav modulů – vypnutý modul se v nabídce widgetů nezobrazuje.

Veřejné widgety v sidebaru a footeru používají skutečné viditelné nadpisy jako název oblasti. Náhled galerie se zároveň styluje přes šablonové CSS třídy, takže se do HTML nevkládají inline layout styly. Widget `Vyhledávání` má svůj `role="search"` formulář pojmenovaný přes skrytý `legend`, takže ho čtečky obrazovky najdou jako samostatný search landmark. Widget `Newsletter` zobrazuje úvodní text a odkaz na `/subscribe.php`; samotné zadání e-mailu probíhá až na zabezpečené stránce odběru s CSRF ochranou, honeypotem, rate limitingem a serverově ověřenou captchou. Widget `Sociální sítě` u odkazů otevíraných v novém okně doplňuje bezpečné `rel="noopener noreferrer"` a informaci „otevře se v novém okně“ vkládá jako skrytý text přímo do odkazu.

Dialog `Nastavení` u widgetu nově používá skutečné `fieldset` a `legend` pro základní i typově specifická nastavení. Skrytá pole se při změně typu widgetu zároveň deaktivují, takže se nedostanou ani do tab orderu, ani do odeslaného formuláře. Prezentační styly přehledu widgetů, dialogu a drag stavu jsou uložené ve sdílené admin CSS vrstvě, ne v lokálním `<style>` bloku ani v lokálních `style` atributech.

Zároveň ale platí, že i aktivní widget se může dočasně nevykreslit. Typické důvody:

- vypnutý modul
- vypnuté sledování návštěvnosti u widgetu Statistiky návštěvnosti
- chybějící obsah, například žádné veřejné články, fotky nebo události
- prázdná konfigurace, například žádné odkazy v widgetu Sociální sítě
- neplatná vazba na formulář, album, pořad nebo blog

Správa widgetů tyto stavy nově ukazuje přímo v přehledu textem `Na webu se teď nezobrazí: ...`, takže správce nemusí zkoušet metodou pokus–omyl, proč je blok aktivní, ale na webu se neukazuje.

Odebrání widgetu nejdřív popíše konkrétní název, typ, zónu a dopad na veřejné zobrazení. Akce vyžaduje potvrzovací checkbox `confirm_widget_delete_<id>`; chybějící potvrzení se vrátí na přehled s textovým alertem a field-level chybou u checkboxu, aniž by se widget nebo audit log změnil.

Praktická poznámka k footeru:

- odkazy na sociální sítě už se nenastavují v `Obecných nastaveních`, ale přímo ve widgetu `Sociální sítě`; odkazy se otevírají bezpečně v novém okně a čtečkám obrazovky tuto skutečnost oznamují
- odkaz `Vyhledávání` je nahrazen widgetem s vlastním hledacím polem
- odkaz `Odběr novinek` je nahrazen widgetem, který vede na zabezpečenou stránku odběru newsletteru s captchou
- veřejné statistiky návštěvnosti se už nezapínají samostatným checkboxem v `Správě modulů`; zobrazí se jen při aktivním modulu Statistiky, zapnutém sledování návštěvnosti a aktivním widgetu

---

## Content picker – podrobnosti

Content picker je přístupný dialog v HTML editoru, který umožňuje:

- Vyhledat existující články, stránky a další veřejný obsah
- Vložit interní odkaz na nalezený obsah
- Vložit hotový HTML blok
- Vložit galerii nebo fotografii podle typu obsahu
- Vložit veřejný formulář nebo anketu jako živý embed
- Vložit obsahovou kartu pro download, podcast, epizodu, místo, událost nebo oznámení
- Vložit přímý odkaz ke stažení
- Vložit audio/video přehrávač přes snippety nebo přímé akce
- Vložit PDF náhled z veřejného PDF v knihovně médií

Podporované obsahové snippety v HTML editoru:

- `[audio]...[/audio]`
- `[video]...[/video]` pro přímé video soubory i běžné YouTube URL
- `[video src="/uploads/media/video.mp4" captions="/uploads/media/video.cs.vtt" srclang="cs" descriptions="/uploads/media/video-popis.cs.vtt"][/video]` pro přímé video s WebVTT titulky a zvukovým popisem
- `[pdf]...[/pdf]`
- `[code]...[/code]`
- `[gallery]slug-alba[/gallery]`
- `[form]slug-formulare[/form]`
- `[poll]slug-ankety[/poll]`
- `[download]slug-polozky[/download]`
- `[podcast]slug-poradu[/podcast]`
- `[podcast_episode]slug-poradu/slug-epizody[/podcast_episode]`
- `[place]slug-mista[/place]`
- `[event]slug-udalosti[/event]`
- `[board]slug-oznameni[/board]`

Praktické poznámky:

- Samostatnou starší značku `<embed>` s odkazem na YouTube Kora převede při vykreslení na přehrávač s přímým odkazem. Není třeba znovu ukládat článek. Pokud chybí `title`, přehrávače se v textu rozliší číslem. Redaktor může dodat popisný název a přepis přes `[video title="Jízda autobusem" transcript="/prepis"]…[/video]`. Ukázky kódu ani přímé WebM soubory se nepřevádějí.
- Formulář a anketu vkládejte ze stejného webu. Pokud je nastaveno přesměrování, vložený formulář zobrazí po úspěšném odeslání potvrzení s odkazem „Pokračovat“ mimo rámec. Při samostatném otevření přesměruje automaticky jako dosud.
- Pokud vidíte prázdný rámec, zkontrolujte aktuální `.htaccess` nebo příklad Nginx v README. U vloženého detailu (`?embed=1`) a veřejného náhledu PDF má být jediná hodnota `X-Frame-Options: SAMEORIGIN` a v obou politikách CSP `frame-ancestors 'self'`. Běžný detail má mít `DENY` a `'none'`.
- U veřejného PDF z knihovny médií nabízí picker akci `Vložit PDF náhled`, která vloží robustní shortcode navázaný na konkrétní médium.
- PDF snippet vykreslí inline náhled dokumentu přes interní same-origin preview endpoint a pod ním ponechá i odkaz `Otevřít PDF samostatně`.
- Starší PDF snippety, které už mají v obsahu jen cestu `/uploads/media/...`, fungují zpětně bez ruční úpravy.
- YouTube URL ve video snippetu se převádí na vložený `youtube-nocookie.com` přehrávač a zachová i čas začátku z parametrů `t` nebo `start`.
- Přímý video snippet umí atribut `captions` pro WebVTT soubor (`.vtt`), `srclang` pro jazyk titulků a `caption_label` pro název stopy. Pro zvukový popis důležitých vizuálních informací umí také `descriptions`, `description_lang` a `description_label`. Audio i video snippet umí atribut `transcript` s odkazem na přepis a `transcript_label` pro text odkazu.
- V čistém HTML editoru použijte nástroj `Jazyk části textu`, pokud je vybraný úsek v jiném jazyce než stránka. Helper vloží například `<span lang="en">open source</span>`. Stejný helper je dostupný i u veřejně renderovaných taxonomických popisů, například u kategorií/štítků/sérií blogu, kategorií vývěsky, typů akcí a kategorií/sérií Ke stažení.
- URL ve snippetech pro audio, video, titulky, popisové stopy, přepisy a PDF musí být buď úplná `http://` / `https://` adresa bez přihlašovacích údajů, nebo interní absolutní cesta začínající jedním lomítkem, například `/uploads/media/soubor.pdf`. Protocol-relative adresy `//example.com/...` se z bezpečnostních důvodů odmítají.
- Shortcode `[code]...[/code]` je určený pro kopírovatelný obsah, například příkazy, konfiguraci, kód nebo jiné krátké texty; na veřejném webu zobrazí blok s tlačítkem `Kopírovat do schránky`.
- Obsahové karty a vložené bloky ze snippetů mají skrytý nadpis napojený přes `aria-labelledby`, takže je uživatel čtečky obrazovky najde i navigací po nadpisech.
- Při vložení obrázku z knihovny médií picker zachová `alt` atribut, ale nevkládá automatický `figcaption` z názvu média. Pokud médium nemá vyplněný alternativní text, vloží se `alt=""`, který lze v editoru ručně upravit.
- Externí iframe a externí audio/video embedy ve veřejném HTML obsahu jsou podporované přes CSP, pokud je cílový zdroj sám dovolí.
- Dialog content/media pickeru používá pro otevření a zavření atribut `hidden`, sdílené CSS třídy a `admin-modal-open` na těle stránky. Nevkládá lokální `style` atributy ani nemění `element.style`, takže méně zatěžuje CSP reporty a drží konzistentní fokusové chování.

---

## Ankety – režimy hlasování, výsledky, plánování a SEO

Z detailu se návštěvník může vrátit na stejnou stránku aktivních anket nebo archivu včetně hledání. Po překročení limitu výběru může opravit označené možnosti. Při dočasném omezení počtu pokusů vyčká podle hlášky a hlas odešle znovu. Pokud se mezitím změnilo zadání, musí možnosti vybrat znovu.

Modul ankety podporuje jednoduché hlasování jednou odpovědí i vícevýběrové ankety. Výsledky už nemusí být veřejné hned po hlasování; správce může rozhodnout, zda se ukážou vždy, po hlasování, až po uzavření nebo vůbec ne. Modul zároveň drží konzistentní veřejnou viditelnost s widgety, sitemapou a vyhledáváním, má revize a základní SEO workflow.

Při změně popisu nebo viditelnosti výsledků musí hlasující znovu zkontrolovat zadání. Poděkování za přijatý hlas patří jen relaci, z níž byl odeslán, nikoli každému, kdo otevře stejný odkaz. U vícevýběru se procenta vztahují k počtu hlasujících, takže jejich součet může přesáhnout 100 %. Stav uzavřené ankety je vidět i bez zveřejnění výsledků.

### Co se nastavuje u ankety

Každá anketa může mít:

- otázku a slug
- volitelný popis
- stav `Aktivní` nebo `Uzavřená`
- časové okno `Začátek` a `Konec`
- typ hlasování `Jedna možnost` nebo `Více možností`
- limit vybraných odpovědí u vícevýběru
- viditelnost výsledků `Po hlasování`, `Vždy`, `Až po uzavření` nebo `Neveřejné`
- 2 až 10 odpovědí
- volitelný `meta title`
- volitelný `meta description`

Pokud SEO pole nevyplníte, veřejný detail použije fallback z otázky a krátkého shrnutí.

### Aktualizace vlastní šablony anket

Pokud používáte dodanou šablonu, nemusíte ji ručně upravovat. Máte-li ve vlastním motivu kopii `views/modules/polls-index.php`, porovnejte ji s aktuální výchozí šablonou. V hlasovacím formuláři ponechte CSRF i ochranu proti robotům a vedle skrytého pole CSRF přidejte:

```php
<input type="hidden" name="ballot_review" value="<?= h(pollBallotReview($poll, $options)) ?>">
```

Použijte stejnou anketu a stejné pořadí možností jako u zobrazených voleb. Bez této hodnoty server hlas neuloží. Při chybě výběru propojte zprávu s volbami podle výchozí šablony. V detailu vykreslujte výsledky jen při platném `$resultsVisible`, v přehledech a na úvodní stránce ověřte `results_visible` u dané ankety. Chybějící počet neznamená nulu.

### Přenos anket mezi weby

Nový JSON export vynechá koš, hlasy i identifikátory hlasujících. U starších exportů bez příznaku smazání nelze koš zpětně rozlišit. Před přenosem proto raději vytvořte čerstvý export v aktualizovaném CMS.

Import přeskočí celou anketu, pokud její číslo už na webu používá jiná anketa, zůstala k němu data nebo chybějí platné možnosti. Pořadí odpovědí se zachová, jejich interní čísla se přidělí znovu. Po dokončení importu zkontrolujte souhrn přenesených a přeskočených anket.

### Úpravy po zahájení hlasování

Před prvním hlasem lze upravit otázku, možnosti, jejich pořadí, režim i limit výběru. Bez JavaScriptu vyplňte dva až deset řádků, prázdné řádky se vynechají. Slug lze nechat vygenerovat. Čas zadávejte společně s datem.

Jakmile někdo hlasuje, význam lístku už nelze změnit. Pro jinou otázku nebo jinou sadu odpovědí založte novou anketu. Dál můžete změnit popis, stav, termíny, viditelnost výsledků, slug a SEO údaje. Tabulka výsledků vždy používá uložené odpovědi, ne rozepsaný návrh.

Pokud se anketa mezitím změnila, otevřete znovu editor nebo kontrolu exportu a ověřte aktuální údaje. Do koše se z otevřené karty neukládá. Změní-li se před odesláním podoba hlasovacího lístku, návštěvník musí zkontrolovat novou otázku a možnosti a hlasovat znovu. To platí i pro formuláře otevřené před nasazením této změny.

### Jak funguje veřejná viditelnost

- Veřejný index nově používá stejný helper jako widget ankety, vyhledávání a sitemapu.
- Aktivní anketa se zobrazuje jen v době, kdy je opravdu otevřená pro hlasování.
- Archiv zahrnuje ukončené ankety a ankety uzavřené ručně.
- Pokud změníte slug ankety, stará veřejná adresa se uloží jako redirect na nový canonical tvar.

### Co je nové v administraci

- Přehled anket nově umí fulltext `q`, filtr podle stavu a stránkování.
- Po uložení, smazání nebo hromadné akci se návrat drží ve stejném filtru a na stejné stránce přehledu.
- Editor obsahuje fieldset `Nastavení hlasování`, kde se volí režim, limit vícevýběru a viditelnost výsledků.
- Editor nově obsahuje SEO pole `Meta titulek` a `Meta popis`.
- Revize zachycují otázku, slug, popis, stav, termíny, režim hlasování, viditelnost výsledků, možnosti i SEO metadata.
- Odkaz `Přejít na kontrolu CSV exportu výsledků` zobrazí tabulku všech možností, počtů a procent včetně možností bez hlasů. Po kontrole potvrďte oprávnění ke stažení. Soubor neobsahuje identifikátory hlasujících. U otevřené ankety se počty mohou do stažení ještě změnit.

### Veřejný výpis a detail

Veřejná stránka anket nově podporuje:

- přepínání `Aktivní ankety / Archiv`
- fulltextové hledání v otázce a popisu
- stránkování i při aktivním dotazu
- zachování filtru a vyhledávacího dotazu při listování

Detail ankety respektuje zvolený režim hlasování:

- u jedné možnosti vykreslí rádio tlačítka
- u vícevýběru vykreslí checkboxy a jasně oznámí limit výběru
- limit se ověřuje i serverově, takže podvržený formulář neuloží více možností
- výsledky se zobrazí jen podle nastavené viditelnosti
- když výsledky nejsou přístupné, výpis ani úvodní stránka neukazují počet hlasujících; úvodní stránka neposuzuje osobní hlas návštěvníka
- při vícevýběru se jeden hlasující započte jednou, každá jeho volba zvlášť. Procenta se vztahují k hlasujícím, jejich součet tedy může přesáhnout 100 %
- neexportují se jednotlivé hlasy
- ochrana proti opakovanému hlasování používá anonymní hlasovací session nad stávajícím hash modelem

Hlasování, editor i trvalé mazání používají společný transakční zámek ankety. Pokud správce mezitím anketu uzavře, změní režim/limit nebo odstraní dosud neodhlasovanou možnost, odeslaný hlas se znovu ověří podle aktuálních dat. Možnost s již uloženým hlasem nelze z editoru odstranit. Neplatný hlas nezapíše ani část vícevýběru ani prázdnou hlasovací session.

Odmítnutý formulář ponechá vybrané existující odpovědi; vysvětlení je připojené ke skupině voleb. Skutečné selhání databáze má hlášku `Hlas se nepodařilo uložit. Zkuste to prosím znovu.`, ne tvrzení o předchozím hlasování. Trvalé smazání odstraní možnosti, hlasy, hlasovací sessions, revize a redirecty mířící na anketu v jedné transakci. Požadavek z koše nesmí odstranit vazby aktivní ankety; běžné hromadné mazání dál vyžaduje potvrzení.

Stejná kontrola stavu koše před prvním mazáním platí napříč moduly. Aktivní nebo mezitím obnovené položky se odmítnou bez úklidu jejich dat, i když je odeslán potvrzený požadavek se správným ID. U běžné větve koše proběhne úklid vazeb i položky v jedné transakci; při databázové chybě zůstanou zachované například sekce, položky, varianty, poptávky a revize Food. Potvrzovací checkbox je nadále povinný. Automatizovaná matice zahrnuje všechny typy koše; nejde o náhradu ruční kontroly vybrané položky před smazáním.

### Export a import

Export/import anket přenáší:

- samotnou anketu
- její možnosti odpovědí
- typ hlasování, limit vícevýběru a viditelnost výsledků
- stav a časové okno
- SEO pole

Nepřenáší se:

- jednotlivé hlasy
- hlasovací sessions
- agregované výsledky hlasování v CSV exportu; ten se stahuje samostatně po kontrole a potvrzení oprávnění

### Co patří do README a co sem

- [README.md](../README.md) stručně říká, že ankety podporují jedno- i vícevýběrové hlasování, plánování, veřejné hledání, slug URL, SEO fallbacky, CSV export a revize.
- Tento dokument popisuje konkrétní redakční workflow, chování výsledků, veřejnou viditelnost, časování a pravidla exportu/importu.

---

## Knihovna médií – veřejné a soukromé soubory

Vyhledávání bere znaky `%` a `_` doslova. Při listování i návratu z editoru zůstávají filtry zachované. Když se nahraje jen část souborů, před dalším pokusem zkontrolujte výpis, kolekci a viditelnost. Znovu vyberte pouze neúspěšné soubory. Pokud kolekce mezitím zmizela, zvolte cíl znovu.

### Souběžné úpravy a import médií

Po aktualizaci spusťte `migrate.php`. Přidá místní číslo revize média. Před obnovením staré karty si poznamenejte rozpracované úpravy.

- Když systém odmítne uložení kvůli novější revizi, ponechte otevřenou kartu s rozepsanými údaji. V nové kartě otevřete aktuální záznam, porovnejte hodnoty a přeneste jen zamýšlené změny. Smazanou kolekci úprava staré verze neobnoví.
- U kolekce před nahráním zkontrolujte výchozí viditelnost. Když se nastavení mezitím změní, vyberte znovu kolekci i soubory. Změna kolekce existujícího média sama o sobě nezmění viditelnost.
- Při náhradě souboru, zveřejnění soukromého média nebo odebrání kolekce potvrďte konkrétní akci. Pro hromadné zveřejnění a smazání jsou potvrzení oddělená. Před zahájením se kontroluje celý výběr na aktuální stránce. Po dokončení zkontrolujte počet přeskočených souborů, například médií používaných v obsahu.
- Při přenosu přes JSON se kolekce propojují podle slugu a shody nastavení, nikoli podle místního čísla. Knihovna zachová čísla médií kvůli odkazům v obsahu. Obsazené číslo, kolize názvu včetně odvozených obrázků nebo nejednoznačná kolekce znamenají přeskočení záznamu. Zkontrolujte souhrn importu i odkazy v přeneseném obsahu. Soubory přeneste samostatně se zachováním veřejného a soukromého úložiště.

Knihovna médií už není jen jednoduchý seznam uploadů. Nově funguje jako bezpečnější centrální správa souborů pro editor, content picker i interní staff workflow.

### Co se u média nově spravuje

Každé médium může mít:

- `alt text`
- `caption`
- delší popis
- `credit`
- licenci a licenční URL
- zařazení do kolekce médií
- viditelnost `Veřejné / Soukromé`

Veřejná média dál mohou používat veřejné stránky a content picker. Soukromá média jsou určená pro interní workflow a nepůjčují se do veřejného pickeru.

### Kolekce médií

Kolekce slouží jako archivní vrstva nad starším polem `folder`. Správce může u kolekce nastavit:

- název, slug a popis
- výchozí viditelnost nových uploadů
- výchozí kredit, licenci a licenční URL
- pořadí kolekce v administraci

Když se nové médium nahraje do kolekce, převezme její výchozí viditelnost, kredit a licenci. Existující média se tím zpětně nepřepisují. Smazání kolekce nesmaže žádné soubory; média se jen od kolekce odpojí.

### Bezpečnostní pravidla

- Nové SVG uploady jsou zakázané.
- Starší SVG soubory zůstávají v knihovně, ale nechovají se jako obrázkové preview assety.
- Soukromé soubory, SVG, TXT a historické aktivní přípony se servírují přes kontrolované endpointy; nebezpečné typy pouze jako příloha ke stažení, ne jako HTML stránka.
- Přímé `/uploads/media/...` odkazy zůstávají jen pro povolené veřejné typy. Nové uploady používají příponu podle ověřeného MIME, nikoli libovolnou příponu z názvu uploadu.

Náhrada a přesun nejprve připraví nové soubory v neveřejném úložišti, ověří odvozené obrázky a ponechá možnost návratu při chybě zápisu. Pokud selže i samotný rollback filesystemu, v soukromém úložišti zůstanou recovery kopie a log hlásí nutnost zásahu. Inventuru historických HTML/JS/SVG uploadů a opravu ručně vložených přímých odkazů musí provést správce před RC; samotný zákaz veřejné cesty jejich obsah z disku nemaže.

### Mazání a kontrola použití

Před smazáním knihovna nově kontroluje, jestli se médium používá:

- ve strukturovaných modulech
- v HTML obsahu
- ve vložených odkazech a známých embed patternách

Pokud je médium použité, smazání je zablokované a administrace ukáže nalezená místa použití.

Pokud médium použité není, individuální smazání vyžaduje review text a checkbox `confirm_media_delete_<id>`. Bez potvrzení se soubor ani databázový záznam nesmaže a audit log se nezapíše; po potvrzení CMS odstraní také odvozené miniatury.

### Co je nové v administraci

- seznam médií má filtry podle typu, viditelnosti, uploadera a stavu použití
- seznam médií umí filtrovat podle kolekce a podle kontroly metadat: `Chybí alt text`, `Chybí kredit/licence` nebo `Neúplná metadata`
- fulltext prochází jméno souboru, `alt text`, `caption`, popis, `credit`, licenci i název kolekce
- po uploadu, úpravě, náhradě souboru i mazání se používá PRG návrat, takže refresh neopakuje POST
- médium lze nahradit novým souborem ve stejné MIME rodině bez rozbití existujících referencí
- knihovna médií přijímá WebVTT soubory (`.vtt`) pro titulky a zvukový popis ve video shortcodu
- bulk akce umí přepnout na `Veřejné`, `Soukromé`, přiřadit kolekci, doplnit výchozí kredit/licenci z kolekce a smazat nepoužitá média
- společný upload helper při přípravě adresáře, nahrazení existujícího cíle a finálním přesunu uploadu zapisuje případné selhání do strukturovaného logu s hashem cesty
- pokud při přesunu, náhradě nebo úklidu originálu, miniatury či WebP varianty selže souborová operace, CMS ji zapíše do strukturovaného logu s hashem cesty a příponou souboru, ne s plnou fyzickou cestou

Content/media picker dál nabízí jen veřejná média. Výsledky vyhledávání ale nově ukazují i kolekci, delší popis a licenční metadata, aby editor poznal správný soubor ještě před vložením. Vložené HTML obrázku se tím nemění: picker dál zachovává `alt` atribut a nevkládá automatický `figcaption` z názvu souboru.

### Co patří do README a co sem

- [README.md](../README.md) stručně říká, že knihovna médií podporuje `public/private`, kolekce, metadata, licence, canonical media helpery, blokaci mazání používaných souborů a náhradu souboru.
- Tento dokument popisuje konkrétní redakční workflow, kolekce, bezpečnostní pravidla a chování správy médií v administraci.

## Digitální obchod

V úzkém okně se u širokého přehledu posouvá jen tabulka. Klávesou Tab na ni přejdete, šipkami vlevo a vpravo zobrazíte další sloupce. Platí také pro **Moje objednávky** a detail objednávky. Při hlášení neplatného přihlášení se znovu přihlaste k návštěvnickému účtu a zkontrolujte košík. Host bez účtu může i nadále použít soukromý odkaz z e-mailu.

V košíku Enter v poli množství aktualizuje počty. Jednotlivou položku lze odebrat tlačítkem nebo nastavením počtu na nulu. Pokud zákazník košík mezitím změnil v jiné kartě, vychází další úprava z aktuálního košíku. Před potvrzením zákazník vidí, zda nakupuje s účtem, nebo jako host.

Změna bankovního účtu, názvu platby, obsahu košíku nebo údajů nabídky může vyžadovat novou rekapitulaci. Při změně přihlášení se údaje předchozího zákazníka nepřevezmou. Po obnově webu zkontrolujte také soukromé soubory produktů. Při chybějícím či nečitelném souboru nebo nesouladu velikosti zůstane detail viditelný, ale prodej položky se nenabídne. V košíku se pak zobrazuje součet jen dostupných položek, nikoli konečná částka.

### Online odstoupení

Zákazník před zpřístupněním obsahu najde v soukromém detailu objednávky odkaz `Odstoupit od smlouvy`. Po rekapitulaci samostatně potvrdí své rozhodnutí; jméno, e-mail a číslo smlouvy se předvyplní z objednávky. Prohlášení se uloží s UTC časem a potvrzení přijde jako trvalá HTML/textová příloha. Nevyžaduje se registrace. Odstoupení zastaví dodání i u již zaplacené objednávky, ale samo peníze nevrací: správce musí provést vrácení a teprve potom zaznamenat skutečnou refundaci a opravný doklad. Po řádně odsouhlaseném zpřístupnění digitálního obsahu zůstávají práva z vad a kontakt pro reklamace; běžné online odstoupení se nenabízí.

Soukromý odkaz ke stažení platí 365 dní od zpřístupnění objednávky; běžné opakování e-mailu tuto dobu neprodlužuje. Stažený soubor tím nezaniká a jeho licence se řídí podmínkami produktu. Před zaplacením je soukromý odkaz k objednávce platný 365 dní od přijetí. Přihlášený vlastník má také přístup ke svému přehledu objednávek.

### Spuštění a právní kontrola

Modul `shop` je výchozím stavem vypnutý. Po záloze spusťte `migrate.php`, povolte Digitální obchod v nastavení modulů a jako superadmin otevřete jeho nastavení. Vyplňte jméno/název prodejce, adresu, IČO, telefon, e-mail a údaj o příslušném zápisu; u plátce/OSS také DIČ. Nastavte důvěryhodnou HTTPS `site_url`, banku, podporované země, sazby podle druhu obsahu a právní texty. Prodej povolte až po jejich výslovné kontrole.

První verze je pro českého prodejce a spotřebitele, také zahraniční, v jedné měně CZK. Není určena pro B2B reverse charge, automatické registrace OSS, odvody daně, daňová přiznání nebo univerzální prodej do každé jurisdikce. Volba neplátce neznamená automaticky nulovou daň v zahraničí. Konkrétní režim, osvobození a sazby musí ověřit účetní/daňový poradce. Neaktivní nebo chybějící pravidlo země nákup nepovolí.

OSS není automaticky české plátcovství. Kromě neplátce, plátce a plátce v OSS lze zvolit neplátce v tuzemsku / identifikovanou osobu v OSS. Tato kombinace vyžaduje DIČ; tuzemské sazby musejí zůstat nulové, zahraniční pravidla se ověřují samostatně. Nastavení nenahrazuje skutečnou registraci v daném režimu.

Obchodní podmínky musí odpovídat skutečné smlouvě: cena včetně daně, způsob a okamžik dodání, funkčnost/kompatibilita a aktualizace digitálního obsahu, reklamace, kontakty, odstoupení včetně vzorového formuláře a mimosoudní řešení sporů. Ochrana soukromí má vysvětlit zákonný účel a dobu uchování objednávek; nejde o souhlas s marketingem. CMS neposkytuje hotové univerzálně platné právní texty. Zkontrolujte pravidla ČOI a Finanční správy v [implementačním dokumentu](digital-shop-design.md).

### Katalog a soubory

Vytvořte aktivní kategorii, produkt s cenou v korunách, popisem, požadavky, licencí a informací o aktualizacích. Nahrajte skutečný soubor. Balíčky se nerozbalují ani nespouštějí; chráněné soubory se ukládají do `KORA_STORAGE_DIR/shop/files` mimo veřejný web pod SHA-256 jménem. Pouhé skrytí produktu nesmaže dříve zakoupenou verzi. Náhrada produktu ponechá původní soubor a neměnné objednávkové snapshoty.

Zálohujte soukromé úložiště včetně `shop/secret.key` odděleně a bezpečně společně s databází. Ztráta klíče znemožní přečtení zašifrovaných Fio/objednávkových tokenů. Veřejný ZIP ani JSON export soukromé soubory neobsahuje. Při výslovném přenosu katalogu hlavním správcem se nové kategorie, produkty, daňová pravidla a účty uloží neaktivní. Import nemění stav prodeje, nepřenáší údaje prodávajícího, právní texty, klíče, objednávky, faktury ani pohyby. Kolize adresy kategorie přeskočí i její produkty. Znovu doplňte soubory a před aktivací vše ověřte. Pokud k IBAN zadáte i číslo účtu, musí se shodovat. Místo čísla můžete použít název účtu bez lomítka. Metoda s rozdílnými údaji je v přehledu označená jako nedostupná a nelze ji použít pro novou objednávku. U metody s existujícími objednávkami nelze číslo změnit. Vypněte ji pro nové objednávky, založte novou a znovu potvrďte připravenost prodeje. Bankovní údaje přijatých objednávek se nepřepisují.

### Nákup a doklady

Zákazník nakupuje jako host nebo přes stávající účet CMS. Hostova objednávka se nikdy nepřiřadí k účtu jen podle e-mailu. Košík přejde do zadání údajů a následné serverové rekapitulace. Finální krok vyžaduje captchu, nové souhlasy s podmínkami/elektronickým dokladem a předčasným digitálním dodáním; tlačítko je `Objednávka zavazující k platbě`. Odmítnutí zachová běžná pole, nikoli captchu nebo starý souhlas. Změna ceny nebo podmínek v druhém okně vyžaduje novou kontrolu; refresh odeslaného formuláře neobjedná znovu.

Česká objednávka čeká na bankovní převod; zahraniční je nejprve přijatá k daňové kontrole. V jejím detailu ověřte zemi podle dvou různých nezávislých a souhlasných podkladů, jejich konkrétní popis a režim. Dvě prohlášení zákazníka nestačí. Pokud údaje nesouhlasí, nedodávejte obsah; objednávku zrušte a vyřešte správné údaje. Teprve ověřená objednávka dostane platební výzvu. Ta není daňovým dokladem.

Číslo objednávky má deset číslic (rok + pořadí) a slouží také jako variabilní symbol. Platební výzva obsahuje QR, účet/IBAN, přesnou částku a VS; QR má alt `qr kód k platbě`. Po úhradě vzniká finální faktura, u tuzemského neplátce označená jako nedaňová. Faktura i smlouva se posílají v trvalé HTML příloze, faktura také jako text a při podpoře všech použitých znaků v PDF. Nepodporované písmo nezablokuje dodání: úplný doklad zůstane v HTML a textu. Přístupná HTML a textová podoba nezávisí na QR obrázku. Doklady vycházejí ze snapshotu, ne z pozdější změny katalogu nebo podmínek. Datum přijetí úplaty není automaticky datem zpřístupnění obsahu. PDF je značkované, ale neprohlašujeme automaticky PDF/UA shodu.

Právo na odstoupení nezaniká samotným nákupem; výslovný souhlas a poučení se vztahují ke zpřístupnění digitálního obsahu. Práva z vad zůstávají zachovaná. Objednávka a smluvní příloha obsahují uloženou verzi souhlasu. Reklamace nebo odstoupení, pokud na ně zákazník má právo, řeší prodejce podle poskytnutých právních informací; tento modul není automatický právní posuzovatel.

### Platby, cron a doručení

Bankovní účet se spravuje v platebních možnostech. Účet s existujícími objednávkami nelze přepsat; založte novou možnost. Fio je volitelné: použijte samostatný read-only token pro sledování účtu, nastavte jeho platnost v bance a chraňte zálohy. Cron volá jen oficiální HTTPS periodové API, nepřepisuje bankovní kurzor a kontroluje přesnou částku, měnu, účet, VS, datum a ID pohybu. Podplatba, přeplatek, chybějící VS nebo jiná měna se automaticky neoznačí jako úhrada. Objednávky starší než 90 dní nebo neobvyklé platby vyřešte ručně podle výpisu. Změna Fio tokenu nevyžaduje změnu účtu.

Volba `Aktivní pro nové objednávky` řídí jen nové nákupy. Vypnutá metoda s uloženým Fio tokenem dál kontroluje dříve přijaté objednávky čekající na platbu; po poslední úhradě kontrola neaktivní metody skončí. Chcete-li zastavit automatickou kontrolu účtu úplně, výslovně odstraňte jeho Fio token.

Pro včasné párování plateb a dodání nastavte pravidelné spouštění stávajícího `cron.php`, například každých pět až patnáct minut. Fio kontrola jednoho účtu má vlastní nejméně pětiminutový odstup. Chcete-li dočasně zastavit nové nákupy, vypněte připravenost prodeje v nastavení obchodu, nikoli celý modul: již přijaté objednávky musí mít dál dostupné soukromé doklady, odkazy a funkci odstoupení.

Bez Fio potvrďte úhradu v administraci až po skutečné kontrole převodu a jeho jednoznačné reference. Zaplacená objednávka přejde na Vyřízená po přijetí oznámení dodání SMTP; při chybě zůstává Zaplacená a cron omezeně opakuje e-mail. Přijetí SMTP není zárukou doručení do schránky. Po pěti pokusech zkontrolujte SMTP a použijte výslovně potvrzené opakování. Havárie po odeslání může zopakovat stejné oznámení, nikoli fakturu nebo úhradu.

Unikátní hostovský odkaz ke stažení platí 365 dní od prvního zpřístupnění a má se uchovávat soukromě; opakované oznámení dobu neprodlužuje. Přihlášený uživatel vidí pouze své objednávky. Stažení znovu ověřuje dodání, souhlas, daňovou kontrolu, platnost a SHA-256 konkrétní zakoupené verze. Nezaplacená, zrušená nebo refundovaná objednávka soubor neposkytne. Tokenové stránky se necachují a nejsou v sitemapě ani analytice.

Administrátorské storno je pro nezaplacené objednávky; zákaznické odstoupení před dodáním může zrušit i zaplacenou objednávku. U zrušené objednávky s přijatou platbou je stále nutné vyřídit vrácení peněz. Refundaci zaznamenejte až po skutečném vrácení peněz, s důvodem a čerstvým potvrzením; CMS neodesílá bankovní příkaz. Vystaví opravný doklad a zruší přístup. Finanční historie se nemaže ani při smazání uživatelského účtu; pouze se zruší vazba na účet. Stavy zůstávají Přijatá / Čeká na platbu / Zaplacená / Vyřízená / Zrušená / Vrácená platba, nikoli desítky technických stavů.

### Přístupnost a ověření

Před produkčním spuštěním projděte [modulový ACR a ruční protokol](accessibility/modules/shop.md), nákup klávesnicí/NVDA, chybné údaje, rekapitulaci, QR v bankovní aplikaci, faktury a skutečnou platbu/e-mail na hostingu. Automatické fixture výpisy banky nejsou provedená reálná platba. Regrese jsou součástí `composer ci:module-ready`; neveřejné objednávky ani bankovní tajemství nejsou publikovaným obsahem.
