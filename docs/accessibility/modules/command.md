# Command centrum a osobní zkratky

Modulová příloha k WCAG 2.2 AA / ACR Kora CMS. Rozsah: dialog v administraci,
stránka `admin/command.php`, vyhledávání a osobní zkratky. Hodnocení se vztahuje
na tyto scénáře, nemění celkový stav kritérií v hlavním ACR.

| Kritérium | Stav | Chování a omezení |
| --- | --- | --- |
| 1.3.1, 2.4.4, 2.5.3, 4.1.2 | Partially Supports | Odkazy na obsah v paletě a na stránce hledání rozliší i stejné názvy typem a číslem záznamu. Název tlačítka začíná viditelnou akcí a uvádí cíl. Stejné označení používá přehled administrace u odkazu i odepnutí. |
| 2.1.1, 2.1.2, 2.4.3 | Partially Supports | Ctrl+K nebo Cmd+K mimo psaní, bez Alt či Shift, nezasahuje do jiného modálního dialogu. Tab a Shift+Tab obíhají prvky, Escape vrací fokus původnímu prvku nebo tlačítku Paleta. Enter odesílá aktuální dotaz na samostatnou stránku. Nutná kontrola v prohlížeči. |
| 3.2.2, 3.3.1, 3.3.3, 4.1.3 | Partially Supports | Živá oblast rozlišuje počet, prázdný výsledek, dílčí výpadek a výpadek s pokynem pro Enter. Při vypršení přihlášení místo něj doporučí Escape a přihlášení v jiné kartě, při chybě oprávnění vysvětlí důvod. Simulace v `build/rc_admin_command_selftest.php` ověřuje zprávu i fokus pro 401, 403 a 500. Varování není položkou seznamu a zůstane i po změně zkratky. Změna dotazu během ukládání zachová zprávu s původním cílem. Pokud už byla zkratka odepnuta jinde, nabídne se připnutí. Skutečné čtení NVDA není ověřeno automaticky. |
| 3.3.4 | Partially Supports | Zkratky jsou vratné a vázané na přihlášený účet. Bez osobního ID či úložiště se nenabízí neproveditelná akce. Odebrání oprávnění nebo vypnutí modulu skryje zkratku bez mazání. Změny probíhají přes POST s kontrolou CSRF a cíle na serveru. |

## Automatické důkazy

- `php build/rc_admin_command_selftest.php` (PHP 8.3 a Node.js): skutečné funkce registru a vyhledávání s náhradou PDO, oprávnění a modulů; simulovaný DOM spouští produkční skript včetně souběhu hledání a ukládání. Nepřipojuje se k DB.
- `node build/rc_command_selftest.js`: návrat fokusu, ignorování starších odpovědí, ochrana rozpracovaného textu a rotace CSRF při obnově zámku.
- Navazující společné HTTP scénáře `admin_command_center_http` a `admin_command_blog_team_http` pokrývají skutečnou relaci, zápis a rozsah přístupu k článkům. Izolovaný test je nenahrazuje.

## Ruční kontrola k opakování

1. S NVDA a klávesnicí otevřít paletu tlačítkem i zkratkou. Ověřit cyklus Tab v obou směrech, Enter, Escape a návrat při otevření z těla stránky. V editoru a jiném modálním dialogu zkratku nepřebírat.
2. Najít dva stejně nazvané záznamy. V seznamu odkazů i tlačítek rozlišit typ a číslo, připnout jeden záznam, při pomalé odpovědi změnit dotaz a ověřit čtení potvrzení i nového počtu bez přesunu fokusu.
3. Ověřit prázdné a neúplné výsledky, chybu spojení, viditelnost fokusu při 400% zvětšení a hledání s připnutím i bez JavaScriptu. U moderátora a správce rezervací porovnat dostupnost zkratek před vypnutím a po zapnutí příslušného modulu.
