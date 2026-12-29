# Formuláře: vyplnění a odeslání návštěvníkem

## Vložené formuláře a ankety, RC2-421 až RC2-422

Vložený detail povoluje načtení pouze na vlastním webu. Formulář zachová při odeslání vložený režim a po úspěchu s nastaveným přesměrováním nabídne odkaz „Pokračovat“ v hlavním okně. Návštěvník tak nezůstane před stránkou zablokovanou v rámci. Přímý odkaz na formulář mimo rámec zůstává k dispozici.

`build/http_integration.php` porovnává hlavičky samostatné a vložené odpovědi včetně nonce, akci formuláře a ankety, skip link, výsledek odeslání a cíl pokračování. U PDF ověřuje i shodu reportovací politiky. Nejde o ruční důkaz oznámení stavu ani přechodu mezi dokumenty.

## Vyplnění a oprava polí

Dílčí podklad pro ACR, WCAG 2.2 AA. Rozsah: veřejný Form Builder ve výchozím motivu včetně vložené varianty. Nehodnotí obsah připravený redaktorem, správu odpovědí ani cílovou stránku po přesměrování. Nejde o prohlášení o úplné shodě.

| WCAG 2.2 | Změna a rozsah důkazu |
|---|---|
| 1.3.1, 1.4.1, 3.3.2, 4.1.2 | Formulář má název podle nadpisu. Text vysvětluje hvězdičku. Legenda povinné skupiny žádá nejméně jednu volbu, ne konkrétní první políčko. Popisky, nápovědy, chyby a odkazy mají jednoznačné cíle i při kolizi názvů. |
| 2.1.1, 2.4.3, 3.2.2 | Po splnění podmínky lze pole znovu ovládat. Skrytá větev se neodesílá se skriptem a server její hodnoty ignoruje i bez skriptu. Bez JavaScriptu jsou pole dostupná s přehledem podmínek. Změna volby nepřesouvá fokus. |
| 2.4.4, 3.3.1, 3.3.3, 4.1.3 | Po návratu ze serveru dostává souhrn chyb nebo potvrzení atributy pro zaměření. Souhrn odkazuje na ovládací prvky, u skupiny na první možnost. Obecná chyba nemá falešný odkaz. Ověření proti spamu je oddělené od stejnojmenné otázky. |
| 3.3.2, 3.3.7 | Výběr respektuje výchozí hodnotu a následně odpověď návštěvníka. Běžné volby a text zůstávají po chybě zachovány. Souhlas se nepředvyplňuje. Formulář upozorňuje na nové ověření, opětovné potvrzení souhlasu a nový výběr příloh. U souborů uvádí nastavený limit, případné typy a možnost více příloh. |

**Izolovaný důkaz:** `node build/rc_forms_visitor_selftest.js` spouští PHP validaci bez ukládání a vykresluje skutečnou šablonu. Kontroluje vazby v HTML, návrat hodnot a souhlasu, názvy vstupů a přepínání vnořených podmínek skutečným skriptem na simulovaných prvcích. Nepoužívá databázi ani síť.

**Zbývá ověřit ručně:** v běžné i vložené stránce projít formulář klávesnicí a s NVDA, zkontrolovat viditelnost fokusu při zvětšení, přečtení výsledku a návrat z odkazů na chybná pole. Vyzkoušet také vypnutý JavaScript, dvě skutečné přílohy, návrat z historie a opravu chyby v poli závislém na novém souhlasu. Test neprokazuje skutečné ohlášení čtečkou, přenos souborů ani přístupnost samotného početního ověření.
