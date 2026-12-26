# Ke stažení: katalog, série a editor

Dílčí příloha ACR, 26. 12. 2026. RC2-284 až RC2-293. Rozsah: výchozí šablona, katalog, kategorie, detail, série, editor, odebrání zařazení a přenos dat. Nejde o potvrzení shody celého modulu.

| WCAG 2.2 | Co ověřujeme | Automatický důkaz |
| --- | --- | --- |
| 1.3.1, 2.4.4 | Název a zadaná verze rozliší odkazy. Navigace mezi detailem a sérií zachová výběr v katalogu. | `downloads_catalog_versions_http` |
| 3.3.1, 3.3.2, 3.3.3, 4.1.2 | Chyba kategorie a série je spojená s polem; text a běžné volby zůstávají, souhlas se neobnovuje. | `build/rc_download_integrity_selftest.php` |
| 3.3.4 | Kontrola mazání zahrnuje koš a aktuální verzi. Zastaralé potvrzení neplatí. JSON nepřiřazuje obsah nesouvisejícím rodičům. | `downloads_catalog_versions_http`, `build/rc_download_transfer_selftest.php` |

CMS poskytuje cíle, názvy ovládacích prvků a chybové vazby. Správce dodává smysluplné názvy, čísla verzí a přístupné soubory. Cizí weby a obsah příloh nejsou těmito testy posouzeny.

Ruční ověření klávesnice, NVDA/Firefox, zoomu a mobilní šířky čeká podle [protokolu](../manual-test-protocol.md#ke-stažení-rc2-284-až-rc2-293). Automatické kontroly nenahrazují poslech čtečky.
