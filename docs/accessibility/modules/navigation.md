# Hlavní navigace a nabídky blogů

Rozsah RC2-214 až RC2-219: veřejná hlavní navigace, přehled statických stránek, Navigace webu a Pořadí stránek blogu. Posuzuje se výstup Kora CMS, nikoli kvalita názvů, které vyplní správce, ani přístupnost cílových webů.

## Dílčí důkazy WCAG 2.2 A/AA

| Kritérium | Co kontrolujeme | Automatický důkaz |
|---|---|---|
| 1.3.1, 2.4.4, 3.2.3 | Pojmenovaná navigace, jednotné pořadí, název a cíl blogu i při jediném blogu, názvy odkazů u jednotlivých položek. | `build/unit_tests.php` ověřuje starší pořadí a doplnění položek. `build/rc_navigation_http.php` porovnává uložené pořadí s veřejným výpisem. `build/runtime_audit.php` kontroluje nadpis a zdrojové vazby. |
| 1.4.3, 1.4.10, 1.4.11 | U skrytých a přesouvaných položek zůstává text i ovládání plně neprůhledné. Dlouhé cíle se zalamují. | `build/rc_navigation_selftest.js` kontroluje CSS, `build/runtime_audit.php` kontrast barev. Skutečné zobrazení a zalomení na zařízení ještě vyžadují ruční kontrolu. |
| 2.1.1, 2.4.3, 2.5.7 | Přesun tlačítkem má i serverovou variantu. Ctrl a šipky a přetažení jsou doplňkové. Po přesunu na okraj nezůstává fokus na zakázaném tlačítku. | HTTP test náhledu bez zápisu a `node build/rc_navigation_selftest.js` nad skutečným skriptem se simulací DOM. |
| 3.3.1 až 3.3.4 | Popisky, chyba u pole, odmítnutí neúplného pořadí a zastaralého odkazu, před smazáním potvrzení konkrétního cíle. | `build/http_integration.php` a `build/rc_navigation_http.php`: hlavní a blogová navigace, chybějící potvrzení, jiný blog, souběžné úpravy, dlouhý popis. |
| 4.1.2, 4.1.3 | Jméno položky v tlačítku, vypnuté krajní volby, oznámení výsledné pozice a nutnosti uložení. | Test skriptu kontroluje stav tlačítek i sloučení rychlých změn do jednoho hlášení. |

## Dílčí ACR: veřejná navigace výchozí šablony

Mobilní i široké zobrazení používají stejný seznam odkazů. Nejde o rozbalovací nabídku: pořadí klávesy Tab určuje dokument, navigace nepotřebuje JavaScript. Výsledek platí pro níže uvedené scénáře, nikoli pro celý web nebo vlastní šablony.

| WCAG 2.2 | Výsledek v ověřeném rozsahu | Důkaz a meze |
|---|---|---|
| 1.4.1 (A) | Aktuální odkaz má vedle barvy a stavu `aria-current="page"` také podtržení. | Kontrola pravidla CSS a vypočteného stylu odkazu v prohlížeči. |
| 1.4.4, 1.4.10 (AA) | Dlouhé názvy bez mezer se zalomí v záhlaví, nabídce i odstavci patičky. V rozložení `split` seznam nevytlačí značku do prostoru odkazů. | Test měří šířku dokumentu a polohu odkazů značky vůči navigaci v šířkách 320 až 1280 CSS px, včetně 640 a 641 px. Vybrané případy používají 200% velikost základního písma, nikoli zoom celého prohlížeče. |
| 2.1.1, 2.4.1, 2.4.3 (A) | První Tab zpřístupní přeskočení, Enter přenese fokus na `main#obsah`, další Tab na první odkaz v obsahu. Z patičky lze projít zpět přes obsah, navigaci a značku. | Zdrojová kontrola vazby na `tabindex="-1"` v běžném layoutu a na 404. Klávesy Tab, Enter a Shift+Tab ověřuje prohlížeč na ukázce s dlouhým obsahem. |
| 2.4.7, 2.4.11 (AA) | Při šířce 320 CSS px a zvětšeném písmu se vejde celý obrys skip linku. Po skoku zůstává obrys dlouhého cíle uvnitř výřezu. | Měření polohy a obrysu v prohlížeči. Překrytí dalšími lištami na skutečné stránce vyžaduje ruční kontrolu. |

Samostatný důkaz bez DB a HTTP:

- `node build/rc_navigation_selftest.js` kontroluje zdroje šablony a CSS bez dalších závislostí. Zachovává i test editoru navigace.
- `node build/rc_navigation_selftest.js --browser` navíc vyžaduje lokálně dostupný modul `playwright` a Chrome. Používá offline ukázku HTML se skutečnými styly `public-core.css` a `public.css`, nikoli stránku vykreslenou z databáze.

## Kontrast řádků v editoru

Poměry z relativního jasu barev v `admin/assets/layout.css` po odstranění průhlednosti řádků, zaokrouhlené na dvě desetinná místa. Pozadí je `--admin-bg`, u textu tlačítka `--admin-btn-bg`. Jde o výpočet ze stylů, nikoli o měření výsledné obrazovky.

| Prvek | Světlý režim | Tmavý režim |
|---|---:|---:|
| Název položky | 17,06 : 1 | 12,92 : 1 |
| Doplňující údaje a stav | 7,69 : 1 | 5,84 : 1 |
| Nápověda | 7,46 : 1 | 6,52 : 1 |
| Text tlačítek pro přesun | 13,99 : 1 | 11,22 : 1 |
| Obrys fokusu | 5,98 : 1 | 6,67 : 1 |

## Zbývající ruční zkoušky

1. V NVDA s Firefoxem projít navigaci po oblastech, ověřit aktuální blog a názvy odkazů otevíraných do nového okna. Porovnat web s jedním a více blogy.
2. Bez myši přesunout prostřední položku na začátek i konec. Zkontrolovat viditelný fokus, dosažitelnost dalšího přesunu a čtení konečné pozice. Ověřit i po vypnutí JavaScriptu a po návratu z chybového stavu.
3. Vyvolat konflikt editace a smazání ve dvou kartách. Ověřit, že čtečka přečte chybu a správce nezamění neuložený a uložený cíl.
4. V šířce 320 CSS px a při zvětšení 200 a 400 % zkontrolovat zalomení dlouhé adresy, dostupnost tlačítek a fokus. Zkusit i zrušení přetažení.
5. Na běžné stránce a na 404 přejít přes „Přeskočit na obsah“ na začátek obsahu. Ověřit obrys i při vynucených barvách, návrat přes Shift+Tab a na běžné stránce viditelnost fokusu v patičce s přihlášeným správcem.

Automatické testy nenahrazují kontrolu hlášení čtečkou ani ověření skutečného rozložení v prohlížeči.
