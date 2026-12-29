# Odmítnuté požadavky a chyby serveru

RC2-455 až RC2-457: sdílená odpověď jádra. [Nenalezená stránka](public-not-found.md), [příkazová paleta](command.md) a [nápověda](admin-help.md) mají samostatné scénáře. Nejde o tvrzení, že každý modul používá stejnou chybovou stránku.

| Kritéria WCAG 2.2 | Co ověřujeme | Automatický důkaz |
| --- | --- | --- |
| 1.3.1, 1.4.1, 2.4.2, 2.4.6, 3.1.1 | Samostatná česká stránka obsahuje titulek, jeden hlavní nadpis, slovní důvod a další krok i bez barvy. Kód podpory má textový popisek. | `build/http_test_helpers_selftest.php`: skutečná odpověď 500 při zapnutém výpisu chyb, bez citlivého textu. `build/http_integration.php`: odmítnutý formulář a limit pokusů. |
| 2.1.1, 2.4.1, 2.4.4, 2.4.7 | Odkaz na začátku vede do hlavního obsahu. Bez skriptu funguje i návrat na úvod nebo do administrace. | `build/unit_tests.php`, `build/runtime_audit.php`: pevný cíl, escapování, fokus a zalamování. |
| 3.3.1, 3.3.3 | Při chybném tokenu má uživatel před obnovením stránky možnost zkopírovat obsah, pokud ho prohlížeč zachoval. Při omezení je zbývající čas uveden v sekundách bez odpočítávání. | `build/rc_rate_limit_db_selftest.php`: zbývající čas v obou verzích schématu. HTTP test porovnává hlášení s hlavičkou `Retry-After`. |
| 4.1.3 | Volání editoru na pozadí nedostávají HTML přihlášení. Paleta hlásí vypršení relace ve stavové oblasti bez přesunu fokusu. | HTTP testy chyb 401/403/405 a `build/rc_admin_command_selftest.php` se simulovaným DOM. Samotné JSON není uživatelské oznámení. |

**Meze:** chyba po zahájení přenosu nemůže bezpečně nahradit odeslané bajty; aplikace do nich nepřidává HTML. Nepotvrzujeme automatické obnovení dat po vypršení relace. [Ručně](../manual-test-protocol.md) zbývá ověřit čtení NVDA, kontrast, fokus, zvětšení 200–400 % a šířku 320 CSS pixelů, včetně dlouhého identifikátoru. Stav shody se nemění.
