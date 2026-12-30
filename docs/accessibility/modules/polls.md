# Ankety: hlasování, výsledky a správa

Rozsah 2026-12-23: [RC2-235 až RC2-244](../../rc2-module-audit-2026-09.md). Veřejná úvodní stránka, výpis, archiv, detail, správa anket a kontrola CSV. Jde o dílčí technické důkazy, nikoli potvrzení shody celého modulu.

## Co kontrolujeme

- Adresa s neplatným slugem nesmí návštěvníka přenést k jiné otázce ani uložit její hlas. `build/rc_poll_interaction_selftest.php` ověřuje volání společné chybové stránky pro čtení i odeslání a zachování platných odkazů přes ID (2.4.4, 3.3.1).
- Po RC.3, WCAG 2.4.2, 3.3.1 a 3.3.3: chybně předané hledání má nápovědu u pole a možnost návratu do stejného archivu. Přehled uvádí počet anket a skutečnou stránku, kterou od druhé stránky rozliší i titulek. `build/rc_poll_interaction_selftest.php` kontroluje DOM a titulek; s NVDA ověřit čtení chyby po načtení.
| Scénář | WCAG 2.2 | Důkaz a hranice kontroly |
|---|---|---|
| Otevření ankety, přístup k výsledkům | 1.3.1, 2.4.4, 2.4.6 | Výpis bez nedostupných počtů a zavádějícího odkazu, rozlišené odkazy v administraci. Význam otázky a možností určuje autor. |
| Jedna nebo více odpovědí | 1.3.1, 3.3.1 až 3.3.3, 4.1.2, 4.1.3 | Nativní volby s popisky, skupina s legendou, informace o limitu, chyba přímo u voleb. Úspěch bez dvojího potvrzení. Hlas na změněnou otázku se neuloží. |
| Správa, výsledky a export | 2.4.6, 3.3.2, 3.3.4, 4.1.2 | Po prvním hlasu se vysvětlí omezení úprav. Chybný návrh nepřepíše názvy uložených odpovědí. Kontrola exportu platí jen pro zkontrolovanou podobu ankety. |
| RC2-483: zadání a potvrzení hlasu | 1.3.1, 3.3.1, 3.3.2, 4.1.3 | Detail i vložená anketa zobrazí celý popis a před volbou pravidla pro jednu IP a zveřejnění výsledků. Změna popisu nebo viditelnosti vyžaduje novou volbu. Potvrzení se zobrazí jen jednou v relaci, která hlas uložila. Uzavření je uvedeno i u neveřejných výsledků. |
| RC2-483: přehledy a podíly | 1.3.1, 1.4.10, 2.1.1, 2.4.6 | Hledání má popisek a legendu. V administraci otázka pojmenovává řádek a přehled i kontrola CSV mají pojmenovanou oblast pro posun klávesnicí. U vícevýběru je vysvětlen podíl hlasujících a možný součet přes 100 %. |
| Návrat z veřejného detailu | 2.4.4, 3.2.3 | Nadpis i akce karty vedou na stejný detail. Odkaz zpět po opravě i po potvrzení zachová hledání a stránku, v archivu pojmenuje správný cíl. Vložená anketa zůstane ve vloženém režimu. |
| Oprava hlasu | 3.3.1 až 3.3.3, 3.3.7, 4.1.3 | Chyba před popisem vysvětlí minimum, konkrétní maximum nebo neplatnou volbu. Odkaz „Opravit výběr“ vede na skupinu voleb. Po odmítnutí se obnoví jen dostupné odpovědi stejného lístku. Při chybě zápisu nebo omezení pokusů se volby neoznačí jako chybné. Změna zadání vyžaduje novou volbu. |
| Veřejné výsledky před hlasováním | 1.3.1, 2.1.1, 2.4.4 | Odkaz před formulářem vede přímo na nadpis dostupných výsledků. Stav bez hlasů je popsán slovy. U skrytých výsledků chybí odkaz i počty. |

