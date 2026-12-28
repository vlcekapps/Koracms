# Chat: veřejné zprávy a soukromé dotazy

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
