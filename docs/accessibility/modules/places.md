# Místa: veřejný adresář a detail

Modulová příloha ACR pro `places/index.php`, `places/place.php` a výchozí šablony `places-index.php` a `places-article.php`. Popisuje dílčí důkazy pro WCAG 2.2 AA, nikoli shodu celého modulu nebo webu.

| WCAG 2.2 | Kontrolované chování | Automatický důkaz |
|---|---|---|
| 1.3.1, 2.4.6, 3.3.2, 4.1.2 | Filtry mají společnou legendu a jednotlivé popisky. Hledání je doslovné i pro znaky `%`, `_` a `!`. Výběr zachová i hodnotu `0`. | DOM formuláře, zvolené hodnoty, nalezená ID, počet výsledků a rozlišení prázdného adresáře od prázdného výsledku hledání. |
| 1.4.1, 3.3.1, 3.3.3, 4.1.2 | Nedostupná volba nebo chybný dotaz nevede k výpisu všech míst. Souhrn chyb obsahuje textovou radu ke každému poli. Pole odkazuje na radu přes `aria-describedby` a má `aria-invalid`. Filtr lze zrušit. | Neznámé a skryté volby, hodnoty v poli místo textu, neplatné UTF-8 a překročení 200 znaků. Kontrola vazeb na skutečná ID, odkazu pro zrušení a absence zavádějícího prázdného stavu. |
| 1.1.1, 2.4.4, 2.5.3 | Odkazy v kartách rozlišují místa názvem a adresou, je-li k dispozici. Textový název akce začíná viditelným textem. Odkazovaný obrázek má alternativní text a chybějící snímek nevytvoří prázdný odkaz. Otevření nového okna je součástí názvu odkazu. | Stejnojmenné karty, alternativní text, cíle odkazů, přípona pro čtečku a dostupná i chybějící fotografie. |
| 2.4.2, 2.4.4, 2.4.6, 4.1.2 | Stránkování označuje aktuální stránku. Z detailu se lze vrátit na stejnou stránku se všemi platnými filtry. Kopírovaná adresa je nezávislá na výpisu. | Druhá stránka, předchozí a následující odkaz, cesta přes ID a slug, návrat, kanonická adresa a hodnota tlačítka pro kopírování. |
| 1.3.1, 2.4.4, 2.4.6 | Detail neopakuje popis místo chybějícího perexu ani nenabízí prázdné oddíly. Neplatný kontakt zůstává čitelný jako text. Chybné GPS nebo web nevytvoří odkaz. | Jeden hlavní nadpis, jedinečná ID a cíle vazeb, telefon, e-mail, web, mapa včetně nulové souřadnice, chybějící údaje a obsah JSON-LD. |

Důkaz: `php build/rc_place_public_selftest.php`, také s `KORA_RC_STRINGIFY_FETCHES=1`. Test používá lokální kontrolery a šablony, SQLite v paměti a DOM. Prověřuje také vypnutí modulu, skrytá, nezveřejněná a smazaná místa včetně voleb filtrů a odpověď pro chybný slug bez přechodu na ID. Nahrazuje aplikační bootstrap, obsluhu hlaviček a chybových stránek, dostupnost souborů a zápis statistik. Neověřuje MySQL, přepis cest na serveru ani dostupnost cílových webů.

Ručně zbývá ověřit přeskočení navigace, pořadí a viditelnost fokusu, čtení chyb a seznamu odkazů čtečkou, návrat z detailu klávesnicí, oznámení výsledku kopírování, kontrast a přetékání dlouhých údajů při zvětšení. Za správnost popisu, kontaktních údajů a význam fotografie odpovídá autor obsahu. Hlavní hodnocení ACR se touto přílohou nemění.
