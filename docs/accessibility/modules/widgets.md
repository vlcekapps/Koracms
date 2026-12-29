# Widgety, seznam blogů a výběr obsahu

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
