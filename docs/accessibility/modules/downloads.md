# Ke stažení: katalog, série a editor

**RC2-469, výběr obsahu (2.1.1, 2.4.4):** při chybějícím souboru zůstává možnost vložit kartu nebo odkaz na detail. Ovládací prvek pro přímé stažení ani přehrávač neslibují chybějící místní soubor. Případná externí alternativa je samostatný cíl. HTTP integrace kontroluje nabídku akcí pro chybějící soubor, ovládání klávesnicí ověřit [ručně](../manual-test-protocol.md).

Dílčí příloha ACR, 26. 12. 2026. RC2-284 až RC2-293. Rozsah: výchozí šablona, katalog, kategorie, detail, série, editor, odebrání zařazení a přenos dat. Nejde o potvrzení shody celého modulu.

| WCAG 2.2 | Co ověřujeme | Automatický důkaz |
| --- | --- | --- |
| 1.3.1, 2.4.4 | Název a zadaná verze rozliší odkazy. Navigace mezi detailem a sérií zachová výběr v katalogu. | `downloads_catalog_versions_http` |
| 1.3.1, 2.4.4, 4.1.2 | Katalog odkáže i na jedinou kategorii a na starší kategorii bez slugu. Při změně verze zůstávají filtry i stránka. Pokud v původní kategorii nezbyla veřejná položka, návrat vypustí kategorii a číslo stránky. | `build/rc_download_public_selftest.php` |
| 1.3.1, 3.3.1, 3.3.2, 3.3.3, 4.1.2 | Neplatná volba nezobrazí celý katalog. Textový souhrn poradí opravu, chybné pole odkazuje na svou zprávu a filtr lze zrušit. Platný výběr bez výsledků má odlišné sdělení. | `build/rc_download_public_selftest.php` |
| 1.3.1, 1.4.1, 2.4.4 | Také odkaz na aktuální verzi a seznam dalších verzí doprovází text o nedostupnosti. Karta série nabídne jen použitelné zdroje, odliší položku a verzi a pojmenuje externího hostitele a nové okno. Praktické informace na detailu mají jednu pojmenovanou oblast. | `build/rc_download_public_selftest.php` |
| 1.3.1, 1.4.1, 2.4.4 | Katalog, detail a série textem vysvětlí nedostupnost souboru. Místo nefunkčního odkazu zůstane u kombinované položky odkaz s názvem externího hostitele a upozorněním na nové okno. | `build/rc_download_integrity_selftest.php` |
| 3.3.1, 3.3.2, 3.3.3, 4.1.2 | Chyba kategorie a série je spojená s polem; text a běžné volby zůstávají, souhlas se neobnovuje. | `build/rc_download_integrity_selftest.php` |
| 3.3.4 | Kontrola mazání zahrnuje koš a aktuální verzi. Zastaralé potvrzení neplatí. JSON nepřiřazuje obsah nesouvisejícím rodičům. | `downloads_catalog_versions_http`, `build/rc_download_transfer_selftest.php` |

Po obnově se kontroluje cesta, čitelnost, nenulová délka a shoda se známou velikostí místního souboru. Nejde o ověření jeho obsahu. U nedostupné kopie se nenabízí stažení ani její velikost a kontrolní součet. Detail zůstává dosažitelný a filtr zdroje vychází z dostupných akcí před stránkováním. Izolovaný test ověřuje také obnovení souboru, veřejné HTML a oddělená počítadla. Odpovědi souborového přenosu a přesměrování simuluje bez připojení k síti.

**Správa kategorií (2.4.4):** odkazy na úpravu a zobrazení obsahují pro čtečku název kategorie. Namísto nefunkčního odkazu na prázdnou kategorii je uveden stav „Bez veřejných položek“. Důkaz: `build/http_integration.php` porovnává naplněnou a prázdnou kategorii. Veřejný katalog, série i detail odmítají neplatný slug místo otevření jiné položky; `build/rc_download_public_selftest.php` kontroluje i odmítnutí POST.

**Veřejný katalog a dostupnost:** Kategorie potřebuje alespoň jednu veřejnou položku, série navíc musí být aktivní. Neplatná kategorie ani skrytá série nezobrazí náhradní obsah. Přímý přenos i otevření externího cíle vyžadují u veřejnosti zapnutý modul a publikovanou položku mimo koš. Náhled s oprávněním, požadavek HEAD ani nedostupný zdroj nezvyšují počítadla. Kliknutí nemění datum redakční aktualizace a porucha počítadla nezablokuje přístup.

Samostatný CLI test `build/rc_download_public_selftest.php` vykonává obsluhy a kontroluje DOM výchozích šablon nad SQLite v paměti, také s `KORA_RC_STRINGIFY_FETCHES=1`. Zahrnuje doslovné hledání znaků `%` a `_`, platformy s mezerami, stránkování podle skutečných zdrojů, vazby popisků a chyb i cíle odkazů. Přenosy a hlavičky jsou simulované. U data aktualizace test ověřuje výslovné zachování hodnoty v SQL, nikoli chování živého serveru MySQL.

**RC2-465 (1.3.2, 1.4.1):** dostupnost je samostatný text, nikoli součást redakčního perexu. Widget a vložená karta vedou na detail; sousední metadata vložených karet mají i bez CSS textové mezery. Ověření: HTTP integrace, `contentEmbedMetaHtml` v jednotkových testech a [ruční protokol](../manual-test-protocol.md).

CMS poskytuje cíle, názvy ovládacích prvků a chybové vazby. Správce dodává smysluplné názvy, čísla verzí a přístupné soubory. Cizí weby a obsah příloh nejsou těmito testy posouzeny.

Ruční ověření klávesnice, NVDA/Firefox, zoomu a mobilní šířky čeká podle [protokolu](../manual-test-protocol.md#ke-stažení-rc2-284-až-rc2-293). Automatické kontroly nenahrazují poslech čtečky.
