# Účty, profil a obnova hesla

## Přihlášení návštěvníka a redakce

Ve výchozí šabloně již není potřeba zjišťovat typ přihlášení z URL. Posuzujeme odkazy generované CMS, ne vlastní odkazy vložené správcem webu.

| Úloha | Kritéria WCAG 2.2 | Automatický důkaz |
|---|---|---|
| Vybrat správný vstup i v seznamu odkazů | 2.4.2, 2.4.4, 2.4.6, 3.2.4 | `auth_accessibility_http` kontroluje titulek, H1, název formuláře, tlačítko a přímý přechod na druhý formulář před e-mailem. |
| Přihlásit se a opravit chybu | 1.3.1, 3.3.1, 3.3.8, 4.1.2 | Týž test ověřuje automatické vyplňování, vazbu na chybový text a zachování formuláře při neplatném tvaru vstupů. |
| Najít profil, administraci a odhlášení | 2.4.4, 3.2.3, 3.2.4 | `rcAccountRecoveryHttpChecks()` ověřuje hosta, návštěvníka a správce včetně vypnutých služeb. `build/unit_tests.php` ověřuje i autora, `build/runtime_audit.php` blok „Kam dál na webu“. |

Na localhostu 29. 12. 2026 zobrazil strom přístupnosti prohlížeče v patičce dva odlišné názvy odkazů. Na obou formulářích po přeskočení na obsah přešel Tab na odkaz k druhému přihlášení. V administraci vedl další Tab na e-mail, Shift+Tab zpět na odkaz a Enter otevřel návštěvnické přihlášení. Bez zadávání hesel.

Poslech v NVDA, kontrola správce hesel, kontrastu a zalamování zůstávají v [protokolu](../manual-test-protocol.md#volba-přihlášení). Důkazy samy nezvyšují hodnocení shody produktu.

## Správa účtů a jejich vazeb

RC2-199 až RC2-203, 2026-12-22. Rozsah: Uživatelé a role, editor, vazby na Blog, Form Builder, Rezervace a Obchod.

- **Vyhledat a rozlišit účet** (1.3.1, 2.4.4, 2.4.6, 4.1.2): pojmenované hledání s popisky polí, nadpis řádku, e-mail v názvech akcí a pojmenované stránkování. Z editoru se správce vrací k výběru a stránce.
- **Opravit nebo znovu posoudit změnu** (3.3.1, 3.3.3, 4.1.3): chyba u jména či přezdívky patří ke konkrétnímu vstupu. Po změně účtu v jiné kartě se načtou aktuální údaje s vysvětlením, nikoli neaktuální koncept. Neplatný účet při rezervaci není chyba času.
- **Smazat až po kontrole** (3.3.4): popis následků, výslovný souhlas a kontrola údajů účtu i členství při zápisu. Živá rezervace pro dnešek či budoucnost smazání zablokuje. Správce se dozví důvod bez zobrazení osobních údajů z rezervace.

Důkazy: `build/unit_tests.php` (filtry, oddělení potvrzení, změny dat), `rcUserDirectoryChecks()` v `build/rc_session_security_http.php` (druhá stránka, souběh, smazání a zachování historie), `build/rc_session_security_selftest.php` (selhání posledního zápisu a opakování bez ztráty vazeb), `build/runtime_audit.php`, `build/rc_reservation_mysql_selftest.php` a `build/shop_mysql_selftest.php`. Ověření klávesnicí, NVDA a zvětšením zůstává otevřené podle [protokolu](../manual-test-protocol.md).

V `build/rc_reservations_audit_selftest.php` ověřujeme také ruční rezervaci: seznam nabízí potvrzené zákazníky. Pokud už účet není potvrzený, server uloženou volbu odmítne, vysvětlí důvod a nevytvoří rezervaci ani záznam pro hosta.

## Registrace a obnova přístupu

RC2-194 až RC2-198, 2026-12-22. Rozsah: výchozí veřejná šablona, registrace, obnova hesla, přihlášení, profil, administrátorský profil a editace uživatelů. Nejde o prohlášení úplné shody.

| Úloha | Kritéria WCAG 2.2 | Co ověřujeme |
|---|---|---|
| Opravit údaje a heslo | 1.3.1, 3.3.1 až 3.3.3, 3.3.7 | Text chyby u konkrétního vstupu, zachování běžných údajů pouze správného účtu. Telefon je povinný jen se zapnutými Rezervacemi, což se projeví v názvu, nápovědě i při validaci. Hesla a jednorázové kódy se nevracejí. |
| Změnit oprávnění | 3.3.4, 4.1.2 | Volba role a veřejného profilu je odlišná od souhlasu. Po chybě není potvrzení předvyplněné. |
| Aktivovat dvoufázové ověření | 1.1.1, 2.1.1, 2.4.6, 3.3.8 | Nativní rozbalovací prvek, QR s textovým klíčem, možnost vložit kód, při chybě otevřený panel. Bez závislosti na skriptu nebo externí službě. |
| Dokončit obnovu a vrátit se k nákupu | 2.4.4, 3.3.1, 4.1.3 | Odkaz na novou žádost při chybě, sdělení o změně hesla, cesta z profilu k objednávkám bez Rezervací. |

Automatické důkazy: `build/unit_tests.php` (znaky a bajty, lokální PNG a náhradní postup), `rcAccountRecoveryHttpChecks()` v `build/rc_session_security_http.php` spouštěný přes `build/http_integration.php` (dvě karty, profil, změna role, chybný kód a opětovné potvrzení na dočasném účtu), `build/runtime_audit.php` (vazby chyb a viditelných ovládacích prvků). Obrázek QR se přizpůsobí šířce panelu. Při zvětšení ještě ověřit čitelnost obrázku i klíče.

Ruční ověření podle [protokolu](../manual-test-protocol.md) zbývá. Ověřit zejména reálný odečet po přesměrování a při chybě, vložení kódu z jiné aplikace, správce hesel a možnost dokončit časově omezené nastavení. Nezapisovat do důkazů žádný tajný klíč, kód ani odkaz z e-mailu.
