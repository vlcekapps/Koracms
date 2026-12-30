# Veřejná XML mapa webu

Rozsah: `sitemap.php` a jeho veřejná adresa `/sitemap.xml`. Mapa je strojově čitelný seznam adres, nikoli navigační stránka pro návštěvníky.

## Dopad na orientaci

- **WCAG 2.2, 2.4.4 a 2.4.5 (nepřímý dopad):** Nástroje pro vyhledávání a objevování obsahu mohou z mapy převzít cíle. U stejně pojmenovaných článků, stránek, kategorií, štítků a sérií záleží na správném blogu. Přesunutí blogu se slugem `blog` za jiný blog nesmí přesměrovat čtenáře na cizí přehled nebo sérii. V podadresáři se zachová i shodná část názvu aplikace či receptu.
- Vypnutí blogu vyřadí i jeho stránky, nikoli samostatné stránky ani veřejné profily autorů. Pro sérii se počítá pouze publikovaný článek téhož blogu v platném čase. Chybějící blog nesmí vést na výchozí blog a prázdná adresa stránky nesmí zastupovat úvod webu.
- Mapa neuvádí stejnou adresu opakovaně. Vynechává kolize blogů s vyhrazenými cestami, recept na cestě nákupního seznamu a vydání aplikace s neplatným číslem verze. Neúplný odkaz nesmí člověka po otevření zavést na jiný obsah, na obecný přehled místo detailu nebo do smyčky přesměrování.
- Chybí-li slug, připouští mapa kladné ID pouze u detailů, které takový odkaz obslouží (například u novinky). Pro epizodu jsou nutné oba slugy, pro zdroj rezervací slug zdroje. Řetězec `0` je platný slug. Poškozený název cesty se nepřevádí na adresu jiného záznamu.

## Soukromí a chyby

Mapa nezveřejňuje datum změny uživatelského účtu jako změnu profilu ani neřadí autory podle oprávnění správce. Do tématu chatu se započítávají jen schválené veřejné zprávy. Fotografie ze skrytých větví galerie ani epizody neveřejných pořadů se nevypisují. Chybné datum změny se vynechá, nebrání však uvedení platného cíle.

Při chybě dílčího dotazu se zapíše varování do provozního logu. Ostatní části XML zůstanou čitelné, ale výčet může být neúplný. Při výpadku připojení nebo nepoužitelném základu adresy (například s heslem či parametrem) odpoví endpoint stavem `503` bez ukládání do mezipaměti. Při GET obdrží čtenář místo rozpracovaného XML krátkou českou zprávu s doporučením, aby to zkusil později, bez SQL a citlivých údajů.

## Hranice XML

Prvek `loc` určuje cíl, ne název odkazu, nadpis ani pořadí fokusu. XML samo nenahrazuje další způsob navigace podle 2.4.5 a nedokládá shodu cílových stránek s WCAG. Mapa neobsahuje ovládací prvky. Ovládání klávesnicí, předčítání a prezentace výsledků závisí na konkrétním klientovi. Vynechání URL není řízení přístupu ani záruka odstranění z indexu.

## Ověření

[Izolovaný test](../../../build/rc_sitemap_selftest.php) spouští vstupní soubor nad SQLite v paměti. Zpracuje XML včetně jmenného prostoru a porovná úplný seznam adres pro vypnuté i zapnuté moduly a dvě pořadí blogů. Ověřuje publikační okna, skryté vazby, podadresář, duplicity, náhradní cíle přes ID a data změn. Simuluje chybějící tabulky, výpadek připojení a citlivé údaje v základní URL. Kontroluje stav, text odpovědi a volání pomocných funkcí, nikoli skutečné HTTP hlavičky, pravidla přepisu serveru ani dostupnost cíle v prohlížeči.

Ruční ověření na lokální instalaci: změnit pořadí dvou blogů se stejně pojmenovanými sériemi, otevřít adresy z mapy a porovnat název blogu a nadpis série. Po vypnutí blogu ověřit, že samostatná stránka zůstala dohledatelná.

Se čtečkou obrazovky otevřít také adresu novinky přes ID a epizodu podcastu. Podle titulku a hlavního nadpisu ověřit, že jde o očekávaný detail. Při simulaci výpadku ověřit srozumitelnost zprávy bez nutnosti číst zdroj XML.
