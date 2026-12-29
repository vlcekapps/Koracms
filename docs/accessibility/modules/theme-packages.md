# Přenos šablon v ZIPu

Dílčí podklady pro WCAG 2.2 A a AA. Dokládají chování serveru, nikoli plnou shodu administrace ani přístupnost obsahu dodané šablony.

| Činnost | Kritéria | Očekávané chování |
|---|---|---|
| Výběr ZIPu | 3.3.1, 3.3.2, 3.3.3 | Nápověda u pole Soubor ZIP má popsat jeden kořen šablony, `theme.json`, `assets/public.css` a limity. Chybný upload, překročení limitu, nesoulad položek nebo neplatný manifest vrací textovou chybu místo prázdného výsledku. |
| Import | 3.3.4 | Import nesmí nahradit existující šablonu. Kontrola celého balíčku předchází zápisu a teprve kompletní pracovní složka se přesune pod cílový název. |
| Export | 3.3.1, 3.3.3, 3.3.4 | Export používá uložené nastavení, nikoli náhled. Při chybě čtení, odkazu místo vlastního souboru, překročení limitů nebo neúplném zápisu nemá nabídnout neúplný ZIP. |

Limity pro přenos: ZIP nejvýše 6 MiB, rozbalená data celkem 5 MiB, nejvýše 48 souborů včetně manifestu, každý nejvýše 2 MiB. Až 48 prázdných záznamů složek se počítá samostatně.

**Automatizovaný důkaz:** `php build/rc_theme_package_selftest.php` ověřuje v dočasném stromu import ZIPu s kompresí deflate a složkami, opakovaný import, export bez komprese, obsah a nastavení, chybné údaje, rozdílné hlavičky, duplicity a limity. Odkaz ověří jen tam, kde systém dovolí jeho vytvoření. Test nahrazuje HTTP inspekci a úložiště nastavení; neověřuje prohlížeč ani skutečný upload. Ověřuje také nahrazení souboru na stejné cestě, aby platný balíček nekončil nesouvisející chybou čtení.

**Ruční ověření:** podle [protokolu](../manual-test-protocol.md) zkontrolovat ovládání klávesnicí, čitelnost nápovědy, vazbu chyby na pole, návrat fokusu, oznámení výsledku odečítačem a potvrzení rozsahu před stažením. Přenesené CSS a obsah posoudit samostatně.
