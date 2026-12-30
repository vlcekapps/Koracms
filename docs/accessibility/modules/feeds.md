# Veřejné RSS kanály

Po RC.3: `build/rc_feed_selftest.php` ověřuje datum a pořadí při plánované publikaci. Při ručním průchodu porovnat `pubDate` s datem u titulku na cílové stránce (1.3.1); čtečka může zobrazovat jiné časové pásmo.

Rozsah: `feed.php`, společný kanál webu a odběry blogu, kategorie a štítku. Výstupem je RSS 2.0 s odkazem Atom `rel="self"` na přesnou adresu odběru, nikoli samostatný dokument Atom. CMS poskytuje XML a textové chyby. Ovládání, fokus a způsob předčítání v externí čtečce nejsou součástí tohoto posouzení.

| WCAG 2.2 | Dopad na čtenáře |
| --- | --- |
| 1.3.1, 1.3.2 | Titulek, odkaz a případný výpis a čas vydání patří k jedné položce. Články a novinky jsou řazeny od posledního vydání. Chybějící nebo nulové datum se nehlásí jako rok 1970. Výpis odděluje odstavce a řádky, ale nerozdělí slovo se zvýrazněnou částí. Je-li perex po odstranění značek prázdný, použije se začátek článku. |
| 2.4.4 | Název rozlišuje kategorii či štítek a blog. Chybějící jméno zastoupí příslušná část adresy. Odkaz na blog zachová správný cíl i po změně pořadí blogů. Článek bez titulku dostane označení s číslem; u novinky se použije začátek textu, případně „Novinka č.“ s číslem. |
| 3.1.1 | Kanál uvádí češtinu pomocí `language` a používá UTF-8. Jazyk vloženého obsahu a výstižnost původních titulků závisí na autorovi. |

**Dostupnost a soukromí:** Položka bez slugu může vést na detail přes ID. Neplatné adresy se nepřepisují na adresy jiných položek ani neubírají místo dostupným položkám. Odkaz na odběr nepřebírá parametry náhledu. Výpis použije text odkazu v Markdownu místo jeho cíle a vynechá parametry podporovaných dynamických vložek. Doslovná ukázka HTML v popisu položky zůstane textem i při interpretaci popisu jako HTML.

**Automatizovaný důkaz:** `php build/rc_feed_selftest.php` načítá RSS jako XML nad SQLite v paměti. Kontroluje odkazy na výpis, odběr i detail, GUID, náhradní názvy, výpisy, speciální znaky, čas vydání a pořadí. Pokrývá také publikační okno, vypnuté moduly, hranice blogů, podkategorie, neplatné adresy před limitem a ověření filtru i před přesměrováním ze staré adresy. Test nenahrazuje ověření HTTP hlaviček a směrování na serveru.

**Ruční ověření zbývá:** Ve čtečce se čtením obrazovky přidat web a kategorii druhého blogu. Porovnat názvy odběrů, poslechnout výpis ze dvou odstavců, ověřit pořadí po vydání naplánované novinky a otevřít oba články se stejnou koncovou částí adresy. Ověřit, že novinka není v odběru kategorie a že odkaz na web blogu po změně pořadí stále otevírá správný blog.
