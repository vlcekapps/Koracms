# Kontrola aktualizací v administraci

## Shoda s migrací (RC2-473)

Nabídka nové verze a stav databáze jsou odlišná sdělení. Stejné porovnání verzí rozlišuje číslované kandidáty a stabilní vydání. Chybějící VERSION není údaj o dostupné aktualizaci. WCAG 1.3.1 a 3.3.2: ověřit čtení verze souborů a databáze v pojmenovaném bloku. Důkazy: `build/rc_admin_updates_selftest.php` a `build/rc_migration_selftest.php`.

Dílčí příloha ACR pro informační panel přehledu a `lib/admin_updates.php`. Popisuje podmínky zapojení do `admin/index.php`, nikoli ověření celé administrace.

## Dopad na přístupnost

- **1.3.1, 1.4.1, 2.4.6:** pouze superadminovi zobrazit při neprázdném výsledku `adminAvailableUpdate()` sekci s `aria-labelledby="update-heading"` a odpovídajícím nadpisem druhé úrovně „Dostupná aktualizace“. Novou a nainstalovanou verzi rozlišit slovy a obě hodnoty vypsat přes `h()`. Barva panelu není jediným zdrojem informace.
- **2.1.1, 2.4.3, 3.2.1:** panel je pouze text. Nepřidává tlačítko instalace, další zastávku tabulátoru, přesun fokusu ani automatické obnovení stránky. Zachovat společný odkaz pro přeskočení navigace a viditelný fokus.
- **4.1.3:** výsledek je součástí načteného dokumentu, nikoli dodatečnou změnou DOM. Nepoužívat živé hlášení. Při `null` nevykreslovat ani prázdnou sekci, ani ujištění, že systém je aktuální. Výsledek nemusí být dostupný.

## Provozní meze

Přehled čte jen soukromou cache. Nový výsledek se může objevit při další návštěvě. Obnova po uvolnění relace používá neblokující zámek a před dotazem rezervuje 24 hodin i pro případ chyby. Bez vhodného úložiště nebo cURL se dotaz neodešle. Na serverech s funkcí pro dokončení odpovědi FastCGI nebo LiteSpeed kontrola následuje až po jejím odeslání. Jinde může server odpověď zadržet do konce požadavku; cURL má nastavený limit připojení 600 ms a celkový limit 1 200 ms.

## Důkazy a zbývající kontroly

[`php build/rc_admin_updates_selftest.php`](../../../build/rc_admin_updates_selftest.php) bez sítě a databáze ověřuje podmínky zobrazení, přechod z RC na stabilní vydání, neplatná data, selhání API, odložení kontroly, obsazený zámek, souběh naplánovaných obnov a hranici 24 hodin. Používá dočasnou složku, náhradu kontroly umístění a simulované odpovědi. Neověřuje konkrétní server, skutečnou latenci ani HTML přehledu.

Runtime audit ověřuje vazbu nadpisu na panel v šabloně. Ručně ověřit na lokálních datech, že pouze superadmin s novější ověřenou verzí dostane právě jeden pojmenovaný panel. Se čtečkou přejít na jeho nadpis, přečíst obě verze a zkontrolovat pořadí fokusu a kontrast. Bez výsledku nesmí zůstat prázdný nadpis ani neplatný odkaz ARIA. Tyto kontroly nejsou součástí izolovaného testu.
