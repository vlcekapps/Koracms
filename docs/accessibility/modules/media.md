# Média: knihovna a kolekce

Po RC.3, WCAG 1.3.1 a 3.3.4: krátká kontrola, zda je soubor použitý, nesmí skrýt další vazby před rozhodnutím o změně média. `build/rc_food_media_usage_selftest.php` načte stejnou ikonu použitou u tří aplikací s různými limity v jednom požadavku. Ručně ověřit srozumitelnost seznamu použití v editoru.

RC2-475, WCAG 1.3.1 a 2.4.4: vložený PDF dokument s ID nedostupného média zobrazí textové sdělení místo prázdného rámce a nefunkčního odkazu. Původní adresa není náhradou za odkaz na soukromé médium. HTTP scénář `content_reference_pdf_http` ověřuje omezení i návrat po obnově. S NVDA ověřte, že je sdělení ve správném pořadí textu bez prázdného rámce.

RC2-364 až RC2-375, 2026-12-28. Rozsah: správa souborů v `admin/media.php`, přenos metadat a použití veřejných obrázků dalšími moduly. Jde o dílčí důkazy k WCAG 2.2 A/AA, ne o prohlášení plné shody.

## Ověřované chování

- **1.3.1, 2.4.6, 4.1.2:** skupiny polí mají názvy, výběr a akce odlišují konkrétní soubory; volba kolekce při nahrávání sděluje i viditelnost. Chybná pole odkazují na existující text chyby.
- **3.3.1 až 3.3.3:** neplatná licence nebo viditelnost má konkrétní vysvětlení. Po návratu z chybného uložení lze přečíst rozepsaný popis. Soubor pro upload se vybírá znovu.
- **3.3.4:** změna revize blokuje přepsání, smazání i použití neaktuálního výběru. Zveřejnění soukromého média, náhrada, mazání a odebrání kolekce vyžadují odpovídající potvrzení. Starý souhlas se nepřebírá jako obsah.
- **1.1.1:** CMS přenáší alternativní text a chrání vazbu na obrázek. Vhodnost jeho popisu pro daný kontext ověřuje redaktor.

## Filtry a návrat k práci

- **1.3.1, 2.4.3, 2.4.4, 4.1.3:** použití a zrušení filtrů, stránkování a zavření detailu míří na nadpis výsledků. S nadpisem je spojen počet médií, u neprázdného výsledku také rozsah a stránka. Prázdná knihovna nabízí nahrání souboru, prázdný výsledek zrušení filtrů. Odkaz „Upravit filtry“ vede k hledání. Odkazy používají `strana`, starší `page` zůstává čitelný.
- **2.4.6, 3.3.2:** nápověda u hledání vyjmenovává prohledávané údaje. Podtržítko a procento jsou součástí hledaného textu. Nedostupná kolekce nebo uživatel jsou ve filtru označeni textem a ID, nikoli volbou všech položek. Smazání jiné kolekce neruší aktivní filtr.
- **3.3.1 až 3.3.4:** nedostupná kolekce v rozepsaných metadatech se nesmí sama změnit na „Bez kolekce“. Po návratu lze přejít z hlášek k otevřenému detailu, i když médium není na aktuální stránce. Detail rozlišuje přesný počet nalezených výskytů a seznam zkrácený na prvních 50. Neplatná hromadná akce má chybu u volby akce.
- **3.3.1, 3.3.3, 4.1.3:** po chybě nahrávání se obnoví ověřená kolekce a bezpečná volba viditelnosti, nikoli soubory. Změněnou kolekci je nutné vybrat znovu, náhradní volba bez kolekce je soukromá. Při částečném úspěchu je uvedena skutečná viditelnost a u výběru souborů jsou názvy neúspěšných souborů s důvodem. Výzva k doplnění alt textu se týká jen nahraných obrázků.

## Dostupnost po obnově

- **1.1.1, 1.3.1, 1.4.1:** karta a detail popisují problém textem, nezávisle na barvě. Popis se váže k výběru konkrétního média a v detailu k viditelnosti. Chybějící miniaturu nenahrazuje rozbitý obrázek. Dostupný originál lze otevřít i bez ní.
- **2.4.4, 3.3.1, 3.3.3:** u nedostupného originálu nenabízíme otevření, kopírování ani odkaz v detailu. Zůstává úprava a možnost náhrady souboru se zachováním ID. Hláška doporučuje obnovu ze zálohy nebo náhradu před změnou viditelnosti.
- **Soukromí:** samostatné upozornění správci na veřejnou kopii soukromého média zahrnuje i odvozené soubory. Neobsahuje odkaz na kopii. Knihovna ji nepoužije jako náhradu. Chyba při přímém čtení má obecný text bez interní cesty. Samotné upozornění neomezuje přímý přístup k souborům ve veřejném úložišti.
- **Výběr obsahu v editoru (1.1.1, 2.4.4, 2.4.6):** výběr nenabízí soukromá média ani média bez dostupného originálu. Chybějící miniatura nebrání vložení dostupného obrázku. U receptu se nezobrazí náhled soukromého nebo nedostupného média. V galerii lze stále vložit odkaz na veřejný detail fotografie, ale akce „Vložit fotografii“ vyžaduje dostupný originál. Samotná miniatura slouží jen jako náhled.
- Kontrola porovnává známou velikost originálu, u obrázků také typ a u miniatur znaky dokončeného souboru. Neprokazuje bitovou shodu se zálohou. U starších záznamů bez známé velikosti nelze spolehlivě zjistit zkrácení originálu.

