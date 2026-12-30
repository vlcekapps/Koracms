# Vývěska: veřejný výpis, detail, přílohy, rozsah odběru a kategorie

## Veřejný výpis a detail

Modulový doplněk ACR pro výchozí motiv. Automatický důkaz: `build/rc_board_public_selftest.php` spouští oba kontrolery a šablony v CLI nad SQLite v paměti. Přes DOM ověřuje výsledky, vazby a přechody po odkazech i s číselnými hodnotami PDO jako řetězci (`KORA_RC_STRINGIFY_FETCHES=1`). Nejde o prohlášení o úplné shodě.

| WCAG 2.2 | Změna a ověření |
|---|---|
| 1.3.1, 2.4.6, 3.3.2, 4.1.2 | Filtry mají legendu, popisky a nápovědu pro hledání. Test kontroluje cíle popisků a vazeb ARIA, vybrané období a kategorii, aktuální rozsah i počty po kombinaci filtrů. Hledání chápe znaky `%`, `_` a `!` doslovně. |
| 3.3.1, 3.3.3, 4.1.3 | Neplatný filtr ohlásí textová zpráva s radou, nikoli zdánlivě prázdný výpis. Chyby hledání a období jsou připojené k polím, chyba rozsahu k navigaci. Platné volby zůstávají. Při výpadku nabídky měsíců zůstane zvolený měsíc viditelný a lze jej zrušit. |
| 2.4.2, 2.4.4, 3.2.3 | Kategorie zachovává vlastní titulek a popis. Přepnutí rozsahu vrací na první stranu, odkaz v názvu položky a návrat z detailu zachovají filtry i stránku. Trvalý odkaz bez filtrů je označen zvlášť. Test prochází i starší adresy přes ID, odmítnuté adresy a přechod do archivu z prázdného aktuálního výpisu. |
| 1.3.1, 1.4.1, 2.4.4 | Datum sejmutí není předčasně označeno jako minulé. Archiv i náhled jsou rozlišeny textem. Test ověřuje poslední aktuální den podle času databáze, veřejný archiv, skryté a naplánované položky a náhled bez kopírování neveřejného odkazu. |

Ručně zbývá ověřit čtení chyb a počtů odečítačem, ovládání filtrů a návratu klávesnicí, viditelnost fokusu a rozložení při zvětšení. Ve vlastním motivu zachovejte kontext odkazů, rozlišení náhledu a textové zprávy i jejich vazby na ovládací prvky.

## Přílohy, odběr a správa kategorií

Po importu nebo obnově zůstávají výpis, detail a evidence zveřejnění čitelné i bez souboru. Chybějící, prázdnou nebo velikostně neodpovídající přílohu nahrazuje text „Příloha není dostupná ke stažení.“ Položka bez evidované přílohy takovou zprávu nemá. U starších záznamů s nulovou uloženou velikostí se zobrazí skutečná velikost neprázdného souboru. Historický název, velikost a SHA-256 v evidenci nepopisují aktuální dostupnost.

RC2-454: pokud při zapnuté Vývěsce chybí schéma evidence publikace, [Provoz webu](operational-health.md) upozorní na plánované publikování a záznam cronu doporučí ověřit migraci a přístup ke schématu. Vypnutá Vývěska takovou výstrahu nevytváří. Text není závislý na barvě (1.4.1); test: `build/rc_restore_mysql_selftest.php --isolated`.

RC2-400 až RC2-403: [volitelný přenos odběrů](json-transfer.md) zachová celý výběr kategorií, nebo odběr přeskočí. Potvrzovací odkazy se nekopírují. Ověřeno v `rc_board_file_boundary_selftest.php` a pokryto v HTTP integraci.

Modulový doplněk ACR, 26. 12. 2026, RC2-253 až RC2-261. Zahrnuje výchozí veřejný formulář odběru, evidenci na detailu, správu kategorií, přehled vývěsky a souhrn přenosu JSON. Nejde o prohlášení o úplné shodě.

| WCAG 2.2 | Změna a automatický důkaz |
|---|---|
| 1.3.1, 1.4.1, 2.4.4 | Výpis i detail vyjadřují nedostupnost přílohy textem místo nefunkčního odkazu. Názvy odkazů ve výpisu zahrnují název dokumentu, na detailu název přílohy. Zůstává návrat do archivu. Izolovaný CLI test `build/rc_board_availability_selftest.php` ověřuje obě šablony, historii, obnovení souboru, náhled i odpovědi GET a HEAD bez HTTP serveru. |
| 3.3.1, 3.3.3 | Při vytvoření kategorie na adrese s přesměrováním formulář vysvětlí konflikt u pole Slug. HTTP test ověřuje chybu i funkční cestu tam a zpět po úpravě adresy. |
| 1.3.1, 3.3.1, 3.3.2, 3.3.3, 3.3.7, 4.1.2 | Skupina s legendou popisuje povinnou volbu rozsahu. Chybný výběr má textovou chybu připojenou ke skupině; e-mail a existující kategorie zůstávají vyplněné. Ověření: jednotkové testy a HTTP scénář vývěsky. |
| 2.4.4, 2.4.6 | Řádková záhlaví a názvy kategorií v akcích správy, v historii jen odkazy na dokumenty vývěsky. Kontrola cílů v `build/rc_board_file_boundary_selftest.php`. |
| 3.3.4, 4.1.3 | Smazání vyžaduje aktuální kontrolu včetně koše a odběrů. Zastaralý zápis nepřepíše novější změnu. Po úspěchu je výsledek textový, při chybě se zobrazuje upozornění. Ověření: `build/http_integration.php` a `build/runtime_audit.php`. |

Odpovědnost jádra: ověření rozsahu, přesnost dopadu a ochrana uložených dat. Motiv musí zachovat legendu, popisky, chyby a výslovnou volbu všech kategorií. Za obsah publikovaných příloh včetně přístupnosti PDF odpovídá autor.

Zbývá [ruční ověření](../manual-test-protocol.md) čtení skupiny a chyby, práce ve dvou kartách, návratu po uložení, klávesnice a zvětšení. V seznamu odkazů odečítače rozlišit přílohy více dokumentů a na archivním detailu ověřit, že lze odlišit zprávu o nedostupnosti od historických údajů. Automatické testy nenahrazují odečítač.
