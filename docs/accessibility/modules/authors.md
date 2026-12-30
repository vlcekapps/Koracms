# Veřejné profily a přehled autorů

Po RC.3 (1.3.1, 2.4.4): nejnovější příspěvek a řazení článků a novinek používají čas vydání i mezi dosažením termínu a během cronu. Důkaz: `build/rc_author_public_selftest.php`. Ručně porovnat datum u autora a na detailu.

Dílčí příloha ACR pro výchozí šablonu Kora CMS, WCAG 2.2 A/AA. Rozsah: přehled `/authors/`, profil `/author/slug`, jeho filtry, stránkování a odkazy na publikovaný obsah. Nejde o potvrzení plné shody.

| Oblast | Chování a hranice ověření |
| --- | --- |
| Struktura a názvy (1.3.1, 2.4.6, 4.1.2) | Karty mají vazbu na nadpis. Filtr i stránkování jsou pojmenované navigace. Je-li filtr dostupný, jediná volba v něm má `aria-current="page"`. Viditelný text „vybráno“ doplňuje barvu (1.4.1), u čtečky jej nahrazuje stav odkazu. |
| Účel odkazů (2.4.4, 2.5.3) | Viditelný název akce doplňuje text pro čtečku se jménem autora nebo titulkem. „Články autora“ vede na profil s články ze všech blogů, „Novinky autora“ na filtrovaný seznam novinek. Profil nabízí návrat „Všichni autoři“ a u viditelného blogu uvádí jeho jméno. |
| Orientace (2.4.2, 2.4.3) | Titulek rozlišuje vybraný typ a další stránky. Filtr začíná na první stránce, stránkování zachovává typ. Oba míří na nadpis „Obsah autora“ s `tabindex="-1"`, který není další běžnou tabulační zastávkou. Odkazy na detail novinky předávají pro návrat do novinek autora jeho slug. Číslo stránky předávají pouze u filtru „Novinky“ nebo při vypnutém blogu, protože smíšený výpis má jiné pořadí položek. |
| Chybné a prázdné výpisy | Neznámý, vícenásobný nebo vypnutý filtr otevře první stránku „Vše“. Neplatné číslo stránky vrátí začátek zvoleného výpisu, příliš vysoké platné číslo jeho poslední stránku. Platný filtr bez výsledků zůstává vybraný a stránkování nahradí vysvětlení. Výpis obsahuje nejvýše 100 položek na stránku. |
| Dostupnost údajů | Přehled a detail vyžadují potvrzený redakční účet se zapnutým veřejným profilem a použitelnou veřejnou adresou. Neznámá role ani vadný slug nezpřístupní profil; nedostupný profil vrací 404. Vypnuté moduly se nenabízejí ani nezapočítávají. Při vypnutí obou zůstává profil dostupný bez položek a filtrů. Skrytí blogu v navigaci samo o sobě nestahuje publikované články. Toto nejsou samostatná kritéria WCAG. |

**Izolovaný důkaz:** `php build/rc_author_public_selftest.php` spouští oba vstupy bez inicializace CMS, s daty v paměti SQLite a s výchozími šablonami. Kontroluje i kombinace vypnutých modulů, časové hranice zveřejnění, neveřejné účty, větev 404, počty, prázdné stavy, cíle odkazů, vazby na nadpisy a stránkování. Pro číselné hodnoty načtené jako řetězce použijte `KORA_RC_STRINGIFY_FETCHES=1`. Test ověřuje parametry předané detailu novinky, nikoli průchod přes HTTP.

**Automatizovaný důkaz:** `build/rc_authors_http.php` rozšiřuje scénář `author_content_hub_http` v `build/http_integration.php`; kontrola zahrnuje i odkaz v mapě webu a skrytí nepotvrzeného profilu bez znepřístupnění článku nebo novinky. Kontroluje cíle a názvy odkazů, vazby na nadpisy, aktuální filtr, oddělení typů obsahu, účet s rolí `public` a chybné parametry. Samotná kontrola DOM neprokazuje přesun fokusu ani ohlášení čtečkou.

**Zbývá ručně:** v NVDA a Firefoxu projít přeskočení navigace, seznam odkazů dvou autorů, výběr typu, další stránku a návrat na přehled. Ověřit ohlášení vybrané volby a čísla stránky, viditelný nezakrytý fokus a zalomení dlouhých jmen při zvětšení 200–400 %. Prověřit i prázdný výpis a vypnutý modul. Za nadpisy, alternativy a odkazy ve vloženém medailonku odpovídá redakce. Viz [ruční protokol](../manual-test-protocol.md).
