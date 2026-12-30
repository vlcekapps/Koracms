# Rezervace: modulová příloha ACR

## Dlouhý seznam v administraci po RC.3

**1.3.1, 2.1.1, 2.4.4:** společná navigace „Stránkování rezervací“ má nadpis, aktuální stranu s celkovým počtem a popsané odkazy bez dlouhé řady tabulátorových zastávek. `build/rc_reservations_audit_selftest.php` ověřuje cíle ARIA, stránku 7 ze 14, oba směry pohybu, poslední stránku a přenos filtru s ampersandem. Ručně s NVDA zkontrolovat seznam odkazů a přechod zpět z detailu na vybranou stranu.

## Kalendář, přehled účtu a storno po RC.3

- **1.3.1, 1.4.10, 2.1.1, 2.4.7:** otevírací doba, kalendář, přehledy účtu a detail při stornu mají [pojmenované posuvné skupiny](tables.md). Název prostoru je záhlavím řádku i u odstraněného zdroje, kde není odkaz. Kalendář zachovává sedm sloupců; skrytá data dnů neposouvají šířku dokumentu.
- **2.4.3, 2.4.4:** odkazy obsahují měsíc a rok, vedou na nadpis s `tabindex="-1"` a nevznikají za koncem podporovaného období. Při přechodu z prosince do ledna ověřit čtení roku a návaznost Tab.
- **4.1.3:** hlášení po vytvoření nebo zrušení rezervace patří pouze k odpovídajícímu návratu. HEAD je nespotřebuje, samotný parametr adresy nevytvoří falešný úspěch ani nezmění úspěšné vytvoření na chybu. Ručně ověřit oznámení jednou a rozdíl mezi uložením a upozorněním na nedoručený e-mail.
- Důkazy: `build/rc_tables_selftest.js`, `build/rc_reservations_audit_selftest.php`, `build/rc_reservations_audit_http.php`. Zkouška s odečítačem pro tyto změny zůstává otevřená.

## Termíny, připomínky a smazání zdroje (RC2-477, RC2-479 až RC2-482)

RC2-482: potvrzení storna je povinné i bez JavaScriptu. V účtu odlišuje legenda, popisek i tlačítko zdroj, den a čas. Server váže chybu na nezaškrtnutou volbu. Stavové hlášení odlišuje výsledek uložení od výsledku odesílání pošty; samotná URL úspěch nepotvrdí. `rc_reservations_audit_selftest.php` vykresluje oba formuláře, odmítá chybné potvrzení i CSRF a simuluje nedostupnou poštu. `rc_reservations_selftest.php` ověřuje návrat stavu při chybě historie. Zbývá ruční kontrola obou cest s NVDA.

| WCAG 2.2 | Kontrolované chování | Automatický podklad |
|---|---|---|
| 1.3.1, 2.4.4, 2.5.3, 4.1.2 | Název stažení začíná viditelným „Stáhnout do kalendáře (ICS)“ a rozlišuje zdroj, den a hodiny. Obsah souboru zachovává češtinu i při zalomení. | `rc_calendar_export_selftest.php`, HTTP GET/HEAD |
| 1.3.1, 1.4.1, 2.4.6 | Dnešní již ukončený termín patří do historie. Odstraněný zdroj není odkaz. Tabulky správy mají popisky, posuvné oblasti název a fokus, výsledek připomínky je textový. | `rc_reservations_audit_selftest.php`, `runtime_audit.php` |
| 3.3.1, 3.3.3, 4.1.3 | Opačný rozsah dat vrací popsanou chybu u pole, odkaz k opravě a žádnou matoucí sadu výsledků. Další stránka zachová výběr. | `rc_reservations_audit_http.php` |
| 3.3.4, 4.1.2 | Aktuální dopad smazání, vlastní potvrzení a nová kontrola při změně rezervace. Neplatný přechod nebo neúplný zápis nezmění historii ani nevyvolá e-mail. | `http_integration.php`, `rc_reservations_audit_selftest.php`, `rc_restore_mysql_selftest.php --isolated` |

