# Modulový audit pro RC.2, 2026-09-05

## Po RC.3: návraty k výsledkům a opravy bez ztráty zadání

- [FAQ](accessibility/modules/faq.md) a [ankety](accessibility/modules/polls.md): ověřit návrat na druhou stránku i po odeslání, rozlišení neplatného a prázdného výsledku, hlasování po změně zadání a hodnocení různých otázek ve dvou kartách.
- [Média](accessibility/modules/media.md): ověřit výběr kolekce při částečném nahrání a nezkrácené použití souboru po předchozí rychlé kontrole.
- [Formuláře](accessibility/modules/forms.md) a [přesměrování](accessibility/modules/redirects.md): zkontrolovat návraty z detailu, shodu filtrů s exportem, potvrzení po návratu historií a změnu záznamu ve druhé kartě.
- Změny nevyžadují nové databázové schéma. Dílčí důkazy a zbývající ruční zkoušky jsou v přílohách ACR; automatické testy nenahrazují kontrolu s NVDA na nasazeném webu.

## Po RC.3: veřejné vyhledávání, nabídky a formuláře

- [Blog](accessibility/modules/blog.md) a [hledání](accessibility/modules/search.md): ověřit kombinaci kategorie, štítku, hledání a měsíce i druhou stránku. Stejnojmenné rozcestníky mají odlišné cíle. Přesměrování po změně adresy blogu respektuje termín zveřejnění a stažení z webu.
- [Kontakt](accessibility/modules/contact.md) a [newsletter](accessibility/modules/newsletter.md): vyzkoušet změnu příjemce v druhé kartě, vypršení formuláře a potvrzení bez opakovaného odeslání. Izolované testy nenahrazují ověření doručování na hostingu.
- [Lístky](accessibility/modules/food.md): ověřit přechod mezi dny i bez JavaScriptu, návrat z detailu na stránku archivu a položku s vyprodanými variantami.
- Automatické důkazy: `rc_blog_public_selftest.php`, `rc_public_search_selftest.php`, `rc_contact_public_selftest.php`, `rc_newsletter_public_selftest.php`, `rc_food_public_selftest.php` v adresáři `build/` a HTTP integrace. Bez změny schématu. Před stabilním vydáním ověřit nové scénáře s klávesnicí, NVDA a skutečnou poštou.

## Po RC.3: termíny vydání, přehled článků a veřejné moduly

- [Blog](accessibility/modules/blog.md), novinky a podcasty: porovnat výstupy mezi dosažením termínu a zpracováním cronu i po něm. Rozhoduje pozdější z časů založení a plánovaného vydání. Nejde o nové pravidlo zpřístupnění obsahu. Archiv, pořadí, čas pro komentáře, vyhledávání, autor, widgety, RSS a sitemap nesmějí čekáním na cron vrátit článek k datu konceptu. Důkazy: `rc_module_state_selftest.php`, `rc_editor_publication_selftest.php`, `rc_article_integrity_http.php`, testy autorů, widgetů, RSS a mapy webu v `build/`.
- [Chat](accessibility/modules/chat.md): rozpor mezi referencí a příznakem veřejnosti řešit ve prospěch soukromí i při moderaci, počítání, sestavení mapy a zápisu odpovědi. Testy `rc_chat_integrity_selftest.php`, `rc_chat_mysql_selftest.php`, `rc2_modules_http.php` a `rc_sitemap_selftest.php` doplňují kontrolu veřejných šablon.
- [Vývěska](accessibility/modules/board.md), [Chat](accessibility/modules/chat.md) a [Podcasty](accessibility/modules/podcasts.md): nové testy `rc_board_public_selftest.php`, `rc_chat_public_selftest.php` a `rc_podcast_public_selftest.php` v sadě `test:rc-core` ověřují skutečné kontrolery a DOM bez sdílených provozních dat. V obou režimech PDO ověřit filtry a návrat z detailu, chybové stavy a soukromí.
- Bez změn schématu a bez přepisu historických dat. Před stabilním vydáním zbývá na cílovém hostingu s klávesnicí a odečítačem zkontrolovat změnu stavu filtrů, návrat fokusu, čtení chyb a přehrávač. Automatická kontrola nenahrazuje tyto scénáře.

## Po RC.3: spolupráce redaktorů a cesty zpět z detailu

- [Editory](accessibility/modules/blog.md): získání zámku je podmíněný zápis nad stávajícím unikátem. Časy spravuje databáze stejně jako při úklidu. Obnova neprodlužuje cizí ani propadlý zámek, souběh karet ve stejné sekundě se nehlásí jako chyba. Zámky jsou nadále poradní. Chybějící jméno redaktora se v upozornění nenahrazuje e-mailem.
- [Rezervace](accessibility/modules/reservations.md): dlouhé přehledy mají společné stránkování. [Galerie](accessibility/modules/gallery.md), [Místa](accessibility/modules/places.md) a [Novinky](accessibility/modules/news.md): kontroly veřejné viditelnosti, návratových filtrů, dostupných odkazů a významu chybových hlášení. Neplatný požadovaný slug nespadne na ID. Pro neplatný uložený slug se odkazy sestavují podle ID, ne odhadem jiné adresy.
- Sdílený výstup JSON-LD kóduje znaky značek, jednotkový test ověřuje i zpětné načtení textu. Runtime audit zkouší skutečné adresy neveřejného alba a skrytého snímku ve veřejném albu včetně náhledu a plné velikosti.
- Nové izolované testy patří do `test:rc-core` a běhu s číselnými hodnotami PDO jako textem, databázový test zámků do `test:rc-runtime`. Bez změny schématu či konfigurace.
- Před stabilní verzí zopakovat na cílovém hostingu obnovu po výpadku, ovládání filtrů a krok zpět při hledání ve vnořených albech s NVDA. Provozní ověření digitálního obchodu zůstává samostatné, místní testovací data je nenahrazují.

## Po RC.3: přístupné tabulky, katalogy a profily

- Veřejné adresy autorů, receptů, kategorií kuchařek a katalogu Ke stažení: vstupní slug se ověřuje odděleně od generování slugu při editaci. Velikost písmen se sjednotí, ale interpunkce, prázdné části nebo pole parametrů se neopravují na jméno jiného zdroje. Přímé čtení katalogu, položky a série podporuje pouze GET a HEAD.
- [Tabulky](accessibility/modules/tables.md) a [Rezervace](accessibility/modules/reservations.md): posun v klávesnicí dostupném obalu, kalendář na úzkém displeji, rok v navigaci a správné předání jednorázové zprávy. Volitelný test šířek: `node build/rc_tables_selftest.js --browser` s Playwrightem a Chromem.
- [Ke stažení](accessibility/modules/downloads.md): veřejná dostupnost, použitelnost zdrojů, filtry a návraty. [Recepty](accessibility/modules/recipes.md): konzistentní přepočet, chyby a vyprázdnění seznamu. [Autoři](accessibility/modules/authors.md): dostupnost profilů, návrat z novinky a stabilní pořadí při shodě data a ID.
- Izolované důkazy v `composer test:rc-core` zahrnují běžné i řetězcové hodnoty PDO. Změny nevyžadují změnu schématu. Před vydáním zbývá ručně projít nové scénáře s odečítačem a na cílovém hostingu. Nejde o ověření produkčního prodeje.

## Po RC.3: objednávka, dostupnost souborů a veřejná navigace

- Dodatečná kontrola v Chromu odhalila roztažení košíku na 573 px při šířce okna 320 px. Po opravě zůstává dokument široký 320 px a posouvá se jen tabulka. Reprodukce: `node build/rc_shop_layout_selftest.js --browser`. Testy obchodu rozlišují hosta, úplné přihlášení, cizí účet a neúplnou relaci.
- Kontroly Událostí porovnávají pořadí číselných ID bez závislosti na tom, zda je PDO SQLite vrací jako čísla, nebo jako řetězce. Druhý režim lze ověřit přes `php build/rc_event_public_selftest.php --stringify`.
- [Digitální obchod](accessibility/modules/shop.md): aktualizace počtu a odebrání jsou různé formuláře. Změny košíku mají vlastní revizi. Rekapitulace je vázaná na přihlášení, kupujícího, nabídku, daňová pravidla a cílový účet. Uložení kontroluje aktuální údaje v transakci. Dostupnost souboru se ověřuje už před přidáním a obsah souboru při objednání i stažení. Důkaz: `build/shop_http.php` a `build/shop_mysql_selftest.php`.
- [Události](accessibility/modules/events.md): překryv období, stav vůči času databáze, veřejná místa a návrat mezi termíny. [Appmarket](accessibility/modules/appmarket.md): výběr stažitelné verze pro platformu, údaje o souboru, vyhledávání a odkazy v podadresáři. Formáty aktualizačního API se nemění.
- [Widgety](accessibility/modules/widgets.md): viditelnost položek a cíle odkazů i při neúplných datech. [Navigace](accessibility/modules/navigation.md): dlouhé názvy, odkazy pro přeskočení navigace, označení aktuální položky a viditelnost fokusu. Důkazy v `composer test:rc-core`: `rc_event_public_selftest.php`, `rc_appmarket_public_selftest.php`, `rc_widget_public_selftest.php` a `rc_navigation_selftest.js`. Volitelný průchod rozložením v Chromu není test čtečky.
- Před stabilním vydáním ověřit na cílovém hostingu soukromé soubory obou katalogů a stažení, košík ve dvou kartách, návrat z detailu události a navigaci bez myši při zvětšení. Nevytvářet kvůli zkoušce skutečnou placenou objednávku. Tento blok nemění schéma ani nastavení modulů.

## Po RC.3: dohledatelnost obsahu a správa výběru

- [Vyhledávání](accessibility/modules/search.md), [Food](accessibility/modules/food.md) a [Recepty](accessibility/modules/recipes.md): sjednocení shody v podřízených datech, oprava kombinace filtrů, navigace v obou směrech a zobrazení bez skriptů.
- [RSS](accessibility/modules/feeds.md) a [mapa webu](accessibility/modules/sitemap.md): dostupné veřejné cíle bez cizích blogů a duplicit, rezerva pro cestu katalogu aplikací.
- [Paleta](accessibility/modules/command.md) a [hromadný výběr](accessibility/modules/trash.md): ověřování aktuálních práv, neúplné hledání, klávesnice, výběr v samostatných tabulkách a obnovení potvrzení akce.
- Bez změny schématu. Před stabilním vydáním ověřit na hostingu aktuální RSS a sitemapu, detail z filtrovaného archivu, ovládání záložek a výběr s NVDA. Automatické testy nenahrazují ruční posouzení.

## Hlasování, moderace, znalostní báze a statistiky, 2026-12-30

- RC2-483: [Ankety](accessibility/modules/polls.md) zobrazují celé zadání a při odeslání kontrolují také popis a pravidla výsledků. Zkopírovaná URL neprokáže přijetí hlasu. Čitelný stav po uzavření, vysvětlení procent, rozlišení nuly od prázdné hodnoty a oprava filtru naplánovaných anket. Důkaz: `rc_poll_interaction_selftest.php`.
- RC2-484: [Komentáře](accessibility/modules/comments.md) vysvětlují blokovanou dávku. Zastaralý stav se nepřepíše, souhlasy s mazáním se při návratu ruší. Výpadek pošty po zápisu nezmění výsledek pro čtenáře. Nový import WXR sjednocuje oba příznaky schválení, nemění již uložené řádky. Důkazy: `rc_comment_moderation_selftest.php` a `rc_comment_selection_selftest.js`.
- RC2-485: [FAQ](accessibility/modules/faq.md) nevydává detail s formulářem ke sdílenému ukládání. Hlas vyžaduje aktuální znění včetně úvodu i na staré adrese. `http_integration.php` kontroluje zachování poznámky a původního hlasu při odmítnutí.
- RC2-486: FAQ porovnává redakční pole pod zámkem při uložení, schválení ze seznamu i fronty a při mazání. Změna jediné vybrané otázky zastaví hromadnou akci. Editor odděluje starší text od odkazu na aktuální verzi.
- RC2-487: přehled FAQ stránkuje v databázi, umožňuje posun klávesnicí, zahrnuje podkategorie a uchová filtry. Důkazy pro RC2-486 a 487: `unit_tests.php`, `rc_editor_publication_selftest.php`, `rc_faq_integrity_http.php`.
- RC2-488: [Statistiky](accessibility/modules/statistics.md) po dílčím úklidu nahradily součty celého dne jen jeho zbytkem. Oprava rozpoznává chybějící údaje podle dne, typu a ID. Pod zámkem slučuje staré adresy pouze při úplnějším přepočtu dané položky. Důkaz: `rc_statistics_mysql_selftest.php` a `visitor_content_trends_http` včetně kontrolního CSV. Testovací úklid maže agregaci jen podle typu a vlastního ID.
- RC2-489: [Import z WordPressu](accessibility/modules/comments.md) váže náhled na přihlášení, čas a obsah WXR. Výběr cíle nesmí přejít na výchozí blog. Jedna transakce zahrnuje i nový blog a členství. Duplicitní články se posuzují v cílovém blogu, stránky mezi globálními stránkami. Důkaz: `rc_comment_moderation_selftest.php` včetně chyby uprostřed dávky.
- Bez změn schématu. Zbývá [ruční ověření](accessibility/manual-test-protocol.md) čtečkou a na hostingu.

## Kalendáře, provoz a životní cyklus rezervací, 2026-12-29

- RC2-477: [Události](accessibility/modules/events.md) a [Rezervace](accessibility/modules/reservations.md) sdílejí sestavení ICS. Kontrola data, UTC, zalamování podle bajtů bez porušení UTF-8, platnost osobního stažení jen před začátkem, rozpoznatelné názvy odkazů a žádná adresa ze skrytého místa. Starší pozvánka může po změně UID vyžadovat ruční odstranění duplikátu.
- RC2-478: [Přehled provozu](accessibility/modules/operational-health.md) nepovažuje neověřitelný údaj za úspěch a odliší čas zápisu zálohy, běhu cronu a porovnání souborů. Částečný výpadek nezruší celý panel, veřejné JSON neobsahuje podrobnosti úloh.
- RC2-479: stav po termínu už nemění otevření účtu, fronty, detailu ani dashboardu. Čas webu rozhoduje o zobrazení i plánování připomínky. Cron zpracuje nejvýše 250 termínů v transakcích po 25. Podmíněný zápis stavu a povinná historie tvoří celek. Nelze potvrdit prošlý termín ze staré karty.
- RC2-480: rezervace zůstávají v účtu v den ukončení i po smazání zdroje. Přehledy odliší výsledek připomínky od dnešního nastavení zdroje. Kontrola rozsahu dat a stránkování s více filtry, doslovné hledání a správný cíl odkazu na zdroj.
- RC2-481: před smazáním správce znovu potvrzuje změněný rozsah otevřených termínů. Zámek zdroje předchází zámkům rezervací. Zrušení má vlastní historii; již uzavřené stavy ani uplynulé termíny mazání nepřepisuje.
- RC2-482: vytvoření a storno z účtu i z osobního odkazu se zapisují společně s historií. Zaškrtnutí správného termínu kontroluje i server. Neúspěch e-mailu už nezaměníme za neuloženou rezervaci; hlášení účtu a hosta po přesměrování vyžaduje jednorázovou informaci z relace.
- Důkazy: `rc_calendar_export_selftest.php`, `rc_event_integrity_selftest.php`, `rc_operational_health_selftest.php`, `rc_admin_operations_selftest.php`, `rc_reservations_audit_selftest.php`, `rc_reservation_reminder_mysql_selftest.php`, `rc_restore_mysql_selftest.php --isolated`, HTTP a runtime. Bez změny schématu. [Ruční scénáře](accessibility/manual-test-protocol.md) počítají s hostingem až po nasazení.

## Ověření nasazení, Galerie a knihovna médií, 2026-12-29

- RC2-472: [Instalace](accessibility/modules/setup.md) zapisuje dokončenou verzi. Zámek databáze a kontrola před zápisem brání souběhu a návratu přes novější schéma. Záznam pokusu přežije přerušení DDL. Klíče `migration_version` a `migration_attempt` patří instalaci, ne přenosu JSON.
- RC2-473: [Provoz](accessibility/modules/operational-health.md) ukazuje superadministrátorovi i nezdařené opakování migrace a ruční kontrolu po nasazení. [Aktualizace](accessibility/modules/updates.md) porovnávají kandidáty podle stejných pravidel.
- RC2-474: [Galerie](accessibility/modules/gallery.md) odliší originál, náhled a textovou alternativu na detailu, ve výpisu, vloženém obsahu a widgetu.
- RC2-475: [Média](accessibility/modules/media.md) ověřují odpovídající úložiště a velikost, administrace nabízí cestu k nápravě. Výběr v editoru rozlišuje dostupnost detailu a samotného obrázku.
- RC2-476: [Recepty](accessibility/modules/recipes.md) předávají ID média generátoru URL i v krocích, vložené kartě a JSON-LD. [Food](accessibility/modules/food.md) a [App Market](accessibility/modules/appmarket.md) vynechají nedostupné obrázky.
- Důkazy: `rc_migration_selftest.php`, `rc_restore_mysql_selftest.php --isolated`, `rc_gallery_availability_selftest.php`, `rc_media_availability_selftest.php`, `rc_media_security_selftest.php`, HTTP a runtime. Zbývá [ruční ověření](accessibility/manual-test-protocol.md) na cílovém hostingu včetně NVDA, cronu a doručení pošty.

## Dostupnost nahrávek a příloh, 2026-12-29

- RC2-466: [Podcasty](accessibility/modules/podcasts.md) nevydají prázdnou či zkrácenou místní kopii. RSS při výpadku i po obnově přepočte ETag, epizoda neztratí GUID ani přepis. Obrázky se kontrolují před sestavením odkazu.
- RC2-467: editor zachovává očekávanou velikost, diagnostika odlišuje nahrávku od externího zdroje. Přechod vyžaduje výslovné odebrání souboru.
- RC2-468: místní audio používá typ nahrávky místo přípony PHP skriptu. Zahrnuty vložená karta, výběr obsahu, strukturovaná data, dílčí přenos a změna záznamu při pokračování poslechu.
- RC2-469: [Ke stažení](accessibility/modules/downloads.md) ve výběru obsahu zachová přístup k detailu bez odkazu na chybějící kopii.
- RC2-470: [Vývěska](accessibility/modules/board.md) odděluje historické údaje a dnešní dostupnost. Náhled sám nepovolí stažení neveřejného souboru. Runtime audit zkouší poškození i obnovu vlastního testovacího dokumentu.
- RC2-471: [Formuláře](accessibility/modules/forms.md) zachovají číslo konkrétní přílohy a jednoznačný název odkazu. Soukromou přílohu nelze zaměnit se starší veřejnou kopií. Smazání nerozhoduje podle názvu textového pole. Kontrola obnovy hlásí neplatnou velikost přílohy.
- Bez migrace, bez změny veřejných adres. Kontrola velikosti neodhalí záměnu za stejně dlouhý soubor. Ruční scénáře: [čtečka, klávesnice a zoom](accessibility/manual-test-protocol.md).

## Obnova souborů a dostupnost stahování, 2026-12-29

- RC2-461: [kontrola po obnově](accessibility/modules/backups.md) odděluje čtení od exportu. Pevná sada 14 dotazů, povinná oprávnění a CSRF, stránkování podle ID, souhrn bez názvů souborů, cest a údajů zákazníků. Testy: `backup_file_check_http`, `build/rc_backup_mysql_selftest.php`.
- RC2-462: kontrola rozlišuje veřejné a soukromé originály, dřívější úložiště příloh, kontrolní součty a soubory uložené u objednávek. Překročení limitů není úspěšné ověření. Test: `build/rc_backup_files_selftest.php`.
- RC2-463: zkouška `php build/rc_restore_mysql_selftest.php --isolated` porovnává dvě testovací instalace včetně dostupnosti médií před přenosem a po něm, bajtů obou originálů, ID a viditelnosti. Ruční export nevyžaduje povolené `set_time_limit`; časový limit hostingu zůstává v platnosti.
- RC2-464: [Ke stažení](accessibility/modules/downloads.md) rozlišuje dostupný soubor a pouhý záznam. Explicitní filtr zdroje ověřuje kandidáty před stránkováním, běžný výpis jen zobrazenou stránku. Úspěšný přenos nelze odvodit jen z předběžné kontroly. Testy: `build/rc_download_integrity_selftest.php`, `build/rc_media_security_selftest.php`, HTTP integrace.
- RC2-465: upozornění na nedostupnost je oddělené od perexu. Widget a vložená karta nezobrazují chybějící náhled; textové údaje sousedních prvků karet se neslévají. Testy: HTTP integrace a `build/unit_tests.php`.

Bez změny schématu, formátu záloh a URL. Před vydáním zbývá [ruční ověření](accessibility/manual-test-protocol.md) a obnova ze skutečné zálohy v odděleném prostředí.

## Chyby, návrat k práci a nápověda, 2026-12-29

- RC2-455: [chyba 500](accessibility/modules/system-errors.md) neukazuje výjimku a místo neúplného exportu vrátí bezpečnou stránku nebo JSON, dokud přenos nezačal. Ověřuje `build/http_test_helpers_selftest.php` na dočasném serveru.
- RC2-456: chybné CSRF, odmítnuté oprávnění a vypršení přihlášení mají samostatné odpovědi. [Paleta](accessibility/modules/command.md) už neposílá uživatele s vypršenou relací na výsledky. Testy: `build/rc_admin_command_selftest.php`, `build/http_integration.php`.
- RC2-457: výchozí odpověď 429 uvádí zbývající čas, nikoli celou délku okna. Test: `build/rc_rate_limit_db_selftest.php` i pro stav před migrací.
- RC2-458: test spamových filtrů komentářů přestal vyprazdňovat všechna počítadla pokusů. Stejný databázový test ověřuje zachování ostatních akcí a adres v dočasné tabulce.
- RC2-459: [veřejná 404](accessibility/modules/public-not-found.md) nešíří URL požadavku, nevolá statistiky běžného obsahu a zachovává samostatný fragment šablony. Test: `build/rc_public_not_found_selftest.php`. Na PHP 8.0 nesmí vyčištění náhledu bez relace přerušit vykreslení stránky.
- RC2-460: [administrátorská nápověda](accessibility/modules/admin-help.md) rozlišuje dostupné agendy a uvádí odkazy odpovídající verzi. Test: `build/rc_admin_help_selftest.php`.

Bez změny databáze, oprávnění a formátu exportu. Ruční kontrola podle [protokolu](accessibility/manual-test-protocol.md) zůstává otevřená.

## Přehled a provozní informace, 2026-12-29

- RC2-449: [Poslední aktivita](accessibility/modules/audit-log.md) sdílí s Audit logem výběr sloupců podle oprávnění. Bez správy uživatelů se nečtou jména ani podrobnosti. Test: `build/rc_audit_log_selftest.php`.
- RC2-450: [Provoz webu](accessibility/modules/operational-health.md) a veřejný monitoring rozlišují čas běhu a čas poslední úplné SQL zálohy. Testy: `build/rc_operational_health_selftest.php`, `build/http_integration.php`.
- RC2-451: [Integrita souborů](accessibility/modules/integrity.md) v přehledu vychází z privátního snímku a časovaného porovnání v cronu. Test: `build/rc_integrity_selftest.php`.
- RC2-452: Výsledek běhu rozlišuje problémy plánování publikace, úklidu záznamů, připomínek rezervací, statistik, záloh, integrity a [obchodu](accessibility/modules/shop.md). Přehled nezobrazuje výjimky ani data objednávek. Testy: `build/rc_admin_operations_selftest.php`, `build/rc_restore_mysql_selftest.php --isolated`.
- RC2-453: [Kontrola aktualizací](accessibility/modules/updates.md) používá privátní cache, omezuje síť a odděluje stabilní vydání od RC. Test: `build/rc_admin_updates_selftest.php`.
- RC2-454: neúplná evidence [Vývěsky](accessibility/modules/board.md) a připomínek [Rezervací](accessibility/modules/reservations.md) není úspěšný prázdný běh. Test: `build/rc_restore_mysql_selftest.php --isolated` mění schéma jen v dočasné obnovené kopii.

