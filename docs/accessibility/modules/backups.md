# SQL záloha databáze

Dílčí posouzení WCAG 2.2 A/AA pro administraci, RC2-428. Zahrnuje výběr, potvrzení, hlášení chyby a stažení SQL, nikoli ovládání externího nástroje pro import.

- **1.3.1, 2.4.6, 3.3.2, 4.1.2:** skupina „Záloha databáze“, explicitní popisek a povinné potvrzení. Text rozlišuje data v SQL od médií, souborů a konfigurace. Nápověda u potvrzení popisuje citlivost dat.
- **3.3.1, 3.3.3, 3.3.4:** prázdné potvrzení vrátí souhrn, konkrétní chybu a čerstvý formulář. Chyba vytvoření souboru je samostatná zpráva, nikoli chyba uživatele. Po neúspěchu se žádné potvrzení nepřebírá.
- **4.1.3:** chybová zpráva je svázána s formulářem a má `role="alert"`. Ohlášení při novém načtení stránky je nutné ověřit čtečkou.

**Důkazy:** scénář `database_backup_error_prevention_http` v [HTTP integraci](../../../build/http_integration.php) kontroluje nápovědu, potvrzení, opravu, hlavičky přílohy a záznam o exportu. [Provozní audit](../../../build/runtime_audit.php) kontroluje chybovou větev a izolovaný denní soubor. [Test obnovy](../../../build/rc_backup_mysql_selftest.php) ověřuje data na dočasných tabulkách, opakování a selhání zápisu bez promazání starších záloh.

**Ruční ověření:** [protokol](../manual-test-protocol.md), zejména oprava chyby pouze klávesnicí, NVDA/Firefox, zvětšení 200–400 % a nedostupné dočasné úložiště na testovací instanci. Kontrola značek souboru nezaručuje úplnou obnovitelnost konkrétní instalace.
