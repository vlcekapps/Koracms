# Formuláře: výběr a smazání definice

Dílčí záznam ACR pro WCAG 2.2 A a AA, 29. 12. 2026. Rozsah: `admin/forms.php` a návrat z `admin/form_delete.php`. Nehodnotí editor, [zpracování odpovědí](forms.md) ani obsah veřejných formulářů.

| Kritéria | Chování a dopad | Automatizovaný důkaz |
|---|---|---|
| 1.3.1, 2.4.6, 3.3.2 | Skupina filtrů má legendu, popisky a trvalou nápovědu. Hledání chápe znaky `%` a `_` doslova, zápis `#12` označuje číslo formuláře. Počty stavů vycházejí z hledání. | Test parametrů dotazu, výběru stavu a prázdného výsledku s možností ponechat hledaný výraz. |
| 2.1.1, 2.4.3, 2.4.4, 4.1.2 | Posuvná oblast má název podle titulku tabulky. Záhlaví řádku i akce rozliší stejná jména číslem. Neaktivní formulář nenabízí nefunkční veřejný odkaz. Odkazy na všechny, nové a rozpracované odpovědi odpovídají počtům. | Kontrola DOM pro dva stejně pojmenované formuláře, skutečnou viditelnost v navigaci, cíle odkazů, stránkování, jedinečnost ID a vazby ARIA. |
| 3.3.1, 3.3.3, 3.3.4 | Smazání má vlastní rozbalovací oddíl. Před potvrzením uvádí adresu, počty polí, odpovědí a záznamů historie i dopad na přílohy. Chyba otevře správný oddíl a nabídne odkaz na potvrzení. Mimo stránku nabídne hledání podle čísla, ne chybu u jiného řádku. | Test cizího potvrzení, změny historie při stejném počtu, opravy a potvrzeného požadavku. Kontrola výchozího nezaškrtnutého stavu a přítomnosti skriptu pro reset při návratu historií. |
| 3.3.7, 4.1.3 | Návrat po smazání zachová hledání, stav a dostupnou stránku. Úspěch se zobrazí jednou pro odpovídající návrat, ne po pouhém zadání URL. Výpadek načtení není hlášen jako prázdný seznam. | Test návratu po zániku poslední stránky, cizího cíle, opakování URL a chyby dotazu. |

Doplnění před RC (2.4.4, 3.2.3, 3.3.7): číslo formuláře rozlišuje stejně pojmenované formuláře i po otevření odpovědí. Z filtrované druhé stránky lze projít přes odpovědi do detailu a vrátit se k oběma výběrům. Pokud formulář mezitím zmizí, seznam odpovědí vrátí správce na původní přehled s chybou.

Důkaz: `php build/rc_forms_overview_selftest.php` spouští skutečné šablony a obsluhu požadavků s náhradou databáze. Test přebírá odkaz z přehledu a ověřuje návratové cíle v [odpovědích a detailu](forms.md). U editoru ověřuje jen předání parametru `redirect`. Neprovádí SQL, mazání souborů ani skripty v prohlížeči.

K ručnímu ověření podle [protokolu](../manual-test-protocol.md): s klávesnicí a NVDA projít filtry, stránkování a opravu chyby smazání, vyzkoušet zavření oddílu a návrat historií bez obnovení souhlasu. Bez skriptů ověřit dostupnost kontroly dopadu a potvrzení. Při zvětšení zkontrolovat posun tabulky, viditelnost fokusu a kontrast. Nejde o prohlášení o plné shodě.
