# Newsletter: správa odběratelů v administraci

Dílčí záznam ACR pro WCAG 2.2 A a AA, 28. 12. 2026. Rozsah: přehled, detail, jednotlivé a hromadné akce s odběrateli. Veřejný odběr, editor a samotné rozesílky nejsou součástí tohoto hodnocení.

| Kritéria | Chování a dopad | Automatizovaný důkaz |
|---|---|---|
| 1.3.1, 2.4.4, 3.3.2 | Viditelný popisek hledání rozlišuje adresu, předmět a text. Počty u stavů respektují hledání. Filtr nemění příjemce nové rozesílky. Přehled zachovává hledání, stav a stránku při návratu z detailu. | PHP: hledání včetně znaků `_`, `%` a `+`, odkazy, výsledky bez odpovídající rozesílky a návrat po zániku poslední stránky. |
| 2.1.1, 2.4.3, 3.3.1, 3.3.3 | Pojmenované rolovatelné oblasti, skupiny s legendou, odkaz ze souhrnu na chybné pole, popis chyby přímo u potvrzení. Mimo viditelnou stránku se chyba nepřipisuje jinému odběrateli. | PHP: jedinečnost cílů popisků, odkazů a vazeb ARIA, chyba u konkrétního řádku nebo detailu, zobrazení pouze potvrzených odběrů. |
| 3.3.4, 3.3.7 | Server vyžaduje kontrolu výběru a pro ruční aktivaci navíc ověření zájmu. Smazání jednotlivce vyžaduje potvrzení pro jeho ID. Při opravě lze obnovit pouze nezměněný výběr na stejné stránce, nikoli souhlas. Bez skriptů lze použít výběr po řádcích. | PHP: odmítnutí chybějícího či cizího potvrzení, změny odběru a opakované obnovy. JS: smíšený stav, počty čekajících, vypnutí potvrzení a opakovaného odeslání pro již potvrzené adresy, reset obou souhlasů při změně výběru a reset potvrzení smazání při návratu historií. |
| 4.1.2, 4.1.3 | Počet vybraných a čekajících odběrů je živá textová informace. Výsledek odlišuje předání zprávy, chybu a přeskočení. K opakování se vybírají jen stále platné neúspěšné adresy. Úspěch nelze vyvolat pouhým parametrem URL. | PHP: částečný výsledek včetně výjimky při odesílání, změny odběru, výběru k opravě a jednorázového hlášení. |

Důkazy: `php build/rc_newsletter_admin_selftest.php` (skutečné šablony a obsluha požadavků, náhrady databáze a pošty) a `node build/rc_comment_selection_selftest.js` (skript výběru).

Otevřeno podle [ručního protokolu](../manual-test-protocol.md): klávesnicí s JS i bez něj projít výběr, návrat a opravu chyby; s NVDA a Firefoxem ověřit čtení výsledků a fokusu, při zvětšení zkontrolovat dlouhé adresy, kontrast a rolování. Dílčí automatizované důkazy nejsou prohlášením o plné shodě.
