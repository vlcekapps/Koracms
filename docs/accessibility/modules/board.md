# Vývěska: přílohy, rozsah odběru a kategorie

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
