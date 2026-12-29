# Provozní stav instalace

## Stav aktualizace (RC2-473)

WCAG 1.3.1, 1.4.1, 2.4.4, 2.4.6 a 4.1.2: superadministrátor najde v Provozu webu pojmenovanou sekci se dvěma popsanými hodnotami. Stav vyžadující kontrolu rozbalí přehled a sdělí důvod textem, nikoli jen barvou. Seznam pro hosting je dostupný přes nativní rozbalovací ovladač. Důkaz: runtime `admin_index` a kontrola účtu autora, HTTP přehled administrace. Ověřit s NVDA a zvětšením.

Dílčí podklad pro WCAG 2.2 A a AA. Týká se sdílených údajů pro přehled administrace a `health.php`, nikoli potvrzení shody celé stránky.

| Oblast | Kritéria | Očekávané chování |
|---|---|---|
| Databáze a soukromé úložiště | 1.3.1, 1.4.1 | V JSON jsou samostatné pojmenované stavy, pouze tyto dvě kontroly určují HTTP 200 nebo 503. Přehled zálohy vysvětlí nedostupnost úložiště slovně. Při výpadku databáze nelze spoléhat na administraci. |
| Denní SQL záloha | 1.3.1, 1.4.1 | Rozlišit aktuální zálohu (nejvýše 48 hodin), starší zálohu a neznámý stav. Čas posledního zápisu uvést jen u ověřené denní zálohy. Kontrola počáteční a koncové značky není zkouškou obnovy. |
| Poslední běh cronu | 1.3.1, 1.4.1 | Čas běhu do 24 hodin značí aktuální běh, nikoli úspěch jednotlivých úloh. Neznámý čas nezaměňovat za chybu ani za úspěch. Budoucí, relativní či neplatný čas se nezobrazuje jako poslední běh. |

`koraOperationalHealthChecks(false)` nezakládá úložiště. Chybí-li celé úložiště, vrací `storage: fail`; chybí-li jen složka záloh v jinak vyhovujícím úložišti, vrací `storage: ok` a `backup: unknown`. Veřejný endpoint může při první kontrole vytvořit soukromé úložiště. Odpověď neobsahuje cesty, obsah logu ani podrobnosti výjimek.

**Automatizovaný důkaz:** `php build/rc_operational_health_selftest.php` s dočasnými soubory a náhradami připojení a nastavení ověřuje přesný tvar stavů, časy, výpadek databáze, rozdíl mezi čtením a první inicializací, cestu záloh a výběr nejnovější dokončené zálohy. Odkaz na soubor ověří jen tam, kde systém dovolí jeho vytvoření. Test nevolá web ani databázi.

**RC2-450 až RC2-452:** Přehled pro správu nastavení používá sekci s nadpisem Provoz webu, nativní `details/summary` a dvojice názvu a hodnoty v `dl`. Při potížích je panel otevřený. Nevyžaduje JavaScript, nepřebírá fokus a stav neoznamuje jako živý region při každé návštěvě. Odkazy vedou do filtrovaného Audit logu a na ruční porovnání souborů (2.1.1, 2.4.4, 2.4.6, 4.1.2).

`build/rc_admin_operations_selftest.php` ověřuje texty, časová pásma a rozlišení neznámých výsledků. `build/runtime_audit.php` ověřuje sekci správce, nepřítomnost u autora a nativní ovládání, `build/http_integration.php` ověřuje HTML, ochranu před uložením do cache a veřejný JSON.

**Zbývá ověřit v rozhraní:** podle [ručního protokolu](../manual-test-protocol.md) zkontrolovat spojení názvu se stavem a časem při čtení odečítačem, srozumitelnost bez barev a použitelnost při zvětšení. CLI test nedokládá vykreslení přehledu ani chování HTTP klienta.