Jde o dílčí důkazy. Oznámení chyb s NVDA, navigaci v posuvných tabulkách, import do kalendáře a reálné doručení je nutné ověřit [ručně](../manual-test-protocol.md).

RC2-454: na [přehledu](operational-health.md) je přeskočení připomínek kvůli neúplnému schématu zapnutých Rezervací odlišeno od běhu bez splatných připomínek. Záznam cronu nabízí další postup textem, bez údajů zákazníků (1.4.1). Test: `build/rc_restore_mysql_selftest.php --isolated` porovnává zapnutý a vypnutý modul.

## Oddělení testovacích připomínek (RC2-441)

HTTP test spouští připomínku pouze pro ID vlastní zkušební rezervace a po testu vrací předchozí režim doručování. Ostatní rezervace nesmějí být testem označeny jako obeslané. Běžný cron nadále zpracovává všechny způsobilé rezervace. Nejde o změnu formuláře ani důkaz doručení: provozovatel má před vydáním ověřit skutečnou poštu v testovací schránce. Důkazy: `build/http_integration.php`, `build/rc_module_state_selftest.php`, `build/rc_reservation_reminder_mysql_selftest.php`.

Rozsah RC2-340 až RC2-351: veřejný kalendář zdroje, rezervování termínu hostem i přihlášeným zákazníkem, správa rozvrhu a jeho přenos mezi instalacemi. Dílčí posouzení WCAG 2.2 A/AA, nikoli potvrzení úplné shody.

## Pozorovatelné chování

- Kalendář rozlišuje stav dne textem, ne pouze barvou. Dostupný den má odkaz s datem a stavem. Návrat z výběru dne zachovává měsíc i cíl u nadpisu kalendáře (1.3.1, 1.4.1, 2.4.4).
- U volného rozsahu mají obě pole popis se souvislými volnými intervaly. Obsazený konec z odmítnutého požadavku je označen jako nedostupný. Chybný počet osob a poznámka mají textové chyby u pole (3.3.1, 3.3.2, 3.3.3, 4.1.2).
- Generování časů je doplňující. Po odebrání řádku má fokus přejít na sousední řádek nebo ovládání pro přidání. Změny oznamuje stavový region (2.1.1, 2.4.3, 4.1.3).
- Server odmítne neúplný rozvrh. Při běžné chybě zachová údaje pro opravu bez obnovy CSRF. Chybný číselný limit má popis u konkrétního pole, desetinné hodnoty se nezaokrouhlují (3.3.1, 3.3.3). Import na existující zdroj nenavěsí přenesené termíny ani blokace (3.3.4, 3.3.7).

## Důkazy a omezení

- `build/rc_reservations_selftest.php`: předstih, změna času, volná část dne, časové hranice a souběhy.
- `build/rc_reservations_audit_selftest.php`: skutečné uložení na izolovaném schématu, chybové stavy a zachování dat.
- `build/rc_reservations_audit_http.php` v HTTP sadě: odkazy v kalendáři, popisy výběrů, obnova administrátorského formuláře a platné cíle ARIA.
- `build/rc_reservation_transfer_selftest.php`: remapování, opakovaný přenos a odmítnutí neplatného rozvrhu.
- `build/rc_reservation_schedule_selftest.js`: skript editoru se simulovanými prvky ověřuje doplnění bez duplicit, mezní počet polí i návrat fokusu po odebrání času.
- `build/runtime_audit.php`: přítomnost sdílených kontrol a obsluhy fokusu. Statická kontrola nedokládá chování čtečky.
- [Ruční protokol](../manual-test-protocol.md): NVDA/Firefox, klávesnice, zoom, mobilní šířka a dynamické řádky čekají na ověření. Srozumitelnost vlastních názvů, popisů a pokynů je odpovědností správce.
