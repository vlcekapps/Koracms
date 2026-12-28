# Newsletter: správa odběrů a rozesílání

RC2-182 až RC2-189, 22. 12. 2026. Modulová příloha k WCAG 2.2 A/AA. Předmětem je veřejný odběr a rozhraní CMS pro správce, nikoli obsah zpráv ani přístupnost externího poštovního klienta.

| Oblast | Kritéria | Chování a důkaz |
|---|---|---|
| Veřejná žádost | 1.3.1, 1.3.5, 2.4.2, 3.3.1 až 3.3.3 | Titulek rozlišuje výsledek žádosti. Formulář označuje povinná pole, podporuje doplnění e-mailu a vysvětluje násobení. Souhrn odkazuje na chybná pole s přiřazeným popisem. Při chybě ověření zůstane adresa vyplněná a zobrazí se nový příklad. Důkaz: `build/rc_newsletter_public_selftest.php`. |
| Přijetí žádosti | 3.3.2, 4.1.3 | Stavová zpráva potvrzuje přijetí žádosti, nikoli doručení e-mailu. Vysvětluje potvrzení i postup při nedoručení. Izolovaný test porovnává výstup pro nový, čekající i potvrzený odběr včetně selhání pošty. Chyba uložení má samostatné upozornění a možnost opravy. |
| Potvrzení a odhlášení | 2.1.1, 2.4.4, 3.3.2 až 3.3.4 | [Odkaz v e-mailu](email-actions.md) otevře pouze přehled akce. Změnu provede až tlačítko s popisem účinku. Při neplatném odkazu lze znovu požádat o odběr nebo vyhledat odhlášení v poslední zprávě. Izolovaný test kontroluje vazby popisů, nápravu a odhlášení při vypnutém modulu. HTTP testy pokrývají skutečný zápis i zastaralou žádost. |
| Přehled a detail | 1.3.1, 2.1.1, 2.4.4 | Popisky, pojmenované rolovatelné tabulky, stránkování a názvy odkazů s e-mailem nebo předmětem. Bez JS funguje individuální výběr i tlačítka. HTTP a runtime audit. |
| Souhlas a změna dat | 3.3.1, 3.3.2, 3.3.4 | Potvrzení smazání i ruční aktivace, kontrola stavu všech vybraných záznamů, odmítnutí zastaralé dávky. Skript po změně výběru ruší potvrzení. Testy rc_comment_selection_selftest.js a rc_board_newsletter_integrity_selftest.php. |
| Editor | 1.3.1, 3.3.1–3.3.4 | Viditelná textová oblast s nápovědou i bez skriptů, chyby u polí, zachování textu bez souhlasu. Změna adresátů vynutí novou kontrolu. HTTP a izolovaný test PHP. |
| Výsledek | 4.1.3 | Text a role status nebo alert podle skutečného výsledku, počty předaných, neodeslaných a přeskočených zpráv. Izolovaný test simuluje i výjimku a odhlášení během rozesílání. |

Otevřeno: [ruční protokol](../manual-test-protocol.md), zejména NVDA/Firefox, návrat v historii prohlížeče, fokus a reflow. Jde o dílčí důkazy, nikoli potvrzení plné shody.
