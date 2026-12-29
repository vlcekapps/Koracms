# Veřejný přehled změn Kora CMS

Dílčí příloha ACR pro `/changelog`, `/changelog.php` a výchozí šablonu, 29. 12. 2026. Nehodnotí vlastní šablony, společné rozvržení ani shodu celého webu.

## Dopad na návštěvníky

- **1.3.1, 1.3.2, 2.4.6:** článek má jeden hlavní nadpis. Přehled a verze mají nadpisy druhé úrovně, kategorie změn třetí. Úvod, odkazy, kód i všechny položky zůstávají na jedné stránce v původním pořadí. Prázdná verze má textové vysvětlení.
- **1.4.10:** souvislý text používá šířku sazby pro článek a seznamy změn přebírají z výchozí šablony zalamování dlouhých identifikátorů v kódu.
- **2.1.1, 2.4.1, 2.4.3, 2.4.4, 4.1.2:** pojmenovaná navigace obsahuje odkaz pro přeskočení přehledu. První čtyři verze jsou dostupné přímo. Nativní `details` se souhrnem „Starší verze“ skrývá pouze další odkazy, nikoli poznámky. Odkazy vedou na nadpisy verzí a z každé verze zpět na přehled. Cíle s `tabindex="-1"` nepřidávají kroky do pořadí tabulátoru. Navigace nevyžaduje JavaScript.
- **1.4.1, 2.4.2:** místo prázdné stránky při selhání čtení, neplatném UTF-8 nebo chybějícím viditelném textu použije kontroler společnou stránku 404 s titulkem, vysvětlením a doporučením zkusit načtení později. Nejde o dynamickou změnu stavu.

## Automatizovaný důkaz

[`php build/rc_changelog_selftest.php`](../../../build/rc_changelog_selftest.php) ověřuje výstup sdíleného parseru a výchozí šablony nad skutečným changelogem i krátkými vzorky. Kontroluje pořadí a cíle odkazů, úrovně nadpisů, obsah mimo rozbalovací prvek, hranici seznamu před verzí 3.3.1, duplicitní a prázdné verze i rozlišení neúspěšného načtení od platného dokumentu. Test nespouští HTTP obsluhu, databázi ani prohlížeč. Nedokládá samotný stavový kód ani chování fokusu.

## Zbývající ruční kontroly

Ve Firefoxu s NVDA projít nadpisy a navigaci. Klávesnicí přeskočit přehled, rozbalit starší verze, přejít na verzi 3.3.1 a vrátit se na přehled. Ověřit oznámení stavu, viditelnost a nezakrytí fokusu (2.4.7, 2.4.11). Při šířce 320 CSS px a zvětšení zkontrolovat zalomení odkazů i dlouhých úseků kódu, kontrast a velikost cílů (1.4.3, 1.4.10, 2.5.8). V izolované instalaci ověřit také chybovou odpověď a návrat na úvod.
