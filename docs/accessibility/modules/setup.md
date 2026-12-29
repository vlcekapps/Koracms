# Instalace a aktualizace Kora CMS

## Potvrzení zálohy (RC2-472)

WCAG 1.3.1, 2.4.6, 3.3.1 až 3.3.4, 4.1.2: před zápisem jsou čitelné obě verze, důsledky a instrukce. Nové potvrzení zálohy je povinné, není součástí konceptu a při chybě se znovu nezaškrtne. Souhrn odkazuje na označenou volbu, nápověda i chyba mají existující cíle. Zastaralé potvrzení se odmítne. Jednotlivé změny schématu nejsou automaticky vratné.

Důkazy: `build/rc_migration_selftest.php`, `build/rc_restore_mysql_selftest.php --isolated`, `migrate_confirm` a `migrate_login_redirect_http`. Ručně ověřte čtení verze, varování a potvrzení. Opakování po chybě zkoušejte jen na oddělené kopii.

Dílčí příloha WCAG 2.2 A/AA k RC2-432 až RC2-434. Rozsah: webový instalátor, potvrzení superadministrátorem, výsledek migrace a související přenos souborů. Obnova z externího databázového klienta ani přístupnost hostingu nejsou hodnoceny.

- **1.3.1, 2.4.4, 2.4.6, 3.3.1 až 3.3.3, 4.1.2:** skupiny polí mají legendy. Popisy profilů, omezení hesla a zprávy o chybě jsou propojené s poli. Odkaz ze souhrnu vede k příslušnému poli nebo k první doporučené volbě profilu. Správce zkontroluje zachované údaje a obě hesla zadá znovu.
- **2.4.1, 2.4.2, 3.3.4, 4.1.3:** migraci předchází potvrzení s upozorněním na zálohu. Výsledek je v titulku a v textu před přehledem. Neúspěch nevede na další spuštění bez potvrzení. Nelze slíbit vrácení již provedených změn schématu. Konfliktní soubory zůstanou k ruční kontrole.
- **Důkazy:** [izolovaná zkouška obnovy](../../../build/rc_restore_mysql_selftest.php) prověřuje instalaci se špatnými vstupy, obnovu obsahu, opakování migrace a odmítnutí částečné instalace, kolize souborů, nesprávného indexu a duplicity stránek. [HTTP integrace](../../../build/http_integration.php) a [runtime audit](../../../build/runtime_audit.php) kontrolují přihlášení a obrazovku před spuštěním migrace. Kontrola příkazové řádky nedokládá ohlášení webové stránky čtečkou. [Test zálohy](../../../build/rc_backup_mysql_selftest.php) simuluje i odmítnutí veřejně přístupného cíle.
- **Ruční kontrola:** podle [protokolu](../manual-test-protocol.md) projít pouze klávesnicí, s NVDA a Firefoxem a při zvětšení. Zejména ověřit fokus v souhrnu, výběr profilu, čtení výsledku a otevření podrobností.
