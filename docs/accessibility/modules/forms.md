# Formuláře: přehled a zpracování odpovědí

## Kontrola rozsahu exportu po RC.3

`node build/rc_bulk_selection_selftest.js` spouští skutečné skripty přehledu, detailu a potvrzení CSV se simulovanou událostí `pageshow`. Kontroluje zachování výběru řádků a jeho počtu, zrušení souhlasu s hromadnou akcí, smazáním, exportem a předáním do GitHubu. Neověřuje samotnou mezipaměť prohlížeče ani oznámení čtečky.

WCAG 3.3.1, 3.3.3, 3.3.4 a 3.3.7: pokud neplatí hledání, stav, priorita, přiřazení nebo filtr GitHubu, přehled nevydá odpovědi ani soubor CSV. Chybové shrnutí odkazuje na první dotčené pole, ostatní platné filtry lze ponechat. `build/rc_forms_overview_selftest.php` ověřuje pět chybných parametrů při načtení i potvrzeném odeslání exportu, včetně vazeb popisků a chyb. S NVDA ověřit přechod od chyby na první filtr a novou kontrolu rozsahu po opravě.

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

### Kontrola před dalším RC

- **1.3.1, 2.4.3, 3.3.2, 3.3.7:** další filtry mají legendu i trvalou nápovědu. Hledání znaků `%` a `_` je doslovné v počtech, seznamu i CSV. Změna stavu ponechá ostatní filtry, ale začne první stránkou. Stránkování míří na rozsah výsledků. Přímý detail bez odpovídající návratové adresy vede na všechny stavy skutečného formuláře.
- **2.1.1, 2.4.4, 2.4.6, 4.1.2:** reference je záhlavím řádku a rozlišuje výběr, detail, rozbalovací ovladač smazání i jeho potvrzení. Hromadné smazání výslovně jmenuje vybrané odpovědi. Převzetí řešení uvádí i případnou změnu stavu.
- **3.3.1, 3.3.3, 3.3.4, 4.1.3:** chyba odkryje konkrétní smazání a odkáže k potvrzení, nikoli k jinému řádku. Zavření oddílu ruší souhlas. Při návratu historií skripty ruší potvrzení v seznamu, detailu i kontrole CSV, nikoli výběr řádků. Samotné parametry `deleted` a `ok` nehlásí úspěch. Řešitel mimo aktuální nabídku se při úpravě poznámky zachová. Bez výslovné volby akce se issue nevytváří.

Důkaz: `php build/rc_forms_overview_selftest.php` kontroluje parametry dotazů, odkazy mezi šablonami, názvy ovladačů, vazby ARIA, chybové stavy, zachování řešitele a vrácení transakce při nulovém počtu smazaných řádků. Používá syntetická data, neprovádí skutečné SQL, HTTP ani volání externích služeb. U skriptů kontroluje zapojení, nikoli chování prohlížeče.

Otevřeno: [ruční protokol](../manual-test-protocol.md), zejména s NVDA ověřit pořadí fokusu po stránkování, otevření a zavření kontroly smazání pomocí klávesnice, návrat historií bez souhlasu a posun tabulky při zvětšení. Bez skriptů zkontrolovat výběr řádků a opravu chyb potvrzení.

## Soukromé přílohy odpovědí

**RC2-471 (3.3.4):** počet příloh v potvrzení smazání a samotné odstranění vycházejí ze stejných položek. Samotné jméno textového pole není důvod k odstranění souboru. Test `rc_form_attachments_selftest.php` ověřuje i oddělení soukromého a dřívějšího úložiště.

Rozsah: tabulka odeslaných údajů v detailu odpovědi a stažení jedné přílohy v administraci. Nehodnotí přístupnost obsahu nahraných dokumentů.

- **1.3.1, 1.4.1, 2.4.4:** přílohy jsou v seznamu u názvu pole. Odkaz obsahuje sloveso „Stáhnout“, název souboru a původní pořadí, čtečce navíc zpřístupňuje název pole. Stejnojmenné soubory lze rozlišit i v seznamu odkazů. Nevyplněné volitelné pole není hlášeno jako chyba.
- **2.1.1, 2.4.3, 3.2.2:** funkční odkazy nevyžadují skript ani neotvírají novou kartu. Místo nefunkčního odkazu je u konkrétní položky text o nedostupnosti a doporučení požádat správce o kontrolu zálohy. Ostatní dostupné přílohy zůstávají na svých původních pozicích.
- **4.1.3:** jde o stav při načtení stránky, ne o průběžnou změnu vyžadující živé oznámení. Pokud soubor mezitím zmizí nebo přestane odpovídat uložené velikosti, stažení vrátí obecnou textovou chybu bez interní cesty nebo údajů o dalších přílohách.

[`php build/rc_form_attachments_selftest.php`](../../../build/rc_form_attachments_selftest.php) kontroluje HTML vykresleného seznamu i chování skriptu stažení v CLI se syntetickými soubory, náhradou databázového dotazu a hlaviček. Zahrnuje staré záznamy, neúplnou obnovu, původní indexy, shodu bajtů a prázdné tělo u HEAD. Neověřuje skutečné HTTP hlavičky, databázi ani práci čtečky.

Ručně ověřit s NVDA a klávesnicí tabulku se dvěma stejně pojmenovanými přílohami a jednou chybějící mezi nimi. Zkontrolovat přiřazení hlášení k poli, názvy odkazů, viditelný fokus, pořadí tabulátoru a čitelnost dlouhých názvů při zvětšení. Po obnově ověřit, že přibude odpovídající odkaz bez záměny ostatních.
