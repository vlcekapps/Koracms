# Provozní stav instalace

## Stav aktualizace (RC2-473)

WCAG 1.3.1, 1.4.1, 2.4.4, 2.4.6 a 4.1.2: superadministrátor najde v Provozu webu pojmenovanou sekci se dvěma popsanými hodnotami. Stav vyžadující kontrolu rozbalí přehled a sdělí důvod textem, nikoli jen barvou. Seznam pro hosting je dostupný přes nativní rozbalovací ovladač. Důkaz: runtime `admin_index` a kontrola účtu autora, HTTP přehled administrace. Ověřit s NVDA a zvětšením.

Dílčí podklad pro WCAG 2.2 A a AA. Týká se sdílených údajů pro přehled administrace a `health.php`, nikoli potvrzení shody celé stránky.

| Oblast | Kritéria | Očekávané chování |
|---|---|---|
| Databáze a soukromé úložiště | 1.3.1, 1.4.1 | V JSON jsou samostatné pojmenované stavy, pouze tyto dvě kontroly určují HTTP 200 nebo 503. Přehled zálohy vysvětlí nedostupnost úložiště slovně. Při výpadku databáze nelze spoléhat na administraci. |
| Denní SQL záloha | 1.3.1, 1.4.1 | Rozlišit aktuální zálohu (nejvýše 48 hodin), starší zálohu a neznámý stav. Čas posledního zápisu uvést jen u ověřené denní zálohy. Kontrola počáteční a koncové značky není zkouškou obnovy. |
| Poslední běh cronu | 1.3.1, 1.4.1 | Čas běhu do 24 hodin značí aktuální běh, nikoli úspěch jednotlivých úloh. Neznámý čas nezaměňovat za chybu ani za úspěch. Budoucí, relativní či neplatný čas se nezobrazuje jako poslední běh. |
| Integrita souborů v administraci | 1.3.1, 1.4.1 | Shodu potvrdit jen pro doložené porovnání staré nejvýše 24 hodin s nulovým počtem změn. Chybějící snímek, čekání na porovnání a neověřitelný výsledek odlišit textem. U staré kontroly vztáhnout počet změn jen k tehdejšímu stavu. |

## Průběh přepočtu návštěvnosti

WCAG 1.3.1 a 1.4.1: údaj u plánovaných úloh slovně přiřazuje oba počty dní k poslednímu běhu. Běžný postup sám nevyvolá výstrahu ani nepotlačí problém jiné úlohy. Nulový postup s nedopočtenými dny vyžaduje kontrolu. Neověřené údaje se nezobrazují jako úspěch. Dokončení je jednorázový záznam v historii, nikoli opakované živé oznámení.

Důkaz: `build/rc_admin_operations_selftest.php` ověřuje text a požadavek na kontrolu včetně souběžné chyby zálohy. `build/rc_restore_mysql_selftest.php --isolated` ověřuje historii ve skutečné databázi, dokončení mezi běhy a zotavení po výpadku. Ručně ověřit čtení obou počtů a času posledního běhu v rozbaleném přehledu s NVDA.

## Neúplné údaje po výpadku

V rámci jednoho požadavku mají kontroly společný referenční čas. V JSON jej uvádí `time`. Čas zápisu denní zálohy nesmí předcházet dni v názvu. Při čerstvém zápisu nestačí k potvrzení aktuálnosti soubor pojmenovaný pro den před 48hodinovým oknem. Kontrola pokračuje dalšími kandidáty; bez ověřitelného souboru je stav zálohy neznámý. Čas zápisu není důkazem stáří dat uvnitř SQL.

V přehledu má každý zobrazený čas vlastní slovní popisek ve stejné hodnotě `dd` jako výsledek. Souhrn zmiňuje stav aktualizace jen tehdy, když jej panel obsahuje. Při chybě nebo chybějícím důkazu je panel otevřený. Výpadek čtení integrity ani výsledku cronu neskryje ostatní dostupné kontroly. Bez výsledku může být znám čas běhu; seznam potíží musí náležet stejnému okamžiku i při odlišném časovém pásmu. Připomínky a ukončování rezervací mají různé české názvy. Neznámé kódy, výjimky ani cesty se nevypisují.

`koraOperationalHealthChecks(false)` nezakládá úložiště. Chybí-li celé úložiště, vrací `storage: fail`; chybí-li jen složka záloh v jinak vyhovujícím úložišti, vrací `storage: ok` a `backup: unknown`. Veřejný endpoint může při první kontrole vytvořit soukromé úložiště. Odpověď neobsahuje cesty, obsah logu ani podrobnosti výjimek.

**Automatizovaný důkaz:** `php build/rc_operational_health_selftest.php` s dočasnými soubory a náhradami připojení a nastavení ověřuje přesný tvar stavů, časy, výpadek databáze, rozdíl mezi čtením a první inicializací, cestu záloh a výběr nejnovější dokončené zálohy. Odkaz na soubor ověří jen tam, kde systém dovolí jeho vytvoření. Test nevolá web ani databázi.

**RC2-450 až RC2-452:** Přehled pro správu nastavení používá sekci s nadpisem Provoz webu, nativní `details/summary` a dvojice názvu a hodnoty v `dl`. Při potížích je panel otevřený. Nevyžaduje JavaScript, nepřebírá fokus a stav neoznamuje jako živý region při každé návštěvě. Odkazy vedou do filtrovaného Audit logu a na ruční porovnání souborů (2.1.1, 2.4.4, 2.4.6, 4.1.2).

`php build/rc_admin_operations_selftest.php` ověřuje české popisky časů, časová pásma, neúplné výsledky, rozporné počty změn a oddělené výpadky čtení. Oba izolované testy pokrývají hranice 24 a 48 hodin včetně následující sekundy. Test provozních kontrol navíc simuluje obnovení staré zálohy s novým časem zápisu.

Ve společných sadách `build/runtime_audit.php` ověřuje sekci správce, nepřítomnost u autora a nativní ovládání, `build/http_integration.php` ověřuje HTML, ochranu před uložením do cache a veřejný JSON.

**Zbývá ověřit v rozhraní:** podle [ručního protokolu](../manual-test-protocol.md) zkontrolovat spojení názvu se stavem a časem při čtení odečítačem, srozumitelnost bez barev a použitelnost při zvětšení. CLI test nedokládá vykreslení přehledu ani chování HTTP klienta.