Bez změny schématu a výměnných dat. Před vydáním ověřit [ruční scénáře](accessibility/manual-test-protocol.md), cron a doručování pošty na cílovém hostingu.

## Šablony, kontrola integrity a changelog, 2026-12-29

- RC2-444: [Editor vzhledu](accessibility/modules/themes.md) ověřuje verzi konfigurace a konkrétní náhled. Uložení z jiné karty nesmí přepsat změny. Důkaz: `theme_live_preview`, `theme_package_roundtrip` a `build/rc_theme_editor_http.php`.
- RC2-445: chyby editoru odkazují na opravitelný text barvy, nedostupné volby se neodstraňují a obnova vzhledu má vlastní formulář. Kontrola: HTTP validace administrace a `build/rc_theme_editor_selftest.php`.
- RC2-446: [Přenos šablon](accessibility/modules/theme-packages.md) rozlišuje složky a soubory, kontroluje velikosti a shodu záznamů, nevytváří šablonu z neúplných dat. Kontrola: `build/rc_theme_package_selftest.php`. Běhy GitHubu 52556323842 a 52556351413 odhalily zastaralou velikost souboru na stejné cestě. Chyba zopakována na PHP 8.1; nový scénář ověřuje i odmítnutí přepsaného nadlimitního souboru.
- RC2-447: [Integrita](accessibility/modules/integrity.md) před uložením vyžaduje aktuální výsledek kontroly. Kontrola: `build/rc_integrity_selftest.php` a `integrity_snapshot_error_prevention_http`.
- RC2-448: [Veřejný changelog](accessibility/modules/changelog.md) má navigaci po verzích, opravenou hierarchii nadpisů a společnou chybovou stránku. Kontrola: `build/rc_changelog_selftest.php` a `public_changelog_http`. Distribuční a zdrojový archiv kontroluje `build/release_smoke.php`.

Bez změny schématu, instalace, migrace a výměnných dat. Před vydáním zbývá ruční kontrola podle [protokolu](accessibility/manual-test-protocol.md).

## Nastavení, provoz a veřejné adresy, 2026-12-29

- RC2-438: [nastavení webu a modulů](accessibility/modules/settings.md) kontroluje verzi dotčených hodnot i pod zámkem při uložení. Odkazy na pole a rozsahy, samostatné potvrzení profilu a zachování skrytých voleb ověřují scénáře `settings_save_http` a `settings_modules_http`.
- RC2-439: logo a favicon již nesdílejí jméno s předchozím souborem. Selhání transakce uklízí jen nově nahrané soubory. HTTP sada ověřuje chybný SVG, nadlimitní ikonu i po sobě jdoucí PNG.
- RC2-440: HTTP cron podporuje hlavičku s tokenem, omezuje metody, neukládá odpovědi do cache a chyby úloh hlásí bez původního textu výjimky. Ověření odmítnutého požadavku: `cron_runtime`.
- RC2-441: runtime audit již nespouští úplný úklid nad připojenou databází. Testovací [připomínka](accessibility/modules/reservations.md) cílí jen na svou rezervaci. Úplný cron včetně denní zálohy, starých a aktuálních záznamů ověřuje `build/rc_restore_mysql_selftest.php --isolated`. Test vlastního profilu se přesunul do HTTP sady s obnovou nastavení včetně nepřítomných klíčů.
- RC2-442: [Audit log](accessibility/modules/audit-log.md) sjednotil filtry a rozsah viditelných údajů v HTML i CSV. Ověření: `build/rc_audit_log_selftest.php`. Test `build/release_smoke.php` vyžaduje stránky a pomocné soubory protokolu i nastavení v distribučním ZIPu a zdrojovém archivu.
- RC2-443: [XML mapa](accessibility/modules/sitemap.md) nezamění blogy, nevyřadí nezávislé stránky a zachová části cest shodné s instalačním podadresářem. Ověření: `build/rc_sitemap_selftest.php`.

Bez změny schématu. Před vydáním zbývá ruční kontrola čtečkou, spouštění plánovače na cílovém hostingu, ověření skutečného doručení e-mailu a obnova kopie webu včetně médií.

## Instalace, aktualizace, Koš a odběry, 2026-12-29

- RC2-432: [Instalátor](accessibility/modules/setup.md) chrání před záměnou neúplné a nové instalace, vytváří tabulku před vyhodnocením limitu a nespoléhá se na délku hesla v bajtech jako počet znaků. Nová instalace ukládá heslo jen u účtu. Kontrola chyb nevrací hesla do HTML.
- RC2-433: neúspěšný krok migrace již nezapíše cílovou verzi. Výstup označí problém, v CLI končí chybou. Sjednocení indexů nejdřív zajistí cílovou unikátnost, články kontrolují sloupec `blog_id`. Před odebráním starého indexu se kontroluje také unikátnost, úplnost a pořadí sloupců náhrady, nejen její název.
- RC2-434: přenos příloh a záloh ověřuje shodu obsahu, při konfliktu nemaže ani nenahrazuje soubory. Denní záloha a kontrola stavu ověřují umístění mimo veřejnou složku. Zkouška `build/rc_restore_mysql_selftest.php --isolated` na lokálním MySQL 8.4.3 obnovila všech 101 tabulek a shodných 94 řádků testovací instalace, ověřila dvě selhání a následné opakované spuštění. Produkční data ani soubory se nepoužily.
- RC2-435: [Koš](accessibility/modules/trash.md) obnoví pořadí navigace stránky ve stejné transakci, odstraní zámek trvale smazaného článku, pojmenuje akce a rozliší neúplný výpis. Důkaz: `build/rc_trash_selftest.php`, `trash_error_prevention_http`.
- RC2-436: [RSS](accessibility/modules/feeds.md) řadí společný odběr podle zveřejnění, nevydává osiřelé články a drží filtr v blogu. Důkaz: `build/rc_feed_selftest.php` a HTTP testy kanálů.
- RC2-437: [Widgety](accessibility/modules/widgets.md) se ze starších nastavení nepřidávají při každé aktualizaci. Izolovaná zkouška ověřuje prázdné zóny bez uložené verze, první převod ze starého schématu a další migraci po odebrání všech widgetů.

Bez nových tabulek či sloupců. Před ostrým vydáním ještě ověřit obnovu kopie existujícího webu včetně médií, průběh aktualizace na cílovém hostingu a [ruční scénáře](accessibility/manual-test-protocol.md).

## Obnova, návštěvnost a profily, 2026-12-29

- RC2-428: zálohy obsahovaly hodnotu generovaného `cms_pages.slug_scope_id`, kterou nelze při obnově běžně vložit. [SQL export](accessibility/modules/backups.md) přenáší definici, nikoli vypočtené hodnoty. Ruční soubor se nejprve dokončí. Denní zápis pod zámkem používá přejmenování, kontrolu konce a teprve poté úklid. Runtime audit má vlastní adresář. Test: `build/rc_backup_mysql_selftest.php`, HTTP a runtime audit.
- RC2-429: úklid mohl smazat návštěvy mimo první dávku sedmi dnů. Cron a správa počítají od nejstarších dnů, neodstraňují nezpracované dny a oddělují chyby přepočtu od nulových hodnot. Nastavení modulů kontroluje dobu uchování před prvním zápisem a ukládá volby v jedné transakci. Test: `build/rc_statistics_mysql_selftest.php` a `settings_modules_http`.
- RC2-430: [statistiky](accessibility/modules/statistics.md) drží identitu obsahu i po změně adresy, odstraňují parametry před uložením, ověřují dostupnost titulků a odkazů a chybný filtr nevyloží jako žádné omezení. Denní i měsíční grafy mají tabulkovou alternativu. Měsíční přehledy již neobsahují sedmý měsíc ani budoucí rezervace. Testy: `build/rc_statistics_selftest.php` a `visitor_content_trends_http`.
- RC2-431: [veřejní autoři](accessibility/modules/authors.md) měli v mapě webu prázdné adresy a odkaz na články směřoval pouze na výchozí blog. Profily vyžadují potvrzený redakční účet. Odkazy rozlišují cíl i mimo kartu a stránkování zachovává typ obsahu. Testy: `author_content_hub_http` a `build/rc_authors_http.php`.

Bez změny schématu. Před vydáním ověřit úplnou obnovu na oddělené instalaci a provést [ruční scénáře](accessibility/manual-test-protocol.md).

## Účty a hledání, 2026-12-29

- RC2-424: starý GET odkaz ihned odhlašoval. Obě cesty nyní zobrazí potvrzení; stav mění jen POST pro odpovídající druh účtu s platným CSRF. Chybný pokus nabídne nový formulář bez zrušení relace. Ověření: `logout_cache_clear_http`, `rc_account_recovery_http`.
- RC2-425: veřejná lišta a výpisy nabízely i nepřístupné editory. Kontrola práv, modulu a autorství včetně týmu blogu odpovídá editorům. Přeskočení lišty, zalomení, fokus a pojmenování odkazů viz [Účty](accessibility/modules/accounts.md).
- RC2-426: pevné limity hledání skrývaly část shod a fotografie bez titulku nebylo možné dohledat podle popisu. [Veřejné hledání](accessibility/modules/search.md) rozlišuje nedostupný filtr, dílčí výpadek a výsledek bez shod.
- RC2-427: [Command centrum](accessibility/modules/command.md) sjednocuje dostupnost cílů a rozlišení záznamů, odděluje stav hledání od potvrzení změny zkratky a při změně dotazu nezamění původní cíl.

Bez změny schématu, instalace nebo formátu přenosu dat. Při aktualizaci vlastní šablony nahraďte odhlašovací odkaz formulářem `accountLogoutForm()` mimo jiné formuláře.

## Provozní logy, vložený obsah a distribuce, 2026-12-29

- RC2-420: samostatný starší HTML blok `embed` vydával odkaz na YouTube za WebM. Převod v parseru obsahu používá stejnou validaci ID a stejný výstup jako video snippet, bez změny zdrojového textu nebo povolení dalších zdrojů CSP. Testy: `build/unit_tests.php`, vykreslení článku v `build/runtime_audit.php`.
- RC2-421: vlastní veřejné formuláře a ankety v rámečku blokovala výchozí politika webu. Náhled PDF měl odlišnou reportovací politiku. PHP nyní nastavuje u vložených odpovědí shodné omezení na vlastní původ v obou CSP a X-Frame-Options. Apache doplňuje DENY pouze při chybějící hlavičce. Nejde o výjimku pro libovolnou URL s parametrem `embed`. Testy: `build/http_integration.php`, na lokálním Apache navíc ověřeny oba režimy ankety, výpis, statický soubor a 404.
- RC2-422: po odeslání vloženého formuláře by cílovou stránku opět blokoval zákaz rámců. Po potvrzení pokračuje uživatel odkazem v hlavním okně. Samostatné odeslání dál přesměrovává. [Důkaz a hranice ACR](accessibility/modules/forms-visitor.md).
- RC2-423: chyba při startu cronu odkazovala na nedostupnou knihovnu. V původních instalačních ZIPech 5.0.0-beta.1 i 5.0.0-rc.1 je `lib/admin_command.php` přítomen, SHA-256 obou ZIPů odpovídá údajům GitHubu. Release smoke nově kontroluje v instalačním i zdrojovém archivu přítomnost `cron.php`, `auth.php`, `db.php`, `lib/admin_command.php` a dalších přímo vyžadovaných knihoven. Kontrola balíčku neověřuje úplnost následného přenosu na hosting.

Záznam bez zdrojového skriptu ani rámování úvodní stránky samy neurčují příčinu. Nezavádíme výjimky pro `eval`, inline skripty ani cizí rámce a nepotlačujeme jejich hlášení. Provozní logy, identifikátory a zálohy nejsou součástí repozitáře.

## Formuláře, 2026-12-29

- RC2-407 až RC2-410: odkrývání větví včetně zanoření, serverové vyhodnocení podmínek, výchozí hodnoty, opakování po chybě a více příloh. [Veřejný formulář](accessibility/modules/forms-visitor.md).
- RC2-411 až RC2-413: vyhledávání a stránkování, kontext odpovědí, kontrola dopadu smazání a jednorázový výsledek. [Přehled](accessibility/modules/forms-overview.md).
- RC2-414 až RC2-417: revize definice i polí při otevření a pod zámkem, ochrana neúplného požadavku a závislostí, jednorázová obnova bez potvrzení, klíč webhooku pouze pro zápis.
- RC2-418 až RC2-419: oddělené volby přenosu definic JSON, kontrola kolizí a neúplných vazeb, neaktivní import bez osobních odpovědí nebo integrací. Beze změny schématu. [Editor, přenos a důkazy](accessibility/modules/forms.md).

## Newsletter, přenos dat a obchod, 2026-12-28

- RC2-393 až RC2-395: sjednocená odpověď na žádost o odběr včetně chyby odesílání, kontrola tvaru a délky adresy, náprava neplatných odkazů.
- RC2-396 až RC2-399: doslovné hledání, součty a návrat do filtru, samostatné potvrzení aktivace, zachování jen neúspěšných nezměněných adres při opakování.
- RC2-400 až RC2-403: seznam povolených nastavení v obou směrech JSON, oddělené volby odběratelů, nové tokeny, přeskočení kolizí a nejednoznačných vazeb vývěsky.
- RC2-404 až RC2-406: oprávnění pro přenos Appmarketu a obchodu, zachování místního prodeje a kategorií, shoda platebních údajů od editoru přes pokladnu po QR kód. Neshoda blokuje novou objednávku, ale lze vypnout původní metodu. Bez migrace.
- Důkazy a otevřené ruční zkoušky: [veřejný odběr](accessibility/modules/newsletter.md), [administrace](accessibility/modules/newsletter-admin.md), [JSON a obchod](accessibility/modules/json-transfer.md).

## Galerie a Appmarket, 2026-12-28

- RC2-376 až RC2-378: export bez koše, zachování viditelnosti, bezpečné přiřazení rodičů, souborů a obálek při importu včetně starších dat.
- RC2-379 až RC2-381: kontrola verze alba a rodičovské větve pod zámkem, ověření obálky a návrat rozepsaných hodnot s chybami u polí. Uložení, revize a přesměrování sdílejí transakci.
- RC2-382 až RC2-384: doslovné hledání, stabilní stránkování, kontextový návrat z fotografie, popisky a oprava přesměrování starších adres bez slugu. Důkazy: [Galerie](accessibility/modules/gallery.md).
- RC2-385 až RC2-387: přehled aplikací rozlišuje stav aplikace od dostupných vydání, kontrola stavu a výběru médií při zápisu, platná identita upravované aplikace.
- RC2-388 až RC2-390: chyby editoru s odkazy k polím, zachování voleb a potvrzení pouze po úspěšném zápisu. Důkazy: [Appmarket](accessibility/modules/appmarket.md). Tento blok nevyžaduje změnu schématu.
- RC2-391 a RC2-392: při shodě aplikace se do místního katalogu nic nepřidá. Vazba na certifikát vyžaduje shodnou aplikaci i otisk. Ověřuje opakovaný import `rc_appmarket_transfer_http`.

## Knihovna médií, 2026-12-28

- RC2-364 až RC2-366: kontrola verze kolekce při úpravě, odstranění, převzetí výchozích údajů a uploadu. Stará karta nezaloží znovu smazanou kolekci.
- RC2-367 až RC2-369: revize média pro zápis, přesun, náhradu a smazání, kontrola celé hromadné volby před první změnou a přesná hranice čísla média v odkazech. Vyžaduje `migrate.php` (`cms_media.media_revision`).
- RC2-370 až RC2-372: odmítnutí neznámé viditelnosti, samostatná potvrzení rizikových akcí, pojmenování ovládacích prvků a čitelné rozepsané hodnoty při konfliktu.
- RC2-373 až RC2-375: přiřazení kolekcí při importu, odmítnutí kolizí souborů, kontrola identity obrázků Appmarketu. Důkazy a ruční postup: [Média](accessibility/modules/media.md).

## Chat a Kontakt, 2026-12-28

- RC2-352 až RC2-354: potvrzení podpory vázané na relaci s omezenou platností, žádné zobrazení podvrženého kódu z URL, soukromé stránky bez ukládání do cache.
- RC2-355 až RC2-357: odkazy jen na aktivní témata, kontextový návrat z vlákna a popsané chyby odpovědi.
- RC2-358 až RC2-360: editory obou typů témat kontrolují verzi pod zámkem i při mazání, odmítají neplatné údaje a omezují délku automatického slugu včetně přípony.
- RC2-361 až RC2-363: mapování témat při importu, zachování soukromí i při rozporu v datech a oddělení místních účtů a vláken. Bez změny schématu. Důkazy: `build/rc_message_transfer_selftest.php`, `build/rc2_modules_http.php`, `build/rc_chat_integrity_http.php`, `build/http_integration.php` a `build/runtime_audit.php`.

## Rezervace a přenos rozvrhů, 2026-12-28

- RC2-340 až RC2-342: kalendář a výběr času používají pravidla uložení včetně předstihu a otevírací doby. Započítává se i souběh uvnitř půlhodiny. Neplatná délka nezacyklí generování.
- RC2-343 až RC2-345: místo zavádějícího denního součtu volné intervaly, návrat do původního měsíce, odmítnutí neplatného počtu osob a chybných kontaktních údajů s popisem chyby u pole.
- RC2-346 až RC2-348: kontrola úplnosti rozvrhu a vazeb, jednorázová obnova údajů při validaci, doplňující generátor a návrat fokusu po odebrání řádku.
- RC2-349 až RC2-351: import podle nových ID nenapojí cizí rozvrh na místní zdroj, zachovává blokace a odmítá neplatné vazby. Bez změny schématu a bez přenosu zákaznických rezervací.
- Důkazy a otevřené ruční scénáře: [ACR Rezervace](accessibility/modules/reservations.md).

## Jídelní lístky a poptávky, 2026-12-26

- RC2-328 až RC2-330: archiv nepřijímá poptávky, budoucí nabídka potřebuje termín a výběr respektuje konkrétní dny a časy sekcí.
- RC2-331 až RC2-333: kontrola změny nabídky včetně ceny, opakované čtení pod zámkem před zápisem, validace vstupů a horní meze částky.
- RC2-334 až RC2-336: stav se změní jen z očekávané hodnoty, beze změny se nehlásí úspěch. Místo stropu 200 záznamů lze procházet všechny stránky; detail je rozlišitelný podle reference.
- RC2-337 až RC2-339: export bez koše, nové místní vazby místo původních ID, opakovatelný import bez přepsání místních lístků a kontrola při neúplných datech či neshodě médií.
- Důkazy: `build/unit_tests.php`, `build/http_integration.php`, `build/rc_food_transfer_selftest.php`, `build/runtime_audit.php`. [Přístupnost a ruční ověření](accessibility/modules/food.md). Bez změn schématu.

## Recepty, 2026-12-26

- RC2-316: počáteční množství respektuje i recepty nad 100 porcí. Slovní údaje se nemění.
- RC2-317: bez výchozího počtu nebo přesných množství se nenabízí neúčinný přepočet.
- RC2-318: limit 50 položek, neplatná změna a nepotvrzené vymazání mají vlastní výsledek; hlášení pochází ze session, ne z URL.
- RC2-319: detail a přepočet zachovávají kontext katalogu. Odkaz na EPUB popisuje skutečný rozsah.
- RC2-320: vyhledávání bere znaky pro vzor doslova. Přehled v administraci má stránkování a odlišuje skryté recepty.
- RC2-321: vyhrazená adresa seznamu a délka slugu včetně přípony jsou zohledněny při vytváření a kopírování.
- RC2-322: nový koncept uchová termín. Chybějící cíl úpravy nemůže založit kopii.
- RC2-323: operace zápisu vyžadují POST. Kopie čte zdroj pod zámkem, změna kategorie kontroluje aktuální stav.
- RC2-324: přesuny kategorií fungují i při shodě pořadí a na hranici nenabízejí neproveditelnou akci.
- RC2-325: koš a jeho části se nepřenášejí. Opakovaný import nepřipojuje žádné řádky ke stávajícímu receptu.
- RC2-326: neúplná struktura, neznámý alergen či dietní štítek, neplatné množství nebo neaktivní kategorie nemohou při přenosu vést k okamžité publikaci. Části se přenesou v pořadí podle pozice a ID včetně původních časů.
- RC2-327: bez přenosu účtů se nepřisuzuje autorství podle číselného ID, odkazy na média vyžadují shodu údajů veřejného obrázku.

Důkazy: `build/unit_tests.php`, `build/rc_recipe_integrity_selftest.php`, `build/rc_recipe_transfer_selftest.php`, `build/http_integration.php`, `build/runtime_audit.php`, [modulová příloha ACR](accessibility/modules/recipes.md). Beze změny schématu.

## Novinky a plánování, 2026-12-26

- RC2-306: termín už nemění koncept ani čekající obsah na schválený. Stránky a události vyžadují i zapnuté zveřejnění. Koš zůstává beze změny.
- RC2-307: konec publikace má přednost před začátkem i při výpadku cronu. Po vypršení se odstraní oba časy, článek a novinka přejdou do konceptů. Vývěska zachovává samostatný postup oznámení.
- RC2-308: kopie novinky vyžaduje POST, CSRF, zapnutý modul a přístup ke zdroji pod zámkem. Nový koncept nepřebírá termíny ani náhledový token.
- RC2-309: oprávnění zachovat publikaci vlastní novinky vychází ze skutečné viditelnosti, ne ze samotného stavu v databázi.
- RC2-310: editor odmítá obrácený nebo nulový interval, chybná data a nadlimitní titulky. Neplatné ID změny nesmí založit novinku.
- RC2-311: přehled rozlišuje naplánované, veřejné a právě expirované novinky. Odkazy editoru vedou na uloženou verzi i po opravitelné chybě.
- RC2-312: opakované akce rozlišuje název novinky. Filtr autora lze zrušit i při prázdném výpisu.
- RC2-313: doslovné hledání, návrat z detailu s dotazem, autorem a stránkou; čistá adresa pro sdílení a žádné započítání HEAD jako přečtení.
- RC2-314: export zachovává začátek i konec publikace. Starší neúplné záznamy vyžadují kontrolu před zveřejněním.
- RC2-315: přenos nepřipojuje místní uživatele, historické revize nebo zámky; kontroluje kolize, rozsah slugu a opakovaný import.

Důkazy: `rc_module_state_selftest.php`, `rc_news_transfer_selftest.php`, `rc_news_integrity_http.php` v adresáři `build/`, [ACR Novinky](accessibility/modules/news.md).

## Galerie a kompatibilita testů, 2026-12-26

- RC2-304: testy registrují SQLite funkce přes ovladač dostupný v daném PHP. Editor simuluje i CONCAT_WS na starších verzích SQLite.
- RC2-305: tvorba náhledu a převod WebP nepoužívají zastaralé uvolnění GD obrázku. Regrese kontroluje skutečný výstup a odmítne upozornění na zastaralou funkci.

## Znalostní báze, 2026-12-26

