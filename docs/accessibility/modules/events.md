# Události a vazby na Místa

Modulová příloha ACR, 26. 12. 2026, RC2-262 až RC2-273. Rozsah: editor události, správa typů, veřejný detail, odkazy na stažení ICS ve výchozí šabloně, obsah exportu a souhrn JSON importu. Nejde o prohlášení o shodě celého kalendáře.

| WCAG 2.2 | Co kontrolujeme | Důkaz a hranice |
|---|---|---|
| 2.4.4, 2.5.3, 4.1.2 | Výpis i detail uvádějí stažení ICS. Název odkazu začíná viditelným textem a obsahuje název akce, datum a čas. Stejnojmenné termíny lze rozlišit i mimo kartu. | `build/rc_calendar_export_selftest.php`: DOM obou šablon, URL podle slugu i ID, chybějící odkaz při neplatném termínu. Ručně ověřit seznam odkazů ve čtečce a průchod klávesnicí. |
| 1.3.1, 2.4.4 | Textový export zachovává české znaky, veřejné místo, upřesnění a poznámku k přístupnosti. Neplatný termín nesmí vést ke stažení chybné události. | `build/rc_calendar_export_selftest.php`: rozbalení řádků UTF-8, neveřejné místo, UTC, opakované stažení a chybové větve GET/HEAD s náhradou databáze a hlaviček. Ručně ověřit import a přečtení času, místa a poznámky v kalendářové aplikaci. |
| 3.3.2, 3.3.4, 4.1.2 | RC2-273: výslovná volba Bez přiřazeného typu a zachování jejího stavu. | Testy editoru a přenosu kontrolují prázdnou vazbu i vybranou volbu po opětovném otevření. Ručně ověřit čtení volby a nápovědy. |
| 1.3.1, 3.3.2, 4.1.2 | Pole Typ akce má viditelný popisek a dvě různé hodnoty i při existenci typu se slugem `all`. | `build/rc_event_transfer_selftest.php` ověřuje popisek a vybranou volbu ve výchozí šabloně i filtrování v databázi. |
| 1.3.1, 3.3.1, 3.3.3, 3.3.7 | Stejné či obrácené časy zveřejnění: opravitelný formulář, dvě označená pole, zachované hodnoty a popisy. | `build/rc_event_integrity_selftest.php`, scénář `publication-and-disabled-places`: DOM a uložení s oběma režimy PDO. Zbývá poslech chyb. |
| 2.4.4, 2.4.6, 4.1.2 | Veřejný odkaz jen na dostupný typ; v tabulce rozlišit jednotlivé akce podle typu. Nápověda u výběru nepřepíše odkaz na správu. | `build/http_integration.php`, `build/runtime_audit.php`, revize výstupu editoru. Změnu výběru a pořadí fokusu ověřit v prohlížeči. |
| 3.3.2, 3.3.4 | Upozornění na skrytí při uložení bez schválení, kontrola vazeb v koši i mimo koš a nové potvrzení po změně. | HTTP test změny ze dvou karet a změny dopadu smazání, testy editoru včetně zachování místa a plánu. Ověřit srozumitelnost nového potvrzení. |
| 3.3.2, 4.1.3 | Souhrn importu odlišuje koncepty ke kontrole od nepřenesených vazeb. | `build/rc_event_transfer_selftest.php` ověřuje data a přítomnost upozornění, nikoli oznámení čtečkou. |

CMS zajišťuje strukturu a popisy ovládání; autor odpovídá za texty akcí, popis místa a dostupnost externí registrace. Pro vlastní šablonu je nutná kontrola jejího HTML, kontrastu a přetékání. Ruční kontroly v [protokolu](../manual-test-protocol.md#události-rc2-262-až-rc2-273) zatím nejsou potvrzené. Stav hlavního ACR se tímto nemění.
