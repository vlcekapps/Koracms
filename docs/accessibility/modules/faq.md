# Znalostní báze (FAQ)

## Návrat k otázkám a oprava hodnocení po RC.3

- WCAG 1.3.1, 2.4.2, 2.4.3, 3.3.1 a 3.3.3: vyhledávací oblast má název, chyba se váže na hledání nebo kategorii. Titulek rozliší další stránky. Návrat z detailu směřuje k nadpisu výsledků bez dodatečného zúžení na kategorii otázky.
- WCAG 3.3.7 a 4.1.3: po změně odpovědi zůstane poznámka, nikoli stará volba. Potvrzení různých otázek jsou samostatná a jednorázová. Důkaz: `build/rc_faq_integrity_http.php` a scénáře FAQ v `build/http_integration.php`.
- Ručně ověřit s NVDA návrat na první i další stránku, přečtení chyby dlouhé poznámky, přechod k odpovědi a oznámení potvrzení ve dvou kartách.

Dílčí příloha ACR, 26. 12. 2026, RC2-294 až RC2-303. Zahrnuje výchozí šablonu, redakci FAQ, kontrolu před smazáním a přenos dat. Nevztahuje se na správnost nadpisů, médií a odkazů ve vložených odpovědích ani na cizí šablony.

## Změny odpovědí a práce ve více oknech (RC2-485 až RC2-487)

- 1.3.1, 2.1.1, 2.4.4: pojmenovaná oblast tabulky, ovládání pro danou stránku, filtr zahrnující podkategorie a návrat z editoru se zachováním kontextu.
- 3.3.1, 3.3.3, 3.3.4, 4.1.2, 4.1.3: editor po konfliktu odkáže na aktuální verzi v novém panelu. Rozepsanou odpověď lze zkopírovat, ne přepsat změny jiného správce. Schválení i hromadná změna kontrolují původní výběr. Hlas vyžaduje aktuální znění odpovědi.
- Důkazy: `build/unit_tests.php` (rozlišení změny textu a interních metadat), `build/rc_faq_integrity_http.php` (druhá stránka, odkazy, redakční konflikt, schvalovací fronta a celistvost dávky), `build/http_integration.php` (formulář bez verze a opakované hodnocení).

## Automatizované důkazy

- 1.3.1, 2.4.4, 2.4.6, 4.1.2: `build/rc_faq_integrity_http.php` ověřuje cíle ARIA, odlišné názvy větví, kontext odkazu na detail a otevřené odpovědi na druhé stránce.
- 3.3.1 až 3.3.3, 4.1.2, 4.1.3: `build/http_integration.php` kontroluje zachovanou poznámku, vazbu chyby na volbu i text, změnu odpovědi a jednorázové potvrzení. Samotný HTML test neprokazuje, co čtečka skutečně oznámí.
- 3.3.4: `build/rc_faq_integrity_http.php` ověřuje zastaralé potvrzení a vrácení změn po neúspěšném zápisu. `build/rc_faq_transfer_selftest.php` testuje záměnu vazeb při stejném počtu, izolaci dat, návrat Koše a starší formát. `build/rc_editor_publication_selftest.php` kontroluje redakční formuláře.

- 1.3.1 a 2.4.6: v editoru jsou poznámky rozdělené nadpisy podle odpovědí „Pomohlo“ a „Potřebuje doplnit“. HTTP scénář mění hlas a kontroluje nový nadpis i zobrazení vloženého textu bez interpretace HTML.

## Otevřené ověření

[Ruční protokol](../manual-test-protocol.md): klávesnice, NVDA s Firefoxem, zoom 200 a 400 %, úzké zobrazení, oznámení chyb a viditelný fokus. Nejde o potvrzení plné shody WCAG 2.2 AA.
