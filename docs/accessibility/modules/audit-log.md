# Audit log administrace

RC2-449: tabulka **Poslední aktivita** v přehledu používá stejnou projekci jako Audit log. Bez `users_manage` se nezjišťují jména a není přítomen ani sloupec Detail. E-mail není náhradou jména. Popisek tabulky pojmenovává i oblast s klávesnicovým posunem, akce je záhlavím řádku, relativní čas doplňuje přesný údaj (1.3.1, 2.1.1, 2.4.6). Důkaz: `build/rc_audit_log_selftest.php` zkouší omezený dotaz i bez tabulky uživatelů; runtime audit hlídá sdílení projekce a režim autora. Ručně ověřit posun a čtení podle [protokolu](../manual-test-protocol.md).

Dílčí příloha ACR pro [výpis a kontrolu CSV](../../../admin/audit_log.php) a [zpracování filtrů](../../../lib/admin_audit_log.php). Nehodnotí celý systém ani přístupnost tabulkového procesoru.

## Dopad na přístupnost

- **1.3.1, 2.1.1, 2.4.6, 4.1.2:** dlouhé záznamy cronu mají místo pevného zkrácení nativní `details` s popiskem a číslem záznamu. Text před rozbalením se uvnitř neopakuje. Práva pro zobrazení podrobností platí i pro sbalený obsah. Důkaz: `build/rc_audit_log_selftest.php` ověřuje oba druhy popisku, text za hranicí náhledu, escapování a omezenou roli. Ručně s NVDA zkontrolovat číslo záznamu, stav sbaleno/rozbaleno a přečtení zbývajícího textu po stisku Enter nebo mezerníku.
- **1.3.1, 3.2.2, 3.3.2, 4.1.2:** formulář má název, legendu, viditelné popisky a nápovědu. Změny se uplatní tlačítkem Filtrovat od první stránky. Procento a podtržítko se hledají doslova. Datum zahrnuje celý den podle uloženého času. Volby rozlišuje ID, i když účty mají stejné jméno nebo už účet neexistuje.
- **3.3.1, 3.3.3, 4.1.3:** při vadném filtru se nezobrazí výsledky ani možnost exportu. Souhrn s odkazy vede na pole s `aria-invalid` a popisem chyby; ostatní platné filtry zůstávají. Chybnou stránku nebo formát exportu lze opravit novým použitím filtru. Prázdný protokol se rozlišuje od filtru bez shod.
- **1.3.1, 1.4.1, 2.1.1, 2.4.1, 2.4.4, 2.4.6:** u výsledků je rozsah záznamů, celkový počet a číslo stránky. Pojmenovaná oblast tabulky je dosažitelná klávesnicí. Tabulka má popisek a záhlaví sloupců i řádků. Čtečka u akce dostane i ID záznamu. Chybějící uživatel, chybějící podrobnosti a zkrácení po 200 znacích jsou popsány textem. Pojmenované stránkování označuje aktuální stránku a odkazy vedou na nadpis výsledků se zachovaným filtrem.
- **3.3.4, 4.1.2:** kontrola CSV uvádí použitý filtr, počet na všech stránkách, rozsah údajů a podmínky uložení. Odkaz zpět vrací na stránku výsledků. Stažení vyžaduje POST, platný CSRF token a potvrzení. Při chybě je odkaz k nezaškrtnutému poli, které odkazuje na poučení i místní chybu.

## Rozsah údajů

Výpis vyžaduje `settings_manage`, kontrola a stažení CSV navíc `import_export_manage`. Bez `users_manage` se nečtou jména ani volný text podrobností. Zůstává ID přiřazeného uživatele a v CSV je sloupec podrobností prázdný. S oprávněním se pro jméno použije přezdívka nebo jméno a příjmení, nikoli náhradní e-mail. CSV v tomto případě obsahuje celé podrobnosti, nejen náhled z tabulky.

## Důkaz a meze

[Izolovaný CLI test](../../../build/rc_audit_log_selftest.php) spouští stránku nad SQLite v paměti. Ověřuje hranice přestupného dne, kombinaci filtrů, stabilní řazení, přechod na další stránku a návrat, prázdné výsledky, popisky a vazby v HTML, neplatné vstupy, zamítnutí bez potvrzení, oprávnění a skutečné řádky CSV včetně ochrany proti vzorcům. Přepínač `--stringify` ověřuje i číselné hodnoty vrácené jako řetězce.

Test nahrazuje relaci, hlavičky a zápis do protokolu. Nenahrazuje MySQL ani scénář `audit_log_csv_error_prevention_http` ve [společné HTTP integraci](../../../build/http_integration.php).

## Ruční kontrola

Zbývá projít s NVDA a Firefoxem: přeskočit navigaci, opravit chybu pomocí odkazu ze souhrnu, projít tabulku po řádcích a sloupcích a přejít na další stránku. Zkontrolovat ohlášení rozsahu, aktuální stránky, návrat z kontroly CSV a chybu potvrzení. Při zvětšení ověřit viditelný fokus, zalomení filtrů a vodorovný posun tabulky klávesnicí. Automatický test toto poslechové ani vizuální ověření nenahrazuje.
