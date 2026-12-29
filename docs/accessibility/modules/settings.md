# Nastavení webu a modulů

Dílčí příloha WCAG 2.2 A/AA pro RC2-438 a RC2-439. Rozsah: Nastavení webu, Správa modulů a odeslání jejich formulářů. Na styl a obsah zvoleného webu se výsledek nepřenáší.

## Navigace a prevence chyb

- **1.3.1, 2.4.4, 2.4.6:** odkazy na sekce vedou na existující skupiny. Domovské widgety mají odkaz na správnou obrazovku. Popis každého profilu je spojen s jeho volbou.
- **3.3.1, 3.3.2, 3.3.3, 4.1.2:** server porovná zadané celé číslo s uvedenými mezemi. Souhrn s odkazy a lokální zprávy doplňují název pole a nápovědu. Při opravě zkontrolujte i případné soubory: prohlížeč je do nového formuláře neobnovuje.
- **3.3.4:** při běžné chybě zůstanou vyplněné hodnoty, nikoli potvrzení přepsání předvoleb. Konflikt verze nebo neúplné doručení se řeší jinak: nic se neuloží a formulář ukáže aktuální data. Při chybě výměny obrázku zůstane dostupný původní soubor.
- **4.1.3:** souhrn používá upozornění a úspěch stavovou zprávu. Ohlášení po novém načtení závisí na kombinaci prohlížeče a čtečky a vyžaduje ruční ověření.

## Důkazy a omezení

[HTTP integrace](../../../build/http_integration.php): `settings_save_http`, `settings_modules_http`. Kontroluje uložení a odmítnutí staré konfigurace, vstup mimo povolené meze, nápovědy, nepotvrzený profil po chybě, soubory a zachování předvoleb vypnutého Chatu. [Runtime audit](../../../build/runtime_audit.php) kontroluje také odkazy, značku jednorázového potvrzení a zapojení revize.

Zbývá [ruční průchod](../manual-test-protocol.md) po klávesnici, NVDA s Firefoxem, přiblížení a skutečná obnova konceptu. Automatická kontrola HTML není důkazem hlasového výstupu ani úplné shody.
