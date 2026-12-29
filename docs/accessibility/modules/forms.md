# Formuláře: přehled a zpracování odpovědí

## Editor a přenos definic, RC2-414 až RC2-419

Dílčí kontrola 29. 12. 2026. Další části: [veřejné vyplnění](forms-visitor.md), [výběr a smazání](forms-overview.md). Kvalitu textů otázek a srozumitelnost podmínek kontroluje autor.

| WCAG 2.2 | Rozsah a omezení | Důkaz |
|---|---|---|
| 1.3.1, 3.3.1, 3.3.2, 4.1.2 | Pojmenované volby importu a exportu s nápovědou. Klíč se nevyplňuje ze serveru, samostatné potvrzení odebrání. | HTTP editor a přenos, runtime audit |
| 3.3.3, 3.3.4, 3.3.7 | Po chybě jednorázová obnova bez tajného klíče nebo rozhodnutí o smazání. Konflikt nepřepíše novější obsah. Neúplný požadavek nelze obnovit za bodem zkrácení. | `build/rc_form_definition_http.php`, `build/rc_form_definition_selftest.php` |
| 2.4.4, 3.2.3, 4.1.3 | Odkazy pro návrat zachovají hledání a stav; výsledek přenosu počítá neaktivní a přeskočené definice. | `build/rc_forms_overview_selftest.php`, HTTP a [ruční scénáře](../manual-test-protocol.md) |

Ruční průchod se čtečkou a zvětšením zůstává otevřený. Automatické důkazy samy o sobě neurčují shodu.

Kontrola vstupů: výběr bez možností se neuloží, editor propojí nápovědu a chybu s příslušným polem. Veřejná část ověří datum, číslo a počet příloh i na serveru. Po neplatném ověření proti spamu návštěvník soubor vybere znovu. Důkaz: `rc_form_definitions_http` a `node build/rc_forms_visitor_selftest.js`.

## Odpovědi

RC2-174 až RC2-181, 22. 12. 2026. Administrace a reakce CMS při souběžné změně veřejného formuláře, nikoliv obsah formulářů vytvořených redaktorem. Dílčí důkazy nepředstavují prohlášení o shodě.

| WCAG 2.2 | Kontrolovaná vlastnost | Automatický důkaz |
|---|---|---|
| 1.3.1, 2.1.1, 2.4.4, 2.4.6 | Tabulka má pojmenovanou oblast, řádky odlišuje reference, výběr jednotlivých řádků a hromadná akce nevyžadují skript. Návrat a stránkování zachovávají filtr. | `rc2_forms_inbox_http`, runtime audit |
| 3.3.1 až 3.3.4, 3.3.7 | Potvrzení popisuje dopady, stará revize nebo jiný příjemce akci zastaví, rozepsaný text lze zkontrolovat. Kontrola exportu rozlišuje stránky a výběr. | `rc2_forms_inbox_http`, `form_submission_delete_error_prevention_http`, testy chyb odpovědí a CSV |
| 4.1.2, 4.1.3 | Výběr stránky má smíšený stav, počet se ohlašuje po změně výběru. Potvrzení se neobnovuje při návratu z historie. Úspěch a chyba jsou textové. | `build/rc_comment_selection_selftest.js`, HTTP a runtime audit |
| 2.4.4, 3.3.1, 3.3.4 | Odkaz s počtem rozliší formulář a otevře všechny stavy. Smazání celého formuláře po příchodu nové odpovědi potřebuje novou kontrolu. Při změně během ukládání formulář radí zachovat text před obnovením stránky. | `rc2_forms_inbox_http`, `form_delete_error_prevention_http`, test revize při stejném počtu, runtime kontrola transakcí. Souběžné veřejné odeslání zatím ověřit ručně. |

Otevřeno: [ruční protokol](../manual-test-protocol.md), zejména skutečná čitelnost s NVDA, pořadí fokusu a posun tabulky při zvětšení. Automatická kontrola HTML sama toto nepotvrzuje.
