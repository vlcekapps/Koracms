# Přesměrování: správa a veřejné odkazy

## Filtry a souběžné změny po RC.3

WCAG 4.1.3: stav po přidání, změně a smazání patří návratu z úspěšné akce ve stejné relaci. `build/http_integration.php` kontroluje skutečné smazání, zápis do logu a jediné potvrzení při opakovaném načtení. S NVDA ověřit oznámení po návratu a nepřítomnost starého úspěchu po obnovení.

WCAG 2.4.3, 2.4.4, 3.3.1, 3.3.3 a 3.3.7: vadný filtr má vlastní chybové sdělení místo řádků s akcemi. Při konfliktu se zadané hodnoty neztratí ani nezaloží nové pravidlo. Odkaz na cíl upozorňuje na nové okno. `build/rc_redirects_http.php` kontroluje odpovědi serveru a návratovou stránku; ručně ověřit fokus, opravu dotazu a čtení upozornění v seznamu odkazů NVDA.

Rozsah RC2-209 až RC2-213: správa v `admin/redirects.php` a chování návštěvnických odkazů. Nehodnotíme obsah cílových stránek jiných provozovatelů. Jde o dílčí důkazy, ne prohlášení o shodě celého CMS.

## Co ověřuje kód

| WCAG 2.2 | Chování | Důkaz |
|---|---|---|
| 1.3.1, 2.4.6, 4.1.2 | Pojmenované hledání, popisky polí, nadpis přehledu, tabulka s počtem výsledků a záhlavím řádků. | `build/runtime_audit.php`, `build/rc_redirects_http.php`: pojmenování filtru, stránkování a druhá strana výsledků. |
| 2.4.4 | Akce Upravit a Smazat obsahují pro čtečku starou cestu. Odkaz pro úpravu zachová hledání, typ i stránku. | HTTP kontrola názvu odkazu, jeho kontextu a prázdného výsledku. |
| 3.3.1, 3.3.2, 3.3.3 | Oprava hodnot v tomtéž editoru, shrnutí chyby, vazba pole na nápovědu i chybu. | HTTP odeslání neplatného cíle, kontrola ID pravidla, zadané hodnoty a `aria-describedby`. |
| 3.3.4 | Smazání má vlastní potvrzení. Při mezitím změněném pravidle se akce odmítne. | `build/http_integration.php` a `build/rc_redirects_http.php`: chybějící potvrzení, souběžná změna, počet návštěv. |

Veřejný GET ověřuje přesné pravidlo, obecnou variantu i přerušení cyklu. HEAD nesmí zvýšit počítadlo a POST nesmí přesměrování použít. Test indexu používá dočasnou tabulku na samostatném připojení. Ověřuje také opakovanou migraci, přejmenování zpět, původní počítadlo, dvě cesty se shodnými prvními 191 znaky a úklid pouze přesného cíle. Mazání ankety samostatně pokrývá `build/rc2_modules_selftest.php`.

## Ruční ověření zbývá

1. Jen klávesnicí vyhledat více než 25 pravidel, přejít na druhou stranu, upravit pravidlo, zrušit úpravu. Zkontrolovat viditelný fokus, pořadí a zachování filtrů.
2. V NVDA a Firefoxu přečíst záhlaví, seznam odkazů a formulářové prvky. Ověřit rozlišení akcí podle staré adresy, název potvrzení a vazbu na vysvětlení dopadu.
3. Zadat cíl bez úvodního lomítka. Ověřit dosažitelnost hlášení i pole, opravit bez opětovného vyplňování. Ve dvou kartách ověřit odmítnutí zastaralého potvrzení.
4. Při zvětšení 200 a 400 % a šířce 320 CSS px vyzkoušet dlouhou adresu. Ověřit dostupnost celého textu a akcí bez překrytí, případný vodorovný posun pouze uvnitř tabulky.
