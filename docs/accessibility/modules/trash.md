# Koš v administraci: Accessibility Conformance Report

Rozsah: přehled, obnova a trvalé smazání v `admin/trash.php` a výběr před hromadným přesunem do Koše ze seznamů používajících `bulkCheckboxJs()`. Cíl: WCAG 2.2 AA.
Jde o dílčí technické posouzení před RC. Ruční ověření s asistivními technologiemi zatím chybí.

## Chování a důkazy

| Kritéria WCAG | Opatření a ověření |
| --- | --- |
| 1.3.1, 1.4.10, 2.1.1 | Tabulka má popisek, záhlaví řádků a sloupců a pojmenovanou oblast dostupnou klávesnicí. Při zvětšení lze posouvat samotnou tabulku. |
| 2.4.4, 2.4.6, 2.5.3, 4.1.2 | Shodné názvy v rámci typu a prázdné názvy se rozliší ID v záhlaví řádku, tlačítkách, popisku potvrzení i dialogu. Pokyn u obnovy odkazuje na tlačítko nadřazeného alba nebo pořadu, jen když je v přehledu. |
| 3.3.1, 3.3.2, 3.3.3, 4.1.3 | Při výpadku části výpisu zazní textové upozornění místo nepravdivého prázdného stavu. Při odmítnutí nepotvrzeného smazání na serveru vede odkaz k příslušnému políčku. Pouze ono má `aria-invalid` a popis chyby vedle popisu dopadů. |
| 3.3.4 | Obnova může vrátit obsah na web. U alba se obsah obnovuje zvlášť, u pořadu zůstanou v Koši samostatně odstraněné epizody. Formulář trvalého výmazu popisuje dopady a vyžaduje `confirm_permanent_delete` před dialogem i na serveru. Obnova stránky a přepočet pořadí tvoří jednu transakci. |

Automatizovaný důkaz: `php build/rc_trash_selftest.php` ověřuje HTML, jedinečnost a cíle odkazů a popisů ARIA, chybějící potvrzení, částečný výpis, závislosti obnovy, pořadí stránek a odkazů, návrat transakce při chybě a rozsah odstranění zámku článku. Používá pouze SQLite v paměti, nikoli skutečné souběžné požadavky ani prohlížeč. Přepínač `--stringify` ověří stejná očekávání i s číselnými hodnotami vrácenými jako řetězce.

## Hromadný výběr před přesunem

- **1.3.1, 2.1.1, 4.1.2:** „Vybrat vše“ ovládá jen dostupné řádky vlastní tabulky patřící formuláři hromadných akcí. Nativní checkbox hlásí částečný výběr pomocí `indeterminate`. Bez dostupných řádků je přepínač vypnutý.
- **4.1.3:** Stav `aria-live="polite"` a dostupnost tlačítek odpovídají výběru v celém formuláři, nikoli jen v poslední tabulce. Hlášení nepřebírá názvy ani identifikátory řádků.
- **3.3.4:** Změna výběru ruší předchozí hromadné potvrzení a stav o tom informuje. Při návratu historií se výběr přepočítá a zruší se i souhlasy s jednotlivým smazáním v řádcích. Datové volby zůstávají zachované. Kontrola potvrzení na serveru zůstává povinná.

Automatizovaný důkaz: `node build/rc_bulk_selection_selftest.js` spouští JavaScript vygenerovaný PHP z `lib/ui.php` v simulovaném DOM bez databáze. Ověřuje dvě tabulky Food, příslušnost k formuláři, vypnuté řádky, mezistav, součet, obnovení výběru, zrušení souhlasů, dialog v Místech a přepínač fotografií v galerii. Událost `pageshow` je simulovaná; test neověřuje skutečnou mezipaměť prohlížeče ani hlasový výstup.

## Zbývající ruční kontrola

1. Klávesnicí a s NVDA ve Firefoxu projít delší Koš se stejnými názvy a nepojmenovanou fotografií. Ověřit přeskočení navigace, viditelný fokus a posun tabulky při zvětšení na 200 a 400 %.
2. Z fotografie přejít na obnovu alba. Po obnově ověřit, že fotografie zůstala v Koši a pokyn k obnově alba zmizel. Obdobně vyzkoušet epizodu a pořad.
3. Na testovacích datech zkusit smazání bez souhlasu, zrušení dialogu i návrat historií. Ověřit oznámení chyby, rozlišení konkrétního řádku a to, že se při návratu nepřebírá starý souhlas.
4. V přehledu Food mezerníkem vybrat všechny jídelní lístky a část nápojových. S čtečkou ověřit stav obou přepínačů a společný počet. Potvrdit přesun, změnit výběr a ověřit oznámení o zrušeném potvrzení bez přesunu fokusu. Po návratu tlačítkem Zpět ověřit stav řádků a nutnost nového souhlasu.
