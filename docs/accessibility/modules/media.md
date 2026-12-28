# Média: knihovna a kolekce

RC2-364 až RC2-375, 2026-12-28. Rozsah: správa souborů v `admin/media.php`, přenos metadat a použití veřejných obrázků dalšími moduly. Jde o dílčí důkazy k WCAG 2.2 A/AA, ne o prohlášení plné shody.

## Ověřované chování

- **1.3.1, 2.4.6, 4.1.2:** skupiny polí mají názvy, výběr a akce odlišují konkrétní soubory; volba kolekce při nahrávání sděluje i viditelnost. Chybná pole odkazují na existující text chyby.
- **3.3.1 až 3.3.3:** neplatná licence nebo viditelnost má konkrétní vysvětlení. Po návratu z chybného uložení lze přečíst rozepsaný popis. Soubor pro upload se vybírá znovu.
- **3.3.4:** změna revize blokuje přepsání, smazání i použití neaktuálního výběru. Zveřejnění soukromého média, náhrada, mazání a odebrání kolekce vyžadují odpovídající potvrzení. Starý souhlas se nepřebírá jako obsah.
- **1.1.1:** CMS přenáší alternativní text a chrání vazbu na obrázek. Vhodnost jeho popisu pro daný kontext ověřuje redaktor.

## Automatické důkazy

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
