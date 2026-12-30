# Widgety, seznam blogů a výběr obsahu

Po RC.3 (1.3.1): ve výpisech plánovaného obsahu má datum u odkazu odpovídat termínu vydání i před zpracováním plánu cronem. Automatický důkaz: `build/rc_widget_public_selftest.php`. Ručně porovnat pořadí a přednes data s cílovým detailem.

## Veřejné widgety (RC3)

Rozsah ACR: úvodní stránka, postranní panel a patička. Automatický důkaz: `php build/rc_widget_public_selftest.php` (CLI, PDO SQLite v paměti, DOM, bez HTTP a provozní databáze).

| WCAG 2.2 | Ověřené chování | Důkaz a hranice |
|---|---|---|
| 1.1.1, 1.3.1, 4.1.2 | Chybějící náhled nenahrazuje textový cíl. U nedostupné fotografie zůstává popis a odkaz na detail. Nadpisy a popis odběru mají neprázdné cíle vazeb ARIA. | Test kontroluje HTML včetně alternativy fotografie, absence vadných obrázků a vazeb na právě jeden prvek. Neposuzuje výstižnost autorských popisů. |
| 2.4.4, 2.4.6, 2.5.3 | Název akce začíná viditelným textem a obsahuje název konkrétní položky, otázku nebo formulář. Verze odlišuje soubory. Vybrané album má vlastní odkaz vedle přehledu galerie. | Test kontroluje text a adresy odkazů, včetně náhradního názvu novinky, cesty podle ID a vlastního nadpisu formuláře. Nekontroluje výsledný strom přístupnosti v prohlížeči. |
| 1.3.2, 2.4.4 | Neveřejné a nedostupné cíle se do výběru nedostanou. Chyba zdroje galerie neodebere následující odkaz na odběr. | Test porovnává dostupnost a vykreslení nad místními daty: blog a čas publikace, pořad, nadřazené album, stav formuláře, ankety a vývěsky, konec události, FAQ, místa, soubory a kontakt. Neověřuje odpověď serveru po přechodu. |

Ručně ve Firefoxu s NVDA: pomocí H a D projít nadpisy a oblasti, v seznamu odkazů (NVDA+F7) rozlišit verze, akce a alba bez okolního textu. Klávesou Tab ověřit viditelný fokus, Enterem správný detail a po návratu pořadí čtení. U nedostupného média ověřit srozumitelnost zprávy a oddělení metadat. Hlasový výstup a ruční průchod nejsou tímto testem potvrzeny.

## Veřejná patička a tlačítka (RC3)

- **1.4.10:** Odstavce s copyrightem, RSS a verzí zachovávají boční okraje společného sloupce. Na místní kopii patičky se statistikami, sociální sítí, vyhledáváním a odběrem se při deseti šířkách od 320 do 1 920 CSS px shodovaly levé okraje všech šesti bloků bez vodorovného posunu.
- **1.4.3:** Pravidla pro běžné odkazy nepřebarvují odkazy ve vzhledu tlačítek. U odkazu „Přihlásit k odběru“ ve výchozí paletě na pozadí `#0f5f8c` stoupl poměr kontrastu z 4,01 : 1 (`#a8c8f0`) na 6,92 : 1 (`#ffffff`).
- **1.4.11, 2.4.7:** Při průchodu klávesou Tab měl každý ovládací prvek patičky světlý obrys, včetně pole a tlačítka hledání. Pole a tlačítko odděluje mezera pro obrys.
- **Důkaz a hranice:** `build/runtime_audit.php` (`contrast_focus_guardrails`) kontroluje pravidla pro okraje, výjimky pro tlačítka, obrys a rozestup. Měření rozložení a průchod klávesnicí byly provedeny v integrovaném prohlížeči s výchozí šablonou, nikoli přímo v Opeře nebo s NVDA. Po nasazení ověřit také při zvětšení a ve vlastní paletě webu.

## Aktualizace a pořadí obsahu (RC2-437)

