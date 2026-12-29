# Veřejná XML mapa webu

Rozsah: `sitemap.php` a jeho veřejná adresa `/sitemap.xml`. Mapa je strojově čitelný seznam adres, nikoli navigační stránka pro návštěvníky.

## Dopad na orientaci

- **WCAG 2.2, 2.4.4 a 2.4.5 (nepřímý dopad):** Nástroje pro vyhledávání a objevování obsahu mohou z mapy převzít cíle. U stejně pojmenovaných článků, stránek, kategorií, štítků a sérií záleží na správném blogu. Přesunutí blogu se slugem `blog` za jiný blog nesmí přesměrovat čtenáře na cizí přehled nebo sérii. V podadresáři se zachová i shodná část názvu aplikace či receptu.
- Vypnutí blogu vyřadí i jeho stránky, nikoli samostatné stránky ani veřejné profily autorů. Pro sérii se počítá pouze publikovaný článek téhož blogu v platném čase. Chybějící blog nesmí vést na výchozí blog a prázdná adresa stránky nesmí zastupovat úvod webu.

## Hranice XML

Prvek `loc` určuje cíl, ne název odkazu, nadpis ani pořadí fokusu. XML samo nenahrazuje další způsob navigace podle 2.4.5 a nedokládá shodu cílových stránek s WCAG. Mapa neobsahuje ovládací prvky. Ovládání klávesnicí, předčítání a prezentace výsledků závisí na konkrétním klientovi. Vynechání URL není řízení přístupu ani záruka odstranění z indexu.

## Ověření

[Izolovaný test](../../../build/rc_sitemap_selftest.php) spouští vstupní soubor nad SQLite v paměti. Zpracuje XML včetně jmenného prostoru a porovná úplný seznam adres s očekáváním pro vypnuté moduly a dvě pořadí blogů. Ověřuje i začátek a konec publikace, neaktivní či skrytý obsah, vazby mezi blogy, podadresář a vynechání nulového data změny. Nekontroluje skutečné HTTP hlavičky, pravidla přepisu serveru ani dostupnost cíle v prohlížeči.

Ruční ověření na lokální instalaci: změnit pořadí dvou blogů se stejně pojmenovanými sériemi, otevřít adresy z mapy a porovnat název blogu a nadpis série. Po vypnutí blogu ověřit, že samostatná stránka zůstala dohledatelná.
