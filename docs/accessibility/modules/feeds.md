# Veřejné RSS kanály

Rozsah: `feed.php`, společný kanál webu a odběry blogu, kategorie a štítku. CMS poskytuje XML a textové chyby. Ovládání, fokus a způsob předčítání v externí RSS čtečce nejsou součástí tohoto posouzení.

| WCAG 2.2 | Dopad na čtenáře |
| --- | --- |
| 1.3.1, 1.3.2 | Titulek, odkaz, výpis a čas vydání jsou součástí jedné položky. Hlavní kanál řadí články i novinky od posledního vydání. Neplatný čas se nehlásí jako rok 1970. Výpis odděluje sousední odstavce a řádky mezerou. |
| 2.4.4 | Název odběru rozlišuje kategorii či štítek a blog. Stejná adresa článku v různých blozích vede vždy do příslušného blogu. U chybějícího titulku článku se použije označení s číslem, u novinky výpis nebo slovo „Novinka“. |
| 3.1.1 | Kanál uvádí češtinu pomocí `language` a používá UTF-8. Jazyk vloženého obsahu a výstižnost původních titulků závisí na autorovi. |

**Automatizovaný důkaz:** `php build/rc_feed_selftest.php` načítá RSS jako XML nad izolovanými daty. Ověřuje také publikační okno, vypnuté moduly, hranice blogů, podkategorie, omezení počtu položek, cílovou adresu před přesměrováním a odmítnutí prázdného filtru místo rozšíření odběru. Test nenahrazuje ověření HTTP hlaviček.

**Ruční ověření zbývá:** Ve čtečce se čtením obrazovky přidat web a kategorii druhého blogu. Porovnat názvy odběrů, poslechnout výpis ze dvou odstavců, ověřit pořadí po vydání naplánované novinky a otevřít oba články se stejnou koncovou částí adresy. Ověřit, že novinka není v odběru kategorie.
