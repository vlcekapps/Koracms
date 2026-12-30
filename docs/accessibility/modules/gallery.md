# Galerie: hledání, řazení a úprava fotografií

## Veřejná cesta přes podalba

- **1.3.1, 2.4.4, 2.4.6, 3.3.2:** hledání v albu zahrnuje jeho vlastní fotografie a přímá podalba. Při vstupu do podalba se filtr rodiče nepoužije na obsah dítěte. Odkazy v drobečkové navigaci obnoví pro každé nadřazené album jeho vlastní dotaz a stránku, a to i po dalším hledání, stránkování a přechodu mezi snímky. Popis „0“ se zobrazuje na kartě i v albu.
- **2.4.4, 4.1.2:** pokud snímek přestal odpovídat filtru, sousední odkazy vedou do celého alba. Vedle vysvětlení zůstane samostatný návrat k původnímu hledání. Rozbalovací volba „Ruční kopírování odkazu“ nabízí označené pole pouze pro čtení se stejnou adresou bez filtrů jako tlačítko kopírování. Nezávisí na JavaScriptu ani na přístupu ke schránce.
- **Chybové stavy:** neplatný slug neotevře jinou položku ani přes přiložené ID. Neplatný identifikátor, skrytá větev, sirotek nebo cyklus vedou na stránku nenalezeného obsahu, bez započtení návštěvy. Platné starší adresy s ID zachovají návratové údaje při přesměrování.
- **Důkaz:** [izolovaný test veřejné galerie](../../../build/rc_gallery_public_selftest.php) používá SQLite v paměti a DOM výchozích šablon. Prochází odkazy a formuláře ve třech úrovních včetně alba i snímku bez slugu, ověřuje cíle po změně viditelnosti a vazby popisků. Kontroluje předání chyby vykreslovači, nikoli síťovou odpověď. Doplňuje test dostupnosti souborů a integrační scénář níže.
- **Ručně zbývá:** v podalbu bez slugu změnit filtr a klávesnicí se přes detail vrátit na druhou stránku rodiče. S odečítačem ověřit pojmenování odkazů, ohlášení rozbalení a čitelnost adresy. Bez JavaScriptu označit adresu v poli, zkopírovat ji a zkontrolovat viditelný fokus i při zvětšení.

## Nedostupné fotografie

Výpadek souboru nemění zveřejnění, počet ani pořadí snímků. Při chybějící či nepoužitelné miniatuře může požadavek na náhled zobrazit originál. Pokud zůstal jen náhled, detail jej výslovně označí. Adresa originálu pak vrací 404 a detail ani strukturovaná data alba neuvádějí náhled jako originál.

Bez obou variant zůstává na kartě textový odkaz na detail a zpráva „Fotografie není dostupná.“ Vlastní alternativní text se zobrazí jako text, pokud jej už neobsahuje nadpis nebo popisek. Na detailu zůstává popis, autor, licence, navigace i návrat do filtrovaného alba. U obálky se hledá dostupná veřejná náhrada v omezeném počtu položek, jinak se zobrazí „Bez náhledu“ a název alba.

- **1.1.1, 1.3.1, 1.4.1, 2.4.4:** [Izolovaný CLI test](../../../build/rc_gallery_availability_selftest.php) ověřuje popisky a odkazy, vazby na nadpisy, textové náhrady, oba směry navigace přes hranici stránky, stav po obnově i odpovědi GET a HEAD bez HTTP serveru. Kontrola souboru ověřuje čitelnost, rozměry a rozpoznatelnou hlavičku podporovaného obrázku, nikoli úplné dekódování všech pixelů.
- **1.1.1, 1.4.1, 2.4.4:** ve vložené galerii i ve widgetu místo nefunkčního obrázku zůstane text o nedostupnosti, pojmenovaný odkaz na detail a odlišný alternativní text. Widget uvádí tyto odkazy pod mřížkou. Stejný CLI test ověřuje všechny tři zóny widgetu, vloženou galerii před obnovou a po ní, doslovné hledání znaků % a _ i zachování položky bez souboru mezi výsledky.
- **Ručně zbývá:** na klávesnici a s odečítačem otevřít kartu bez obrázku, rozlišit ji od fotografie s dostupným náhledem a vrátit se k původním výsledkům. Při zvětšení ověřit čitelnost delších textových alternativ a viditelný fokus také ve widgetu a vložené galerii.

## Alba a přenos dat (RC2-376 až RC2-384)

- **3.3.1, 3.3.2, 3.3.3, 3.3.4:** kontrola rodiče, obálky a licenční adresy v editoru alba. Po chybě se vrátí hodnoty, při souběžné úpravě vysvětlení a odkaz na aktuální verzi místo opakovaného uložení. HTTP scénáře v `build/rc2_modules_http.php` ověřují odmítnutí cizí obálky, cyklu a staré karty.
- **3.3.4, 4.1.3:** import vypíše souhrn přeskočených položek, chybějících obálek a záznamů vyžadujících kontrolu. `build/rc_gallery_transfer_selftest.php` ověřuje stav a vazby v cílové databázi, nikoli oznámení čtečkou. Doslovné hledání v obou výpisech ověřuje `build/rc_gallery_http.php`.
- **Ručně zbývá:** ve dvou kartách změnit totéž album, ve druhé přečíst varování a rozepsaný text, poté načíst aktuální údaje. V testovací instalaci se čtečkou zkontrolovat souhrn importu staršího JSON.

