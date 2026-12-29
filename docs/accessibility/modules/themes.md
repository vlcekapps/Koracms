# Vzhled a šablony

RC2-444 a RC2-445, dílčí ověření WCAG 2.2 A a AA. Rozsah: `admin/themes.php`, ukončení náhledu a banner výchozí šablony. [Přenos ZIP](theme-packages.md) je samostatný scénář.

| Činnost | Kritéria | Doložené chování |
|---|---|---|
| Výběr šablony | 1.3.1, 3.3.2, 4.1.2 | Volby v pojmenované skupině mají popis a stav. Nedostupné nastavení bez pole je vysvětlené textem. |
| Oprava hodnot | 1.4.1, 2.1.1, 3.3.1 až 3.3.3 | Textové pole funguje i bez grafického výběru. Souhrn chyb odkazuje na pole s původním vstupem, chybou a nápovědou. Test akcentu není důkaz kontrastu celého webu. |
| Náhled a zveřejnění | 2.4.6, 3.3.4, 4.1.3 | Stránka popisuje dopad uložení a oznamuje neuložené změny. Náhled má ovládání pro návrat a ukončení. Starší karta nesmí přepsat změny ani zrušit novější náhled. |
| Obnova | 3.3.4, 4.1.2 | Samostatný formulář popisuje dopad na uložený vzhled a vyžaduje nové potvrzení. |

## Důkazy a omezení

- `build/rc_theme_editor_selftest.php`: barvy, kontrast akcentu, vypnuté moduly, oprávnění a zneplatnění náhledu.
- `build/rc_theme_picker_selftest.js`: synchronizace platné barvy oběma směry, zachování rozepsané hodnoty a skrytí nepodporovaného ovládání.
- `build/runtime_audit.php`: scénáře `theme_live_preview` a `theme_package_roundtrip` včetně `build/rc_theme_editor_http.php` zkoušejí soukromí, změnu vzhledu, opakovaný zápis ze starého formuláře a potvrzení obnovy na dočasné šabloně.
- `build/http_integration.php`: chyba výběru a chybná hodnota barvy, vazby na nápovědu a chybový souhrn.
- Zatím bez ručního výsledku pro práci s barevným dialogem prohlížeče, NVDA, pořadí fokusu a zvětšení. Viz [protokol](../manual-test-protocol.md). Výsledky nelze přenést na uživatelské CSS nebo jiné šablony bez dalšího ověření.
