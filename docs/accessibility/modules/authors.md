# Veřejné profily a přehled autorů

Dílčí příloha ACR pro výchozí šablonu Kora CMS, WCAG 2.2 A/AA. Rozsah: přehled `/authors/`, profil `/author/slug`, jeho filtry, stránkování a odkazy na publikovaný obsah. Nejde o potvrzení plné shody.

| Oblast | Chování a hranice ověření |
| --- | --- |
| Struktura a názvy (1.3.1, 2.4.6, 4.1.2) | Karty mají vazbu na nadpis. Filtr i stránkování jsou pojmenované navigace. Je-li filtr dostupný, jediná volba v něm má `aria-current="page"`. Viditelný text „vybráno“ doplňuje barvu (1.4.1), u čtečky jej nahrazuje stav odkazu. |
| Účel odkazů (2.4.4, 2.5.3) | Viditelný název akce doplňuje text pro čtečku se jménem autora nebo titulkem. Články vedou na všechny blogy daného autora, novinky na jeho filtrovaný výpis. Navigační odkaz na blog uvádí jeho jméno. |
| Orientace (2.4.2, 2.4.3) | Titulek rozlišuje vybraný typ a další stránky. Filtr začíná na první stránce, stránkování zachovává typ. Oba míří na nadpis „Obsah autora“ s `tabindex="-1"`, který není další běžnou tabulační zastávkou. |
| Dostupnost údajů | Přehled a detail vyžadují potvrzený redakční účet se zapnutým veřejným profilem a použitelným slugem. Nedostupný profil vrací 404. Vypnutý modul se nenabízí; starý filtr přejde na „Vše“. Skrytí blogu v navigaci samo o sobě nestahuje publikované články. Toto nejsou samostatná kritéria WCAG. |

**Automatizovaný důkaz:** `build/rc_authors_http.php` rozšiřuje scénář `author_content_hub_http` v `build/http_integration.php`; kontrola zahrnuje i odkaz v mapě webu a skrytí nepotvrzeného profilu bez znepřístupnění článku nebo novinky. Kontroluje cíle a názvy odkazů, vazby na nadpisy, aktuální filtr, oddělení typů obsahu, účet s rolí `public` a chybné parametry. Samotná kontrola DOM neprokazuje přesun fokusu ani ohlášení čtečkou.

**Zbývá ručně:** v NVDA a Firefoxu projít přeskočení navigace, seznam odkazů dvou autorů, výběr typu, další stránku a návrat na přehled. Ověřit ohlášení vybrané volby a čísla stránky, viditelný nezakrytý fokus a zalomení dlouhých jmen při zvětšení 200–400 %. Prověřit i prázdný výpis a vypnutý modul. Za nadpisy, alternativy a odkazy ve vloženém medailonku odpovídá redakce. Viz [ruční protokol](../manual-test-protocol.md).