- RC2-294: export a import zachovávají Koš a pořadí. U starých publikovaných otázek bez informace o smazání je nutná kontrola konceptů.
- RC2-295: import sleduje nově založené větve od kořene, nepřebírá vazby podle shody s místním ID ani osiřelé hodnocení.
- RC2-296: výběr kategorie, hledání v textu i názvech kategorií a stránkování probíhají v SQL před načtením obsahu. Shoda mimo větev nepotlačí místní výsledek.
- RC2-297: stejně pojmenované kategorie v různých větvích mají odlišné popisky ve výpisu a formulářích.
- RC2-298: rozbalený režim skutečně otevře odpovědi, přepnutí a odkaz na související detail neztratí stránku ani filtry.
- RC2-299: mapa webu zahrnuje také rodiče veřejných podkategorií, nikoli větve jen s neveřejnými dotazy.
- RC2-300: hodnocení vyznačí chybu přímo u voleb nebo poznámky, tiché zkrácení nahrazuje opravitelná chyba.
- RC2-301: zpětná vazba kontroluje verzi a veřejnost odpovědi, potvrzení je jednorázové. Odeslání ani potvrzení nepřidá další přečtení. Editor zobrazuje i poznámky u kladných hlasů, odděleně od připomínek k doplnění.
- RC2-302: úprava publikované odpovědi nepřebírá oprávnění schvalovatele. Editor upozorní na dopad.
- RC2-303: smazání kontroluje aktuální kategorii, konkrétní vazby a Koš v transakci, nejen součty.

Důkazy a zbývající ruční kontroly: [ACR pro FAQ](accessibility/modules/faq.md). Beze změny schématu, instalace nebo migrace.

## Ke stažení, 2026-12-26

- RC2-284: JSON přenáší koš, staré publikované záznamy bez příznaku vyžadují kontrolu.
- RC2-285: závislé položky patří pouze nově importovaným rodičům; nejednoznačná ID se přeskočí.
- RC2-286: import odmítá převzetí používaného souboru i obrázku, včetně koše.
- RC2-287: převod starých skupin a textových kategorií s jedinečnými slugy jen při prvním rozšíření schématu, následně oprava klíčů a aktuálních verzí.
- RC2-288: kontrola kategorie a série před uploadem i pod zámkem, chybová vazba na konkrétní pole.
- RC2-289: kontrola schválení také při editaci, notifikace až po uložení; aktuální může být jen veřejná položka.
- RC2-290: změny slugu a přesměrování společně, odstranění vazby série včetně starého klíče.
- RC2-291: smazání porovnává skutečné vazby včetně koše s přehledem před potvrzením.
- RC2-292: návrat s filtry, stránkou a správnou kategorií, bez převzetí libovolného cíle.
- RC2-293: pojmenování odkazů s verzí; seskupování podle ID místo shodných názvů.

Přenos a aktualizaci dat kontrolují `build/rc_download_transfer_selftest.php` (SQLite, čísla i řetězce) a `build/rc_download_mysql_selftest.php` (8 kontrol nad dočasnými tabulkami podle instalace). Editor, soubory a chybové stavy pokrývá `build/rc_download_integrity_selftest.php`, průchod katalogem a aktuálnost potvrzení `downloads_catalog_versions_http`.

Důkazy a zbývající ruční kontroly: [ACR Ke stažení](accessibility/modules/downloads.md). Schéma beze změny.

## Podcasty, 2026-12-26

| ID | Priorita | Nález | Oprava |
|---|---|---|---|
| RC2-274 | P1 | Export ztrácel příznak koše. | Přenos deleted_at, kontrola dat a koncepty u starších zveřejněných záznamů bez příznaku. |
| RC2-275 | P1 | Při kolizi ID mohly cizí epizody a metadata doplnit místní pořad. | Vazby jen v rámci skutečně vložených rodičů, kontrola duplicit, osiřelých vazeb a názvů souborů. Knihovna nově počítá i použití média pouze v přepisu. |
| RC2-276 | P1 | Editor mohl měnit epizodu v jiném pořadu nebo zachovat publikaci bez práva schválení. | Kontrola vlastníka, koše a schvalování v obou editorech. |
| RC2-277 | P1 | Předčasné smazání obalu a nechtěná obnova souhlasu s odstraněním. | Transakce, návrat změn při chybě a mazání až po kontrole ostatních použití. |
| RC2-278 | P1 | Obnova pořadu nevrátila dříve aktivní epizody. | Stav epizod je nezávislý na koši pořadu, kontrola rodiče při obnově. |
| RC2-279 | P2 | Nepřesný počet epizod a jen klientské potvrzení. | Aktuální počet, potvrzení na serveru a porovnání množiny epizod. |
| RC2-280 | P2 | Trvalé odstranění ponechávalo soubory a přesměrování. | Odstranění cílů a úklid nesdílených souborů po dokončení transakce. |
| RC2-281 | P2 | Ztráta filtrů, přeskakování mezi sezónami a chyba při neplatném tvaru admin filtrů. | Přenos povolených parametrů mezi katalogem, pořadem a dílem. Admin přehledy ignorují netextové filtry. |
| RC2-282 | P2 | Obtížně rozlišitelné odkazy a dlouhá cesta k přepisu. | Kontextové názvy a odkaz na nadpis existujícího přepisu. |
| RC2-283 | P2 | Sousední díly načítaly celé přepisy a opakovaně dohledávaly pořad. | Výběr jen navigačních polí a společný dotaz na viditelnost. |

Důkazy a ruční scénáře: [Podcasty v ACR](accessibility/modules/podcasts.md). Beze změny schématu.

## Události a Místa, 2026-12-26

| ID | Priorita | Nález | Oprava |
|---|---|---|---|
| RC2-262 | P1 | Export událostí obsahoval koš bez příznaku smazání. | Přenos `deleted_at`; potenciálně veřejné starší záznamy bez tohoto pole se vrátí jako skryté koncepty s upozorněním. |
| RC2-263 | P1 | Shoda ID nebo skupiny mohla připojit místní typ, místo či jiné termíny. | Vazby z map skutečně vložených rodičů, výchozí typy podle klíče, nová skupina série, souhrn přenosu. |
| RC2-264 | P2 | Přenos připouštěl neplatné termíny, cesty k obrázkům a neúplné souřadnice. | Kontrola formátu a pořadí časů, společná kontrola názvu obrázku, souřadnice jen v platném páru. |
| RC2-265 | P2 | Měsíční akce z konce ledna mohla přeskočit únor. | Každý posun vychází z výchozího dne, nejvýše do posledního dne příslušného měsíce. |
| RC2-266 | P2 | Neplatný publikační interval nebo desetinný počet opakování se mohl uložit. | Přísná kontrola před zápisem, vysvětlení u obou polí intervalu, zachování hodnot. |
| RC2-267 | P2 | Detail odkazoval na vypnutý typ, změna výběru v editoru mazala i odkaz na správu. | Odkaz jen u aktivního typu; skript mění pouze text nápovědy. |
| RC2-268 | P2 | Uložení při vypnutých Místech zahodilo vazbu, při souběhu bylo možné uložit zastaralou vazbu. | Zachování dřívějšího místa, kontrola rodičů při zápisu v transakci. |
| RC2-269 | P1 | Redaktor mohl ponechat publikovaný stav při změně viditelnosti či plánu. | Vynucení oprávnění při zápisu i v editoru, upozornění na skrytí, jediná notifikace při přechodu ke schválení. |
| RC2-270 | P2 | Starší formulář mohl přepsat změny typu, nové adresy mohly kolidovat s přesměrováním. | Kontrola verze typu při zápisu, transakční přesměrování a kontrola rezervovaných cest při vytváření. |
| RC2-271 | P2 | Smazání typu měnilo i vazby v koši bez přesného přehledu. | Oddělené počty, kontrola totožnosti a umístění dotčených akcí po potvrzení, konkrétní názvy ovládacích prvků. |
| RC2-272 | P2 | Typ `all` rušil filtr, vlastní typ mohl zobrazovat nepřiřazené akce se shodným starším klíčem. | Rozlišení hodnot výběru, starší vazby pouze pro vestavěný typ, test SQL i HTML výběru. |
| RC2-273 | P2 | Další uložení, import či opakovaná migrace mohly znovu přiřadit odebraný typ. | Prázdná volba v editoru, zrušení starého klíče, odlišení chybějícího pole od prázdné hodnoty a jednorázový převod staršího schématu. |

Kontroly distribuce ověřují také přítomnost nového souboru pro přenos Událostí v ZIPu. V jednotkovém testu přepisu podcastu chyběl stav nadřazeného pořadu, což vyvolávalo varování při pokusu o přístup k databázi. Test nyní obsahuje úplné údaje pro veřejný pořad i pořad v koši. Provozní chování podcastů se nemění.

Důkazy: `build/rc_event_transfer_selftest.php`, `build/rc_event_integrity_selftest.php`, `build/rc_editor_integrity_http.php`, `build/http_integration.php` a `build/runtime_audit.php`. [Příloha ACR](accessibility/modules/events.md). Datový model se nemění, zvláštní migrace není nutná. Test přenosu ověřuje i první převod a opakovaný běh po ručním odebrání výchozího typu. Staré soubory nelze zpětně rozlišit podle skutečného obsahu koše.

## Vývěska, odběry a evidence, 2026-12-26

| ID | Priorita | Nález | Oprava |
|---|---|---|---|
| RC2-253 | P1 | Zastaralý výběr kategorií mohl založit odběr všech oznámení. | Výslovný rozsah, kontrola celé volby i pod zámkem, nápověda u skupiny. |
| RC2-254 | P1 | Smazání kategorie měnilo vazby postupně i po změně dopadu. | Jedna transakce, porovnání kategorie i konkrétních vazeb, kontrola při ukládání dokumentu. |
| RC2-255 | P1 | Starší editor mohl přepsat cizí změnu, přesměrování mohlo selhat samostatně. | Ověření uložených údajů pod zámkem, společný zápis a návrat na přehled po úspěchu. |
| RC2-256 | P2 | Nesprávný nebo příliš dlouhý vstup mohl způsobit chybu uložení. | Kontrola délek, pořadí a typů, přípona slugu se vejde do sloupce. |
| RC2-257 | P2 | Počty při mazání nezohlednily koš, osiřelé odběry nebyly rozpoznatelné. | Samostatné počty, názvy akcí podle kategorie, přehled pozastavené rozesílky. |
| RC2-258 | P1 | Import mohl změnit místní předvolby nebo obnovit část souhlasu. | Výhradně nově vložené kategorie a odběry, celý výběr nebo přeskočení, souhrn bez adres. |
| RC2-259 | P1 | Záznamy zveřejnění a náhledy se vázaly podle cizích čísel a tokenů. | Vazby jen k vloženým dokumentům, bez převzetí identity a tokenu náhledu. |
| RC2-260 | P1 | Historie důvěřovala uložené adrese a načítala i identitu účtu. | Kontrola cest dokumentů při zápisu a čtení, dotaz pouze na veřejné údaje. |
| RC2-261 | P2 | Nové kategorii nebo dokumentu šlo přidělit cestu obsazenou starším přesměrováním. | Automatické adresy i import přeskočí obsazené cesty, ručně zadaný konflikt vyžádá opravu. HTTP test pokrývá i návrat kategorie na vlastní starou adresu. |

Důkazy: `build/unit_tests.php`, `build/rc_board_subscription_selftest.php`, `build/rc_board_file_boundary_selftest.php`, `build/http_integration.php`, `build/runtime_audit.php`, [ACR Vývěsky](accessibility/modules/board.md). Bez změny schématu. Při nasazení zkontrolovat případnou vlastní šablonu odběru.

## Přenos blogů a stránek, 2026-12-26

| ID | Priorita | Nález | Oprava |
|---|---|---|---|
| RC2-245 | P1 | Obsah koše mohl po přenosu ožít, stránka ztratila termíny. | JSON 11 vynechá koš a přenese termíny i poznámku. Neplatné termíny se neimportují. |
| RC2-246 | P1 | Samotné ID blogu nestačilo k rozpoznání cílového týmu. | Kontrola slugu a omezení zápisu, bez změny místních týmů a zakladatelů. |
| RC2-247 | P1 | Komentáře a vazby mohly skončit na cizím článku. | Ověření vložených záznamů a jejich blogu na obou koncích vazby. |
| RC2-248 | P1 | Z chybějícího blogu se mohl stát globální odkaz či stránka. | Neznámý kontext se přeskočí, globální kontext zůstává samostatný. |
| RC2-249 | P2 | Rodič kategorie mohl patřit jinému blogu nebo vznikl cyklus. | Druhý průchod kontroluje vlastnictví i řetězec rodičů. Slugy respektují délku sloupce i s příponou. |
| RC2-250 | P1 | Chyba dotazu se tvářila jako prázdná část zálohy. | Konzistentní čtení, kontrola JSON před odesláním, při chybě HTTP 500 s hláškou místo přílohy. |
| RC2-251 | P1 | Porovnání chráněných názvů nastavení se lišilo od databáze. | Kontrola formátu a délky klíčů, porovnání bez ohledu na velikost písmen. |
| RC2-252 | P2 | Potvrzení slibovalo nepřepsání dat, výsledek neodlišil vynechaný obsah. | Přesná nápověda, výslovné potvrzení hodnotou 1, souhrn počtů i omezení starých exportů. |

Důkazy: `build/rc_blog_transfer_selftest.php` (dvě dočasné databáze a skutečné dotazy exportu), `build/http_integration.php`, `build/runtime_audit.php`, [ACR Blog](accessibility/modules/blog.md). Bez změny schématu.

## Ankety, 2026-12-23

| ID | Priorita | Nález | Oprava |
|---|---|---|---|
| RC2-235 | P1 | Veřejné přehledy prozradily účast i u neveřejných výsledků. | Společná kontrola viditelnosti odstraňuje počty před předáním šabloně. Odkazy neslibují skryté výsledky. |
| RC2-236 | P1 | Zastaralý lístek mohl připsat hlas změněné odpovědi. Neplatná část výběru se mohla zahodit. | Kontrola otázky, pravidel a uspořádaných odpovědí pod zámkem. Neplatný výběr se odmítne celý. |
| RC2-237 | P1 | Úprava otázky nebo možností po hlasování mohla změnit význam výsledků. | Po prvním hlasu se podoba lístku uzamkne v editoru i při zápisu. |
| RC2-238 | P1 | Stará karta mohla přepsat změny nebo upravit anketu v koši. Neúplný požadavek mohl změnit režim výsledků. | Kontrola úplnosti, uložené verze a koše při zápisu. |
| RC2-239 | P2 | Uložení předcházelo zápisu revize a přesměrování. | Společná transakce včetně revize a změny adresy. |
| RC2-240 | P2 | Součty směšovaly volby a hlasující nebo vynechaly starší hlasy. Chybný návrh mohl přejmenovat výsledky. | Počet různých hlasujících ze všech hlasů dané ankety a samostatné uložené popisky výsledků. |
| RC2-241 | P2 | Potvrzení CSV nebylo vázáno na podobu ankety a chyběl náhled jednotlivých výsledků. | Tabulka počtů a procent všech možností před stažením. Po změně údajů je potřeba nová kontrola. Samotné příchozí hlasy kontrolu neruší. |
| RC2-242 | P2 | Nejasné názvy akcí, chybějící vazba chyby na volby a nedostupné další možnosti bez skriptů. | Rozlišení odkazů, vysvětlení omezení, přístupné chyby a deset řádků i bez JavaScriptu. |
| RC2-243 | P1 | JSON import mohl připojit cizí odpovědi k přeskočené anketě nebo vynechat možnosti při shodě ID. Export přenášel i koš bez příznaku smazání. | Import jen úplných nových anket s novými čísly možností v transakci. Souhrn přeskočených anket. Výběr pro export vynechá koš i osiřelé odpovědi. |
| RC2-244 | P2 | Automatická adresa z dlouhé otázky nebo s číselnou příponou překročila velikost sloupce. | Zkrácení slugu na 255 znaků včetně přípony, otázka zůstává celá. |

Automatické důkazy a zbývající ruční zkoušky: [Ankety](accessibility/modules/polls.md). Beze změny datového modelu.

## Týmy blogů a přístup autorů, 2026-12-23

| ID | Priorita | Nález | Oprava |
|---|---|---|---|
| RC2-228 | P1 | Odebrání posledního člena včetně zrušení účtu otevřelo zápis ostatním autorům. | Trvalé omezení blogu nezávislé na počtu členů. Výslovné otevření globálním správcem. Shodné podmínky výpisu, palety a úprav. |
| RC2-229 | P1 | Kontrola týmu nerozlišila shodné týmy dvou blogů. Po konfliktu mohl starý návrh získat nové potvrzení stavu. | Kontrola blogu, členství i účtů při zobrazení a pod zámkem při uložení. Stejná ochrana pro jednorázovou volbu zakladatele. |
| RC2-230 | P1 | Import bez uživatelských účtů mohl přiřadit roli či zakladatelství podle shody čísel účtů. | Přenos omezení bez dosazování místních identit. Starší exporty s členy se interpretují jako omezené blogy. |
| RC2-231 | P1 | Neúplný formulář mohl odebrat členy, přepis celého týmu měnil i původní data přiřazení. | Kontrola rolí a úplnosti, zápis jen změněných řádků v transakci. |
| RC2-232 | P2 | Místní správce viděl cizí přiřazení a kontaktní údaje. Přehled blogů mohl vypsat e-mail zakladatele místo jména. | Samostatná kontrola práv ke správě týmů a účtů v přehledu i detailu. Neoprávněný výběr blogu se odmítne. |
| RC2-233 | P2 | U shodných jmen a prázdného týmu nebylo jasné, koho a jak se změna týká. | Jednoznačné názvy ovladačů, stav zápisu, oddělené potvrzení rozšíření přístupu a chyby u voleb. |
| RC2-234 | P2 | Po odebrání vlastní správcovské role mohl následovat zákaz přístupu místo potvrzení. | Návrat na nástěnku se zprávou o úspěchu. |

Důkazy: `build/unit_tests.php`, `build/rc_session_security_selftest.php`, `build/rc_blog_teams_http.php`, `build/http_integration.php`, `build/schema_parity_audit.php`, `build/runtime_audit.php`, [ACR Blog](accessibility/modules/blog.md). Nová část migrace ověřena i opakovaně na dočasných tabulkách. Původní omezení blogu, který už před migrací neměl členy, nelze zpětně odvodit.

## Widgety, pořadí blogů a editory, 2026-12-23

| ID | Priorita | Nález | Oprava |
|---|---|---|---|
| RC2-220 | P1 | Hromadný zápis pořadí přijímal cizí ID a zóny a zapisoval po částech. | Kontrola úplného seznamu včetně rozsahu a uloženého pořadí pod zámkem. Zápis v transakci. Stará cesta přes AJAX vrací 409 bez zápisu. |
| RC2-221 | P2 | Zrušený přesun mohl uložit změnu, ovládání chybělo bez skriptu, tlačítka blogů vznikala mimo buňku. | Náhled, samostatné uložení, pojmenovaná tlačítka v buňce nebo řádku widgetu, informace o výchozím blogu. |
| RC2-222 | P1 | Editace a odebrání widgetu nerozpoznaly změnu v jiné kartě. | Ověření uložených údajů včetně zóny před zápisem, potvrzení konkrétního widgetu. |
| RC2-223 | P1 | Přejmenování mohlo odstranit omezení zdroje, chybná data se tiše přepisovala. | Ověření hodnot podle typu, zachování původního zdroje, chyby u polí a jednorázový návrat formuláře. |
| RC2-224 | P2 | Bez skriptu se přidávalo do jiné zóny a nastavení nešlo otevřít. | Skutečná volba zóny ve formuláři a samostatná stránka nastavení se stejnými poli jako dialog. |
| RC2-225 | P2 | Vnořený výběr obsahu mohl zavřít rodičovský dialog. Bílá pozadí a průhlednost snižovaly kontrast. | Oddělený výběr mimo rodiče, návrat fokusu, společné barvy a plná neprůhlednost. |
| RC2-226 | P1 | Při neúspěšné změně blogu se mohlo ztratit logo. | Kontrola původních údajů, zápis v transakci a úklid až po ověření ostatních odkazů na soubor. |
| RC2-227 | P2 | Chyba úprav blogu zahodila návrh a odkaz z médií neotevřel blog. | Přímý formulář při chybě i bez skriptu, chyby u polí, zachování textu a datových voleb bez převzetí souhlasu s odebráním loga. |

[Důkazy a ruční zkoušky](accessibility/modules/widgets.md). Beze změny databázového schématu a formátu exportu.

## Hlavní navigace a nabídky blogů, 2026-12-23

| ID | Priorita | Nález | Oprava |
|---|---|---|---|
| RC2-214 | P1 | Veřejné menu vkládalo nastavitelný název Vývěsky přímo do HTML. | Názvy a cílové adresy se při vykreslení escapují. Prázdné vlastní odkazy se nezobrazují. |
| RC2-215 | P2 | První uložení mohlo změnit pořadí stránek a modulů; starý editor upravoval jiné nastavení. U jediného blogu chyběl aktuální stav. | Společné pořadí pro web, editor a přehled stránek, přechod ze starých obrazovek bez zápisu, jednotné odkazy blogů. |
| RC2-216 | P1 | Neúplný či zastaralý seznam přepisoval pořadí, změny v blogu se zapisovaly po částech. | Ověření celé permutace a původního seznamu pod zámkem. Společná transakce pro stránky a odkazy, jedno pole nezávislé na počtu položek. |
| RC2-217 | P1 | Starší editor mohl změnit či smazat upravený odkaz, hlásit úspěch bez zápisu nebo ukázat rozepsaný cíl v potvrzení smazání. | Kontrola identity, rozsahu a uložených hodnot, oddělení chybné editace od mazání a serverové ověření délek. |
| RC2-218 | P2 | Řazení vyžadovalo JavaScript, oznamovalo i neprovedené přesuny a při zrušení přetažení zůstal seznam pozměněný. | Serverový náhled, jeden skript pro obě obrazovky, návrat fokusu, výsledná pozice a obnovení pořadí po zrušení. |
| RC2-219 | P2 | Poloprůhlednost celého řádku zeslabovala i text a ovládací prvky, dlouhé adresy se nemusely zalomit. | Rozlišení okrajem při plné neprůhlednosti a zalamování dlouhých údajů. |

[Důkazy a ruční zkoušky](accessibility/modules/navigation.md). Beze změny databázového schématu a formátu uložených hodnot.

## Přesměrování, 2026-12-23

| ID | Priorita | Nález | Oprava |
|---|---|---|---|
| RC2-209 | P1 | Unikátní index porovnával jen 191 znaků. Automatický zápis mohl změnit cíl jiné dlouhé adresy. | Úplný index s rozlišením velikosti písmen v instalaci a migraci, aktualizace jen po shodě celé cesty. |
| RC2-210 | P1 | Pravidla ignorovala parametry a mohla přerušit POST. | Přesná shoda před obecnou, veřejné GET a HEAD, počítání pouze GET a vynechání citlivých cest. |
| RC2-211 | P1 | Návrat na starý slug mohl vytvořit cyklus. | Převod dřívějších trvalých odkazů, kontrola řetězce při editaci i při čtení. |
| RC2-212 | P1 | Ze staré karty šlo změnit nebo odstranit již upravené pravidlo. | Kontrola údajů pod zámkem bez počítadla, potvrzení konkrétního smazání, v záznamu akce ID a stav místo adres. |
| RC2-213 | P2 | Nepřehledný seznam s formulářem pro každý řádek a ztráta kontextu editace při chybě. | Hledání, typ, stránkování, jeden editor, názvy akcí podle adresy a chyby u polí. |

