# Diskuse a moderace komentářů (RC2-484, RC2-489)

Doplněk k [ACR blogu](blog.md). Nemění celkové hodnocení shody.

## Import z WordPressu (RC2-489)

- **1.3.1, 3.3.1, 3.3.2, 3.3.4:** Výběr cíle má připojenou nápovědu k přepsání názvu blogu. Popisek rozlišuje globální stránky od článků. Kontrola uvádí platnost náhledu; bez výslovného potvrzení zůstanou vybrané volby a chyba u políčka. Zrušení je tlačítko bez nutnosti souhlasu. Neplatný náhled nebo zaniklý cíl zastaví zápis a zobrazí důvod s dalším krokem.
- **Automaticky:** `rc_comment_moderation_selftest.php` kontroluje propojení nápovědy, neplatný i již použitý náhled, chybějící potvrzení, zrušení, cíl, návrat celé dávky při chybě a neveřejný koncept. **Ručně zbývá:** na testovacích datech s NVDA zkontrolovat význam výběru a hlášení chyby, poté zrušit náhled klávesnicí.

- **HTTP:** `rc2_wp_preview_http` ověřuje nahrání souboru, nápovědu, náhled bez zveřejnění cesty, chybějící potvrzení a oznámení po zrušení.

## Moderace (RC2-484)

- **1.3.1, 3.3.2, 4.1.3:** U neveřejného článku je vysvětlení propojené s výběrem řádku. Při smíšeném výběru živá oblast oznámí počet překážek schválení. Ostatní akce zůstanou dostupné. Bez skriptů pomůže text u akcí a server odmítne neproveditelnou dávku jako celek.
- **2.4.4, 3.3.4:** Hledání chápe i znaky `%` a `_` doslovně. Odkaz zachová název článku „0“ i adresu se znakem `#`. Při návratu na stránku skript zruší řádková i hromadná potvrzení smazání, aniž ruší výběr. Server dál vyžaduje potvrzení a kontroluje očekávaný stav.
- **3.3.1, 4.1.3:** Shodný stav není chyba moderace. Výjimka při odesílání oznámení správci po uložení komentáře nebrání návštěvníkovi dostat zprávu o přijetí.
- **3.3.4, import WordPressu:** Nový import WXR zachová schválené komentáře jako schválené a čekající ponechá v moderaci. Dříve uložené komentáře se nemění ani dodatečně nezveřejňují.

**Důkaz:** `php build/rc_comment_moderation_selftest.php` (SQLite v paměti, DOM, skutečné obsluhy včetně importu WXR, kontrola původních řádků a simulovaná pošta) a `node build/rc_comment_selection_selftest.js` (skript stránky s náhradou DOM). Neověřují souběžné zámky MySQL ani skutečnou čtečku.

**Ručně ověřit:** Klávesnicí a s NVDA vybrat veřejný i neveřejný řádek, ověřit hlášení a po zrušení druhého výběru dostupnost schválení. Zaškrtnout obě potvrzení, odejít a vrátit se historií bez odeslání. Zopakovat bez skriptů a ověřit zamítnutí nepotvrzeného smazání.