Rozsah RC2-204 až RC2-208 a navazující kontroly: veřejná výchozí šablona seznamu alb, alba a detailu fotografie, administrace snímků jednoho alba, editor a hromadné nahrávání. Toto je dílčí technický podklad pro ACR, nikoli potvrzení shody celé galerie s WCAG.

**1.1.1, 2.4.4:** výpis, detail, widget, vložená galerie i výběr obálky využívají společný název snímku. Bez titulku se použije popisek, alternativní text nebo číslo snímku. Obrázek upřednostní vlastní alternativní text. Pořadí hlídá `build/unit_tests.php`. Číslo snímku nenahrazuje popis jeho obsahu, který musí doplnit autor.

## Co ověřujeme

| Workflow | WCAG 2.2 | Chování a automatický důkaz |
|---|---|---|
| Seznam alb | 1.3.1, 2.4.6, 4.1.2 | Oblast hledání je pojmenovaná legendou. Při shodě názvu a času rozhoduje ID. HTTP: 13 stejně pojmenovaných alb na dvou stránkách a kontrolní neshoda při doslovném hledání znaků `%` a `_` v seznamu alb. |
| Návrat z detailu | 2.4.4, 2.4.6 | Hledání alb a hledání v albu jsou nezávislá. Odkaz na album v drobečkové navigaci vede na stejnou stránku jako návrat z fotografie. „Celé album“ ruší jen vnitřní filtr. HTTP ověřuje i parametry formuláře, okolní snímky a čistou adresu ke sdílení. Prázdný výsledek má jiný nadpis než prázdné album. |
| Názvy fotografií | 1.1.1, 2.4.4 | Není-li titulek, použije se popisek, alternativní text nebo číslo snímku. Odkaz náhledu doplňuje název, pokud se liší od alternativního textu. HTTP kontroluje společný popisek různých snímků, vlastní alternativní text, chybějící údaje a sousední odkazy. Číslo rozliší cíl, ale nenahrazuje popis obsahu. |
| Hledání a detail | 2.4.4, 2.4.6 | Hledání má název. Předchozí a další odkaz rozliší cílové fotografie. Výběr, okolní snímky a návrat do alba vycházejí ze stejného pořadí. Při ztrátě shody se vysvětlí návrat k celému albu. I samotná adresa licence má viditelný odkaz. HTTP: přechod z 18. na 19. výsledek, starší adresa a ztráta shody. |
| Tabulka a přesuny | 1.3.1, 2.4.6, 4.1.2 | Řádkové záhlaví, výběr všech fotografií jen na stránce, jmenovité akce. Místo přesunu ve filtrovaném seznamu se nabízí návrat k celému pořadí. HTTP: přesun mezi stranami, odkaz na cílový řádek a odmítnutí opakované staré akce. |
| Editor | 3.3.1, 3.3.3 | Chyba pořadí je navázána na vstup. Zastaralá editace načte aktuální údaje s vysvětlením místo přepsání novější změny. Test editoru a HTTP kontrolují validaci, návrat, uložení a odmítnutí staré karty. |
| Nahrávání | 3.3.1, 3.3.3, 4.1.2 | Vedle počtu úspěchů jsou uvedeny neuložené soubory. Chyba je spojena s ovládacím prvkem přes `aria-describedby` a při dalším otevření se neopakuje. HTTP: současné odeslání platného a neplatného obrázku. |

Důkazy: [integrační scénář](../../../build/rc_gallery_http.php) běží v `build/http_integration.php` jako `rc_gallery_navigation_http`. Doplňují jej `build/runtime_audit.php`, `build/rc2_modules_selftest.php` a `build/unit_tests.php` (včetně transakčního testu se SQLite, je-li ovladač dostupný).

### Obnova konceptu

[Test JavaScriptu z administrace](../../../build/rc_editor_autosave_selftest.js) ověřuje, že obnova je dostupná pro stejnou verzi. Pro jinou či neznámou verzi má čtenář místo ní tlačítko **Zobrazit starší texty**. Po aktivaci získá fokus popsané pole pouze pro čtení. Text se do něj vkládá jako hodnota, ne jako HTML. Pořadí a stav zveřejnění zůstanou beze změny. Ručně ověřte přechod klávesnicí z tohoto pole do editoru a přečtení popisku (2.1.1, 2.4.3, 4.1.2).

## Ruční kontrola a odpovědnost

Na druhé stránce výsledků galerie otevřete album a vyhledejte v něm fotografie. V seznamu odkazů čtečky porovnejte dva snímky se stejným popiskem a různými titulky. Přejděte přes hranici stránky, ověřte oba návraty do alba, zrušte filtr alba a přes „Galerie“ se vraťte k původnímu hledání alb. U staršího alba bez slugu ověřte i hledání přes adresu s ID.

Podle [ručního protokolu](../manual-test-protocol.md) zbývá projít klávesnicí a s NVDA ve Firefoxu pořadí fokusu a čtecího kurzoru po přesunu na další stránku, ohlášení chyb a čitelnost ovládání při zvětšení 200–400 % a šířce 320 CSS px. Odkaz s fragmentem sám není důkazem přesunu fokusu ve všech prohlížečích.

CMS zajišťuje vazby formulářů a navigace, výchozí šablona čitelný výstup. Autor odpovídá za smysluplnost názvů, alternativních textů a licenčních údajů. Vlastní přepsané pohledy je třeba prověřit samostatně.
