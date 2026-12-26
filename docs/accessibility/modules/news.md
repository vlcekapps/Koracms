# Novinky a plánovaná publikace

Dílčí příloha ACR, 26. 12. 2026, RC2-306 až RC2-315. Rozsah: výchozí veřejný výpis a detail, přehled novinek, editor, kopie a návaznost na schválení, import a cron. Nejde o prohlášení shody celého produktu.

| Oblast | Důkaz a hranice ověření |
| --- | --- |
| Struktura a vztahy (1.3.1, 4.1.2) | Hledání má pojmenovanou oblast a skupinu, tlačítka mají text, stav není sdělen pouze barvou. HTTP test kontroluje jednoznačnost cílů popisů v DOM. |
| Účel odkazů a názvy (2.4.4, 2.4.6) | Akce v tabulce rozlišuje titulek konkrétní zprávy. Odkaz na web náleží jen veřejné verzi. Návrat z detailu zachová filtr a stránku; čistá adresa je určená pro sdílení. |
| Oprava chyb (3.3.1, 3.3.2, 3.3.3) | Souhrn s rolí alert, vazby na chybná pole a samostatná rada k oběma hranicím. Při ztrátě cíle lze zachránit text, nikoli nechtěně založit nový záznam. |
| Prevence nechtěné změny | Kopie bez termínů, kontrola vlastníka, zachování schvalování, kontrola termínů při přenosu. Tyto testy samy neprokazují shodu s WCAG. |

Automatizace: `build/rc_news_integrity_http.php` přes `build/http_integration.php`, `build/rc_editor_publication_selftest.php`, `build/rc_module_state_selftest.php` a `build/rc_news_transfer_selftest.php`. Redakce odpovídá za nadpisy, odkazy a alternativní popisy vloženého obsahu. Jiné šablony vyžadují vlastní kontrolu.

Otevřené ověření: pořadí fokusu a jeho viditelnost, skutečné ohlášení chyb a názvů akcí, změna měřítka a mobilní šířka. Viz [ruční protokol](../manual-test-protocol.md).
