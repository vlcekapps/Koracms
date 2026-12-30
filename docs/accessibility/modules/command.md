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

## Změna cíle a dostupnosti

- **2.4.3, 2.4.4, 4.1.2:** Odkaz na médium vede na nadpis editoru vybraného záznamu, akce nahrání na výběr souborů. Hledání i zkratka vycházejí z aktuálních práv, nikoli z uložené adresy nebo názvu. Přejmenování při úspěšném připnutí aktualizuje odkaz i název tlačítka bez přesunu fokusu. Při ztrátě přístupu se neplatné výsledky odstraní a fokus z jejich ovládacích prvků se vrátí do pole.
- **1.3.1, 4.1.3:** Text popisuje plánovanou a ukončenou publikaci, skrytou událost, neaktivní kategorii receptu, aktivitu formuláře a viditelnost média. Blogovou stránku lze upravit i při vypnutém blogu. Dialog hlásí hledání a ukládání; neúplné výsledky odlišuje od nedostupných osobních zkratek. Na samostatné stránce je výpadek jednotlivého cíle oznámen zvlášť, ostatní zkratky zůstanou dostupné.
- **3.3.1, 3.3.3:** Při odmítnutí dotazu se zpráva serveru přiřadí poli přes `aria-describedby` a pole dostane `aria-invalid` do další úpravy. Zavření vyčistí dotaz i výsledky. Pozdní odpověď z minulého otevření nepřečte v novém dialogu starý název.

## Automatické důkazy

- `php build/rc_admin_command_selftest.php` (PHP 8.3, PDO SQLite a Node.js): registr s náhradou PDO a dotazy nad SQLite pouze v paměti. Testuje změnu autora a členství v týmu, vypnutí a obnovení modulu, koš, stavy a cíle, výpadky tabulek i neukládání názvu soukromého média při připnutí. Simulovaný DOM ověřuje také vyřazení neplatných odkazů a hlášení nedostupných zkratek.
- `node build/rc_command_selftest.js`: návrat fokusu, změna názvu, nedostupný cíl, chyba dotazu, opětovné otevření při ukládání, ignorování starších odpovědí, ochrana rozpracovaného textu a rotace CSRF při obnově zámku.
- Navazující společné HTTP scénáře `admin_command_center_http` a `admin_command_blog_team_http` pokrývají skutečnou relaci, zápis a rozsah přístupu k článkům. Izolovaný test je nenahrazuje.

## Ruční kontrola k opakování

1. S NVDA a klávesnicí otevřít paletu tlačítkem i zkratkou. Ověřit cyklus Tab v obou směrech, Enter, Escape a návrat při otevření z těla stránky. V editoru a jiném modálním dialogu zkratku nepřebírat.
2. Najít dva stejně nazvané záznamy. V seznamu odkazů i tlačítek rozlišit typ a číslo, připnout jeden záznam, při pomalé odpovědi změnit dotaz a ověřit čtení potvrzení i nového počtu bez přesunu fokusu.
3. Ověřit prázdné a neúplné výsledky, chybu spojení, viditelnost fokusu při 400% zvětšení a hledání s připnutím i bez JavaScriptu. U moderátora a správce rezervací porovnat dostupnost zkratek před vypnutím a po zapnutí příslušného modulu.
4. V jiné relaci změnit oprávnění nebo přesunout výsledek do koše, poté zkusit připnutí. Ověřit hlášení a fokus v poli. U soukromého média zkontrolovat slovní stav a přechod přímo na nadpis úprav. Testy nenahrazují kontrolu skutečné řeči ani přesunu na fragment v prohlížeči.