[Důkazy a ruční zkoušky](accessibility/modules/redirects.md). Po záloze spustit `migrate.php`. Pravidla jsou provozní data konkrétní instalace, formát přenosu obsahu se nemění.

## Galerie, 2026-12-22

| ID | Priorita | Nález | Oprava |
|---|---|---|---|
| RC2-204 | P2 | Sousední fotografie opouštěly výsledky hledání, návrat i stará adresa alba mohly ztratit stránku. | Shodné podmínky výběru, pořadí ve výsledcích, nejvýše sedm okolních snímků včetně aktuálního a návrat na správnou stránku. |
| RC2-205 | P2 | Licence bez názvu se nezobrazila. Odkazy a akce nerozlišovaly dostatečně své cíle. | Viditelná licence i jen s URL, názvy cílů, záhlaví řádků a přesný rozsah výběru. |
| RC2-206 | P1 | Ve filtrovaném seznamu šlo zaměnit snímek s nezobrazeným sousedem, zápisy nebyly atomické. | Přesun pouze v úplném pořadí, kontrola polohy a souseda pod zámkem, transakce a přechod přes hranici stránky. |
| RC2-207 | P1 | Starší editor nebo obnovený koncept mohl vrátit dřívější pořadí a přepsat změny. | Ověření načteného stavu při zápisu, společná transakce s revizí a přesměrováním, zachování filtrů přehledu. Starší texty konceptu lze porovnat bez přepsání formuláře. |
| RC2-208 | P2 | Neúspěšné soubory mohly být přeskočeny bez vysvětlení, miniaturní rozměr se mohl zaokrouhlit na nulu. | Výsledek po souborech, minimální rozměr jeden bod, kontrola miniatury a úklid při chybě zápisu. |

[Důkazy a zbývající ruční zkoušky](accessibility/modules/gallery.md). Beze změny databázového schématu.

## Správa účtů a návazné moduly, 2026-12-22

| ID | Priorita | Nález | Oprava |
|---|---|---|---|
| RC2-199 | P1 | Částečně provedené mazání mohlo odpojit objednávky a zkratky, i když účet zůstal. | Jedna transakce pro účet i vazby, uvolnění zámků a přiřazení odpovědí, zachování historie. |
| RC2-200 | P1 | Rezervace může mít kontakt jen v účtu. Souběžně se mohlo měnit přiřazení účtu při zápisu. | Kontrola dnešních a budoucích čekajících či potvrzených termínů, ověření účtu při ukládání rezervace, objednávky a týmu blogu. |
| RC2-201 | P1 | Editace nebo smazání mohly vycházet z neaktuálního stavu. Původní avatar se odstraňoval před dokončením zápisu. | Ověření načtených údajů pod zámkem, pro smazání i kontrola týmů. Úklid obrázku až po potvrzení změny. |
| RC2-202 | P2 | Ručně vytvořené veřejné účty bez slugu mohly kolidovat na prázdném řetězci. | U nevyplněného slugu se použije již podporované SQL NULL. |
| RC2-203 | P2 | Výpis načítal všechny účty i týmy a opakoval stejné názvy akcí. | Filtry, 25 účtů na stránce, jmenovité akce a návraty se zachováním výběru. |

Bez změny schématu, instalace, migrace a exportu. Důkazy a otevřené ruční kontroly: [ACR pro účty](accessibility/modules/accounts.md).

## Účty, obnova hesla a nastavení ověření, 2026-12-22

| ID | Priorita | Nález | Oprava |
|---|---|---|---|
| RC2-194 | P1 | Opakovaná žádost rušila dřívější odkaz i při chybě odeslání. Změna účtu naopak odkaz nerušila. | Stejný odkaz do původního termínu, kontrola stavu při potvrzení a jednorázový zápis hesla se zrušením odkazu. |
| RC2-195 | P1 | Adresa externího QR obrázku obsahovala nastavovací klíč. Aktivace brala klíč z formuláře. | Místní PNG, textový klíč, dočasné nastavení vázané na relaci a účet. Z původního kódu nelze dovodit, zda prohlížeč adresu skutečně načetl. |
| RC2-196 | P1 | Po chybě úpravy uživatele se uchovávala i hesla a souhlas se změnou oprávnění. | Obnova vybraných polí jen ve formuláři daného účtu, potvrzení znovu ručně. |
| RC2-197 | P2 | Chyba profilu zahodila kontaktní údaje, obnova měřila délku hesla v bajtech namísto znaků. | Oprava údajů bez opětovného vyplnění, sjednocení limitů nových hesel a srozumitelný návrat k přihlášení. |
| RC2-198 | P2 | Patička byla závislá na Rezervacích i pro zákazníky Obchodu a telefon byl vždy povinný. | Cesta k profilu a objednávkám i při vypnutých Rezervacích, telefon povinný jen se zapnutými Rezervacemi. |

Ověření: `build/rc_session_security_http.php`, `build/http_integration.php`, `build/unit_tests.php` a [příloha ACR](accessibility/modules/accounts.md). Bez změny schématu. Nepoužívá se externí generátor ani nový balíček.

## Odkazy v e-mailech a veřejná registrace, 2026-12-22

| ID | Priorita | Nález | Oprava |
|---|---|---|---|
| RC2-190 | P1 | Pouhé načtení adresy ověřovalo účet nebo měnilo odběr Newsletteru i Vývěsky. | Pět původních adres podává pouze formulář. Až POST ověří CSRF, stisk tlačítka, jednorázovou kontrolu v relaci a aktuální stav záznamu. |
| RC2-191 | P1 | Odkazy z Vývěsky nebyly mezi citlivými návratovými adresami. | Stejná ochrana pro pět cest. Při vykreslení se nepředává token šabloně, měření ani návratové URL. |
| RC2-192 | P1 | Selhání odeslání registračního e-mailu zakryla zpráva o úspěchu. Opakování rušilo platný odkaz. | Úspěch až po přijetí zprávy poštovní vrstvou, zachování aktivního tokenu a údajů čekajícího účtu. |
| RC2-193 | P2 | Chyby registrace nebyly spojené se vstupy. | Přiřazené chyby, zachování vyplněných kontaktních údajů bez hesel, kontrola délky i na serveru. |

Bez změny schématu. Automatické důkazy a zbývající ruční kontroly: [ACR pro e-mailové odkazy](accessibility/modules/email-actions.md).

## Newsletter a bezpečnost rozesílání, 2026-12-22

| ID | Priorita | Nález | Oprava |
|---|---|---|---|
| RC2-182 | P1 | Změnu adresátů mezi kontrolou a odesláním nebylo poznat. | Jednorázová kontrola totožnosti celé skupiny, před jednotlivými zprávami se ověřuje trvání odběru. |
| RC2-183 | P1 | Neúspěšná rozesílka mohla hlásit úspěch i přes parametr URL. | Výsledek pouze z relace pro daný záznam. Oddělené počty předání, selhání a přeskočení. |
| RC2-184 | P1 | Historie vznikala až po rozeslání bez kontroly délky. | Kontrola mezí sloupců a založení záznamu před prvním e-mailem. Zápis a poštovní přenos nejsou atomické. |
| RC2-185 | P2 | HTML editor skrýval textové pole a předával značky prostému textu. | Nativní editor s nápovědou a obnovou zprávy i při odhlášení posledního příjemce. |
| RC2-186 | P1 | Akce mohly změnit jiný stav odběru, než který správce kontroloval. | Ověření celého výběru pod zámkem, potvrzení ruční aktivace a společná ochrana starší cesty mazání. |
| RC2-187 | P2 | Všechny odběry na jedné stránce, nefunkční hromadná tlačítka bez skriptů. | Stránkování, zachování filtru, jmenné odkazy, ovládání bez JS a reset potvrzení při změně výběru. |
| RC2-188 | P2 | Zbytečné adresy v auditním logu a chybějící centrální přiřazení oprávnění dávky. | Záznamy nových akcí obsahují ID nebo počty, hromadná cesta používá newsletter_manage i v mapě. |
| RC2-189 | P2 | Veřejné potvrzení slibovalo nový e-mail i při již aktivním odběru. | Stejná neutrální zpráva pro obě situace, odmítnutí neplatného formátu vstupu a možnost opakovat požadavek při chybě služby. |

[Modulový ACR](accessibility/modules/newsletter.md). Odesílání je synchronní, bez automatického opakování. Testy neodesílají skutečný newsletter.

## Příchozí odpovědi formulářů, 2026-12-22

| ID | Priorita | Nález | Oprava |
|---|---|---|---|
| RC2-174 | P1 | Hromadná změna přijala i ID jiného formuláře, přílohy mazala před zápisem. | Celý výběr se ověřuje pod zámkem. Změny a historie tvoří jednu transakci, soubory se uklízejí až po potvrzení. |
| RC2-175 | P1 | Při práci ve dvou kartách mohl správce přepsat změny nebo znovu odeslat e-mail. | Kontrola revize včetně historie, příjemce a webhooku, obnova textu bez potvrzení. Doručení e-mailu a zápis do databáze nelze zaručit jednou atomickou operací. |
| RC2-176 | P1 | Webhooky mimo GitHub předávaly interní poznámku a hash IP. | Obě pole odstraněna ze společného datového přenosu. Změna smlouvy pro napojené služby. |
| RC2-177 | P2 | Návrat a CSV zapomínaly explicitní stav Všechny, počty ignorovaly další filtry. | Stránkování v databázi, počty po filtraci, export celého filtru až po potvrzení. |
| RC2-178 | P2 | Bez skriptů nebyly hromadné akce dostupné. Změna výběru ponechávala staré potvrzení. | Aktivní tlačítka v HTML, potvrzení se při změně výběru a návratu z historie ruší, pojmenované řádky a oblast tabulky. |
| RC2-179 | P2 | Neplatné pořadí přílohy mohlo stáhnout první soubor. | Záporný nebo nečíselný index vrací 404. |
| RC2-180 | P1 | Veřejná odpověď mohla zůstat bez reference nebo historie. Definice formuláře se ukládala po částech. | Kontrola aktivního formuláře a polí pod zámkem při ukládání odpovědi, transakce pro oba zápisy, oznámení až po potvrzení. |
| RC2-181 | P1 | Potvrzení smazání formuláře mohlo zahrnout novou odpověď. Odkaz s celkovým počtem otevíral jen nové. | Porovnání rozsahu pod zámkem, při změně nutná nová kontrola. Odkaz otevírá všechny stavy. |

Důkazy: `rc2_forms_inbox_http`, jednotkové testy webhooků a výběru, `build/rc_comment_selection_selftest.js`, runtime audit a [ACR Formuláře](accessibility/modules/forms.md). Bez změny schématu. Skutečné doručení e-mailu a přijetí webhooku je nutné ověřit na cílovém prostředí.

## Chat a soukromé dotazy, 2026-12-22

| ID | Priorita | Nález | Oprava |
|---|---|---|---|
| RC2-168 | P1 | Správce mohl změnit soukromý dotaz na veřejný. | Typ zůstává podle volby návštěvníka. Moderace a připnutí ověřují typ i stav na serveru. |
| RC2-169 | P1 | Zastaralý detail i výběr mohly zasáhnout vlákno s novou odpovědí. | Revize, zamykání rodiče před potomky a společná transakce pro celý výběr včetně historie. |
| RC2-170 | P1 | Opakovaná odpověď ze staré karty mohla znovu odejít. | Kontrola revize a příjemce před odesláním, návrh bez souhlasu, upozornění na nejistý výsledek. SMTP a databáze nejsou jedna atomická služba. |
| RC2-171 | P2 | Otevření detailu měnilo stav. Ovladače stejného jména a výběr bez skriptů nebyly jednoznačné. | Čtení beze změny, výslovné akce, kontext čísla zprávy, ovladatelné tabulky a reset potvrzení. |
| RC2-172 | P2 | Formulář označoval e-mail vždy jako volitelný. Téma mohlo během odeslání zaniknout. | Nápověda pro oba režimy, chyby u polí a ověření tématu také uvnitř transakce. |
| RC2-173 | P1 | Při kolizi ID import přeskočil rodiče, nikoli jeho historii a odpovědi. | Vazby jen pro skutečně vložené rodiče a upozornění na citlivost souboru. |

Důkazy: `rc2_chat_inbox_http`, `chat_topics_threads_support_http`, `messaging_delete_error_prevention_http`, testy integrity chatu, JS a schema parity, [příloha ACR](accessibility/modules/chat.md). Instalace i migrace doplňují `cms_chat.thread_revision`; staré formuláře vyžadují obnovu.

## Kontakt a zpracování zpráv, 2026-12-22

| ID | Priorita | Nález | Oprava |
|---|---|---|---|
| RC2-160 | P2 | Obnovení výsledku nabízelo opakování POSTu. Popisy témat nebyly navázané na výběr. | Přesměrování 303 na krátkodobé potvrzení v relaci bez reference v URL, zákaz uložení do cache a nápověda u výběru. |
| RC2-161 | P2 | Přehled načítal plná těla všech zpráv, ztrácel hledání a filtr Všechny, počty ignorovaly téma. | Po 20 náhledech, stabilní řazení, odpovídající počty a návrat ke stejnému výpisu. |
| RC2-162 | P1 | GET detailu měnil stav, dokonce ihned po označení zprávy jako nové. | Změny stavu jen přes explicitní POST s oprávněním a CSRF. |
| RC2-163 | P1 | Hromadná akce zpracovávala i část neplatného výběru a starý formulář přepisoval novější změny. | Revize každé zprávy, kontrola celé dávky pod zámkem a společný zápis nebo odmítnutí. Starší adresa mazání používá stejnou kontrolu. |
| RC2-164 | P1 | Odpověď odcházela před kontrolou zápisu, stará karta ji mohla odeslat znovu a audit obsahoval adresu. | Validace velikosti, podmíněný zápis před odesláním, návrat původních údajů při odmítnutí poštou, návrh bez souhlasu a záznam jen s ID. SMTP není součástí transakce; po předání poště a chybě potvrzení databáze je nutná ruční kontrola. |
| RC2-165 | P2 | Hromadná tlačítka nefungovala bez skriptů, opakované názvy a skrytá nápověda komplikovaly ovládání. | Kontext zprávy, pojmenované tabulky, samostatné potvrzení, odkaz zpět a výběr i bez skriptů. |
| RC2-166 | P2 | Po zrušení posledního tématu mohl rozepsaný dotaz odejít na obecnou adresu a původní filtr ve schránce vypadal jako výpis všech témat. | Kontrola při zápisu, zachování textu, transakční odpojení zpráv se změnou revize a vysvětlení nedostupného filtru s možností jeho zrušení. |
| RC2-167 | P2 | Odkaz na hlavní obsah posunul stránku, ale v prohlížeči zůstal aktivní prvek `body`. | Ve výchozí šabloně, administraci, přihlášení včetně 2FA, instalaci a migraci přijímá hlavní obsah fokus pomocí `tabindex="-1"`. |

Důkazy: `rc2_contact_inbox_http`, `contact_topics_and_reply_http`, `messaging_delete_error_prevention_http`, jednotkové a JS testy, runtime a schema parity audit, [příloha Kontakt](accessibility/modules/contact.md). Instalace i migrace doplňují `cms_contact.inbox_revision` a `idx_cms_contact_inbox`. Soukromá korespondence ani provozní revize nepatří do JSON přenosu.

## Diskuse a moderace komentářů, 2026-12-22

| ID | Priorita | Nález | Oprava |
|---|---|---|---|
| RC2-154 | P2 | Veřejná diskuse načítala všechny komentáře a po odeslání bylo nutné znovu projít článek. | Stránky po 20, stabilní pořadí podle času a ID, kotvy pro diskusi a formulář, oddělení od čtenosti článku. |
| RC2-155 | P2 | Dlouhý text neměl srozumitelný limit s možností opravy. | Limit 10 000 znaků v šabloně i na serveru, popis chyby u pole a zachování textu. |
| RC2-156 | P2 | Moderátor ztrácel kontext hledání a filtru Všechny. | Počty podle hledání, návrat na stránku seznamu, řazení od nejnovějších a omezená velikost stránky. |
| RC2-157 | P1 | Hromadná akce mohla přepsat mezitím změněný stav nebo smazat část zastaralého výběru. | Jednotlivé i dávkové operace kontrolují očekávaný stav pod zámkem v transakci. Oznámení jen za skutečně schválené komentáře po zápisu. |
| RC2-158 | P2 | U stejných autorů bylo těžké rozlišit akce a potvrzení smazání mohlo zůstat aktivní po změně výběru. | Číslo v názvech, popsaná oblast tabulky, odkaz zpět k akcím, oddělené potvrzení a jeho reset při změně výběru se skripty. |
| RC2-159 | P1 | Schválením komentáře k neveřejnému článku mohlo vzniknout nepravdivé oznámení o zveřejnění. | Fronta, přehled a kontrola pod zámkem používají stejnou podmínku publikace. Ověření pokrývá koncept, budoucí a ukončenou publikaci, koš i návrat na web. |

Důkazy: `rc2_comment_moderation_http`, `rc2_comment_privacy_http`, jednotkové testy, runtime audit, kontrola shody schématu a [příloha Blog](accessibility/modules/blog.md). Instalace i migrace obsahují `idx_comments_discussion` a `idx_comments_moderation`; nepřibývají uživatelská data k přenosu.

## Fronta ke schválení, 2026-12-22

| ID | Priorita | Nález | Oprava |
|---|---|---|---|
| RC2-149 | P2 | Počty a výpisy vynechávaly alba, fotografie, pořady podcastů a recepty. Pevné limity schovávaly starší záznamy. | Sdílené zdroje podle oprávnění a modulů, přímý filtr typu a stránkování po 20. Recepty se publikují přes editor. |
| RC2-150 | P1 | Ve frontě šlo rozhodovat o položkách i po přesunu nadřazeného alba či pořadu do koše. | Dostupnost rodiče se ověřuje i při schválení. Při vypnutém blogu zůstávají jen globální stránky. |
| RC2-151 | P2 | Akce rezervací z fronty postrádaly potvrzení vyžadované serverem a tiše selhávaly. | Rozhoduje se na detailu včetně povinného potvrzení a návratu do fronty. |
| RC2-152 | P1 | Komentář se zobrazoval zkráceně, odkaz mohl mířit na výchozí blog a stará karta přepsat rozhodnutí kolegy. | Celý text, blog článku i v oznámení, ověření stavu při jednotlivé moderaci a hlášení konfliktu. |
| RC2-153 | P2 | Opakovaným akcím chyběl kontext; široké tabulky neměly vlastní místo pro posun. | Kontext v přístupných názvech, popsané oblasti tabulek, rozlišené stránkování. |

Důkazy: `rc2_review_queue_http`, runtime audit a ruční protokol ACR. Beze změny schématu.

## Titulky administrace a společná historie revizí, 2026-12-22

| ID | Priorita | Nález | Oprava |
|---|---|---|---|
| RC2-144 | P1 | Společná hlavička vkládala dynamický název do titulku a hlavního nadpisu bez jednotného ošetření. | Hlavička přijímá prostý text a escapuje jej jednou. Objednávka a chybový stav dokladu už název neescapují předem. |
| RC2-145 | P2 | Historie uváděla počet nejvýše 50 načtených řádků jako celkový a starší změny nešlo otevřít. | Počet všech viditelných změn polí, stránky po 20, shodné pořadí při stejném čase podle ID. Chyba načtení má vlastní stav. |
| RC2-146 | P2 | Porovnání končilo po přibližně 500 částech textu, často ještě před první změnou. | Samostatné úplné hodnoty, odkazy na začátek změněného úseku a návrat na položku. Seznam nečte celé dlouhé texty. |
| RC2-147 | P2 | Historie u účtu bez jména používala e-mail. | Číslo účtu místo adresy. Detail po kontrole oprávnění váže ID změny na konkrétní typ a záznam, stejně jako seznam vynechává staré tokeny náhledu. |
| RC2-148 | P2 | Zkrácený výpis změn v široké tabulce postrádal textové rozlišení hodnot a vlastní barvy nepočítaly s tmavým režimem. | Seznam s nadpisy, textové popisky obou hodnot, názvy odkazů obsahující pole a číslo změny, barvy pro oba režimy a zalamování textu. |

Rozsah: společná hlavička a 15 typů obsahu v `revisionEntityDefinitions()`. Beze změny ukládání revizí, schématu, instalace, migrací a veřejných URL. Důkazy: unit testy `revisionComparisonHtml`, `rc2_module_revisions_http`, runtime audit a [protokol ACR](accessibility/manual-test-protocol.md). Ruční test s NVDA zůstává otevřený.

## Převod článků a statických stránek, 2026-12-22

| ID | Priorita | Nález | Oprava |
|---|---|---|---|
| RC2-138 | P1 | Samotný souhlas nedokládal kontrolu aktuálního obsahu a cíle. | Jednorázová kontrola v relaci na 15 minut, nové načtení zdroje pod zámkem a porovnání dopadů před zápisem. |
| RC2-139 | P1 | Nový záznam přebíral oprávnění k náhledu původního obsahu. | V obou směrech se vytváří samostatný token náhledu. |
| RC2-140 | P2 | Kontrola neukazovala skutečnou cílovou adresu při kolizi slugu ani překážku v podobě přesměrování. | Výpočet cesty ve správném blogu včetně obsazených slugů v Koši, zastavení při kolizi s přesměrováním. |
| RC2-141 | P1 | Perex s textem mohl přesáhnout kapacitu cílového pole, prázdná stránka mohla vytvořit článek bez obsahu. | Před zápisem se kontroluje výsledná délka v bajtech a neprázdnost článku. |
| RC2-142 | P2 | Nabídka převodu stránky neodrážela dostupnost blogu a přehled neuváděl výsledný stav zveřejnění. | Kontrola zdroje, cílového blogu a termínů. Samostatné ověření oprávnění schvalovat je preventivní: současné role se správou sdíleného obsahu jej už mají. Skrytá stránka dál přechází ke schválení. |
| RC2-143 | P2 | V přehledu nebyla přímá cesta k opravě zdroje ani pravidlo pro zalomení dlouhé adresy. | Chyba před přehledem, odkaz do editoru, zalamování hodnot a vynechání souhlasu u zablokované akce. |

Důkazy: `content_conversion_error_prevention_http`, `content_conversion_error_prevention_guardrails`, [ACR Blog](accessibility/modules/blog.md). Bez změny schématu, instalace, migrace nebo přenosu dat. Ruční kontrola se čtečkou a při zvětšení zůstává otevřená.

## Statické stránky a stránky blogů, 2026-12-21

| ID | Priorita | Nález | Oprava |
|---|---|---|---|
| RC2-131 | P1 | Revize změn mohla obsahovat i token náhledu a další technická pole. | Porovnání redakčních polí, vyloučení tokenu při zápisu i čtení, cílený úklid starých záznamů v migraci. |
| RC2-132 | P1 | Neplatný identifikátor nebo stránka mezitím přesunutá do koše mohly změnit cíl operace. | Ověření identifikátorů a tvaru vstupů, kontrola zdroje pod zámkem, společná transakce stránky a revizí. |
| RC2-133 | P2 | Chybové návraty sdílely stav mezi kartami, formulář mohl po neúspěšném zápisu ztratit text nebo nabídnout neuložený odkaz. | Jednorázová obnova v relaci podle formuláře a odeslání, odkazy ze skutečně uložené verze. |
| RC2-134 | P2 | Zobrazení v administraci neodpovídalo začátku a konci zveřejnění, interval mohl být prázdný. | Společné stavy pro seznam, editor a řazení, odkazy jen na dostupné stránky, chyba u času ukončení. |
| RC2-135 | P2 | Vizuální editor nemusel zobrazit obnovený koncept, při nedostupné knihovně mohl chybět ovládací prvek. | Textové pole až do inicializace editoru, název podle viditelného popisku a synchronizace obnovy včetně prázdného obsahu. |
| RC2-136 | P2 | Přípona kopie mohla přesáhnout limit názvu nebo slugu. | Rezerva pro přípony a jejich číslování, samostatný skrytý koncept a nový náhled. |
| RC2-137 | P2 | Filtr stránek měnil zobrazované pořadí a vynechával formuláře i odkazy. | Přehled počítá pozice ze všech položek stejným postupem jako správa navigace. |

