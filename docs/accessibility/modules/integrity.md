# Kontrola integrity souborů

RC2-451: [Přehled](operational-health.md) čte pouze výsledek cronu odpovídající verzi privátního snímku. Chybějící, neplatný, nečitelný, dosud neporovnaný či zastaralý stav není shoda. Čas a počet změn jsou textové, odkaz výslovně spouští ruční kontrolu, ne nahrazení snímku (1.3.1, 1.4.1, 2.4.4). `build/rc_integrity_selftest.php` ověřuje i změny v podadresářích, odklad, neúplné čtení, nový snímek a nepřítomnost cest v souhrnu. Ruční porovnání nemění čas výsledku cronu.

Dílčí příloha ACR pro [kontrolu a potvrzení snapshotu](../../../admin/integrity.php) a [porovnání souborů](../../../lib/integrity.php). Posuzuje administrační postup, nikoli obnovu ze serverové zálohy.

## Dopad na přístupnost

- **1.3.1, 1.4.1, 2.4.4, 2.4.6:** odkaz ke kontrole vede na nadpis výsledku. Shoda i rozdíly jsou popsané slovy. Stručný souhrn uvádí počty, následují seznamy relativních cest podle druhu změny. Bez použitelného snapshotu se zobrazí jen rozbalovací seznam aktuálních souborů, nikoli závěr o shodě.
- **3.3.1, 3.3.3, 4.1.3:** chybějící, nečitelný a neúplný snapshot mají odlišné vysvětlení a další postup. Při neúplné kontrole se nezobrazí zdánlivě smazané soubory ani formulář. Chyby mají vlastní upozornění, výsledek kontroly a úspěch uložení stavovou zprávu. Dlouhé seznamy nejsou součástí živé oblasti.
- **3.3.2, 3.3.4, 4.1.2:** pojmenovaný formulář s legendou odlišuje vytvoření, obnovu a náhradu poškozeného snapshotu. Popisek a nápověda u povinného pole vysvětlují důsledky. Chybějící potvrzení vrátí odkaz z upozornění na nezaškrtnuté pole s místní chybou a vazbami `aria-invalid` a `aria-describedby`. Předchozí souhlas se nepřebírá.

## Změna výchozího stavu

Kontrola vyžaduje `settings_manage`. Uložení je navíc omezeno na administrátora nebo superadministrátora. Vyžaduje POST, CSRF, výslovný souhlas a stejný stav souborů i snapshotu jako při kontrole. Při změně je nutné nové posouzení. Nečitelný snapshot nelze přepsat. U poškozeného je před náhradou doporučena obnova ze zálohy. Nahrazení snapshotu neobnovuje obsah sledovaných souborů.

## Důkaz a meze

[Izolovaný CLI test](../../../build/rc_integrity_selftest.php) vykresluje stránku nad dočasným stromem bez DB. Kontroluje rozsah skenu, shodu, změny, vadná data, souběh, oprávnění, odmítnutí starého potvrzení, zápis i vazby popisků a chyb v HTML. Nahrazuje přihlášení, CSRF a protokol. Nenahrazuje [HTTP scénář](../../../build/http_integration.php) `integrity_snapshot_error_prevention_http`.

Ruční ověření zbývá: NVDA a Firefox, přeskočení navigace, přesun na výsledek a zpět k poli s chybou, ohlášení stavů po načtení, ovládání seznamu klávesnicí, viditelnost fokusu a čitelnost dlouhých cest při zvětšení 200 až 400 %.
