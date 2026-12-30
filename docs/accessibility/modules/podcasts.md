# Podcasty: přístupnost katalogu a správy

## Přepisy v kanálu a na webu po RC.3

WCAG 1.2.1, 2.4.4: přepis bez čitelného textu nesmí představovat dostupnou alternativu ani v RSS nebo v samostatném přepisu. `build/http_integration.php` ověřuje prázdné HTML a chybné adresy. Datum vydání epizody vychází ze stejného termínu na webu i v kanálu. Věcnou shodu se zvukem musí ověřit redaktor.

## Veřejný katalog, pořad a epizoda

Rozsah: výchozí šablona. Automatický důkaz: `php build/rc_podcast_public_selftest.php` (CLI, SQLite v paměti, DOM), také s `KORA_RC_STRINGIFY_FETCHES=1`. Test spouští kontrolery a šablony bez připojení k databázi CMS.

| WCAG 2.2 | Chování a ověřený výsledek |
|---|---|
| 1.3.1, 2.4.6, 3.3.2, 4.1.2 | Hledání má pojmenovanou skupinu a popisky. Kategorie `0` zůstává volitelná. Nedostupnou kategorii nebo sezónu výpis vysvětlí textem. Aktuální sezóna má `aria-current`; její počet dílů je oddělený od celkového počtu. |
| 2.4.4, 3.2.3 | Návrat z epizody obnoví hledání, kategorii a stránku katalogu nezávisle na sezóně a stránce pořadu. Odkazy na osoby, kapitoly a platformy mají textový název a upozornění na nové okno. Neplatné adresy se nenabízejí. |
| 1.2.1, 2.4.3, 2.4.4, 4.1.2 | Přehrávač má název s názvem dílu a vedle něj je přímý odkaz na zvuk. Při chybějícím zvuku se zobrazí text místo nefunkčních ovládacích prvků. Přepis je dostupný z karty i detailu přes nadpis s `tabindex="-1"`. Pokud chybí nebo obsahuje jen prázdné HTML, detail to sdělí bez odkazu na neexistující cíl. |

Test dále ověřuje veřejnost pořadu i epizod v počtech, sezónách a sousedních odkazech, odmítnutí vadných adres a shodu dat vydání před zpracováním plánu i po něm. Vyřazení z RSS samo o sobě neskrývá veřejnou epizodu. Kontrola DOM nedokládá skutečný přesun fokusu, ovladatelnost nativního přehrávače ani kvalitu přepisu. Tyto body zůstávají v [ručním protokolu](../manual-test-protocol.md).

## Dostupnost zvuku a přepisu, RC2-466 až RC2-468

- **1.2.1, 1.3.1, 2.4.4, 4.1.2:** vložený přehrávač odkazuje na nadpis karty konkrétní epizody. Odkaz na existující přepis je nezávislý na místním souboru. Na detailu lze otevřít zvuk i bez použití ovládacích prvků přehrávače. Obsah přepisu zajišťuje autor.
- **1.4.1, 3.3.1, 3.3.2:** detail a vložená karta vysvětlí výpadek textem. V editoru je informace navázána na soubor, chyba změny zdroje na externí adresu. Oprava textu bez nahrání náhrady nemění známou velikost.
- Důkazy: `podcast_feed_integrity_http` v HTTP integraci (vazba na nadpis, přepis, výpadek a návrat), `podcast_visibility_guards` v runtime auditu a `rc_editor_publication_selftest.php` (změna zdroje). [Ruční ověření](../manual-test-protocol.md) čtečkou a při zvětšení zůstává otevřené.

## Katalog a správa

Modulová příloha ACR, 26. 12. 2026, RC2-274 až RC2-283. Rozsah: výchozí šablona, katalog, pořad, epizoda, editory a společný koš. Jde o dílčí důkazy, nikoli potvrzení úplné shody.

| WCAG 2.2 | Co kontrolujeme | Automatický důkaz |
|---|---|---|
| 1.2.1, 2.4.3 | Odkaz na přepis jen při vyplnění, cílový nadpis přijímá fokus bez dalšího kroku v tabulátoru. | podcast_lifecycle_http, runtime_audit.php |
| 2.4.4, 2.4.6 | Názvy odkazů nesou pořad, díl, kapitolu nebo osobu. Návrat zachová hledání, kategorii, sezónu a stránku. | runtime_audit.php, podcast_lifecycle_http |
| 1.3.1, 3.3.1, 4.1.2 | Pojmenovaná skupina přesunu, počet dotčených epizod u potvrzení, upozornění na neúspěšný přesun. | podcast_lifecycle_http, podcast_admin_validation_http |
| 3.3.4 | Čerstvý souhlas s odstraněním souboru, kontrola rozsahu a samostatná obnova epizod. | rc_editor_publication_selftest.php, rc_podcast_transfer_selftest.php, podcast_lifecycle_http |

Soubor odkazovaný jen v přepisu chrání evidence použití médií (rc_food_media_usage_selftest.php).

CMS zajišťuje vazby a přenos dat, šablona textové názvy a cíl přepisu. Autor odpovídá za ekvivalentní přepis mluveného slova i významných zvuků. Externí přehrávače nejsou součástí tohoto ověření.

**Zbývá ručně:** [protokol pro Podcasty](../manual-test-protocol.md), zejména přesun fokusu, čtení názvů a chyb v NVDA/Firefox, klávesnice a zvětšení 200–400 %.