Migrace zachová i záměrně prázdnou zónu. Odebraný formulář vyhledávání ani odkaz na odběr se tak po aktualizaci nevrátí do pořadí klávesnice nebo do seznamu oblastí čtečky. `build/rc_restore_mysql_selftest.php --isolated` dokládá stav dat před převodem a po opakování, nikoli odezvu čtečky. Ručně ověřit pořadí čtení a fokusu (1.3.2, 2.4.3) podle [protokolu](../manual-test-protocol.md).

## Správa widgetů

RC2-220 až RC2-227. Rozsah: správa zón, nastavení a odebrání widgetu, řazení blogů, změna loga a sdílený výběr obsahu. Kvalita vloženého HTML, alternativních textů a odkazovaných stránek nadále závisí na autorovi.

## Automatické důkazy

| WCAG 2.2 | Rozsah | Důkaz a hranice |
|---|---|---|
| 1.3.1, 2.4.4, 3.3.2, 4.1.2 | Volba zóny patří do formuláře. Ovládání řazení má název položky. Potvrzení odebrání má popis dopadu. | `build/runtime_audit.php`, `build/rc_widgets_http.php` a scénář `widget_delete_error_prevention_http` kontrolují strukturu, vazby a stav chyby. |
| 1.4.3, 1.4.10, 1.4.11 | Neaktivní řádek se odlišuje textem a okrajem. Dialogy a výsledky používají barvy administrace. | `build/rc_navigation_selftest.js` kontroluje styly; zobrazení při zvětšení vyžaduje ruční ověření. |
| 2.1.1, 2.1.2, 2.4.3, 2.5.7, 4.1.3 | Přesun tlačítkem, Ctrl a šipky, zrušení přetažení, fokus po přesunu, stavové hlášení a výběr obsahu v dialogu. | Test skutečného skriptu nad simulovaným DOM, HTTP náhled bez skriptu, kontrola izolace vnořeného výběru v provozním auditu. Testy neměří hlasový výstup. |
| 3.3.1, 3.3.3, 3.3.4 | Chyba u pole s návratem hodnot, odmítnutí zastaralého přepisu, kontrola smazání, ochrana původního loga. | `build/unit_tests.php` a `build/rc_widgets_http.php`: neplatný počet, nedostupný zdroj, různé zóny, dvě karty, neplatná změna adresy blogu a sdílený soubor. |

## Ruční přijetí

1. Ve Firefoxu s NVDA i bez myši přidat widget do patičky a otevřít Nastavení. Změnit zónu, ověřit koncovou pozici a popis nedostupného zdroje. Opakovat s vypnutým JavaScriptem.
2. Přesunout položku tlačítky, potom pomocí Ctrl a šipky. Na okraji ověřit fokus a jediné oznámení výsledné pozice. Ověřit náhled, uložení a odmítnutí staré karty u dvou zón a v přehledu blogů.
3. V dialogu vlastního HTML i blogu otevřít výběr obsahu. Tab a Shift+Tab mají zůstat uvnitř výběru. První Escape vrátí fokus do otevřeného editoru bez ztráty textu. Druhý Escape zavře editor. Opakovat s vložením odkazu.
4. Odeslat neplatný odkaz a počet. Zkontrolovat označení chyby, původní hodnoty a čerstvé potvrzení odebrání. Ve dvou kartách změnit cíl a zkusit staré odebrání.
5. Ve světlém i tmavém režimu při 320 CSS px a zvětšení 200–400 % ověřit neaktivní položku, dlouhý nadpis, výsledky hledání, text chyby, viditelnost fokusu a dostupnost tlačítek.
6. Otevřít blog bez skriptu, zadat obsazenou adresu a zkontrolovat označení chyby, rozepsaný úvod, datové volby a nezaškrtnuté odebrání loga. Ověřit i odkaz z knihovny médií. Při souběžné úpravě ve dvou kartách zkontrolovat možnost přečíst návrh a přejít na aktuální údaje. Automatická část: `build/rc_widgets_http.php`.

Ruční přijetí není tímto dokumentem potvrzeno. Stav shody produktu se nemění.
