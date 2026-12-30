# Kontakt: přístupnost veřejného formuláře a správy zpráv

## Veřejný kontakt: změny nabídky a potvrzení (RC)

Kontroler a výchozí šablona fungují bez JavaScriptu. Při chybě míří formulář na souhrn s fokusem. Odkazy vedou jen na existující pole, u tématu je chyba v popisu před nápovědou. Rozepsané hodnoty zůstávají, pro další pokus je třeba vyřešit nový příklad.

- Každá karta má vlastní ověření nabídky. Změna názvu, popisu nebo příjemce vybraného tématu vyžaduje novou volbu. Kontrola před zápisem zachytí i přidání prvního tématu. Po zrušení posledního tématu lze zprávu odeslat bez tématu až dalším vědomým odesláním. Při výpadku nabídky není odeslání dostupné, text zůstane ke zkopírování.
- Chyba vytvoření reference nebo zápisu nevede k potvrzení. Pokud se po uložení nezdaří e-mailové oznámení, potvrzení obsahuje referenci a pokyn zprávu znovu neposílat.
- Přesměrování 303 používá náhodný identifikátor, nikoli referenci nebo údaje odesílatele. V původní relaci lze potvrzení obnovit po dobu deseti minut (posledních pět potvrzení). Při nedostupném potvrzení stránka nevydává výsledek za neúspěšné odeslání a odkazuje na čistý formulář.

Dílčí důkaz pro 1.3.1, 2.4.3, 3.3.1, 3.3.2, 3.3.3, 3.3.7 a 4.1.3: `php build/rc_contact_public_selftest.php`, také s `KORA_RC_STRINGIFY_FETCHES=1`. Izolovaný CLI test používá skutečný kontroler, ověření a DOM šablony, SQLite v paměti a náhradu pošty. Neprokazuje zamykání MySQL ani doručení e-mailu. Ručně s NVDA a bez skriptů zbývá ověřit přesun fokusu, čtení chyby před dlouhou nápovědou a oznámení reference i varování ve dvou kartách.

## Témata a příjemci (RC2-358 až RC2-363)

Editor rozlišuje akce podle názvu tématu, při chybě popisuje pole a při konfliktu ponechá rozepsané hodnoty pro porovnání. Původní potvrzení smazání nestačí pro změněné téma. Import nesmí změnit příjemce stejnojmenného místního tématu. Dílčí důkaz pro 1.3.1, 2.4.4, 3.3.1, 3.3.4 a 3.3.7: `build/rc2_modules_http.php`, `build/rc_message_transfer_selftest.php` a `build/runtime_audit.php`. Poslech chyb a ovládání dvou karet s NVDA zbývá ověřit.

## Dosavadní pokrytí

Rozsah RC2-160 až RC2-166, 22. 12. 2026: veřejná výchozí šablona, potvrzení, seznam zpráv, detail, odpověď, změny stavu a mazání. Nejde o samostatné prohlášení o shodě.

| Oblast | Dopad na návštěvníka nebo správce | Automatický důkaz |
|---|---|---|
| Veřejný formulář a výsledek | Výběr tématu odkazuje na existující popisy, chyba na pole. Po úspěchu následuje samostatná stránka se stavem, referencí a odkazem pro novou zprávu. Obnovení neopakuje POST. | `contact_topics_and_reply_http`, runtime audit |
| Navigace | Viditelné popisky hledání a tématu, aktuální filtr, počty podle hledání, pojmenované stránkování a tabulky, odkaz zpět k akcím. Detaily se liší číslem zprávy a předmětem. | `rc2_contact_inbox_http`, runtime audit |
| Předvídatelnost | Pouhé otevření ani obnovení detailu nemění stav. Samostatnou akci pro změnu stavu lze provést i bez JavaScriptu. Stav a odpověď se při konfliktu nepřepisují. | `rc2_contact_inbox_http` |
| Zrušené téma | Při zrušení tématu zůstane rozepsaná zpráva zachovaná. Není-li další téma, souhrn chyby neodkazuje na neexistující pole. Ve schránce má nedostupný filtr vysvětlení a odkaz pro jeho zrušení. | `contact_topics_and_reply_http`, `rc2_contact_inbox_http`, jednotkové testy |
| Chyby a nevratné akce | Příjemce je čitelný i klávesnicí. Odpověď má kontrolu předmětu, délky, příjemce a výslovný souhlas. Při chybě zůstane návrh bez souhlasu. Trvalé smazání je oddělené a server vyžaduje potvrzení. | `messaging_delete_error_prevention_http`, `contact_topics_and_reply_http`, jednotkové testy |
| Výběr | Výběr po řádcích funguje bez skriptů. Se skripty přibývá výběr celé stránky, průběžný počet a zrušení potvrzení při změně výběru nebo obnovení z historie. | `node build/rc_comment_selection_selftest.js` nad skutečnými skripty a simulovanými prvky DOM |

CMS zajišťuje strukturu a vazby polí, validaci, ovládání a zpětnou vazbu. Správce odpovídá za srozumitelnost témat a vlastní odpovědi. Ručně zbývá ověřit čtení delšího seznamu témat, fokus po návratu, oznámení chyb a stavů, posun tabulky a chování při zvětšení. Viz [protokol](../manual-test-protocol.md). Testovací pošta neprokazuje doručitelnost na hostingu.