Důkazy: `rc2_page_integrity_http`, `blog_static_pages_guardrails`, jednotkové testy mezních časů a úklidu revizí, `node build/rc_editor_autosave_selftest.js`. [Ruční protokol](accessibility/manual-test-protocol.md). Datový úklid se týká jen stávajících revizí; schéma nové instalace a přenos obsahu se nemění.

## Blog: práce s články, 2026-12-21

| ID | Priorita | Nález | Oprava |
|---|---|---|---|
| RC2-123 | P1 | Výpis, přímý editor, duplikace a přesun neověřovaly stejně vlastnictví, původní tým a koš. | Společný rozsah oprávnění, ověření zdroje při zápisu i cílového blogu při přesunu. |
| RC2-124 | P1 | Hromadná změna mohla zasáhnout jen část výběru nebo místo publikace předat koncept ke schválení. | Ověření celého výběru pod zámkem, odmítnutí nepovoleného přechodu a odlišení skutečného počtu změn. |
| RC2-125 | P1 | Smazání obrázku mohlo poškodit další kopii. Při selhání uložení mohly zůstat dílčí změny. | Transakce včetně vazeb, úklid původního souboru až po potvrzení změny a kontrole všech odkazů včetně koše. |
| RC2-126 | P2 | Editor po chybě ztrácel hodnoty a nepřesně označoval chybná pole. | Jednorázová obnova bez potvrzení mazání, popsané chyby a textové pole i bez vizuálního editoru. |
| RC2-127 | P2 | Přepnutí blogu zaměňovalo výběry, názvy kategorií a štítků se vkládaly do HTML a nabídka zahrnovala ukončené články. | Oddělená paměť podle zobrazeného blogu, názvy jako text a kontrola konce publikace i při uložení. |
| RC2-128 | P2 | Počítadlo přečtení měnilo datum redakční úpravy. | Čtení nemění čas úpravy a čítač nevstupuje do kontroly souběžného zápisu. |
| RC2-129 | P1 | Veřejný detail i náhled hledaly článek podle slugu bez blogu. | Společné směrování včetně `/blog/`, načítání podle blogu a slugu a test dvou odlišných článků včetně konceptu. |
| RC2-130 | P1 | Přesun nechával staré série, neplatná propojení a nefunkční veřejné adresy. Kolizi slugu nevysvětlil. | Kontrola slugu před potvrzením, popis dopadu, zachování vzájemných vazeb, transakční přesměrování včetně návratu i odmítnutí konfliktu. |

Důkazy: `rc2_article_integrity_http`, `article_write_integrity_guardrails`, `build/rc_editor_autosave_selftest.js` a jednotkové testy. Bez změny schématu. Ruční scénáře jsou v ACR příloze Blog.

## Hledání, paleta a zkratky, 2026-12-21

| ID | Priorita | Nález | Oprava |
|---|---|---|---|
| RC2-119 | P1 | Po opakované změně zkratek mohl editor i obnova zámku pracovat s již neplatným tokenem. | Zachování serverové rotace, synchronizace odpovídajících skrytých polí a odmítnutí opožděné odpovědi. |
| RC2-120 | P1 | Paleta, uložené zkratky a dashboard kontrolovaly vlastnictví článku, ne aktuální členství v týmu. | Stejná podmínka pro hledání, ověření zkratky, počty i plánované položky. Bez změny přístupu k blogům bez týmu. |
| RC2-121 | P2 | Enter mohl otevřít předchozí výsledek. Po připnutí zmizelo aktivní tlačítko i oznámení. | Odeslání aktuálního dotazu, ukončení starého hledání, přepnutí pojmenovaného tlačítka na místě, zpráva i po běžném POSTu. |
| RC2-122 | P2 | Zástupné znaky měnily význam dotazu. Neplatný dotaz nebo výpadek zdroje vypadal jako nulový výsledek. | Doslovné hledání speciálních znaků, společná validace a nápověda, rozlišení neúplného výpisu. |

Důkazy: `site_search_input_http`, `admin_command_center_http`, `admin_command_blog_team_http`, `build/rc_command_selftest.js`, jednotkové testy a běhové kontroly. Bez změny schématu. Scénář v ACR vyžaduje samostatný ruční průchod.

## Formuláře a propojení s GitHubem, 2026-12-12

| ID | Priorita | Nález | Oprava |
|---|---|---|---|
| RC2-114 | P1 | Ruční připojení issue mohlo odeslat odpověď webhookem bez potvrzení. | Samostatná kontrola při aktivní události, ověření aktuálního cíle při obou akcích, po chybě obnova adresy bez souhlasu. |
| RC2-115 | P1 | Druhý zápis mohl přepsat vazbu, dvě karty mohly založit dvě issue. | Společný databázový zámek pro obě akce nad jednou odpovědí. Podmíněný zápis a uložení historie v jedné transakci. |
| RC2-116 | P1 | Webhook přenášel interní poznámku a hash IP, detail chyby API se dostával do adresy návratu. | Omezený obsah obou událostí GitHubu, návrat jen se stavem, oddělené pokyny po selhání uložení a doručení. |
| RC2-117 | P2 | Volné ověření adresy a výsledku vytvoření mohlo uložit chybný cíl. | Kontrola cesty, čísla a repozitáře, odpověď 201 bez následování přesměrování API. |
| RC2-118 | P2 | Přehled a detail používaly uloženou adresu bez porovnání s popisem odkazu. | Ověření také při čtení a sestavování webhooku. HTTP test s odlišným číslem ověřuje textové varování bez odkazu a bez možnosti vazbu přepsat. |

Ověření: jednotkové testy a lokální HTTP scénář se dvěma spojeními, bez odesílání uživatelských dat mimo test. Zámek neřeší ztracenou odpověď vzdálené služby ani ukončení procesu po založení issue. Postup ruční obnovy a zbývající riziko popisují příručka a ACR.

## Izolace testu zámku, 2026-12-12

**RC2-113, P2.** Při souběhu s HTTP testy nebo běhovým auditem mohl samotný test zámku po dvou sekundách chybně selhat. Oba jeho pomocné procesy používají stejný dočasný adresář vyhrazený jednomu testu. Test ověřuje umístění zámku i čekání druhého procesu až do uvolnění. Skutečné databázové sady dál sdílejí původní zámek projektu.

## Veřejné formuláře a více karet, 2026-12-12

| ID | Priorita | Nález | Oprava a důkaz |
|---|---|---|---|
| RC2-110 | P1 | Společná odpověď v relaci se přepsala načtením další stránky. Některé řadiče navíc předaly ověření pole namísto řetězce. | Deset míst používá jednorázové náhodné ID svázané s účelem, u detailů také s ID obsahu. Limit 32 nevyužitých příkladů na relaci, bez nového časovače. Unit testy kontrolují i záměnu, spotřebování a limit; HTTP test odesílá dva formuláře z jedné relace. |
| RC2-111 | P2 | Kontaktní formulář načítal data znovu při vykreslení. Neřetězcový vstup způsobil chybu a délku jména a předmětu hlídal jen prohlížeč. | Jednotné čtení hodnot, kontrola limitů před uložením, odkazy ze souhrnu na chybná pole. HTTP test `contact_topics_and_reply_http`. |
| RC2-112 | P1 | Shoda jména uživatelského pole s technickým mohla zaměnit obsah odpovědi za ověřovací údaje formuláře. | Odlišné názvy při přenosu a při přiřazení chyb, stejné uložené klíče, názvy podmínek se překládají i pro JS. Unit testy a `public_form_submit_http` kontrolují oddělení v HTML i uložených datech. |

