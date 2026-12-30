# Tabulky v administraci a veřejných rezervacích

Dílčí příloha ACR po RC.3 pro výchozí šablonu. Nezahrnuje tabulky vložené autorem do editoru, cizí šablony ani exportované dokumenty.

| WCAG 2.2 | Co ověřujeme | Důkaz a hranice |
|---|---|---|
| 1.3.1, 4.1.2 | Nativní tabulka zůstává tabulkou. Viditelná administrační tabulka má oblast pojmenovanou popiskem nebo nadpisem. V rezervacích je uvnitř již pojmenované sekce skupina. | `node build/rc_tables_selftest.js` kontroluje šablony, odkazy na názvy a zdrojové výrazy opakovaných ID. Při auditu 94 viditelných tabulek, z toho 62 doplněných. Pět alternativ grafů ve statistikách je přístupných ve čtecím režimu, nikoli novými zastávkami Tab. |
| 1.4.10, 2.1.1 | Dvourozměrné tabulky se posouvají ve vlastní oblasti. Při zúžení nevznikne vodorovný posuv celé stránky. | `node build/rc_tables_selftest.js --browser` v Chromu s Playwrightem bez sítě: vzorová administrační tabulka a skutečné šablony kalendáře, účtu a storna s testovacími údaji. Na šířkách 320, 375, 720 a 1280 CSS px po opravě odpovídala šířka dokumentu oknu. Před opravou při 375 px měřil kalendářový dokument 611 px a stránka storna s dlouhým názvem prostoru 627 px. |
| 2.4.3, 2.4.7, 2.4.11 | Bez skriptu je oblast dosažitelná přes Tab. Když se celá tabulka vejde, skript odstraní jen zastávku obalu. Obrys fokusu je posunutý dovnitř. | V Chromu ověřen Tab, Shift+Tab, posun šipkou a změna pořadí při rozšíření a opětovném zúžení okna. Test kontroluje přítomnost obrysu, ne jeho skutečnou viditelnost. Tu a poslech hlášení je třeba ověřit ručně. |

## Ruční průchod

1. V přehledu článků, statistikách a u dvou skupin ingrediencí zkontrolovat názvy oblastí a čtení záhlaví. U dvou skupin se stejným názvem ověřit samostatné cíle popisků.
2. Na šířce 320 px a při zvětšení 200–400 % projít Tab a Shift+Tab od předchozího prvku přes tabulku až za ni. Zkusit šipky, přechod na poslední akci, vypnutý JavaScript a režim vynucených barev.
3. V NVDA s Firefoxem projít dny, otevřít sousední měsíc a vrátit se k výběru dne. V účtu ověřit vazbu prostoru na datum a storno. Kontrolu neopírat pouze o počet nalezených oblastí.

Výsledek těchto ručních scénářů není odvozen z automatických testů ani z dřívější obecné zpětné vazby. Celkový stav shody se nemění.
