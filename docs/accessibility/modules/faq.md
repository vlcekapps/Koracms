# Znalostní báze (FAQ)

Dílčí příloha ACR, 26. 12. 2026, RC2-294 až RC2-303. Zahrnuje výchozí šablonu, redakci FAQ, kontrolu před smazáním a přenos dat. Nevztahuje se na správnost nadpisů, médií a odkazů ve vložených odpovědích ani na cizí šablony.

## Automatizované důkazy

- 1.3.1, 2.4.4, 2.4.6, 4.1.2: `build/rc_faq_integrity_http.php` ověřuje cíle ARIA, odlišné názvy větví, kontext odkazu na detail a otevřené odpovědi na druhé stránce.
- 3.3.1 až 3.3.3, 4.1.2, 4.1.3: `build/http_integration.php` kontroluje zachovanou poznámku, vazbu chyby na volbu i text, změnu odpovědi a jednorázové potvrzení. Samotný HTML test neprokazuje, co čtečka skutečně oznámí.
- 3.3.4: `build/rc_faq_integrity_http.php` ověřuje zastaralé potvrzení a vrácení změn po neúspěšném zápisu. `build/rc_faq_transfer_selftest.php` testuje záměnu vazeb při stejném počtu, izolaci dat, návrat Koše a starší formát. `build/rc_editor_publication_selftest.php` kontroluje redakční formuláře.

- 1.3.1 a 2.4.6: v editoru jsou poznámky rozdělené nadpisy podle odpovědí „Pomohlo“ a „Potřebuje doplnit“. HTTP scénář mění hlas a kontroluje nový nadpis i zobrazení vloženého textu bez interpretace HTML.

## Otevřené ověření

[Ruční protokol](../manual-test-protocol.md): klávesnice, NVDA s Firefoxem, zoom 200 a 400 %, úzké zobrazení, oznámení chyb a viditelný fokus. Nejde o potvrzení plné shody WCAG 2.2 AA.