## Automatické důkazy

- `build/rc_media_admin_selftest.php`: izolovaný průchod šablonou a obsluhou formulářů s maketami dat v paměti. Sleduje skutečný odkaz na druhou stránku, detail a návrat, kontroluje parametry hledání, rozsah, nedostupné volby, seznam použití, chyby a vazby v DOM, rozepsaná metadata bez souhlasu, částečný upload a změnu kolekce před návratem. Neprovádí SQL, skutečný upload ani kontrolu odečítačem.
- `build/rc_media_availability_selftest.php`: izolované soubory, DOM skutečné karty včetně vazby upozornění a dostupných akcí, neúplná obnova, oddělené veřejné a soukromé soubory a obnova náhledu. Skripty pro soubor, PDF a miniaturu běží přes CLI s maketou dat a odpovědí GET/HEAD, nikoliv přes webový server.
- `build/rc_content_picker_http.php`: scénáře s dočasnými PNG pro knihovnu, náhled u receptu a postupnou obnovu fotografie v galerii. Kontrolují výsledky hledání, adresy náhledů a dostupnost akce vložení originálu. Ověření přes HTTP je součástí centrálního běhu.
- `build/http_integration.php`: formuláře, odmítnutí chybné licence, chybějících potvrzení a neplatné viditelnosti, konflikt verzí a odpojení souborů od odstraněné kolekce.
- `build/rc_media_transfer_selftest.php`: přenos kolekcí, kolize obrázků, soukromí, místní revize a odmítnutý zápis.
- `build/rc_media_security_selftest.php`, `build/rc_food_media_usage_selftest.php` a `build/rc_food_media_usage_http.php`: soubory, přesnost vazeb a ochrana používaných médií.
- `build/runtime_audit.php`: kontrola formulářů a názvu souboru u mazání.
- `build/rc_clipboard_selftest.js`: dvojí kopírování URL, označení souboru v živé oblasti a návrat popisku tlačítka.

## Ruční zkouška před vydáním

Na testovacích datech, nikoli na živých souborech:

1. Klávesnicí a v NVDA s Firefoxem projít dvě karty souborů. I v seznamu ovládacích prvků musí být jasné, ke kterému souboru patří výběr a akce.
2. Vybrat soukromé médium, změnit popis, zadat chybnou licenční URL a zvolit zveřejnění bez potvrzení. Dohledat obě chyby a rozepsaný popis. Ověřit, že se soubor nezveřejnil.
3. Ve dvou kartách změnit nejprve stejný soubor a pak nastavení kolekce. Starší návrh musí zůstat čitelný bez přepsání novějšího stavu. Zkontrolovat návrat klávesnicí k aktuálním údajům.
4. V hromadné akci potvrdit pouze zveřejnění a zvolit smazání. Ověřit odmítnutí, vazbu chyby k příslušné volbě a čerstvý souhlas po návratu.
5. Ověřit pořadí fokusu, zalomení dlouhých názvů, potvrzení a hlášek při 200 a 400 % a šířce 320 CSS px. Výsledek ruční zkoušky zatím není zaznamenán.
6. S NVDA a klávesnicí ověřit kartu bez originálu, kartu pouze bez náhledu a soukromé médium s veřejnou kopií. U výběru a změny viditelnosti musí jít zjistit správné upozornění. Přejít na Upravit, dohledat Nahradit soubor a po obnově ověřit návrat platných akcí bez upozornění. Tato ruční zkouška dosud nebyla provedena.
7. V dialogu výběru obsahu klávesnicí vyhledat fotografii pouze s miniaturou. Ověřit název, odkaz na detail a nepřítomnost akce „Vložit fotografii“. Po obnově originálu vyhledávání zopakovat, ověřit návrat akce a vložení originálu místo miniatury.
8. V NVDA s Firefoxem vyfiltrovat alespoň 25 médií, přejít na další stránku, otevřít a zavřít detail. Ověřit fokus na nadpisu výsledků, přečtení rozsahu a zachování filtrů. Přes „Upravit filtry“ zadat hledání bez shody a zrušit filtry.
9. Do soukromé kolekce nahrát platný dokument a odmítnutý SVG. Přečíst obě hlášky a důvod u výběru souborů, ověřit viditelnost a zopakovat jen neúspěšnou část. Kroky 8 a 9 čekají na ruční ověření.
