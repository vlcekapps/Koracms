# Nápověda a podpora v administraci

Dílčí příloha ACR pro `admin/help.php`. Hodnotí obsah nápovědy, nikoli přístupnost GitHubu, cílových dokumentů nebo celé administrace. Stav kritéria 3.2.6 v hlavním ACR se nemění.

## Dopad na uživatele

- **1.3.1, 2.4.6:** sekce mají viditelné nadpisy druhé úrovně, karty rychlé orientace nadpisy třetí úrovně. Postup nahlášení chyby je číslovaný. Bez dostupných agend se nezobrazí ani prázdný seznam, ani jeho nadpis.
- **2.4.4, 3.2.2:** odkazy popisují účel dokumentu a výslovně označují GitHub jako externí cíl. Otevřou se až po aktivaci ve stejné kartě. Nastavení `rel="noopener noreferrer"` a `referrerpolicy="no-referrer"` brání předání adresy administrace. Stránka ukazuje místní verzi a odpovídající značku vydání; při neznámé verzi upozorní na možný rozdíl proti větvi `main`.
- **3.2.6:** společný vstup ve spodní navigaci se nemění. Hledání, profil a pokyny pro soukromé předání kódu požadavku správci jsou dostupné bez přístupu ke GitHubu. Redakční rady a kontrolní seznam vidí také autor se zapnutými Novinkami bez Blogu. Další odkazy vycházejí z oprávnění a stavu příslušných modulů.

## Důkazy a meze

[`php build/rc_admin_help_selftest.php`](../../../build/rc_admin_help_selftest.php) spouští kopii stránky bez místní dokumentace, se zástupným rozvržením, rolemi a moduly. V HTML kontroluje vazby nadpisů, seznamy, pokyny pro hlášení chyby, přesné cíle a popisky odkazů, atributy pro ochranu adresy administrace a volbu stabilního vydání, předběžného vydání nebo větve. Test nepoužívá síť ani databázi. Neověřuje dostupnost vzdálených souborů ani skutečné HTTP hlavičky.

Po zapojení ověřit ve společném rozvržení pořadí Nápověda a podpora, Web, Odhlásit se a odkaz pro přeskočení navigace. S klávesnicí a NVDA projít nadpisy i seznam odkazů jako autor a moderátor. Zkontrolovat viditelný fokus, návrat z dokumentace a zalamování delších popisků při zvětšení. Tyto ruční zkoušky zůstávají otevřené.
