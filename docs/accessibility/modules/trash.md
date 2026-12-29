# Koš v administraci: Accessibility Conformance Report

Rozsah: přehled, obnova a trvalé smazání v `admin/trash.php`. Cíl: WCAG 2.2 AA.
Jde o dílčí technické posouzení před RC. Ruční ověření s asistivními technologiemi zatím chybí.

## Chování a důkazy

| Kritéria WCAG | Opatření a ověření |
| --- | --- |
| 1.3.1, 1.4.10, 2.1.1 | Tabulka má popisek, záhlaví řádků a sloupců a pojmenovanou oblast dostupnou klávesnicí. Při zvětšení lze posouvat samotnou tabulku. |
| 2.4.4, 2.4.6, 2.5.3, 4.1.2 | Shodné názvy v rámci typu a prázdné názvy se rozliší ID v záhlaví řádku, tlačítkách, popisku potvrzení i dialogu. Pokyn u obnovy odkazuje na tlačítko nadřazeného alba nebo pořadu, jen když je v přehledu. |
| 3.3.1, 3.3.2, 3.3.3, 4.1.3 | Při výpadku části výpisu zazní textové upozornění místo nepravdivého prázdného stavu. Při odmítnutí nepotvrzeného smazání na serveru vede odkaz k příslušnému políčku. Pouze ono má `aria-invalid` a popis chyby vedle popisu dopadů. |
| 3.3.4 | Obnova může vrátit obsah na web. U alba se obsah obnovuje zvlášť, u pořadu zůstanou v Koši samostatně odstraněné epizody. Formulář trvalého výmazu popisuje dopady a vyžaduje `confirm_permanent_delete` před dialogem i na serveru. Obnova stránky a přepočet pořadí tvoří jednu transakci. |

Automatizovaný důkaz: `php build/rc_trash_selftest.php` ověřuje HTML, jedinečnost a cíle odkazů a popisů ARIA, chybějící potvrzení, částečný výpis, závislosti obnovy, pořadí stránek a odkazů, návrat transakce při chybě a rozsah odstranění zámku článku. Používá pouze SQLite v paměti, nikoli skutečné souběžné požadavky ani prohlížeč. Přepínač `--stringify` ověří stejná očekávání i s číselnými hodnotami vrácenými jako řetězce.

## Zbývající ruční kontrola

1. Klávesnicí a s NVDA ve Firefoxu projít delší Koš se stejnými názvy a nepojmenovanou fotografií. Ověřit přeskočení navigace, viditelný fokus a posun tabulky při zvětšení na 200 a 400 %.
2. Z fotografie přejít na obnovu alba. Po obnově ověřit, že fotografie zůstala v Koši a pokyn k obnově alba zmizel. Obdobně vyzkoušet epizodu a pořad.
3. Na testovacích datech zkusit smazání bez souhlasu, zrušení dialogu i návrat historií. Ověřit oznámení chyby, rozlišení konkrétního řádku a to, že se při návratu nepřebírá starý souhlas.
