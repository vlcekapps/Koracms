# Podcasty: přístupnost katalogu a správy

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
