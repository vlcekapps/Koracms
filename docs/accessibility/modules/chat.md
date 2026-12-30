# Chat: veřejné zprávy a soukromé dotazy

## Moderace a ztráta přístupu ke vláknu po RC.3

WCAG 1.3.1, 3.3.1, 3.3.3, 4.1.2: dotaz se soukromou referencí patří do soukromého filtru i při chybném označení v datech. Nelze jej připnout ani uvolnit do veřejného výpisu. Detail oznamuje skutečný uložený stav připnutí nezávisle na rozepsané změně ve formuláři. Přímý přístup k nepřístupnému vláknu skončí stejnou stránkou 404 jako u neznámé zprávy. Pokud vlákno zmizí při psaní, návštěvník s platným otevřeným formulářem dostane vysvětlení a může zkopírovat jen svůj text (409). Testy `build/rc2_modules_http.php`, `build/rc_chat_public_selftest.php` a `build/rc_chat_integrity_selftest.php` pokrývají filtry, změnu při odesílání a zákaz zápisu. Ručně ověřit čitelnost vysvětlení a kopírování klávesnicí.

## Veřejný chat bez JavaScriptu

Rozsah: výchozí výpis, témata, detail, odeslání zprávy, soukromého dotazu a odpovědi. Dílčí důkaz pro WCAG 2.2:

| Oblast | Chování a ověření |
|---|---|
| 1.3.1, 2.1.1, 2.4.3, 2.4.4 | Odkazy vedou přímo k nadpisům formulářů. Přepnutí tématu zachová hledání a řazení, výpis začíná na první stránce. Návrat z vlákna zachová i stránku a cíl zprávy, včetně tématu se slugem `0`. Neaktivní téma nenabízí nefunkční odkaz. |
| 3.3.1, 3.3.2, 3.3.3, 3.3.7, 4.1.2 | Obě volby typu mají nápovědu a při chybě odkaz na vysvětlení. Nezvolený typ v novém formuláři neznamená souhlas se zveřejněním. Po zániku tématu musí návštěvník zvolit náhradu nebo výslovně možnost „Bez tématu“. Vlastní text a volba soukromí zůstávají po chybě dostupné. |
| 2.4.3, 4.1.3 | Souhrn chyb a potvrzení čekající moderace mají cíl fokusu. Soukromá reference patří jen relaci odesílatele a původnímu výpisu. Výpadek načtení má vlastní text, nikoli oznámení o prázdném seznamu. Po skrytí vlákna lze vlastní odpověď zkopírovat, ale ne odeslat. Nezobrazí se příspěvek, odpovědi ani aktivní ověřovací úloha. |

**Automatický důkaz:** `php build/rc_chat_public_selftest.php` v běžném režimu i s `KORA_RC_STRINGIFY_FETCHES=1`. Izolovaná SQLite a DOM ověřují kontrolery, dotazy, šablony, cíle popisků a návratů, stav po validaci, neúspěšném zápisu, změně viditelnosti a výpadku čtení. Počítají se jen schválené odpovědi. Záznam se soukromou referencí se nevypíše ani při rozporném označení za veřejný.

Test nepoužívá HTTP, skutečnou poštu ani sdílenou databázi. Změnu stavu simuluje před zahájením transakce. Ručně zbývá ověřit viditelnost a přesun fokusu, čtení hlášení, odřádkování a návrat na kotvu ve skutečném prohlížeči bez skriptů.

## Potvrzení, navigace a témata (RC2-352 až RC2-363)

- **Veřejný web, 1.3.1, 2.4.4, 3.3.1 a 3.3.3:** název odkazu rozlišuje vlákna, návrat zachová kontext výpisu a formulář odpovědi propojuje text chyby s konkrétním polem. Neaktivní téma nevede na 404. Potvrzení zobrazuje soukromou referenci jen v relaci odesílatele.
- **Správa dat, 3.3.4 a 3.3.7:** popis akce rozlišuje téma, po konfliktu zůstanou rozepsané údaje dostupné pro porovnání. Import nepřipojuje odpovědi k cizím vláknům.
- **Důkazy:** `build/http_integration.php`, `build/rc_chat_integrity_http.php`, `build/rc2_modules_http.php` a `build/rc_message_transfer_selftest.php`. Pořadí čtení, návrat fokusu a poslech potvrzení vyžadují ruční kontrolu.

## Dosavadní pokrytí

Rozsah RC2-168 až RC2-173, 22. 12. 2026: výchozí veřejný formulář, přehled, detail, odpovědi, změna stavu, témata, mazání a přenos dat. Jde o dílčí důkazy, nikoli prohlášení o shodě.

| Oblast WCAG 2.2 | Co ověřujeme | Automatický důkaz |
|---|---|---|
| 1.3.1, 3.3.1, 3.3.2, 3.3.3 | Soukromý dotaz vyžaduje adresu, veřejná zpráva nikoliv. Konkrétní chyby odkazují na existující texty. Výběr a rozepsaný text po chybě zůstávají. | HTTP test integrity chatu, veřejný formulář a zamítnutí neaktivního tématu v testu integrity. |
| 2.1.1, 2.4.6, 4.1.2 | Výběr na stránce, očíslované názvy voleb a akcí, region s titulkem tabulky. Bez skriptů lze zvolit řádky jednotlivě a odeslat výběr. | `rc2_chat_inbox_http`, `rc_comment_selection_selftest.js`, runtime audit. |
| 3.2.1, 3.3.4, 3.3.7 | Otevření detailu nemění stav. U konfliktní poznámky lze porovnat obě znění. Starý výběr, soukromé schválení ani staré potvrzení smazání či odpovědi neprojdou. | `rc2_chat_inbox_http`, `messaging_delete_error_prevention_http`, `chat_topics_threads_support_http`. |
| 4.1.3 | Chyba a výsledek jsou textové. Stav výběru se mění při volbě, nikoliv během psaní zprávy. | HTTP a JS kontrola struktury. Skutečné čtení a pořadí vyžadují ruční test. |

Přenos dat: před stažením JSON je uveden rozsah soukromé komunikace. Import při kolizi čísel vlákna neslučuje. Obsah vlastního textu návštěvníka ani kvalita alternativní šablony nejsou v tomto hodnocení zahrnuty.

Zbývá [ruční protokol](../manual-test-protocol.md): klávesnice, čtečka, návrat z historie, zvětšení a úzký displej. Automatické testy nenahrazují toto ověření.
