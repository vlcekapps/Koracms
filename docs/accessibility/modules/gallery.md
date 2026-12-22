# Galerie: hledání, řazení a úprava fotografií

Rozsah RC2-204 až RC2-208: veřejná výchozí šablona alba a detailu fotografie, administrace snímků jednoho alba, editor a hromadné nahrávání. Toto je dílčí technický podklad pro ACR, nikoli potvrzení shody celé galerie s WCAG.

## Co ověřujeme

| Workflow | WCAG 2.2 | Chování a automatický důkaz |
|---|---|---|
| Hledání a detail | 2.4.4, 2.4.6 | Hledání má název. Předchozí a další odkaz rozliší cílové fotografie. Výběr, okolní snímky a návrat do alba vycházejí ze stejného pořadí. Při ztrátě shody se vysvětlí návrat k celému albu. I samotná adresa licence má viditelný odkaz. HTTP: přechod z 18. na 19. výsledek, starší adresa a ztráta shody. |
| Tabulka a přesuny | 1.3.1, 2.4.6, 4.1.2 | Řádkové záhlaví, výběr všech fotografií jen na stránce, jmenovité akce. Místo přesunu ve filtrovaném seznamu se nabízí návrat k celému pořadí. HTTP: přesun mezi stranami, odkaz na cílový řádek a odmítnutí opakované staré akce. |
| Editor | 3.3.1, 3.3.3 | Chyba pořadí je navázána na vstup. Zastaralá editace načte aktuální údaje s vysvětlením místo přepsání novější změny. Test editoru a HTTP kontrolují validaci, návrat, uložení a odmítnutí staré karty. |
| Nahrávání | 3.3.1, 3.3.3, 4.1.2 | Vedle počtu úspěchů jsou uvedeny neuložené soubory. Chyba je spojena s ovládacím prvkem přes `aria-describedby` a při dalším otevření se neopakuje. HTTP: současné odeslání platného a neplatného obrázku. |

Důkazy: [integrační scénář](../../../build/rc_gallery_http.php) běží v `build/http_integration.php` jako `rc_gallery_navigation_http`. Doplňují jej `build/runtime_audit.php`, `build/rc2_modules_selftest.php` a `build/unit_tests.php` (včetně transakčního testu se SQLite, je-li ovladač dostupný).

### Obnova konceptu

[Test JavaScriptu z administrace](../../../build/rc_editor_autosave_selftest.js) ověřuje, že obnova je dostupná pro stejnou verzi. Pro jinou či neznámou verzi má čtenář místo ní tlačítko **Zobrazit starší texty**. Po aktivaci získá fokus popsané pole pouze pro čtení. Text se do něj vkládá jako hodnota, ne jako HTML. Pořadí a stav zveřejnění zůstanou beze změny. Ručně ověřte přechod klávesnicí z tohoto pole do editoru a přečtení popisku (2.1.1, 2.4.3, 4.1.2).

## Ruční kontrola a odpovědnost

Podle [ručního protokolu](../manual-test-protocol.md) zbývá projít klávesnicí a s NVDA ve Firefoxu pořadí fokusu a čtecího kurzoru po přesunu na další stránku, ohlášení chyb a čitelnost ovládání při zvětšení 200–400 % a šířce 320 CSS px. Odkaz s fragmentem sám není důkazem přesunu fokusu ve všech prohlížečích.

CMS zajišťuje vazby formulářů a navigace, výchozí šablona čitelný výstup. Autor odpovídá za smysluplnost názvů, alternativních textů a licenčních údajů. Vlastní přepsané pohledy je třeba prověřit samostatně.