- Veřejné regrese v `php build/rc_poll_interaction_selftest.php`: DOM odkazů, formuláře, chyb a výsledků, stránkování včetně dotazu `0`, adresy s ID i se slugem, přesměrování po opravě a jednorázové potvrzení. Test simuluje překročení limitu (429, `Retry-After`), chybu zápisu v SQLite a neplatnou část vícevýběru. Zachytává hlavičky v procesu, neověřuje skutečné HTTP, časování omezovače ani přesun fokusu.
- RC2-483: `php build/rc_poll_interaction_selftest.php` používá SQLite v paměti, skutečný hlasovací helper a DOM výstupu kontrolerů bez instalace CMS. Ověřuje změnu zadání a podmínek, opakovaný požadavek i jinou relaci ze stejné IP, skryté počty, české desetinné číslo vedle číselné hodnoty ukazatele, hledání včetně `0`, `%`, `_` a `!`, stavový filtr a cíle popisků a ARIA. Nekontroluje skutečný posun, fokus ani výstup čtečky.
- `build/unit_tests.php` ověřuje porovnání lístku a nastavení ankety.
- `build/rc_module_state_selftest.php` ověřuje viditelnost ve čtyřech režimech včetně dat předávaných šabloně. `build/rc2_modules_selftest.php` zkouší koš, souběh úprav, neplatný výběr, součty a zamčenou anketu.
- `build/http_integration.php` kontroluje veřejné hlasování, chybu limitu, změnu otázky, skryté výsledky, správu a export. `build/runtime_audit.php` doplňuje kontroly šablon a obsluhy požadavků.

- Přenos JSON: stejný test modulů spouští skutečné exportní dotazy a import s kolizemi, opakováním a košem. Souhrn importu uvádí přenesené a přeskočené ankety ve stavové zprávě (4.1.3). Při ručním testu na kopii instalace ověřit, že čtečka přečte oba počty.

- Dlouhá otázka: test kontroluje délku automatické adresy i s příponou. Ručně ověřit, že čtečka přečte celou otázku a nepovinné pole adresy není označené jako povinné.

## Ruční zkoušky k provedení

1. V NVDA s Firefoxem projít výpis, archiv i detail. U neveřejných výsledků nesmí zaznít počet ani příslib výsledků. Zkontrolovat rozdíl mezi počtem osob a možností při vícevýběru.
2. Klávesnicí zvolit více možností, než je dovoleno. Ověřit čtení legendy, limitu a konkrétní chyby. Opravit volbu, hlasovat a zkontrolovat, že potvrzení nezazní dvakrát.
3. V druhé kartě změnit dosud nehlasovanou otázku. Ze staré karty se nesmí uložit hlas. Ověřit srozumitelnost výzvy ke kontrole nového znění.
4. Bez JavaScriptu založit anketu s deseti odpověďmi. Po hlasování projít editor čtečkou, přečíst omezení úprav a anketu uzavřít. Před exportem přečíst tabulku výsledků po řádcích i sloupcích včetně odpovědí bez hlasů. Po změně popisu v jiné kartě ověřit, že předchozí potvrzení neumožní stažení CSV.
5. V Chrome nebo Edge při zvětšení 200 a 400 % a šířce 320 CSS px zkontrolovat viditelný fokus, dlouhé možnosti, chyby a tabulku výsledků. Opakovat v používané vlastní šabloně.
6. V přehledu správy a před stažením CSV přejít klávesou Tab na oblast tabulky, šipkami ji posunout až k poslednímu sloupci a ověřit čtení správného řádkového záhlaví. Ve veřejné anketě zkontrolovat závěr dlouhého popisu i ve vloženém detailu a po obnovení stránky ověřit, že se potvrzení hlasu neopakuje.
7. Bez JavaScriptu otevřít detail z druhé stránky hledání. Po chybě aktivovat „Opravit výběr“, ověřit viditelný fokus a pokračování klávesou Tab k volbám. Po opravě a potvrzení se vrátit na stejnou stránku se stejným dotazem. Návrat vyzkoušet také v archivu.
8. U dlouhé ankety s veřejnými výsledky před hlasováním přejít odkazem na nadpis výsledků. Ověřit čtení stavu bez hlasů a poté popisků, počtů a procent. Ve vložené anketě po omezení pokusů ověřit čtení doby čekání a možnost znovu odeslat zachovaný výběr.

Za strukturu formulářů a ochranu zápisu odpovídá CMS. Vlastní šablona musí zachovat vazby popisků a chyb, kontrolní hodnotu lístku a respektovat dostupnost výsledků. Text otázky, popis a srozumitelné rozlišení odpovědí jsou odpovědností redakce.