Bez změny schématu a oprávnění. Statický audit motivu kontroluje přítomnost dynamického skrytého pole u otázky, běhový audit kontroluje konkrétní formuláře. Vlastní přepsané šablony vyžadují [kontrolu při přechodu](admin-guide.md#ověřovací-otázky-ve-veřejných-formulářích). Přechod neakceptuje samotnou odpověď ze starého formuláře.

## Zpětná kompatibilita JSON, 2026-12-12

**RC2-109, P2.** Při importu staršího článku bez termínů se do PHP logu zapisovala dvě varování o chybějících klíčích. Na dvanácti místech v sedmi modulech čte import volitelnou hodnotu s výchozím `null` před původním převodem prázdné hodnoty. Schéma a formát souboru se nemění. Kontroly: `json_import_utf8_http` ověřuje i NULL v kategorii a obou termínech článku, runtime audit hlídá čtení nepovinných polí.

## Administrátorské exporty CSV, 2026-12-12

| ID | Priorita | Nález | Oprava a důkaz |
|---|---|---|---|
| RC2-107 | P2 | PHP log hlásil použití výchozího parametru `escape` při každém volání `fputcsv`. | Společný zápis s explicitním prázdným `escape`. Zpětné načtení obou oddělovačů v unit testu a lokální kontrola po 1 000 řádcích na PHP 8.1 až 8.5. |
| RC2-108 | P1 | Export vkládal externí text do buněk bez odlišení od vzorců. | Ochranný apostrof pro text, zachování čísel. Jednotkové testy a kontrola odpovědi ve staženém CSV formuláře. Bez změny původních dat, oprávnění či potvrzení exportu. |

Podklady: [PHP: fputcsv](https://www.php.net/manual/en/function.fputcsv.php) a [OWASP: CSV Injection](https://owasp.org/www-community/attacks/CSV_Injection). Ochrana při exportu nezaručuje chování všech tabulkových procesorů.

## Soukromí autorů, moderace a stránkování, 2026-12-12

Výchozí revize `28f0797e`. Rozsah: Blog, Autoři, Novinky, Ankety, nastavení účtů a sdílené stránkování. Instalace a migrace používají neutrální náhradní slug jen tam, kde adresa teprve vzniká. Bez změny schématu, exportu, uložených kontaktů a existujících URL.

| ID | Priorita | Nález | Oprava a důkaz |
|---|---|---|---|
| RC2-101 | P1 | Šablona publikovala kontakt komentujícího včetně odkazu na e-mail v rozporu s nápovědou. | Veřejné dotazy nevybírají kontakt ani ve starší variantě. HTTP porovná zobrazení téhož komentáře na webu a v moderaci. |
| RC2-102 | P1 | V režimu pro známé komentující stačilo znát schválenou adresu. | Kontrola identity účtu a historie. HTTP ověřuje hosta, vlastní i cizí adresu. Náhradní dotaz je vyhrazen jen chybějícím sloupcům. |
| RC2-103 | P1 | Při chybějícím podpisu se mohla zobrazit přihlašovací adresa. Část adresy také vstupovala do návrhu slugu. | Oddělené veřejné dotazy, neutrální náhrada, úprava obou editorů a zakládání profilů. HTTP profil, adresář a Novinky bez jména, jednotkové testy a audit vlastního profilu. |
| RC2-104 | P2 | Předvyplněný formulář a návrat po chybě obsahují osobní údaje. Nestandardní hodnoty mohly přerušit validaci. | Soukromá odpověď bez ukládání pro přihlášené a POST, kontrola řetězců, nápověda u veřejného jména. HTTP ověřuje hlavičku a vazbu na chybu. |
| RC2-105 | P2 | Jedna zastávka klávesnice na každou stranu a čísla bez kontextu. | Omezený počet cílů, popis stránky a celku, zalamování. Jednotkový test s milionem stran a mezními hodnotami. |
| RC2-106 | P2 | Obrácený směr časových odkazů, ztráta hledání `0` a nerozlišitelné odkazy na novinky. | Opravené popisky a sestavení dotazu, název novinky v přístupném názvu odkazu. Jednotkové testy šablon Novinek a Anket a postup ověření v ručním protokolu. |

## Údržba, RSS a přepisy, 2026-12-12

Výchozí revize `acda03a0`. Rozsah: režim údržby a nastavení, App Market, mapa webu, blog, podcasty, Food a Ke stažení. Bez změny datového modelu, instalace, migrace, exportu, URL a verze.

| ID | Priorita | Nález | Oprava a důkaz |
|---|---|---|---|
| RC2-94 | P1 | Výjimka z údržby se vztahovala i na veřejné zákaznické účty. | Nutný je přístup do administrace. Redakční náhled má zákaz ukládání a indexace. HTTP test s přihlášeným zákazníkem, správcem a anonymním návštěvníkem. |
| RC2-95 | P1 | RSS, mapa webu a služby App Marketu během údržby pokračovaly v běžném provozu. | Kontrola před vyřízením požadavku, 503 se lhůtou pro opakování, pro API odpověď v JSON. Test zahrnuje i HEAD, zakázaný POST, sociální náhled, nápovědu a prázdnou zprávu. |
| RC2-96 | P1 | RSS neveřejného pořadu mělo hlavičky pro veřejnou mezipaměť. | Přístup jen pro správu sdíleného obsahu, bez ukládání a bez podmíněného vracení 304. HTTP test skryje pořad a ověří oba druhy přístupu. |
| RC2-97 | P2 | Uvozovky v atributech, konec CDATA v popisu a řídicí znaky mohly porušit XML. Změny ve stejné sekundě mohly zachovat stejný identifikátor kanálu. | Oba RSS výstupy používají společné kódování. Podcast ověřuje obsah, nikoli jen čas. Test přes DOM v jednotkové i HTTP sadě. |
| RC2-98 | P2 | Cílené RSS neodmítalo vypnutý blog a mapa webu mohla nabízet lístky v Koši. | Neplatné filtry a nedostupný blog vracejí 404, obecný kanál zůstává funkční. Mapa kontroluje stejnou viditelnost jako Food. Test Koše i obnovy zahrnuje také Ke stažení. |
| RC2-99 | P2 | Samostatný přepis neměl přeskočení na obsah ani snadnou cestu na epizodu. | Pojmenovaná hlavní oblast, viditelný fokus, odkaz na epizodu a zalamování. HTTP test ověřuje cíle a skrytí pořadu. |
| RC2-100 | P2 | Kapitoly nabízely pětiminutovou mezipaměť bez ověření dostupnosti a při údržbě odpovídaly HTML. | Vynucené ověření před použitím uložené odpovědi. HTTP test kontroluje skrytí pořadu i odpověď 503 ve formátu JSON. |

Důkazy: `build/rc_maintenance_http.php`, `build/rc_bulk_trash_http.php`, `build/http_integration.php`, `build/unit_tests.php` a `build/runtime_audit.php`. Ruční ověření je v [protokolu přístupnosti](accessibility/manual-test-protocol.md). Provozní endpointy a odhlášení zůstávají dostupné. Údržba není ochranou statických souborů obsluhovaných přímo hostingem.

## Veřejná dostupnost a alternativní texty, 2026-12-12

Výchozí revize `537e58d6`. Rozsah: Galerie včetně souborů, veřejné vyhledávání, výběr obsahu, widgety, mapa webu a dynamické karty modulů. Bez změny schématu, instalace, migrace, exportu, URL a verze.

| ID | Priorita | Nález | Oprava a důkaz |
|---|---|---|---|
| RC2-88 | P1 | Veřejné podalbum mohlo zpřístupnit fotografie i název neveřejného předka. | Výpis vychází jen z dosažitelných veřejných větví. Obrázek ověřuje celou svou větev před vydáním souboru. HTTP kontroluje tři úrovně, skrytí a návrat, test médií navíc chybějící vazby, cyklus, schvalování, Koš, GET a HEAD. |
| RC2-89 | P2 | Widget a galerie v článku ignorovaly alternativní text, výběr fotografie jej nepřenášel. Název alba se v odkazu opakoval. | Vlastní popis fotografie má přednost, obálka vedle nadpisu je dekorativní. HTTP kontroluje HTML i JSON výběru. |
| RC2-90 | P2 | Vyhledávání nabízelo položky Ke stažení a lístky z Koše. Soubory zůstávaly také ve widgetu a vložené kartě. Netextový dotaz mohl shodit stránku. | Shodné podmínky dostupnosti, netextový dotaz se ignoruje. HTTP kontroluje zveřejnění, přesun a obnovu. |
| RC2-91 | P2 | Dynamické karty zobrazovaly obsah vypnutých modulů. | Před načtením obsahu ověřit modul Galerie, Formuláře, Ankety, Ke stažení, Podcasty, Místa, Události nebo Vývěska. Jednotkové testy pro jednotlivé karty a HTTP scénář Galerie. |
| RC2-92 | P2 | Vyprázdnění mezipaměti odstraňovalo jen místní odkaz. Další čtení v témže požadavku mohlo vrátit zastaralé nastavení, blog nebo členství v týmu. | Odstranění skutečných globálních položek. Regrese načte stav před změnou a ověří vypnutí i zapnutí Galerie, nově založený blog a vyprázdnění všech čtyř blogových mezipamětí. |
| RC2-93 | P2 | Ztracený výběr alba při uložení widgetu rozšířil zdroj na všechny veřejné fotografie. | Zachovat původní omezení při chybějícím či neplatném vstupu. Výběr rozlišuje skryté a odstraněné album, HTTP test ověřuje popis a změnu na všechny fotografie pouze volbou 0. |

Důkazy: `build/rc2_modules_http.php`, `build/rc_bulk_trash_http.php`, `build/rc_media_security_selftest.php`, `build/unit_tests.php` a `build/runtime_audit.php`. Změna se netýká již uložených statických kopií obsahu. Nejde o prohlášení shody WCAG.

## Hromadné akce, Vývěska a soubory Ke stažení, 2026-12-12

Výchozí revize `45099d78`. Rozsah: sdílené akce a přehledy stránek, událostí, Vývěsky, položek Ke stažení, jídelních lístků a anket, schvalování, Koš a soubory katalogu. Využíváme existující schéma. Bez změny instalace, migrace, formátu exportu, veřejných adres a verze.

| ID | Priorita | Nález | Oprava a důkaz |
|---|---|---|---|
| RC2-79 | P1 | Hromadné mazání v šesti modulech na rozdíl od jednotlivého odebrání obcházelo Koš. Ohrožovalo i hlasy, objednávky a soubory. | Zámek a kontrola celého výběru před změnou. HTTP ověřuje odmítnutí neúplného výběru, přesun, obnovu a samostatné trvalé odstranění včetně návazných dat. |
| RC2-80 | P2 | Hromadná publikace nezapínala viditelnost a skrytí vracelo obsah do schvalovací fronty. | Zápis stavu a viditelnosti respektuje model příslušného modulu. Regrese kontroluje cyklus zveřejnit, skrýt a znovu zveřejnit. Ankety změnu publikace přes tuto akci nepodporují. |
| RC2-81 | P2 | Změna Vývěsky mohla obejít evidenci zveřejnění a upozornění. | Schválení i hromadná změna zapisují příslušnou událost ve stejné transakci. Odesílání následuje až po potvrzení změny. Test vynutí chybu zápisu evidence u vlastního dokumentu a ověří návrat původního stavu. |
| RC2-82 | P2 | Jednotlivé odebrání stránky či ankety spoléhalo na JavaScript. Text u ankety naznačoval trvalé odstranění hlasů. | Pojmenované potvrzení pro konkrétní záznam, kontrola na serveru, propojená chyba bez předvyplnění souhlasu. HTTP testuje i nesprávné potvrzení, metodu a CSRF. |
| RC2-83 | P2 | Některé seznamy nerozlišovaly koncept od publikovaného obsahu a po akci ztrácely filtr. | Přehledy rozlišují koncepty, seskupují filtry a zachovávají cestu zpět. Test DOM kontroluje text, názvy skupin, návratovou adresu a jednoznačnost cílů ARIA. |
| RC2-84 | P2 | Po trvalém odstranění mohly zůstat revize, zámky, přímá přesměrování nebo opuštěné soubory. | Úklid vazeb podle typu. U katalogu se po potvrzení databázové změny odstraní jen nepoužívané soubory. Regrese rozlišuje Koš, obnovu a posledního vlastníka. |
| RC2-85 | P1 | Chybná cesta ve starších datech katalogu se mohla zkrátit na jméno jiného souboru. Při výměně chyběla ochrana sdílených souborů. | Kontrola uloženého názvu a typu, ověření cesty při práci se souborem, kontrola dat před zápisem a využití včetně Koše a variant WebP. Import neplatnou referenci nepřevezme. HTTP test navíc ověřuje nedostupnost stažení v Koši a obsah souboru po obnově. |
| RC2-86 | P1 | Hromadná akce Galerie fyzicky mazala i podalba a soubory. Při obnově nebo trvalém smazání nebyla kontrolována vazba na nadřazené album. | Přesun celého výběru v transakci, obnova jednotlivě od kořene, trvalé smazání pouze prázdného alba a odstranění souborů až po poslední referenci. |
| RC2-87 | P2 | ZIP i některé nabídky, počty a operace editoru zahrnovaly položky v Koši. Řádkové odebrání fotografie spoléhalo na JS. | Výběr mimo Koš, serverové potvrzení konkrétní fotografie, kontrola exportu rozbalením, test neaktuálního editoru a ochrana souboru sdíleného s podalbem. |

Důkazy: `build/rc_bulk_trash_http.php`, kontrola anket v `build/http_integration.php`, `build/rc_download_integrity_selftest.php`, `build/rc2_modules_http.php`, `build/rc2_modules_selftest.php`, jednotkové testy a `rc2_bulk_trash_contract` v provozním auditu. [Rozhodnutí ACR a zbývající ruční kontroly](accessibility/a11y-impact-decisions.md). Dokument Vývěsky v regresním scénáři má budoucí datum, test neověřuje doručení e-mailu odběrateli. Trvalé mazání kategorií blogu není součástí přechodu na Koš.

Lokální ověření na PHP 8.3.37: lint 39 upravených PHP souborů, styl kontrolovaných souborů, `composer analyse:strict` (247 souborů), 1 674 jednotkových testů, `composer test:rc-core` včetně číselných řetězců, audit ACR, provozní audit a 117 skupin HTTP kontrol prošly. Spojení SMTP bylo nedostupné (`SKIP`). Souhrnný lokální běh se zastavil během úprav Galerie; statická analýza a následné kontroly byly ověřeny samostatně. Ruční průchod se čtečkou není součástí tohoto výsledku.

## FAQ a společné schvalování, 2026-12-12

Výchozí revize `3a95476c`. Rozsah: správa FAQ, schvalování obsahu, výběr v Novinkách a FAQ, související přehledy. Stávající schéma v instalaci a migraci obsahuje potřebné stavy i Koš. Bez změny schématu, exportu, veřejných adres a verze.

| ID | Priorita | Nález | Oprava a důkaz |
|---|---|---|---|
| RC2-72 | P1 | Hromadná publikace a skrytí Novinek nekontrolovaly schvalovací roli a nebyly omezeny na vlastní obsah autora. | Sdílená kontrola oprávnění a zapnutí cílového modulu; omezený účet nemá tlačítka. HTTP pod autorem kontroluje odmítnutí obou změn, smíšený výběr i vlastní Koš. |
| RC2-73 | P2 | Schvalovací fronta a počty zahrnovaly smazané položky; staré schválení mohlo změnit koncept nebo Koš. | Počty a fronta filtrují Koš. Podmíněný zápis vyžaduje čekající stav, kontroluje výsledek před logem i notifikacemi. Regrese FAQ a Novinek ověřují i obnovu a řádné schválení. |
| RC2-74 | P2 | Hromadné smazání FAQ a Novinek obcházelo Koš; trvalé smazání ponechávalo revize, přímá přesměrování a u FAQ hodnocení. | Zamknutí a validace celého výběru, vratný přesun, úklid v transakci při trvalém odstranění. Ostatní moduly nemění způsob odstranění. |
| RC2-75 | P2 | Revize FAQ předbíhaly zápis, přesměrování mohlo chybět a neaktuální editor načítal Koš. | Zámek kategorie a otázky, striktní zápis revize i přesměrování, návrat rozepsaných hodnot. HTTP vyvolá cílené chyby MySQL a porovná stav před a po pokusu. |
| RC2-76 | P2 | Administrace nerozlišovala koncept, hromadná publikace nemusela zapnout viditelnost a jednotlivé mazání spoléhalo na JS. | Filtr, textový stav, zapnutí viditelnosti při publikaci, potvrzení vázané na ID a kontrola výsledku zápisu. Ověření HTTP a DOM. |
| RC2-77 | P2 | Kategorie šlo připojit pod potomka; veřejný průchod mohl běžet bez konce. Mazání odpojovalo vazby po částech, chyby editace vracely dřívější hodnoty místo prázdných polí. | Validace uzamčené hierarchie, průchod jen jednou na ID, transakce při změně adresy i mazání, návrat prázdných polí a nuly. Unit test cyklů, HTTP chyby vazeb a přesměrování. |
| RC2-78 | P2 | Vizuální editor FAQ vykresloval odpověď přímo do stránky, popisek směřoval na skryté pole. I vyplněné pole mohlo být označeno jako chybné. | Escapovaný zdroj v textarea, volitelné načtení přes převodník Quillu, název a popis chyby na aktivním poli. HTTP/DOM a test skutečných skriptů s náhradou Quillu včetně synchronizace obnoveného konceptu, nikoli ruční průchod čtečkou. |

Ověření na PHP 8.3.37: `composer ci:module-ready` skončil s kódem 0. Prošly kontroly syntaxe, stylu, statická analýza, schéma, ACR, kontrola balíčku, všech 1 650 jednotkových testů, izolované RC testy, provozní audit i celá HTTP integrace. Prošly i nové kontroly `rc2_faq_and_approval_integrity`, `rc2_faq_integrity_http` a rozšířená `rc2_news_integrity_http`. Samostatně prošel PHP lint všech 23 změněných PHP souborů a `git diff --check`.

Omezení: scénáře používají vlastní data a cílené selhání zápisu. Netestují všechny možné souběhy, skutečné doručení e-mailu ani každou kombinaci šablony a čtečky. Poštovní server nebyl z místního prostředí dostupný (`smtp_connectivity = SKIP`). Viz [rozhodnutí ACR](accessibility/a11y-impact-decisions.md).

## Audit Novinek, 2026-12-12

Výchozí revize `64c816c9`, čistá `main` synchronizovaná s `origin/main`. Cílený blok prochází ukládání, editor, stavový přehled a jednotlivý Koš Novinek; nejde o nové úplné řádkové ověření všech modulů. Nové tabulky nejsou potřebné: existující transakce, revize, redirecty a session flash stačí, takže `install.php`, `migrate.php`, schéma ani `VERSION` se nemění. Nevzniká release.

| ID | Priorita | Nález | Oprava a regresní důkaz |
|---|---|---|---|
| RC2-67 | P2 | Náhledový token a revize se zapisovaly před aktualizací obsahu; chyba revize nebo redirectu mohla zůstat potlačená a ponechat částečný stav. | Zápis řádku, tokenu, striktní revize a redirectu v jedné transakci. HTTP spouští skutečný handler s cílenou MySQL chybou UPDATE, INSERT, revize a redirectu a porovnává řádky, tokeny i historii. |
| RC2-68 | P2 | Oprávnění a nesmazaný stav se četly před zápisem, zatímco finální UPDATE už Koš nekontroloval; provozní chyba nevracela rozepsaný formulář. | Aktuální řádek a autor pod `FOR UPDATE`, opakovaný scope v UPDATE, rollback a ID-scoped obnova. Chybový návrat má alert; nedostupný editor umožní záchranu vlastních zadaných textů bez uložení. HTTP ověřuje autora, cizí obsah, Koš a DOM/ARIA, nikoli všechny InnoDB souběhy. |
| RC2-69 | P2 | Přehled označoval koncept jako publikovaný a neměl filtr konceptů. Autor bez `news_approve` neměl v editoru volbu již existujícího publikovaného stavu, takže prohlížeč mohl zvolit koncept. | Pravdivý text a filtr; již publikovaný stav lze zachovat, ale nový obsah autora stále přejde jen do schvalování. Obojí se ověřuje skutečným HTTP/DOM pod omezeným účtem. |
| RC2-70 | P2 | Jednotlivé mazání spoléhalo jen na JS dialog; nepotvrzený platný POST mazal a opakovaný nebo neoprávněný no-op se vydával za běžný úspěch. | Čerstvý přesný `confirm_news_delete_ID`, serverové ověření, rowCount, textové hlášení a field-level chyba s existujícím cílem. HTTP odmítá absentující/cizí/neplatný souhlas, cizí novinku, CSRF, GET a vypnutý modul. |
| RC2-71 | P3 | Revize nezachycovaly změnu `publish_at`. | Snapshot doplněn o datum plánovaného zveřejnění, bez tokenů. Unit ověřuje nové i legacy hodnoty a HTTP skutečnou revizi. |

### Ověření a omezení

Cílená sada `build/rc_news_integrity_http.php` používá vlastní označené řádky, omezené chybové triggery a vlastní autorskou relaci; v `finally` je uklízí a vrací stav modulu. Neposílá skutečné e-maily a nemaže běžný obsah. Plánované publikační časy, sloupec Koše a oprávnění zůstávají autoritativní. Nejde o novou ochranu všech souběhů nebo distribuované exactly-once doručení notifikací.

Finální samostatný `composer ci:module-ready` na PHP 8.3.37 skončil s kódem 0: lint, styl, statická analýza, schema/module/ACR a release audity, všech 1 633 unit testů, izolované RC regrese v obou PDO režimech, skutečné MySQL testy, runtime audit a celá HTTP integrace. Nové `rc2_news_write_integrity_contract` a `rc2_news_integrity_http` prošly. Jedinou provozní výjimkou je `smtp_connectivity = SKIP`, nikoli potvrzení doručování. Samostatně prošla také úplná HTTP integrace a cílený PHPStan level 6 nad čtyřmi upravenými administračními soubory. `git diff --check` je čistý.

První úplný běh zachytil zastaralou statickou kontrolu původního zápisu CSS tříd filtru Novinek. Kontrola nyní vyžaduje původní rozložení v novém pojmenovaném fieldsetu, nikoli vypnutí pravidla. Druhý pokus se střetl se mnou současně spuštěnou HTTP sadou o společný testovací zámek; šlo o chybu organizace ověřování. Po dokončení a úklidu obou procesů se celá sada znovu spustila samostatně a prošla. Zámky, timeout selftestu ani produkční ochrany se neoslabovaly.

ACR rozhodnutí je v `docs/accessibility/a11y-impact-decisions.md`. NVDA/Firefox, klávesnice, zoom/reflow, vlastní šablony a hostingové SMTP zůstávají ručními kroky. GitHub CI se ověřuje samostatně na výsledném pushnutém commitu, nikoli podle starší zelené revize.

## Audit Food lístků a navazujících časových kontrol, 2026-10-19

Výchozí revize `d8f573bb`, čistá synchronizovaná `main`. Tento blok pokrývá ukládání samotného lístku, jeho přehled a jednotlivý přesun do Koše. Následná úplná sada odhalila také rozdílné časové zdroje v testovacích Fio datech a skutečné viditelnosti Vývěsky; průchod je rozšířen jen o tyto doložené chyby a navazující publikační call sites. Nejde o nový audit všech strukturálních editorů, poptávek nebo celého CMS. `install.php`, `migrate.php`, schéma ani `VERSION` se nemění: oprava používá existující transakce, revize, redirecty, hodiny a session flash; nevzniká release.

| ID | Priorita | Nález | Oprava a regresní důkaz |
|---|---|---|---|
| RC2-60 | P2 | Označení nové aktuální nabídky odznačilo ostatní lístky před vlastním zápisem. Selhání INSERT/UPDATE tak odstranilo původní volbu. | Odznačení i zápis jsou ve stejné transakci. Skutečný HTTP handler s chybovým MySQL triggerem omezeným vlastní položkou/názvem ověřuje nezměněný snapshot všech aktuálních příznaků i vlastních řádků. |
| RC2-61 | P2 | Řádek, revize a redirect se zapisovaly odděleně; potlačená chyba historie/redirectu ponechala částečný stav. | Aktuální řádek pod zámkem, striktní revize a redirect v transakci, rollback a pravdivý návrat do editoru. HTTP vyvolává zvlášť selhání revize a redirectu, porovnává historii a DB a ověřuje následné úspěšné uložení. |
| RC2-62 | P2 | Validační návrat zahodil rozepsané hodnoty. Datum `0` se považovalo za prázdné. | ID-scoped jednorázový whitelistovaný flash, zachování běžných checkboxů i způsobů převzetí, bez souhlasu/CSRF/chráněných metadat. Produkční helpery a skutečné DOM s chybou názvu/slugu/data/rozsahu/e-mailu, vložené otevření jiného editoru. Neprázdné datum musí projít striktní kontrolou. |
| RC2-63 | P2 | Formulář i save přijímaly lístek v Koši a dovolovaly jeho tichou úpravu. | Locking read a UPDATE jen nad nesmazaným řádkem. Stará stránka odmítnuta bez změny, texty pro záchranu a nedostupné uložení s vysvětlením; skutečný HTTP snapshot a DOM. |
| RC2-64 | P2 | Samostatné mazání spoléhalo na JavaScript, nepotvrzený platný POST smazal lístek a no-op se vydával za úspěch. | Čerstvý `confirm_food_delete_ID`, serverová kontrola, rowCount, field-level chyba/alert a úspěch jen při přechodu do Koše. HTTP odmítá absentující, neplatný i cizí souhlas, neplatné CSRF, GET a vypnutý modul. |
| RC2-65 | P3 | Úplnou sadu po půlnoci zastavila nesouvisející syntetická Fio platba: její den vycházel z PHP UTC, objednávka z MySQL v pražském čase. | Datum obou syntetických výpisů vychází z konkrétní testované objednávky. Produkční bankovní parsování, kontrola stáří, účtu, částky, VS a deduplikace se neoslabují ani nemění. Nejde o doloženou chybu zpracování skutečného bankovního výpisu. |
| RC2-66 | P2 | Úplná HTTP integrace následně reprodukovala skutečnou chybu Vývěsky: příloha s dnešním databázovým datem vracela 404, protože PHP ještě mělo včerejší datum. Stejný časový helper se používal i pro evidenci a upozornění. | Pure helper přijímá explicitní hodiny; download, administrační rozhodnutí a notifikace používají čas stejné DB jako SQL veřejný výpis. Izolovaný test porovnává produkční PHP a SQL pravidla ve třech pásmech a obou PDO režimech; skutečná HTTP matice zachovává hranice neveřejných příloh. |

### Ověření a omezení

Finální úplný `composer ci:module-ready` na PHP 8.4.12 skončil s kódem 0: lint, statická analýza, formátování, schema/module/ACR a release audity, 1 629 unit testů bez chyby, RC regrese, 15 flash kontrol, 45 kontrol časové parity Vývěsky v obou PDO režimech, 428 MySQL kontrol obchodu, ostatní MySQL souběhy, runtime audit a celá HTTP integrace. `rc2_food_card_integrity_http`, `rc2_board_newsletter_integrity_http` i oba nové runtime kontrakty prošly. Jedinou provozní výjimkou zůstává `smtp_connectivity = SKIP`, nikoli důkaz doručování. Samostatně prošlo 15 flash kontrol také na PHP 8.1.32 a cílený PHPStan level 6 nad Food a rozšířenými Board call sites. GitHub CI se ověřuje zvlášť na pushnutém commitu, nikoli podle dřívější zelené revize.

První společný běh zastavila syntetická Fio platba s datem z odlišného PHP pásma (RC2-65); po opravě dat prošlo všech 428 kontrol bez oslabení produkčního párování. Další plná HTTP sada pak skutečně odhalila odlišný čas v kontrole přílohy Vývěsky (RC2-66). Oprava zahrnuje produkční call sites i novou regresi, nikoli jen posunutí testovacího data nebo vypnutí kontroly viditelnosti. Poté se celá sada zopakovala od začátku a prošla.

Food testy používají vlastní označené řádky a triggery, bez uploadů a skutečných e-mailů. Chybové scénáře kontrolují aktuální příznaky všech lístků, úspěšné scénáře žádné cizí příznaky nemění. Triggery a vlastní řádky se v `finally` uklízejí; pro případ regrese úklid vrací odznačenou původní aktuální nabídku jen u mezitím neupravených řádků. Reálný obsah se nemaže. Stávající rozšířený Board HTTP scénář používá vlastní uploady a řádky a skrytou obnovu, aby neoslovil provozní odběratele.

ACR důkazy a zbývající ruční kroky jsou v `docs/accessibility/modules/food.md`. Průchod neprohlašuje obecné slučování současných editací, všechny souběhy ani úplnou WCAG shodu. Ochrana proti běžným validačním/provozním chybám není ochrana před každým pádem procesu nebo chybnou externí změnou databáze.

## Audit vyhledávače obsahu v editoru, 2026-10-18

Výchozí revize `10f204e6`, čistá synchronizovaná `main`. Cílený průchod uzavírá RC2-56 a kontroluje všechny stávající zdroje `admin/content_reference_search.php`, jejich veřejnou viditelnost, canonical cesty, řazení a JSON kontrakt. Nejde o nový řádkový audit celého CMS nebo jiných hledání. Schéma, `install.php`, `migrate.php` ani `VERSION` se nemění; nové tabulky ani release nejsou pro tyto opravy potřebné.

| ID | Priorita | Nález | Oprava a regresní důkaz |
|---|---|---|---|
| RC2-56 | P2 | Zastaralý alias Podcastů, sloupce Vývěsky a neexistující publikační pole Anket vedly k prázdným výsledkům přes odpověď 200. | Opravené dotazy používají aktuální schéma a společné visibility helpery. HTTP vyžaduje konkrétní veřejný pořad, epizodu, dokument i anketu, včetně veřejného archivu; samotný stav 200 nestačí. |
| RC2-57 | P1 | Některé zdroje nabízely Koš, koncepty stránek, fotografie mimo publikaci nebo obsah po ukončení zveřejnění jako veřejné výsledky, bez rozlišení práv k těmto neveřejným položkám. | Blog, stránky, FAQ, alba, fotografie a Ke stažení respektují odpovídající veřejná pravidla; rodičovská viditelnost je povinná. HTTP pod běžným autorem ověřuje přesnou absenci konkrétní položky v daném zdroji i `all`, nikoli jen prázdnost celého hledání. |
| RC2-58 | P2 | Blogové stránky zůstávaly v pickeru i při vypnutém blogu. | Blogový scope je explicitní v SQL; globální stránky zůstávají dostupné. Obě stránky se stejným slugem jsou kontrolované proti vlastní správné URL. Původní chybějící metadata běžně dohledal `pageBlogContext()`; tento audit je proto neoznačuje za dokázanou záměnu URL. |
| RC2-59 | P2 | Projekce výsledku zahodila `created_at` ještě před řazením. Všechny porovnávací časy byly nulové a limit odřízl pozdější zdroje podle pořadí kódu. | Úsporný připravený výsledek si uchová interní datum do seřazení a závěrečného limitu; poté se datum odstraní. Plné zdrojové texty se nehromadí v mezivýsledcích. Izolované produkční helpery a blok a HTTP s nadbytkem starších článků ověřují novější zdroje, limit, nepřenášení raw polí a nezměněný JSON whitelist. |

### Ověření a omezení

Předopravová HTTP matice reprodukovala chybějící veřejné výsledky, únik neveřejných výsledků a chybu řazení. Opravený scénář používá vlastní účet, relaci a označené řádky, bez uploadů, e-mailů nebo změny cizího obsahu. Běžně dostupné jiné výsledky se nepovažují za únik: negativní test hledá přesně ověřovanou položku. U nadcházející veřejné Události zůstává datum akce platným řadicím datem; nejde o zakázanou budoucí publikaci. Izolovaný test nenahrazuje skutečné SQL ani projekci, ty vykonává HTTP matice.

Úplný lokální `composer ci:module-ready` dokončený 2026-10-19 prošel: lint, statická analýza, formátování, schema/module/ACR audity, 1 629 unit testů bez chyby, RC regrese včetně 14 nových kontrol pipeline, skutečné MySQL testy, runtime audit a celá HTTP integrace včetně `rc2_content_picker_http`. Jediná provozní výjimka je `smtp_connectivity = SKIP` (nedostupný SMTP server z lokálního prostředí). Izolovaných 14 kontrol prošlo také samostatně na PHP 8.1; úplná lokální sada používá PHP 8.4. GitHub CI se ověřuje samostatně nad výsledným commitem, není nahrazené předchozím zeleným během.

ACR rozhodnutí je v `docs/accessibility/a11y-impact-decisions.md`. Ruční NVDA, klávesnice, zoom/reflow a vlastní šablony zůstávají otevřené. Výsledek tohoto čtení neprohlašuje ostatní vyhledávače nebo všechny modulové integrace za kompletně auditované. Počet 20 je limit společných kandidátů při zachování dosavadních limitů zdrojů, nikoli příslib globálního dotazu nad všemi řádky databáze bez dalších limitů.

## Audit editoru a obrázků Míst, 2026-10-18

Výchozí revize `84b48389`, čistá synchronizovaná `main`. Tento cílený blok pokrývá editor Míst, jeho validační návraty, upload, revize, redirecty, sdílené obrázky a úklid při trvalém smazání. Nejde o nový řádkový audit celého CMS. Schéma, `install.php`, `migrate.php` ani `VERSION` se nemění: oprava existujícího transakčního a souborového chování nepotřebuje nový perzistentní stav ani release.

| ID | Priorita | Nález | Oprava a regresní důkaz |
|---|---|---|---|
| RC2-51 | P1 | Upload nebo odebrání obrázku mazaly originál před úspěšným zápisem; purge nerozlišoval další reference a neuklízel WebP. | Upload neobdrží původní soubor k odstranění. Rollback uklízí jen nový upload, post-commit cleanup respektuje všechny reference včetně Koše a sdílených legacy základů názvu. Skutečný multipart s chybou revize a založení ověřuje DB i seznam souborů; purge jiné reference zachová obrázek, poslední odstraní obě varianty. |
| RC2-52 | P2 | Aktualizace, revize a redirect se ukládaly odděleně; chyba revize nebo redirectu mohla zůstat potlačená. | Zamčené aktuální místo a všechny zápisy v jedné transakci, revize a redirect ve striktním režimu. MySQL triggery omezené na vlastní ID/cestu dokazují rollback řádku i revizí a úspěšný opakovaný zápis canonical redirectu. |
| RC2-53 | P2 | Validační návrat zahazoval rozepsané hodnoty; mezitím smazané místo nemělo cestu k záchraně textu. | Jednorázový whitelistovaný flash omezený ID, zachování i vypnutého zveřejňovacího checkboxu. Nedostupná položka nabídne texty k záchraně s alertem a nedostupným uložením, neobnoví se potichu. Izolované helpery a skutečný HTTP formulář/DOM včetně přesunu do Koše. První předopravový HTTP běh skutečně selhal na ztrátě hodnot. |
| RC2-54 | P2 | Odebrání obrázku používalo běžný datový checkbox, který mohl obnovit autosave. | Čerstvý `confirm_place_image_delete` s přesnou hodnotou `1`, odmítnutí legacy a neplatných hodnot, bez obnovy souhlasu. HTTP kontroluje nulovou změnu DB, nezaškrtnutý checkbox, field-level chybu a existující ARIA vazby. |
| RC2-55 | P2 | `basename()` u čtení a mazání převádělo chybnou uloženou cestu na jiný reálný soubor; chyběla kontrola filesystemového odkazu. | Sdílená validace názvu podporovaného obrázku a skutečného umístění, bez převodu cesty na basename; symlink se odmítne. HTTP kontroluje veřejný obraz a 404 pro chybné reference, izolovaná sada zachování sentinelů a nativní Linux symlink. Jde o defense-in-depth při škodlivých uložených metadatech, nikoli o tvrzení, že anonymní uživatel směl metadata nebo symlink vytvářet. |

### Ověření a omezení

Finální úplný `composer ci:module-ready` na PHP 8.4.12 skončil s návratovým kódem 0: lint, 1 629 unit testů bez chyby, statická analýza, schémové/modulové/ACR a release audity, izolované RC regrese v obou PDO režimech, stávající skutečné MySQL souběhy, runtime audit a úplná HTTP integrace. Nová izolovaná sada prošla 46 kontrolami, cíleně také na PHP 8.1.32 v běžném režimu i s číselnými PDO řetězci. `rc2_place_write_integrity_contract` a `rc2_place_integrity_http` oba prošly. `git diff --check` je čistý. Jedinou očekávanou výjimkou runtime auditu je `smtp_connectivity = SKIP`, nikoli potvrzení doručování. Úspěch sady nevylučuje nedostatečné pokrytí jiných funkcí, viz otevřený RC2-56 níže.

Testy používají vlastní označené řádky, dočasné soubory a triggery omezené na jejich ID, slug nebo cestu. Nemažou historické uploady a neposílají skutečné e-maily. Izolovaná SQLite ani sekvenční HTTP scénáře nejsou důkazem všech InnoDB souběhů. Při dokončení byla odstraněna pouze nechtěná formátovací změna nesouvisejících částí HTTP integrace a starší runtime kontrola byla přizpůsobena novému reference-aware cleanupu, nikoli vypnuta. Nativní symlink používá vlastní sentinel mimo dočasný kořen; ani při regresi nemá mazat zdrojový soubor testu. Výsledek Linux GitHub CI je nutné ověřit na přesném pushnutém commitu.

ACR rozhodnutí a zbývající ruční ověření jsou v `docs/accessibility/a11y-impact-decisions.md`. NVDA, zoom/reflow, vlastní šablony a hostingový smoke zůstávají otevřené; žádné kritérium se nezvyšuje na Supports jen na základě automatických testů. Nová souborová ochrana neodvolá dříve stažené kopie; případný historický úklid osiřelých souborů vyžaduje samostatnou inventuru. Pád procesu mezi DB a soubory nebo souběžný externí import nejsou tímto krokem prohlášeny za vyřešené.

### Navazující nález mimo Místa, uzavřený v dalším bloku

**RC2-56, P2, původně otevřeno v commitu Míst:** úplná HTTP integrace zanechala v PHP logu chyby zdrojů `podcast`, `board` a `poll` v `admin/content_reference_search.php`. Samotný stav 200 neodhalil neúplné výsledky. Následující blok výše dotazy opravuje a přidává skutečné pozitivní i negativní SQL/HTTP regrese. Samotný tento původní SQL nález nebyl důkazem úniku soukromého obsahu; další samostatné mezery veřejné viditelnosti nově dokládá RC2-57.

## Audit souborových hranic Vývěsky, 2026-10-18

Výchozí revize `ccb55dae`, čistá a synchronizovaná `main`. Tento cílený průchod navazuje na předchozí transakční audit a ověřuje souborové hranice: serverový přístup, download, checksum, mazání a JSON import Vývěsky. Nejde o nový řádkový audit celého CMS. Schéma ani `install.php`, `migrate.php` a `VERSION` se nemění: nevzniká nový perzistentní stav ani release.

| ID | Priorita | Nález | Oprava a regresní důkaz |
|---|---|---|---|
| RC2-48 | P1 | Přímá URL přílohy v `uploads/board/` obcházela PHP kontrolu viditelnosti. Vlastní sentinelové PDF bylo před opravou na Apache anonymně dostupné s 200. | Root i upload `.htaccess`, testovací PHP router a Nginx ukázka blokují přílohy, ale zachovávají veřejné ilustrace. HTTP kontroluje 403 pro přímou cestu, GET/HEAD endpointu pro veřejný dokument i archiv, koncept, skrytí, plánování, ukončení publikace, Koš, vypnutý modul a oprávněného správce. |
| RC2-49 | P2 | Pouhé `basename()` v downloadu, checksumu a mazání převádělo neplatnou uloženou cestu na jiný existující soubor; import nekontroloval názvy a cleanup mohl pracovat i s ochrannými nebo nepovolenými soubory. | Sdílená validace podporovaných přípon a celého názvu, bez převodu cesty na basename. Import neplatné reference vynechá a sdělí počet; platné starší české názvy zachová. Izolovaný produkční import a skutečné soubory ověřují sentinel `.htaccess`, nepovolenou příponu, referencované soubory a cílený cleanup. HTTP odmítá chybnou cestu i správci. Nejde o tvrzení, že anonymní návštěvník směl přímo měnit metadata importu. |
| RC2-50 | P2 | Čtení přílohy a SHA-256 otisku nemělo ochranu proti filesystemovému odkazu mimo úložiště. | Resolver vyžaduje platný název, soubor uvnitř skutečného kořene, čitelnost a nepřijímá symlink; stejnou hranici používá mazání. Nativní symlink scénáře jsou povinné na Linux CI, na Windows se tato privilegovaná operace netvrdí jako otestovaná. Jde o defense-in-depth při škodlivých uložených metadatech a odkazu na disku, nikoli o dokázanou možnost anonymního vytvoření symlinku. |

### Ověření a omezení

Nové regrese používají jen vlastní označené dočasné soubory a databázové řádky; nemažou historické uploady. Izolovaná sada vykonává produkční helpery a importní blok, nikoli druhou implementaci. HTTP kontroluje skutečný download, zachování veřejných ilustrací a stávající DOM/ARIA editoru. Nový test je v `composer test:rc-core` a běží i s číselnými PDO řetězci.

Finální úplný `composer ci:module-ready` na PHP 8.4.12 skončil s kódem 0: lint, 1 629 unit testů, statická analýza, schémové/modulové/ACR a release audity, izolované RC regrese, skutečné MySQL souběhy, runtime audit a celá HTTP integrace. Nová souborová sada prošla 83 kontrolami v běžném režimu i s číselnými PDO řetězci; cíleně také na PHP 8.1.32 s rozšířeními pouze pro CLI příkaz. Skutečný rozšířený Board HTTP scénář prošel samostatně i v úplné integraci. `composer validate --strict` a `git diff --check` jsou čisté. Očekávanou výjimkou runtime auditu zůstává pouze `smtp_connectivity = SKIP`, nikoli důkaz doručitelnosti.

První společný běh zastavil starší izolovaný test modulových stavů: načítal jednotlivé produkční funkce, ale ne nově přidané závislosti checksum helperu. Seznam nyní načítá skutečný resolver i jeho validaci; nevznikl stub, který by novou ochranu obcházel. Celá RC sada poté prošla a následně se celý `ci:module-ready` zopakoval od začátku bez přeskočených či oslabených kontrol. Nativní symlinky nejsou na Windows prohlašované za otestované; jejich povinný scénář běží na Linux GitHub CI. Výsledky GitHubu je nutné vztáhnout k přesnému novému commitu, nikoli k dřívější zelené revizi.

Nasazení musí zahrnovat oba `.htaccess`, případně odpovídající Nginx konfiguraci. Dříve sdílené přímé odkazy na přílohy je nutné nahradit detailem dokumentu nebo `board/file.php?id=...`. Případná CDN/proxy cache starých přímých příloh vyžaduje vyprázdnění; již stažené kopie oprava neodvolá. Ilustrace vývěsky zůstávají veřejné jako dosud. Ruční NVDA, vlastní šablony a hostingová konfigurace zůstávají otevřené; hlavní ACR se nezvyšuje na Supports.

## Audit Vývěsky a potvrzení newsletteru, 2026-10-18

Výchozí revize `4e1c6189`, čistá synchronizovaná větev `main`. Tento blok prochází administrační ukládání, uploady, kopie a Koš Vývěsky a dvě konkrétní chyby newsletteru. Není novým řádkovým auditem každého modulu. Schéma, `install.php`, `migrate.php` a `VERSION` se nemění: opravy používají existující tabulky, transakce a relaci, nepotřebují nový perzistentní stav. Nové vydání není součástí kroku.

| ID | Priorita | Nález | Oprava a regresní důkaz |
|---|---|---|---|
| RC2-40 | P1 | Upload Vývěsky mazal původní přílohu/obrázek před úspěšným zápisem; obrázek mohla sdílet kopie. | Nové uploady nepřebírají mazací callback na původní soubor; chyba vrátí DB zápisy a uklidí jen nové soubory. Úklid po commitu kontroluje všechny reference včetně Koše. Izolovaná chyba druhého uploadu/commitu a skutečný HTTP upload s chybou evidence, sdílený obrázek a purge. |
| RC2-41 | P2 | Selhání evidence zveřejnění se potlačilo a uložení, smazání či obnova mohly zanechat částečný nebo nepravdivý stav. | Tyto handlery požadují striktní evidenci v téže transakci, u editace i striktní revize a redirect; odmítnutí vrátí změny. Oznámení až po commitu. Izolované triggery a MySQL HTTP chyba při ukládání, mazání i obnově. Ostatním volajícím zůstává kompatibilní výchozí režim helperů. |
| RC2-42 | P2 | Validační návrat Vývěsky zahazoval rozepsaný obsah. | Sdílený whitelistovaný flash omezený ID, obnova běžných checkboxů a zachování původních souborových metadat. Test jiného editoru, jednorázového spotřebování, produkční DOM a HTTP chybný kontaktní e-mail. |
| RC2-43 | P2 | Neplatný přesný publikační čas byl tiše převeden na NULL, tedy bez časového omezení. | Neprázdný neplatný čas a opačné pořadí publikace/sejmutí se odmítnou před zápisem, s přístupnou field-level chybou a zachovaným konceptem. Izolované DB snapshoty a DOM. |
| RC2-44 | P2 | Odebrání obrázku bylo obnovitelným datovým checkboxem a přesun do Koše spoléhal pouze na JS potvrzení. | Čerstvé `confirm_board_*`, odmítnutí legacy/neplatné hodnoty, řádkový review a serverový guard. Izolované negativní/pozitivní handlery a HTTP chybové ARIA vazby; no-op neslibuje nové smazání. |
| RC2-45 | P2 | Newsletter po validační chybě obnovil z relace souhlas s rozesláním. | Flash obsahuje jen předmět a tělo, šablona ignoruje souhlas i ze staré relace; server dál vyžaduje nové potvrzení. Izolovaný handler/DOM a skutečný HTTP neplatný formulář bez odeslání. |
| RC2-46 | P2 | Jednotlivé i hromadné administrační znovuodeslání potvrzení měnilo token ještě před doručením a rušilo dříve funkční odkaz. | Obě cesty používají stávající token stejně jako veřejný odběr. Izolované skutečné handlery ověřují totožnost řádků a tokenů při úspěchu i selhání SMTP; potvrzeným a nevybraným odběratelům neposílají. Hromadná regrese před opravou skutečně selhala změnou tokenu. |
| RC2-47 | P2 | Mazání obrázku neuklízelo generovanou WebP variantu, která zůstala dostupná i po odstranění originálu. | Odstranění obou variant, se zachováním při existující referenci včetně Koše. Skutečný HTTP upload tento problém odhalil; test porovnává soubory při rollbacku i purge. Virtuální upload IO nyní modeluje i generovanou variantu. |

### Ověření a omezení

Nové regrese běží bez skutečného doručování e-mailů a se svými označenými daty; HTTP scénář obnovuje skrytý testovací dokument, aby neoslovil provozní odběratele. Izolovaná sada používá produkční SQL a helpery, ale virtuální upload IO a SQLite nejsou důkazem InnoDB souběhu ani integrační náhradou skutečného uploadu. HTTP vyvolává chybu evidence pouze pro vlastní ID, kontroluje rollback a odstranění nepřiřazených souborů bez globálního mazání. Zamítne také skutečné POSTy s neplatným CSRF na uložení, kopii a smazání, bez změny dokumentu.

Finální úplný `composer ci:module-ready` na PHP 8.4.12 skončil s kódem 0: lint, 1 629 unit testů, statická analýza, modulové/schémové/ACR a release audity, izolované regrese, stávající skutečné MySQL souběhy, runtime audit a celá HTTP integrace. Nová izolovaná sada prošla 211 kontrolami v běžném režimu i s číselnými PDO řetězci; cíleně prošla také na PHP 8.1.32 s rozšířeními načtenými pouze pro daný CLI příkaz. `rc2_board_newsletter_integrity_http` prošel v úplné sadě i samostatně před závěrečným během. `git diff --check` je čistý. Jedinou očekávanou výjimkou runtime auditu je `smtp_connectivity = SKIP`, nikoli důkaz doručování.

Při vývoji skutečný HTTP test zachytil chybějící načtení sdíleného editorového helperu; endpoint nyní explicitně načítá `layout.php` a runtime kontrakt hlídá i tento bootstrap. Reálný upload dále odhalil únik WebP varianty, který původní virtuální model neměl: oprava i model nyní pracují s oběma soubory. Předchozí úplný běh zastavilo také odmítnutí `rename()` při importu šablony na Windows (`Přístup byl odepřen, code 5`, potvrzené PHP logem). Následovaly tři úspěšné izolované roundtripy a úplné opakování celé sady bez přeskočení či oslabení kontrol. Runtime audit při obdobném selhání nově vypíše konkrétní importní chybu, nejen navazující neúspěšnou aktivaci. Produkční import šablon se tímto blokem nemění.

Ručně zůstává NVDA, zoom/reflow, vlastní šablony a hostingový cron/log/SMTP smoke. Databáze a SMTP ani databáze a filesystem nejsou jedna distribuovaná atomická operace; pád procesu mezi jejich kroky zůstává provozním rizikem. Tento krok nezavádí frontu newsletteru, neprohlašuje audit všech ostatních publikačních cest Vývěsky a nemění stav hlavního ACR na Supports.

Starší osiřelé soubory na hostingu se tímto commitem hromadně nemažou. Jejich případný úklid vyžaduje samostatnou inventuru a ověření použití; změna řeší bezpečné nakládání se soubory právě ukládané či mazané položky. GitHub výsledky je nutné ověřit na přesném pushnutém commitu, nikoli odvozovat z místního běhu nebo z dřívější zelené revize.

## Audit ukládání Chatu, Ke stažení a Událostí, 2026-10-05

Výchozí revize `8f3d631f`, čistá synchronizovaná větev `main`. Cílený průchod pokrývá veřejné podání/odpovědi a retenci Chatu, zdroje a verze Ke stažení, ukládání/opakování a mazání Událostí. Agenti pracovali v oddělených souborech, společné DB/HTTP sady spouští jediný vlastník sekvenčně. Tento blok není nový řádkový audit celého CMS. Schéma, `install.php`, `migrate.php` a `VERSION` se nemění; opravují se hranice existujícího modelu, nevzniká nové vydání.

| ID | Priorita | Nález | Oprava a regresní důkaz |
|---|---|---|---|
| RC2-30 | P2 | Nová zpráva Chatu a její historie se ukládaly odděleně. Selhání historie ponechalo zprávu, ale vybízelo návštěvníka k opakování. | Společná transakce, úplný rollback, pravdivá chyba se zachovaným formulářem; notifikace až po commitnutí a oddělené zachycení její chyby. Izolované i HTTP selhání historie a následné úspěšné opakování. |
| RC2-31 | P2 | Veřejná odpověď měla stejný částečný zápis a neověřovala aktuální veřejný stav pod zámkem; souběžné skrytí/smazání mohlo přijmout odpověď na nedostupné vlákno. | Parent-first locking read, odpověď/historie/aktivita v transakci, nedostupný cíl bez zápisu. Chyba zachová text, souběžně nedostupný cíl neukazuje staré tělo. Izolované snapshoty, produkční DOM, HTTP rollback a skutečné MySQL souběhy. |
| RC2-32 | P2 | Chat retence mazala dříve načtená ID bez nové kontroly stavu/stáří a odpověď neobnovovala aktivitu vlákna. | Čerstvá odpověď mění `updated_at`; úklid pod parent zámkem znovu vyžaduje vyřízený a starý řádek. Mazání historie/odpovědí/rodiče je atomické a chybějící rodič nezpůsobí úklid cizích či sirotčích řádků. MySQL stale-snapshot retence a rollback finálního DELETE. |
| RC2-33 | P2 | Validační chyba Ke stažení zahazovala rozepsaná data editoru. | Jednorázová obnova hodnot omezená konkrétním ID, včetně vypnutých datových checkboxů, bez souborových cest a potvrzení mazání. Produkční handler/editor, izolované snapshoty, DOM a HTTP chybná externí URL. |
| RC2-34 | P2 | Smazání souboru nebo náhledu Ke stažení používalo běžný datový checkbox, který mohl obnovit autosave. | Nové `confirm_download_*` musí mít přesnou hodnotu `1`; legacy mazací pole se odmítnou s vysvětlením. Potvrzení nejsou ve flash ani obnoveném formuláři; existující soubory a DB zůstávají při odmítnutí zachované. |
| RC2-35 | P2 | Samostatné mazání Ke stažení mělo jen klientské potvrzení a server přijímal nepotvrzený platný POST. | Review text a nativní checkbox ve fieldsetu, serverově ověřený `confirm_download_delete_ID`, textový alert a field-level vazba. Neplatný/no-op stav se nevydává za úspěšný přechod. Izolovaný handler a skutečné HTTP odmítnutí/potvrzení. |
| RC2-36 | P2 | Smazání nebo výměna obrázku jedné Události odstranily soubor sdílený opakovanými termíny či kopií; koš jej nezachoval pro obnovu. | Koš soubor nemění, výměna nejprve uloží změnu a ověří všechny reference včetně koše. Trvalý purge odstraní poslední nepoužitý obrázek po commitnutí. Izolované clone/edit/rollback testy a skutečný HTTP purge dvou sdílených referencí. |
| RC2-37 | P2 | Nezávislý měsíční posun začátku a konce mohl vytvořit konec před začátkem události. | Posouvá se původní začátek a konec se odvodí z původní délky. Výchozí politika posunu data začátku zůstává; izolované a HTTP scénáře přelomu měsíců ověřují kladnou nezměněnou délku. |
| RC2-38 | P2 | Selhání třetího INSERTu Událostí zanechalo neúplnou opakovanou sérii, provozní chyba končila bez zachování formuláře. | Hlavní a všechny opakované termíny v transakci, rollback a odstranění nepřiřazeného nového uploadu, notifikace až po commitnutí. Produkční izolovaný handler a HTTP trigger třetího INSERTu prokazují nulovou částečnou sérii a zachovaný přístupný editor. |
| RC2-39 | P2 | Ani samostatné mazání Události nevyžadovalo serverové potvrzení; starý souhlas s obrázkem byl obnovitelný jako koncept. | Stejný čerstvý `confirm_*` model pro koš a odpojení obrázku, přístupné vysvětlení, bez převzetí starého souhlasu. Izolované negativní/pozitivní handlery a HTTP odmítnutí bez změny dat/souboru. |

### Ověření a omezení

Nové testy patří do `composer ci:module-ready` a opakují obsahové izolované regrese s číselnými PDO řetězci. Testy používají vlastní označené fixtures a řízené databázové chyby; souběh se ověřuje skutečně v MySQL, nikoli prohlašováním SQLite simulace za InnoDB důkaz.

Finální úplný `composer ci:module-ready` na PHP 8.4.12 skončil s kódem 0: lint, 1 629 unit testů, statická analýza, modulové/schémové/ACR a release audity, izolované regrese, skutečné MySQL souběhy, runtime audit a celá HTTP integrace. Nové izolované sady Chatu, Ke stažení a Událostí prošly 1 711, 164 a 836 kontrolami; sady se ověřují také s číselnými PDO řetězci. MySQL ověřil tři skutečné souběhy Chatu a úklid vlastních fixtures. Scénáře `rc2_chat_integrity_http` a `rc2_editor_integrity_http` oba prošly. `git diff --check` je čistý; jediná očekávaná výjimka runtime auditu zůstává `smtp_connectivity = SKIP`.

Předchozí běhy odhalily dvě zastaralé testovací předpoklady: runtime guard očekával původní signaturu mazacího helperu bez volitelné retenční hranice a HTTP test po purge četl cache souborového stavu vlastního procesu. Guard nyní kontroluje rozšířenou signaturu při zachování potvrzení a transakčního cleanupu, HTTP test po operaci načítá čerstvý stav přes `clearstatcache()`. Produkční požadavky ani assertions se neoslabily; po obou opravách se celá sada zopakovala bez přeskočených kontrol.

Při zahájení byly ověřeny zelené GitHub běhy `CI` 37307795407 a `Full CI` 37307805920 na přesné výchozí revizi `8f3d631f602cb32a7634df310163663e84530064`. Nové změny vyžadují vlastní ověření na pushnutém commitu; tyto předchozí běhy ani lokální úspěch samy nepotvrzují novou revizi na Linuxu/PHP 8.0.

Ručně zůstává NVDA/Firefox, klávesnice, zoom/reflow, kontrola vlastních šablon a hostingový cron/log smoke. Skutečné SMTP není testem doručované. Při návratu na nezobrazený formulář nemusí prohlížeč dovolit obnovit vybraný lokální soubor; nesmí tím ale zmizet ostatní texty. Přístupnostní rozhodnutí je v `docs/accessibility/a11y-impact-decisions.md`; hlavní ACR není tímto průchodem zvýšen na Supports.

## Navazující audit Rezervací, Food a veřejných odběrů, 2026-10-05

Výchozí revize `309e0690`, čistá a synchronizovaná větev `main`. Tento blok navazuje na audit celého CMS, ale nové hloubkové čtení má vymezený rozsah: společná captcha, odběr Vývěsky, Rezervace včetně připomínek a použití médií ve Food. Dva agenti provedli oddělené čtení modulů; databázové a HTTP sady běží sekvenčně pod jedním vlastníkem. Nejde o nový řádkový audit každého souboru CMS ani o certifikaci. Schéma, `install.php`, `migrate.php` a `VERSION` se nemění: problémem je použití existujícího modelu, ne chybějící tabulka. Nové vydání není součástí kroku.

| ID | Priorita | Nález | Oprava a regresní důkaz |
|---|---|---|---|
| RC2-20 | P2 | Captcha přetypovala celý vstup na int a přijímala správný číselný prefix s dalším textem, desetinné či exponentové zápisy. | Omezený zápis celého nezáporného čísla a jednorázové spotřebování i při chybě. Nové unit scénáře před opravou skutečně selhaly; HTTP Vývěsky ověřuje správné číslo s příponou `spam` bez zápisu. |
| RC2-21 | P2 | Opakovaný odběr Vývěsky přepsal token a rozsah čekajícího odběru; souběžné potvrzení mohlo být starým načtením vráceno do čekajícího stavu. | Atomický insert/no-op a aktuální zamčené načtení, existující token/stav/kategorie se nemění. MySQL a HTTP ověřují opakování, zachovaný první odkaz a potvrzený odběr. Změna rozsahu vyžaduje odhlášení a nové přihlášení. |
| RC2-22 | P2 | Odběr a odhlášení ukládaly/mazaly rodiče a kategorie samostatně; chyba zanechala částečná data a přihlášení hlásilo falešný úspěch. | Transakce a rollback celého zápisu/cleanupu, pravdivá chyba se zachovaným formulářem. Dočasné MySQL tabulky v obou PDO režimech, selhání druhého INSERTu i finálního DELETE; HTTP trigger omezený vlastním e-mailem dokazuje rollback skutečného handleru a přístupný alert. |
| RC2-23 | P1 | Obrázek Food položky nebyl ve strukturální evidenci použití médií. Normální „smazat nepoužitá“ nebo skrytí média mohlo rozbít lístek. | Doplněná vazba položky a odkaz na její editor. Vykonávaný scanner a HTTP mazání/skrytí musí zachovat metadata i soubor; odpojení obrázku znovu umožní smazání. |
| RC2-24 | P1 | Ruční rezervace posílala `NULL` do povinných kontaktů, přestože registrovaný zákazník je nepoužívá a host může e-mail/telefon vynechat. | Prázdné řetězce podle instalačního/migračního schématu, bez oslabení `NOT NULL`. Skutečný handler se schématem a HTTP vytvoření pro registrovaného i hosta. |
| RC2-25 | P2 | Volitelně prázdný důvod blokovaného dne se také ukládal jako `NULL`, takže se rollbackl celý zdroj. | INSERT i UPDATE ukládají prázdný řetězec; regrese založení a vymazání důvodu. |
| RC2-26 | P2 | Veřejný formulář intervalu používal pro konec stejný seznam jako pro začátek. Hranice, na které začíná jiná rezervace, tak chyběla. | Samostatné koncové hranice, zachovaná serverová kontrola překryvu; přilehlý volný interval se dá zvolit i po validační chybě. |
| RC2-27 | P2 | Schválit/zamítnout v přehledu odesílalo POST bez serverem povinného čerstvého potvrzení a neukázalo jeho chybu. | Navigace na existující detail/review místo nefunkčního POSTu nebo skrytého souhlasu; test propojení a odmítnutí nepotvrzené změny. |
| RC2-28 | P2 | Podvržený oprávněný POST mohl označit dnešní či budoucí termín za no-show, přestože rozhraní to nabízí jen pro minulý den. | Stejná časová podmínka na serveru, bez uvolnění kapacity, historie nebo notifikace při odmítnutí. |
| RC2-29 | P2 | Dva cron pracovníci mohli oba poslat připomínku; dokončené storno mezi načtením a SMTP nebylo znovu chráněno. | Zámky v pořadí zdroj → aktuální rezervace, nové ověření stavu po čekání a držení do potvrzení odeslání. Skutečné MySQL procesové bariéry s nahrazeným SMTP ověřují dvě vlákna a storno před získáním zámku. |

### Ověření a omezení

Před společnou sadou prošlo 1 629 unit testů, 374 izolovaných kontrol rezervací a 109 kontrol Food médií; nové izolované sady prošly i s PDO číselnými řetězci. Odběr Vývěsky prošel 36 kontrolami na dočasných MySQL tabulkách. Skutečný MySQL test připomínek ověřil odeslání právě jedním ze dvou pracovníků, neúspěšné odeslání bez automatického opakování, dokončené storno a změnu nastavení předstihu při starém snapshotu; pozoroval stabilní čekání konkrétního resource `FOR UPDATE` a odstranil vlastní fixtures. SMTP je v tomto testu zachycené, nikoli skutečně doručované. Runtime a ACR audity prošly.

První společné běhy zastavily dvě kontroly nových testů: rezervované DB proměnné se nyní čtou přes explicitní globální konfiguraci a kontrola spotřebování captchy čte aktuální stav relace přes testovací helper. Pravidla, statická analýza ani assertions se neoslabovaly; cílená analýza testů a unit sada znovu prošly. Další běh reprodukoval nestabilní souběžné pozorování `PROCESSLIST` a `INNODB_TRX`: první ukazoval čekající resource SQL, druhý `RUNNING`. Jejich data nejsou garantovaně jedním konzistentním snapshotem ([MySQL 8.4, consistency of locking information](https://dev.mysql.com/doc/refman/8.4/en/innodb-information-schema-internal-data.html)). Test proto používá stejný důkaz jako stávající souběhové sady: stabilní konkrétní SQL před uvolněním známého držitele, tichou procesovou bariéru a výsledné locking reads, aktuální stav, přesný počet pokusů i zápisů. Produkční zámky ani požadované výsledky se nezměnily. Opravený souběhový test prošel čtyřmi po sobě jdoucími běhy po existující MySQL sadě rezervací.

Finální úplný `composer ci:module-ready` na PHP 8.4.12 dokončil běh s návratovým kódem 0: lint, 1 629 unit testů, statická analýza, modulové/schémové/ACR a release audity, izolované i skutečné MySQL regrese, runtime audit a celá HTTP integrace. Nové scénáře `rc2_reservations_audit_http` a `rc2_food_media_usage_http` i rozšířený odběr Vývěsky prošly; samostatná HTTP sada také prošla před finálním během. Jedinou očekávanou výjimkou je `smtp_connectivity = SKIP`, ne potvrzení skutečné doručitelnosti. Lokální úspěch nenahrazuje GitHub CI na konkrétní pushnuté revizi ani ruční hostingové ověření.

První GitHub CI/Full CI na `4159abef` odhalilo rozdíl PHP 8.0 v novém izolovaném Food testu: SQLite vrací `COUNT(*)` jako číselný řetězec i při vypnutém `ATTR_STRINGIFY_FETCHES`. Test nyní ověřuje výsledek přes `FILTER_VALIDATE_INT` a porovnává přesně počet 0; nenumerická hodnota tedy není přetypována na úspěšnou nulu. Striktní snapshoty dat, hashů souborů a původní scénáře zůstávají beze změny. Produkční scanner ani ochrana mazání se kvůli tomu nemění; obě GitHub sady se spouštějí znovu na následné opravné revizi.

Automatické testy nenahrazují NVDA, zoom/reflow, skutečné SMTP ani hostingový smoke. Souběhová ochrana připomínek neřeší distribuované exactly-once doručení: SMTP přijetí a databázový commit nejsou jedna atomická operace. Při pádu mezi nimi může dojít k opakování a obsluha musí ověřit log/doručení před ručním opakováním. Během odesílání může změna stejného zdroje/rezervace čekat na dokončení SMTP; nejde o nový veřejný časový limit.

Lokálně byly při zahájení zastavené MySQL a Apache. Spuštěny byly binárky a konfigurace vybrané existujícím profilem Laragonu, bez změny datového adresáře nebo konfigurace. Testy používají pouze vlastní fixtures nebo spojení-lokální dočasné tabulky. Přístupnostní rozhodnutí a zbývající ruční scénáře jsou v `docs/accessibility/a11y-impact-decisions.md`.

## Transakční hranice Receptů, 2026-10-03

Výchozí revize `686574e7`, čistá a synchronizovaná větev `main`. Hloubkové čtení tohoto bloku se týká ukládání, publikace, strukturálního editoru, obnovy a vlastního koše Receptů. Není to nové řádkové review celého CMS. Schéma, `install.php`, `migrate.php` ani `VERSION` se nemění: nové sloupce nebo tabulky pro transakční ochranu nejsou potřeba. RC.2 se nevydává.

| ID | Priorita | Nález | Oprava a regresní důkaz |
|---|---|---|---|
| RC2-16 | P1 | Vlastní koš Receptů načetl smazaný stav před transakcí; mezitím obnovený recept šlo trvale odstranit včetně vazeb. | Locking read aktuálního rodiče před cleanupem, podmíněný DELETE a atomický rollback. Před opravou skutečný handler nad izolovanou DB odstranil mezitím obnovený recept. Po opravě zachová rodiče i vazby; skutečný MySQL souběh se starým snapshotem potvrzuje odmítnutí. |
| RC2-17 | P2 | Kontrola úplnosti publikace předcházela zápisu bez zámku; souběžné odstranění poslední ingredience mohlo zveřejnit neúplný recept. Selhání revize či výchozí skupiny nechávalo částečný zápis. | Rodičovský zámek a aktuální locking reads struktury; kontrola a uložení v jedné transakci, včetně revize či založení skupiny. Izolovaná reprodukce skutečného handleru, dva MySQL souběhy (odmítnutí neúplného a úspěšná publikace), rollback při vyvolané chybě. |
| RC2-18 | P2 | Strukturální záloha a zápis nebyly atomické; selhání druhého přesunu zanechalo částečně změněné pořadí a nepravdivou historii. | Všechny POST změny editoru serializované přes rodiče; záloha a zápisy jsou jedna transakce. Selhání skupiny nebo druhého UPDATE vrátí původní data i historii a zachová vstup s alertem; deletion helper podporuje transakci volajícího. |
| RC2-19 | P2 | Jednorázové návratové hodnoty neměly vazbu na ID receptu; otevření jiného editoru v téže relaci je mohlo spotřebovat a promítnout do cizího formuláře. | Flash obsahuje přesné ID (včetně nového formuláře), jiný editor jej nepoužije ani nespotřebuje. Skutečné HTTP otevře jiný recept mezi chybou a návratem do původního editoru a ověří oba obsahy. |

### Důkazy a omezení tohoto bloku

`build/rc_recipe_integrity_selftest.php` vykonává produkční handlery nad izolovanou SQLite, bez app bootstrapu nebo e-mailů. `build/rc_recipe_mysql_selftest.php` má tři samostatné procesové souběhy, pozorovaný skutečný čekající `FOR UPDATE`, starý REPEATABLE READ snapshot a vlastní uklizená data. `rc2_recipe_integrity_http` používá skutečné endpointy, MySQL triggery omezené testovacím ID a kontroluje rollback, zachování hodnot i existující ARIA reference. Nové testy jsou součástí `composer ci:module-ready` a izolovaná sada se opakuje s PDO číselnými řetězci.

Lokální lint a celý `composer ci:module-ready` prošly na PHP 8.4.12: 1 577 unit testů, statická analýza, schéma, ACR, release balíček, runtime audit a kompletní HTTP integrace. Nová izolovaná sada prošla 59 kontrolami a znovu 59 kontrolami s PDO číselnými řetězci; skutečný MySQL test ověřil tři souběhy a HTTP scénář `rc2_recipe_integrity_http` prošel. `git diff --check` je čistý. Jediná očekávaná výjimka runtime auditu je `smtp_connectivity = SKIP`, nikoli potvrzení doručitelnosti e-mailů na hostingu.

Transakční ochrana neznamená obecné slučování textových změn dvou správců; content lock a domluva editorů zůstávají důležité. Ruční NVDA, zoom/reflow a hostingový cron/log smoke zůstávají otevřené. GitHub CI se ověřuje zvlášť na konkrétní pushnuté revizi; lokální výsledky samy nepotvrzují Linux/PHP 8.0 ani úplnou WCAG shodu.

Revize a cleanup redirectů původně zpracovávaly PDO chybu jako best-effort. Recepty proto explicitně požadují nový volitelný striktní režim těchto sdílených helperů, aby jejich selhání skutečně vrátilo transakci. Výchozí chování ostatních volání zůstává kompatibilní; izolovaná sada vykonává produkční helpery a kontroluje i tuto výjimku, nikoli jen mock revize.

## Rozsah a metoda

Výchozí revize `2cc9dd02595bcd31a48052a540ba4b34176a2201`, čistá větev `main`, vydání `5.0.0-rc.1`. Správce oznámil, že RC.1 na hostingu běží; vyhodnocení následného cronu a logů zatím čeká. Tento audit nevydává RC.2 a nemění `VERSION`.

Navazuje na [RC.1 audit](rc-audit-2026-09.md), neopakuje jeho opravené nálezy. Hlubší ruční čtení kódu pokrývá revize napříč moduly, Food/poptávky, Galerie/metadata a Ankety/možnosti. Výběrově byly znovu přečteny také Kontakt/odpovědi, Chat/veřejné a podpůrné zprávy, odběr Vývěsky a Appmarket/ukládání a stahování vydání. U ostatních modulů je důkazem v tomto průchodu dosavadní automatizované pokrytí, nikoli nové řádkové review každého souboru.

Plná sada zahrnuje manifest, oprávnění a vypnuté moduly, schéma install/migrate, import/export, veřejné routy a modulová workflow. Izolované reprodukce neodesílají e-maily a nepoužívají provozní databázi; HTTP regrese vytvářejí a uklízejí vlastní data. Audit není bezpečnostní certifikace ani potvrzení úplné WCAG shody.

## Potvrzené nálezy

| ID | Priorita | Nález | Oprava a regresní důkaz |
|---|---|---|---|
| RC2-01 | P1 | Přihlášený autor mohl přes historii revizí číst cizí neveřejné texty bez oprávnění k danému obsahu. | Whitelist entit, capability/modulový guard a kontrola autorství i blogového přístupu před načtením revizí. Izolovaná matice a skutečné HTTP role autor/editor/moderátor. |
| RC2-02 | P2 | Food tiše měnil chybné množství a vynechával mezitím nedostupné vybrané položky. | Server odmítá neplatné množství, neplatné pole i kolizi legacy/nového klíče; žádný částečný insert. Field-level chyby, zachování hodnot, HTTP se správnou captchou. |
| RC2-03 | P2 | Součet Food ignoroval neoceněnou položku, jako by byla zdarma. | Celková cena jen při známé ceně všech položek ve stejné měně; explicitní nula dál platí. Snapshot/unit scénáře. |
| RC2-04 | P2 | Chyba licence, data či slugu fotografie zahodila rozepsaná metadata. | Jednorázový session flash omezený fotografií i albem, skutečný save handler a HTML editoru bez JS. |
| RC2-05 | P2 | Opakované ID možnosti ankety mohlo snížit skutečný počet odpovědí pod validované minimum; cizí ID se tiše změnilo na novou možnost. | Odmítnutí opakovaných, cizích a neplatných ID před prvním zápisem, DB snapshot před/po, zachovaný úspěšný save. |
| RC2-06 | P2 | Odmítnutá anketa ztratila otázku, možnosti a rozdělené datum/čas. | Jednorázová obnova hodnot i odpovědí pro konkrétní anketu, přístupná chyba a test skutečného formuláře. |
| RC2-07 | P2 | Kontakt a Food skryly chybu notifikačního e-mailu v úspěšné větvi šablony. | Viditelné textové upozornění uvnitř pojmenovaného statusu, reference a výslovná informace neodesílat duplicitu. Test obou šablon a ARIA vazeb. |
| RC2-08 | P3 | Odkazy Anket a Míst na revize vedly na nepodporovaný typ a dashboard. | Oba typy jsou v registru s příslušným oprávněním a modulem; HTTP ověřuje skutečnou historii. |

## Ověření

- Nová izolovaná sada: `php build/rc2_modules_selftest.php`; stejná sada se v `composer test:rc-core` opakuje s `PDO::ATTR_STRINGIFY_FETCHES`, bez oslabení porovnání obsahových hodnot.
- Nové HTTP scénáře: `rc2_module_revisions_http` a neplatné množství / nedostupná varianta v `food_structured_items_http`.
- Lokální ověření na PHP 8.4.12: lint všech 17 změněných/nových PHP souborů a `composer ci:module-ready` prošly. Balík zahrnul 1 532 unit testů bez chyby, statickou analýzu, schéma, ACR, balíček, izolované regrese, skutečné MySQL/HTTP testy, runtime audit i úplnou HTTP integraci. Nová sada prošla 232 kontrolami v běžném PDO režimu a znovu 232 kontrolami s číselnými řetězci.
- Runtime audit má jedinou očekávanou výjimku `smtp_connectivity = SKIP`, protože lokální připojení k SMTP na portu 25 není dostupné. Původní auditní kontrola převodu klíčů Food byla aktualizována na nový validační helper; ochrana legacy klíčů zůstává v helperu a má vykonávanou regresi. Po této aktualizaci byl celý balík zopakován bez přeskočení kontrol.
- `git diff --check` prošel. Výsledek GitHub CI je nutné vztahovat ke konkrétnímu pushnutému commitu; lokální úspěch sám neprokazuje průchod Linux/PHP 8.0 ani chování hostingu.
- Schéma, `install.php` a `migrate.php` se nemění: všechny opravy používají stávající data a session. Žádná dodatečná databázová struktura zde není potřebná.

## Ruční přijetí

1. Autor otevře vlastní revize, ale cizí článek či sdílený obsah dostane 403 bez úryvku původního textu. Editor vidí oprávněnou historii; vypnutý modul ji nepustí.
2. Bez JS zadat chybnou licenci fotografie a neplatný čas ankety; po návratu musí zůstat nové texty, odpovědi i neoznačené checkboxy.
3. S NVDA/Firefox zadat 120 či 1,5 porce; nesmí se uložit jiné množství a čtečka musí najít vysvětlení u vstupu. Zkontrolovat nově nedostupnou položku.
4. Při simulovaném selhání SMTP rozlišit úspěšné uložení od chyby oznámení, bez opakovaného podání. Skutečnou doručitelnost ověřit na hostingu.
5. Dokončit hostingový cron/log smoke, mobilní reflow, zoom 200–400 % a vlastní šablony před rozhodnutím o vydání. Automatické DOM testy nejsou náhradou NVDA ani vizuální kontroly.

Přístupnostní dopad a automatizované důkazy jsou zaznamenané v [ACR deníku](accessibility/a11y-impact-decisions.md). Nalezené a opravené problémy nezvyšují automaticky globální stav Supports.

## Navazující průchod, 2026-10-02

Výchozí revize `d63e299f`, čistá větev `main`. Tento blok prochází transakční hranice Anket, trvalé mazání napříč moduly koše a zpracování veřejné zpětné vazby FAQ. Neprohlašuje nový úplný řádkový audit ostatních modulů. Schéma a `VERSION` zůstávají beze změny; vydání RC.2 není součástí tohoto kroku.

| ID | Priorita | Nález | Oprava a regresní důkaz |
|---|---|---|---|
| RC2-09 | P2 | Hlasování i editor načítaly pravidla/možnosti a kontrolovaly hlasy před transakcí. Souběh mohl přijmout hlas do uzavřené ankety, podle starého limitu nebo na mezitím odstraněnou možnost; editor mohl smazat nově odhlasovanou možnost. | Společný parent row lock, aktuální locking reads pravidel, možností a hlasů, všechny zápisy v transakci. Sedm skutečných MySQL souběhů: uzavření, odstranění možnosti, nový limit, změna režimu, duplicitní hlas, ochrana odhlasované možnosti a úspěšný hlas. Worker má starší REPEATABLE READ snapshot. |
| RC2-10 | P2 | Každá PDO chyba hlasování se vydávala za opakovaný hlas; formulář ztrácel výběr a skupina neodkazovala na chybu. | Oddělená pravdivá chyba ukládání, strukturovaný log bez nové analytiky, zachování existujících voleb a fieldset navázaný na alert. Simulovaný pád druhého INSERTu prokazuje rollback session i prvního hlasu; DOM a HTTP důkazy zachovaného výběru. |
| RC2-11 | P2 | FAQ přesměrovalo legacy `?id=` i u POSTu ještě před ověřením a uložením zpětné vazby. | Canonical redirect jen mimo POST. Skutečné HTTP ověřuje GET redirect, chybný CSRF, zachování poznámky při validační chybě a aktualizaci jediného hlasu přes legacy endpoint. |
| RC2-12 | P2 | Trvalé/hromadné mazání Anket neuklízelo hlasovací sessions. Koš mazal možnosti a hlasy před ověřením, zda je anketa skutečně smazaná; podvržené aktivní ID ztratilo vazby. | Sdílené atomické mazání s parent row lockem, kontrolou stavu koše před zápisem, cleanupem sessions i redirectů/revizí. Izolované snapshoty dokazují zachování aktivní ankety, úplný rollback selhání cleanupu a zachování cizích záznamů. Dávka je atomická po jednotlivých anketách. |
| RC2-13 | P1 | Také obecná větev koše uklízela vazby před ověřením smazaného rodiče; potvrzený POST s ID aktivního lístku mohl odstranit jeho položky i poptávky, u podcastů kapitoly a další data. Selhání posledního DELETE nevracelo předchozí úklid. | Whitelist tabulek, transakce a locking read s `deleted_at IS NOT NULL` před jakýmkoli cleanupem; kontrola výsledku DELETE a rollback chyby. HTTP matice všech 14 typů koše dokazuje zachování aktivních rodičů a vazeb. Food navíc pokrývá chybějící potvrzení, skutečný MySQL trigger po úklidu, úplný rollback a následné úspěšné smazání. |

### Ověření a přijetí průchodu

Lokální `composer ci:module-ready` na PHP 8.4.12 prošel včetně lintů, statické analýzy, schématu, ACR, balíčku, runtime auditu a celé HTTP integrace. Unit sada: 1 552 testů, žádná chyba. Izolované RC.2 regrese: 302 kontrol a znovu 302 kontrol s PDO číselnými řetězci. Skutečný MySQL test: sedm dvouprocesových souběhů. HTTP `rc2_module_revisions_http`, `rc2_trash_integrity_http`, `rc2_poll_cleanup_http`, `poll_voting_modes_http` a `faq_categories_feedback_http` prošly; fixtures i testovací trigger jsou uklizené.

Jedinou očekávanou výjimkou runtime auditu je `smtp_connectivity = SKIP`: lokální síť nedosáhla SMTP na portu 25. První plný běh zachytil zastaralou zdrojovou kontrolu seznamu větví koše po oddělení Anket; kontrola byla aktualizována, nikoli vypnuta. Po dokončení obecné ochrany koše se celý balík zopakoval bez přeskočení kontrol. `git diff --check` prošel. Výsledek GitHub CI se vztahuje až ke konkrétnímu pushnutému commitu; lokální výsledek sám neprokazuje Linux/PHP 8.0 ani hosting.

Na lokálu byly při zahájení databázového testu zastavené MySQL i Apache. Spuštěny byly existující binárky Laragonu se současnou konfigurací a datovým adresářem, bez ruční změny konfigurace nebo přesunu databázových souborů. Testy pracují pouze s vlastními uklizenými fixtures; lokální problém se neobchází SKIPem.

Ručně zůstává NVDA/Firefox, klávesnice, reflow a hostingový cron/log smoke. Při odmítnutém vícevýběru musí být původní platné checkboxy zaškrtnuté a skupina nabídnout vysvětlení chyby; po změně režimu hlasování se použije aktuální ovládací model. Tento průchod nevydává certifikaci ani stabilní verzi.

## Souborové hranice Galerie, 2026-10-02

Výchozí revize `0bc70652`, čistá větev `main`. Cílené čtení pokrylo doručování souborů Ke stažení, Vývěsky, Médií, Míst a Appmarketu, poté hlubší průchod souborových referencí Galerie v importu, veřejném čtení, ZIP exportu a bulk cleanupu. Potvrzené problémy tohoto bloku jsou v Galerii; nejde o úplný nový řádkový audit všech modulů. Schéma, `install.php`, `migrate.php` a `VERSION` se nemění: oprava nemá nový perzistentní stav.

| ID | Priorita | Nález | Oprava a regresní důkaz |
|---|---|---|---|
| RC2-14 | P1 | Import ukládal syrový `filename` fotografie; endpoint, ZIP collector i bulk cleanup jej spojovaly s adresářem bez ověření. Při existujících vadných/importovaných metadatech mohl návštěvník číst okolní soubor přes ID fotografie, export jej zabalit a potvrzené mazání jej odstranit. Nejde o přímo veřejný parametr filename: podmínkou jsou vadná metadata v DB. | Společná validace jednoduchého názvu rasteru a skutečné cesty uvnitř galerie/miniatur, odmítnutí symlinků a žádné zachraňování basename neplatné cesty. Import vadné řádky přeskočí s počtem. Před opravou izolovaná skutečná route vrátila 200 a sentinel mimo galerii místo 404; po opravě GET/HEAD full/thumb vrací 404. HTTP dokazuje bezpečný import, ZIP a oba bulk cleanupy s nezměněným okolním souborem. |
| RC2-15 | P2 | Sanitizace názvů alb nahrazovala jen lomítka/NUL, ale ponechala `..`, tečky, řídicí znaky či Windows drive části v ZIP cestách; archiv mohl mít nebezpečné member názvy při rozbalení. | Sdílené bezpečné segmenty cest při sběru kořene, podalb i pomocném builderu. Diakritika zůstává, dot segmenty a rezervované názvy se normalizují. Unit/izolované testy a rozbor skutečného HTTP ZIPu ověřují relativní cesty, obsah běžné fotografie a prázdného podalba; žádné sentinel bytes ani dot segmenty. |

### Ověření a omezení

Regrese patří do existující `composer ci:module-ready`: unit validátory, `build/rc_media_security_selftest.php` (také s PDO číselnými řetězci), runtime contract a `rc2_gallery_file_boundaries_http`. ZIP HTTP test nepoužívá rozbalení do filesystemu a čte centrální adresář i obsah členů; funguje pro ZipArchive i PHP fallback. Testy vytvářejí pouze vlastní náhodně pojmenované soubory, alba a metadata a uklízejí je s kontrolou vlastnictví.

Linux test zahrnuje nativní symlink. Na Windows jsou symlink a únik adresáře ověřené přes izolované filesystem hooky, bez potřeby měnit oprávnění operačního systému. Neprohlašujeme odolnost proti souběžným změnám filesystemu od uživatele se serverovým přístupem ani úplnou transakční atomicitu všech bulk operací. Ruční přístupnost a hostingový cron/log smoke zůstávají otevřené; RC.2 se tímto blokem nevydává.

Lokální `composer ci:module-ready` na PHP 8.4.12 prošel včetně lintů, statické analýzy, schématu, ACR, balíčku, runtime auditu a úplné HTTP integrace. Unit sada má 1 577 úspěšných testů bez chyby; rozšířená izolovaná souborová sada má 214 kontrol a dalších 214 s PDO číselnými řetězci. Nový `rc2_gallery_file_boundaries_http` i runtime contract jsou zelené. Produkční PHP fallback ZIPu je vykonaný a ověřený i nezávisle na přítomnosti ZipArchive. Jedinou očekávanou výjimkou je `smtp_connectivity = SKIP` kvůli nedostupnému portu 25 z lokální sítě; `git diff --check` prošel.

První plný běh zachytil zastaralou zdrojovou kontrolu původních logovacích volání v bulk větvích Galerie. Kontrola nyní vyžaduje společný cleanup v obou větvích a jeho strukturovaný log; není vypnutá. Nová vykonávaná regrese selhání `unlink` ověřuje zachování souboru a log s názvem a hashem, nikoli syrovou cestou. Po úpravě kontroly a doplnění této regrese se celý balík zopakoval bez přeskočení kontrol. GitHub výsledek musí být ověřený pro konkrétní pushnutý commit, nikoli odvozený z lokálního průchodu.
