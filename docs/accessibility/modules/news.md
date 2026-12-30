# Novinky a plánovaná publikace

Po RC.3 (1.3.1, 2.4.6): administrace a veřejné výstupy používají pro vydanou novinku shodný termín i při zpoždění cronu. Ověření plánů: `build/rc_module_state_selftest.php`, návaznosti: `build/rc_author_public_selftest.php` a `build/rc_feed_selftest.php`. Ručně porovnat přednes data ve výpisu a na detailu.

Dílčí příloha ACR, 26. 12. 2026, RC2-306 až RC2-315. Rozsah: výchozí veřejný výpis a detail, přehled novinek, editor, kopie a návaznost na schválení, import a cron. Nejde o prohlášení shody celého produktu.

| Oblast | Důkaz a hranice ověření |
| --- | --- |
| Struktura a vztahy (1.3.1, 4.1.2) | Hledání má pojmenovanou oblast a skupinu, tlačítka mají text, stav není sdělen pouze barvou. HTTP test kontroluje jednoznačnost cílů popisů v DOM. |
| Účel odkazů a názvy (2.4.4, 2.4.6) | Akce v tabulce rozlišuje titulek konkrétní zprávy. Odkaz na web náleží jen veřejné verzi. Návrat z detailu zachová filtr a stránku; čistá adresa je určená pro sdílení. |
| Oprava chyb (3.3.1, 3.3.2, 3.3.3) | Souhrn s rolí alert, vazby na chybná pole a samostatná rada k oběma hranicím. Při ztrátě cíle lze zachránit text, nikoli nechtěně založit nový záznam. |
| Prevence nechtěné změny | Kopie bez termínů, kontrola vlastníka, zachování schvalování, kontrola termínů při přenosu. Tyto testy samy neprokazují shodu s WCAG. |

## Veřejný výpis a detail

**1.3.1, 2.4.4:** datum a pořadí vydání ve widgetu a profilu autora nečekají na cron. U vadné uložené adresy směřuje odkaz k vlastnímu ID položky. Důkaz: `build/rc_widget_public_selftest.php`, `build/rc_author_public_selftest.php` a `build/rc_feed_selftest.php`.

- **Nadpisy, názvy a vazby (1.3.1, 2.4.2, 2.4.4, 2.4.6, 4.1.2):** Titulek stránky rozlišuje hledaný výraz, autora a další stránky výpisu. Karty odkazují na vlastní nadpis, odkaz „Zobrazit novinku“ zahrnuje titulek. Podpis vede jen na dostupný veřejný profil. Potvrzenému redaktorovi bez profilu může zůstat textový podpis. Nedostupný účet nebrání přečtení publikované zprávy.
- **Hledání a náprava chyb (3.3.1, 3.3.2, 3.3.3):** Pole má popisek a patří do pojmenované skupiny. Chybný nebo příliš dlouhý dotaz má textovou radu spojenou s polem přes `aria-describedby` a stav `aria-invalid`. Neplatný filtr nerozšíří výsledky na celý web. Výpis vysvětluje nedostupnost autora a nabízí zrušení filtru. U platných filtrů lze odstranit každý zvlášť.
- **Orientace a návrat:** Stránkování zachovává autora i dotaz, označuje aktuální stránku a rozlišuje novější a starší zprávy. Návrat z detailu zachová platný kontext, při vyřazení cizího nebo chybného filtru nepřenáší číslo stránky. Náhled je výslovně označený textem, bez tlačítka ke kopírování veřejné adresy.
- **Pravidla obsahu, nikoli samostatná kritéria WCAG:** Veřejná dostupnost respektuje zapnutí modulu, stav, koš a časové hranice publikace. Neplatný slug ani vadný token nezobrazí náhradní detail. Datum plánovaného vydání odpovídá pravidlu cronu i před jeho průchodem. Veřejná adresa detailu ve sdílení a metadatech neobsahuje kontext návratu. Náhled nevkládá do metadat obsah konceptu ani nevytváří strukturovaná data veřejné zprávy.

Izolovaný důkaz: `php build/rc_news_public_selftest.php` spouští oba vstupy s SQLite v paměti, výchozími šablonami a kontrolou DOM, metadat a větví pro přesměrování a nenalezený obsah. Varianta `KORA_RC_STRINGIFY_FETCHES=1` ověřuje také čísla vrácená jako řetězce. Test zachytává volání ochrany náhledu; neověřuje skutečné HTTP hlavičky, sdílený layout, chování schránky ani ohlášení čtečkou.

Automatizace: `build/rc_news_integrity_http.php` přes `build/http_integration.php`, `build/rc_editor_publication_selftest.php`, `build/rc_module_state_selftest.php` a `build/rc_news_transfer_selftest.php`. Redakce odpovídá za nadpisy, odkazy a alternativní popisy vloženého obsahu. Jiné šablony vyžadují vlastní kontrolu.

Otevřené ověření: pořadí fokusu a jeho viditelnost, skutečné ohlášení chyb a názvů akcí, změna měřítka a mobilní šířka. Viz [ruční protokol](../manual-test-protocol.md).
