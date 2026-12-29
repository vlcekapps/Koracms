# Rezervace: modulová příloha ACR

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
