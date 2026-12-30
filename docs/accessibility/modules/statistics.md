# Statistiky návštěvnosti a výkon obsahu

Po RC.3: kontrola hlaviček a odeslání formulářů nejsou zobrazení stránky. Úprava se týká přesnosti hodnot, nikoli ovládání, názvů nebo pořadí tabulek (1.3.1). `build/rc_statistics_selftest.php` rozlišuje metody požadavku, `build/rc_article_integrity_http.php` porovnává počítadlo článku po HEAD a GET. Ručně ověřit čtení hodnoty v metadatech článku.

Dílčí příloha ACR, 29. 12. 2026. Rozsah: filtry, návštěvnost, zdroje, obsahové trendy, pořadí článků a stránek a kontrola CSV v `admin/statistics.php`; zpracování v `lib/stats.php`. Nehodnotí veřejný widget, jiné moduly ani shodu celého CMS.

## Dopad na přístupnost

- **1.3.1, 3.3.1, 3.3.2, 3.3.3, 4.1.2:** formulář má název, legendu, popisky a nápovědu k rozsahu filtrů. Při chybě server vrátí souhrn s odkazy k polím, `aria-invalid` a konkrétní nápovědu. Neplatný modul nerozšíří přehled ani export na všechny moduly. Obě meze se započítají, výchozí období je 30 dní včetně dneška.
- **1.1.1, 1.3.1, 1.4.1:** denní graf i čtyři měsíční grafy mají pro čtečku tabulku se stejnými hodnotami, příslušným datem nebo názvem měsíce a záhlavími řádků i sloupců. Vizuální seznam je skryt jen před asistivními technologiemi, aby se hodnoty nečetly dvakrát. Směr změny vyjadřuje text, nejen znaménko. Součet denních návštěvníků není počet různých osob za období. Souhrn modulu sčítá i jednotlivé položky.
- **2.1.1, 2.4.1, 2.4.4, 2.4.6, 3.2.2:** výběr se uplatní tlačítkem. Odkazy obnoví výchozí filtr nebo přeskočí graf na nadpis výkonu obsahu. Otevření nového okna je součástí názvu odkazu, u veřejné stránky je doplněn i název stránky. Nedostupný obsah nemá aktivní odkaz.
- **3.3.4, 4.1.3:** kontrola CSV uvádí rozsah, srovnávané období a význam sloupce „Unikátní návštěvníci“. Stažení vyžaduje samostatné potvrzení a platný CSRF token. Při výpadku čtení trendů se zobrazí chyba místo prázdného reportu či neúplného souboru. Do výstupu se nevrací historický titulek ani původní cesta jako náhrada chybějících veřejných údajů.

## Průběh přepočtu a kontrola CSV

WCAG 1.3.1, 1.4.1 a 4.1.3: v části **Výkon obsahu** i při otevření odkazu pro export je běžná dávka popsána textem s počty dní (`role="status"`). Při nulovém postupu nebo výpadku čtení se místo průběhu zobrazí upozornění (`role="alert"`) s dalším krokem. Nedokončený přehled nenabízí neúplnou tabulku ani stažení. Z kontroly exportu se lze vrátit na filtrované statistiky.

Důkaz: `build/rc_statistics_selftest.php` ověřuje HTML obou obrazovek pro všechny tři stavy a běžný výpis po dokončení. `build/rc_statistics_mysql_selftest.php` ověřuje počty a ochranu nedopočtených dní. Ručně s NVDA po načtení vyhledat hlášení podle nadpisu a vyzkoušet návrat z kontroly CSV klávesnicí. Automatický test nepotvrzuje způsob ohlášení čtečkou.

## Historie po částečném úklidu (RC2-488)

- 1.3.1 a 3.3.4: tabulky a potvrzený CSV export používají shodný přehled. Přepočet nesmí odstranit počty jiných položek stejného dne ani zmenšit dříve uložený celkový počet návštěv. Beze změny ovládání a rozsahu sdílených údajů.
- `build/rc_statistics_mysql_selftest.php` ověřuje dvě položky téhož dne, částečný a opakovaný úklid, pozdější návštěvy, dvě adresy stejného ID a počet návštěvníků. HTTP test kontroluje i konkrétní hodnoty v CSV. Ručně porovnejte záhlaví a směr změny v tabulce s exportem, nikoli mazáním skutečných návštěv.

## Důkaz a meze

[Izolovaný CLI test](../../../build/rc_statistics_selftest.php) kontroluje kalendářní meze, nedostupný modul, adresy při zápisu, sjednocení různých adres téže položky, denní počty, výpadek historie, srovnání období, záhlaví, odkazy a vazby popisků a chyb ve vykresleném HTML. Náhrada PDO neprovádí SQL na serveru. Starší již uložené denní součty za různé adresy nelze bez podrobných záznamů zpětně zbavit překryvů.

Související společné scénáře: `visitor_referrers_http`, `visitor_top_static_pages_http`, `visitor_content_trends_http` v [HTTP integraci](../../../build/http_integration.php). Samostatný test nenahrazuje ověření hlaviček, potvrzení, auditního záznamu ani práce se skutečnou databází.

[Test dočasných tabulek](../../../build/rc_statistics_mysql_selftest.php) simuluje devět dnů, dva průchody a opakovaný úklid. HTTP scénáře `settings_modules_http` a `visitor_content_trends_http` ověřují vazby hlášek, zachování rozpracovaných voleb bez změny uložených dat, odmítnutí chybného filtru a přesné počty v CSV. U doby uchování (3.3.1 až 3.3.4) je popsán důsledek zkrácení, server odmítne neplatný rozsah před zápisem. Zbývá projít formulář klávesnicí a ověřit ohlášení chyby.

## Ruční kontrola

V NVDA s Firefoxem projít filtr klávesnicí, opravit obrácený interval, obnovit výchozí filtr a přeskočit na výkon obsahu. Ověřit čtení tabulky přes přelom roku, význam nárůstu a poklesu, názvy odkazů v seznamu NVDA+F7, návrat z kontroly CSV a chybu bez potvrzení. Při zvětšení zkontrolovat zalomení nápovědy, viditelný fokus a dosažitelnost sloupců. Tyto zkoušky nejsou automatickým testem doloženy.
