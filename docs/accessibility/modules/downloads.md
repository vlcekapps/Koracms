# Ke stažení: katalog, série a editor

**RC2-469, výběr obsahu (2.1.1, 2.4.4):** při chybějícím souboru zůstává možnost vložit kartu nebo odkaz na detail. Ovládací prvek pro přímé stažení ani přehrávač neslibují chybějící místní soubor. Případná externí alternativa je samostatný cíl. HTTP integrace kontroluje nabídku akcí pro chybějící soubor, ovládání klávesnicí ověřit [ručně](../manual-test-protocol.md).

Dílčí příloha ACR, 26. 12. 2026. RC2-284 až RC2-293. Rozsah: výchozí šablona, katalog, kategorie, detail, série, editor, odebrání zařazení a přenos dat. Nejde o potvrzení shody celého modulu.

| WCAG 2.2 | Co ověřujeme | Automatický důkaz |
| --- | --- | --- |
| 1.3.1, 2.4.4 | Název a zadaná verze rozliší odkazy. Navigace mezi detailem a sérií zachová výběr v katalogu. | `downloads_catalog_versions_http` |
| 1.3.1, 1.4.1, 2.4.4 | Katalog, detail a série textem vysvětlí nedostupnost souboru. Místo nefunkčního odkazu zůstane u kombinované položky odkaz s názvem externího hostitele a upozorněním na nové okno. | `build/rc_download_integrity_selftest.php` |
| 3.3.1, 3.3.2, 3.3.3, 4.1.2 | Chyba kategorie a série je spojená s polem; text a běžné volby zůstávají, souhlas se neobnovuje. | `build/rc_download_integrity_selftest.php` |
| 3.3.4 | Kontrola mazání zahrnuje koš a aktuální verzi. Zastaralé potvrzení neplatí. JSON nepřiřazuje obsah nesouvisejícím rodičům. | `downloads_catalog_versions_http`, `build/rc_download_transfer_selftest.php` |

Po obnově se kontroluje cesta, čitelnost, nenulová délka a shoda se známou velikostí místního souboru. Nejde o ověření jeho obsahu. U nedostupné kopie se nenabízí stažení ani její velikost a kontrolní součet. Detail zůstává dosažitelný a filtr zdroje vychází z dostupných akcí před stránkováním. Izolovaný test ověřuje také obnovení souboru, veřejné HTML a oddělená počítadla. Odpovědi souborového přenosu a přesměrování simuluje bez připojení k síti.

**RC2-465 (1.3.2, 1.4.1):** dostupnost je samostatný text, nikoli součást redakčního perexu. Widget a vložená karta vedou na detail; sousední metadata vložených karet mají i bez CSS textové mezery. Ověření: HTTP integrace, `contentEmbedMetaHtml` v jednotkových testech a [ruční protokol](../manual-test-protocol.md).

CMS poskytuje cíle, názvy ovládacích prvků a chybové vazby. Správce dodává smysluplné názvy, čísla verzí a přístupné soubory. Cizí weby a obsah příloh nejsou těmito testy posouzeny.

Ruční ověření klávesnice, NVDA/Firefox, zoomu a mobilní šířky čeká podle [protokolu](../manual-test-protocol.md#ke-stažení-rc2-284-až-rc2-293). Automatické kontroly nenahrazují poslech čtečky.
