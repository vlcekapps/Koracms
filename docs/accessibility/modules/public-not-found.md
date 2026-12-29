# Veřejná stránka 404

Dílčí podklady pro WCAG 2.2 A a AA. Platí pro HTML odpovědi přes `renderPublicNotFoundPage()`, nikoli pro souborové, JSON nebo administrační chyby.

| Oblast | Kritéria | Očekávaný výsledek |
|---|---|---|
| Identifikace chyby | 1.3.1, 1.4.1, 2.4.2, 2.4.6, 3.1.1 | Dokument má češtinu, titulek s kódem 404, názvem chyby a webu. Viditelný text a jediný hlavní nadpis vysvětlují nedostupnost, aniž by se spoléhaly na barvu. Zůstává i konkrétní vysvětlení modulu. |
| Přeskočení navigace | 2.1.1, 2.4.1, 2.4.3, 2.4.7 | První odkaz přeskočí hlavičku na `main#obsah`. Cíl má `tabindex="-1"`, takže může přijmout fokus bez další zastávky při tabulátoru. Načítají se společné styly fokusu a styly aktivní šablony. |
| Další postup | 2.4.4, 2.4.5, 2.4.6, 3.2.3 | Hlavní navigace neoznačuje běžnou položku jako aktuální. Navigace „Kam dál?“ vede na úvod a vyhledávání, na kontakt jen při zapnutém modulu. Návrat nevyžaduje historii prohlížeče ani JavaScript. |

**Automatizovaný důkaz:** `php build/rc_public_not_found_selftest.php` spouští skutečný renderer v PHP CLI pro GET a HEAD. Ověřuje stav 404, prázdné tělo HEAD, volání helperů hlaviček, výsledný DOM, kořen webu i podadresář a dědění view šablonou `civic`. Kontroluje, že do HTML neprojdou parametry chybného požadavku, canonical ani `og:url` a že se nespustí měření návštěv běžného obsahu. Na PHP 8.0 ověřuje i vykreslení bez inicializované relace a s neplatným náhledem v relaci anonymního návštěvníka. Úklid náhledu musí zachovat ostatní data.

**Rozsah ověření:** test nahrazuje nastavení, položky hlavní navigace, statistiky a odesílání hlaviček. Skutečné HTTP hlavičky, dostupnost odkazů a provozní navigaci je třeba ověřit v integraci. Podle [ručního protokolu](../manual-test-protocol.md) zbývá vyzkoušet čtení nadpisů a navigací odečítačem, přeskočení na hlavní obsah, viditelný fokus, kontrast a zvětšení. Nejde o potvrzení plné shody.
