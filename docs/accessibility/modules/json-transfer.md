# Přenos dat JSON a kontrola účtu obchodu

RC2-400 až RC2-406, 28. 12. 2026. Dílčí doklady pro WCAG 2.2 A a AA, nikoli potvrzení plné shody.

| Rozhraní | Kritéria | Očekávaný výsledek a automatizovaná kontrola |
|---|---|---|
| Kontrola exportu | 1.3.1, 2.4.6, 3.3.2, 3.3.4 | Skupiny s legendami oddělují rozsah od potvrzení. Popis uvádí citlivé údaje včetně soukromých dotazů. Odběry a obchod nejsou výchozí. Bez potvrzení nevznikne soubor. HTTP test porovnává výchozí a rozšířený JSON. |
| Import | 3.3.1 až 3.3.4, 4.1.2, 4.1.3 | Ovládací prvky mají názvy a nápovědu, výsledky mají nadpis a seznam. Přenos nastavení, odběrů a obchodu se volí samostatně. Server nepřebírá potvrzení ze souboru. HTTP dokládá výsledek v DOM, ne skutečné přečtení. |
| Odběry | 3.3.4 | Testy ověřují nové odkazy bez přenosu tokenů, zachování místních adres, odmítnutí neúplných vazeb kategorií a opakovaný přenos. |
| Platební metoda | 3.3.1, 3.3.3, 3.3.4 | Při rozdílném čísle a IBAN je třeba opravit číslo nebo nechat označení prázdné. Běžný popisek je možný. Import neaktivuje platby. Izolovaný test ověřuje rozhodnutí validátoru a stav uložených dat. `build/shop_http.php` ověřuje odkaz k poli a dostupnost metody v pokladně. `build/shop_invoice_selftest.php` porovnává kontrolu QR a pokladny. |

Důkazy: `build/rc_json_transfer_selftest.php`, `build/rc_board_file_boundary_selftest.php`, `build/rc_json_transfer_http.php` v HTTP integraci, kontroly formulářů a oprávnění v `build/runtime_audit.php`.

Otevřené ověření: [ruční protokol](../manual-test-protocol.md), zejména návrat fokusu po chybě, oznámení seznamu výsledků a použitelnost při zvětšení. Přístupnost obsahu přeneseného od autora vyžaduje samostatnou kontrolu.
