# Veřejné vyhledávání

## Rozcestníky blogů a přepisy po RC.3

WCAG 1.3.1, 2.4.4, 2.4.6, 4.1.2: výběr typu a výsledky používají stejné názvy kategorií, štítků a sérií. Název odkazu začíná viditelným názvem, pak rozlišuje typ a konkrétní blog. Vyhledávání epizod zahrnuje přepis, pokud jej autor dodal. Nehodnotíme správnost autorova přepisu.

`build/rc_blog_public_selftest.php` ověřuje shodné názvy v různých blozích, neveřejné a cizí vazby, odkazy i vypnutý modul. `build/rc_public_search_selftest.php` pokrývá přepis a úryvek „0“. Ručně porovnat stejnojmenné cíle v seznamu odkazů NVDA a čitelnost po zvětšení.

Po RC.3 (1.3.1, 2.4.4): při řazení podle data používá hledání u plánovaných publikací datum vydání, ne založení konceptu. `build/unit_tests.php` porovnává datum v PHP a SQL. `build/rc_public_search_selftest.php` kontroluje použití ve zdrojích novinek, epizod a stránek. Stránky si zachovávají abecední řazení. Ručně porovnat pořadí s detailem před a po běhu cronu.

## Lístky a recepty po RC.3

WCAG 2.4.4, 2.4.5: položky lístků a suroviny receptů rozšiřují možnosti hledání, nikoli počet výsledků pro tentýž dokument. `build/rc_public_search_selftest.php` ověřuje obě varianty dotazu, příslušnost položek a vazby v HTML. Skutečné hledání podle vloženého pokrmu a suroviny ověřuje `build/http_integration.php`. Ručně zbývá ověřit orientaci v návratu z detailu a při kombinaci typů obsahu.

Dílčí příloha ACR pro `search.php` a výchozí šablonu výsledků, 29. 12. 2026. Nehodnotí widget, cílové stránky, vlastní šablony ani shodu celého webu.

## Dopad a důkaz

- **1.3.1, 3.3.1, 3.3.2, 3.3.3, 4.1.2:** formulář má název, skupinu s legendou a popisky. Chybný výraz či nedostupný typ má vlastní vysvětlení u pole. Neplatný filtr nerozšíří hledání bez souhlasu návštěvníka.
- **2.1.1, 2.4.2, 2.4.3, 2.4.6:** nativní výběr se odešle až tlačítkem. Nové hledání začíná od první strany. Odkazy pojmenované navigace zachovají dotaz a typ a směřují na nadpis výsledků mimo pořadí tabulátoru. Aktuální stranu označuje `aria-current`, u vícestránkových výsledků je i v titulku dokumentu.
- **2.4.4, 2.5.3:** název odkazu začíná viditelným názvem, následuje typ a případně blog či pořad. U fotografie bez titulku se použije popisek, alternativní text nebo číslo snímku.
- **4.1.3:** neúplné hledání oznamuje stav, nikoli zprávu o nulovém počtu shod. Výsledky i chyby jsou dostupné v dokumentu po načtení bez závislosti na živém oznámení.

[Izolovaný PHP test](../../../build/rc_public_search_selftest.php) ověřuje v HTML vazby popisků a chyb, názvy a adresy odkazů, stránkování přes hranice zdrojů, opravu filtru a výpadek galerie. Náhrada PDO kontroluje sestavené podmínky, parametry a meze stránek, nikoli provedení SQL na serveru. Skutečné doslovné hledání a vyloučení konceptu pokrývá stávající scénář `site_search_input_http`.

## Ověření v prohlížeči

V lokální instalaci s výchozí šablonou bylo v integrovaném prohlížeči ověřeno pořadí klávesy Tab: výraz, typ, Hledat, zrušení filtru. Po aktivaci odkazu pro zrušení filtru i odkazu na druhou stranu zůstal dotaz zachován a fokus byl na nadpisu výsledků. Scénář `site_search_input_http` kontroluje také přechod z desátého na jedenáctý výsledek při zvoleném typu Stránka.

## Ruční kontrola

V NVDA s Firefoxem projít formulář klávesnicí, opravit krátký výraz a nedostupný typ. Porovnat stejně nazvané výsledky v seznamu odkazů (NVDA+F7), přejít na další stranu a zpět, ověřit čtení od nadpisu, viditelný fokus a zrušení filtru při zachování dotazu. Při zvětšení ověřit zalomení polí a navigace. Tyto ruční zkoušky nejsou automatickým testem doloženy.
