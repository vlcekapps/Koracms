# Newsletter: správa odběrů a rozesílání

RC2-182 až RC2-189, 22. 12. 2026. Modulová příloha k WCAG 2.2 A/AA. Předmětem je veřejný odběr a rozhraní CMS pro správce, nikoli obsah zpráv ani přístupnost externího poštovního klienta.

| Oblast | Kritéria | Chování a důkaz |
|---|---|---|
| Veřejná žádost | 1.3.1, 1.3.5, 2.4.2, 3.3.1 až 3.3.3 | Titulek rozlišuje výsledek žádosti. Povinná pole mají popisky, e-mail podporuje automatické doplnění. Souhrn odkazuje na chybná pole i na nové ověření, aniž by správnou odpověď označil za chybu. U pole zůstává slovní popis násobení. Po chybě ověření či uložení zůstane adresa vyplněná. Při neplatném CSRF (403) dostane návštěvník nový formulář bez údajů z neověřeného požadavku. |
| Přijetí žádosti | 3.3.2, 4.1.3 | Stavová zpráva potvrzuje přijetí žádosti, nikoli doručení e-mailu. Vysvětluje potvrzení i postup při nedoručení. Izolovaný test porovnává výstup pro nový, čekající i potvrzený odběr včetně selhání pošty. Chyba uložení má samostatné upozornění a možnost opravy. |
| Potvrzení a odhlášení | 2.1.1, 2.4.2, 2.4.4, 3.3.2 až 3.3.4, 4.1.3 | [Odkaz v e-mailu](email-actions.md) otevře pouze přehled. Tlačítko funguje bez JS a má popis účinku i platnosti formuláře (30 minut, nikoli doba platnosti odkazu). Titulek a hlavní nadpis odliší přehled, úspěch a chybu. Po odmítnutí formuláře včetně neplatného CSRF stránka poradí, ze které zprávy znovu otevřít odkaz. Neplatný odkaz pro potvrzení nabízí také novou žádost. Odhlášení funguje i při vypnutém modulu. |
| Přehled a detail | 1.3.1, 2.1.1, 2.4.4 | Popisky, pojmenované rolovatelné tabulky, stránkování a názvy odkazů s e-mailem nebo předmětem. Bez JS funguje individuální výběr i tlačítka. HTTP a runtime audit. |
| Souhlas a změna dat | 3.3.1, 3.3.2, 3.3.4 | Potvrzení smazání i ruční aktivace, kontrola stavu všech vybraných záznamů, odmítnutí zastaralé dávky. Skript po změně výběru ruší potvrzení. Testy rc_comment_selection_selftest.js a rc_board_newsletter_integrity_selftest.php. |
| Editor | 1.3.1, 3.3.1–3.3.4 | Viditelná textová oblast s nápovědou i bez skriptů, chyby u polí, zachování textu bez souhlasu. Změna adresátů vynutí novou kontrolu. HTTP a izolovaný test PHP. |
| Výsledek | 4.1.3 | Text a role status nebo alert podle skutečného výsledku, počty předaných, neodeslaných a přeskočených zpráv. Izolovaný test simuluje i výjimku a odhlášení během rozesílání. |

Veřejná část: `build/rc_newsletter_public_selftest.php` načítá pole z vykresleného HTML, kontroluje vazby popisů a odkazů, opravu bez JS, limity a soukromí odpovědí. Šablona dostává čistou cestu bez parametrů, měření návštěv a vlastní vložené skripty jsou vypnuté. Test simuluje úložiště, poštu a následování přesměrování. Ověřuje jednorázový výsledek i odmítnutí záměny akce, vypršení formuláře, změny adresy a opakovaného odeslání. Skutečné HTTP hlavičky a databázový zápis ověřuje samostatná integrace.

Otevřeno: [ruční protokol](../manual-test-protocol.md), zejména NVDA/Firefox bez JS: po opravě e-mailu přejít ze souhrnu na nový příklad, ověřit čtení popisu a po potvrzení či odhlášení zkontrolovat oznámení výsledku a návrat v historii. Zbývá ověřit také fokus a reflow. Jde o dílčí důkazy, nikoli potvrzení plné shody.
