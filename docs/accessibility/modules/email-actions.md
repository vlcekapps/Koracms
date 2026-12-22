# E-mailové odkazy a veřejná registrace

RC2-190 až RC2-193, 22. 12. 2026. Modulová příloha k WCAG 2.2 A/AA. Rozsah: výchozí šablona, registrace, ověření účtu, potvrzení a odhlášení odběru Newsletteru a Vývěsky. Nehodnotíme poštovní klienty ani obsah zpráv napsaný správcem.

| Kritéria | Chování CMS | Automatický důkaz |
|---|---|---|
| 1.3.1, 2.4.6, 3.3.2 | Viditelný nadpis, skupina s legendou, vysvětlení propojené s konkrétním tlačítkem. Odkaz zpět nemění stav. | `rc2_email_actions_http`, kontrola značek a ID v runtime auditu |
| 2.1.1, 3.3.4 | Nativní formulář bez skriptů. Pouhé otevření ani návrat neodhlásí odběratele. Před zápisem se znovu kontroluje shoda údajů. | HTTP testy Newsletteru a Vývěsky, `confirm_token_valid`, testy relace a transakce Vývěsky |
| 3.3.1 až 3.3.3 | Chyby jsou v souhrnu i u polí, telefon zachovává nápovědu. Kontaktní údaje zůstanou vyplněné, hesla se nevracejí. | `rc2_email_actions_http`: neplatné údaje, selhání pošty a opakování registrace |
| 4.1.3 | Po odeslání stavová zpráva nebo pojmenované upozornění. Bez opakovaných hlášení při psaní. | Výstup ve výchozí šabloně a HTTP odpovědi, nikoli hlasový výstup |

Ruční scénáře: [protokol](../manual-test-protocol.md). Ověřit pořadí fokusu a jeho viditelnost, hlášení po přesměrování, návrat z chyby a zalamování delších názvů při zvětšení. Automatické kontroly nedokládají úplnou shodu.
