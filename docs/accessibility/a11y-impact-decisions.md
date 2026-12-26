# Accessibility Impact Decisions

Tento soubor je stručný auditní deník pro změny přístupnostně citlivého kódu, které po vyhodnocení nemění stav kritéria ve WCAG matici, nevytvářejí novou položku backlogu ani nový ruční scénář. Skutečný nález nebo změna stavu patří přímo do `wcag-22-aa-conformance.md`, `acr-vpat-wcag-draft.md`, `a11y-remediation-backlog.md` a `manual-test-protocol.md`.

Záznam je povinný u nového nebo podstatně změněného formuláře, dialogu, ovládacího prvku, tabulky, média, embedu, live regionu, autentizace, časového limitu, řazení, exportu, mazání nebo jiné datově dopadající akce, pokud stejný commit neaktualizuje některý z hlavních accessibility dokumentů. `build/accessibility_conformance_audit.php` kontroluje tuto návaznost i aktualizovaný automatizovaný důkaz.

## Povinná osnova

- Datum a rozsah:
- Dotčená kritéria:
- Rozhodnutí:
- Automatizovaný důkaz:
- Ruční ověření nebo zbývající riziko:

## Rozhodnutí

### 2026-12-26: Galerie a izolované testy

- Datum a rozsah: RC2-304 a RC2-305. Testovací SQLite a tvorba náhledů a WebP v `lib/gallery.php`.
- Dotčená kritéria: `1.1.1`, `1.3.1`.
- Rozhodnutí: končí pouze zastaralé uvolňování objektů GD, nemění se zdrojové soubory, alternativní texty, šablony ani ovládání. Testovací databáze není součástí webu. Bez změny stavu v matici.
- Automatizovaný důkaz: `build/rc_media_security_selftest.php` ověřuje velikost náhledu, formát WebP a generování bez upozornění na zastaralé funkce. `build/rc_editor_publication_selftest.php` ověřuje redakční formuláře.
- Ruční ověření nebo zbývající riziko: obsahovou správnost alternativního textu nadále ověřuje autor fotografie.

### 2026-12-12: Samostatné ověření formulářů a oprava chyb v Kontaktu

- Datum a rozsah: RC2-110 až RC2-112. Deset veřejných formulářů s matematickou otázkou, souhrn Kontaktu a pole Formulářů se shodnými technickými názvy.
- Dotčená kritéria: `1.3.1`, `2.1.1`, `2.2.1`, `3.3.1`, `3.3.2`, `3.3.3`, `3.3.7`, `4.1.2`, `4.1.3`.
- Rozhodnutí: návštěvník nemusí znovu vyplňovat příklad jen proto, že na jiné kartě otevřel formulář. Skrytý identifikátor nezavádí ovládací prvek pro klávesnici ani odpočet. Po neúspěšném pokusu je nutný nový výpočet. V Kontaktu lze přejít z chyby na příslušné pole. Chyba ověření se neváže na vlastní datové pole téhož jména. Bez zvýšení stavu v hlavní matici.
- Automatizovaný důkaz: `build/unit_tests.php`, `build/theme_view_audit_selftest.php`, běhová kontrola POST formulářů, `contact_topics_and_reply_http`, `public_form_submit_http` a izolovaný test přihlášené rezervace.
- Ruční ověření nebo zbývající riziko: klávesnice, NVDA/Firefox a zoom podle [protokolu](manual-test-protocol.md#ověření-ve-více-kartách-rc2-110-až-rc2-112) zatím neověřeny. Změna neřeší obtížnost samotného výpočtu pro některé uživatele ani vypršení relace.

### 2026-12-12: Import staršího JSON bez nepovinných polí

- Datum a rozsah: RC2-109. Potvrzený import v administraci bez změny rozhraní, souborového formátu nebo oprávnění.
- Dotčená kritéria: `3.3.1`, `3.3.2`, `3.3.4`, `4.1.3`.
- Rozhodnutí: chybějící nepovinný údaj není chyba souboru. Do výstupu nepatří technické varování. Přístupný popis, potvrzení před zápisem, hlášení neplatného souboru i výsledek importu se nemění. Bez zvýšení stavu v hlavní matici.
- Automatizovaný důkaz: `json_import_utf8_http` v `build/http_integration.php` ověřuje prázdný vstup, odmítnutí bez potvrzení, hlášení výsledku a údaje článku po importu. `build/runtime_audit.php` kontroluje volitelná pole.
- Ruční ověření nebo zbývající riziko: se čtečkou ověřit, že po importu kopie staršího exportu lze najít souhrn a nejsou hlášeny chyby chybějících volitelných údajů.

### 2026-12-12: Čitelnost exportovaných buněk CSV

- Datum a rozsah: RC2-107 a RC2-108. Odpovědi formulářů, výsledky anket, statistiky obsahu a auditní log.
- Dotčená kritéria: `1.3.1`, `1.3.2`, `3.3.4`. Hodnotíme vazbu dat na záhlaví a zachování potvrzení exportu, nikoli přístupnost externího tabulkového procesoru.
- Rozhodnutí: zachovat záhlaví, pořadí, oddělovač i záporné číselné hodnoty. Rizikový text dostává při exportu apostrof, který může čtečka vyslovit. Příručka popisuje jeho význam. Způsob stažení, ověření oprávnění a povinné potvrzení se nemění. Bez zvýšení stavu v hlavní matici.
- Automatizovaný důkaz: `build/unit_tests.php` načítá zpět řádek se zalomením, uvozovkou, oddělovači a koncovou prázdnou buňkou. `build/runtime_audit.php` hlídá sdílený zápis. `build/http_integration.php` kontroluje potvrzení, hlavičky a obsah CSV.
- Ruční ověření nebo zbývající riziko: ověřit v používaném tabulkovém procesoru s NVDA, že se po importu víceřádkového textu nezmění sloupce a že se správně čtou záhlaví i následné buňky.

### 2026-12-12: Jméno u komentáře, podpis autora a navigace ve výpisech

- Datum a rozsah: RC2-101 až RC2-106. Veřejný Blog, Autoři, Novinky a Ankety, nastavení moderace, vlastní profil, editor uživatele a sdílené stránkování na webu a v administraci.
- Dotčená kritéria: `1.3.1`, `1.4.10`, `2.1.1`, `2.4.3`, `2.4.4`, `2.4.7`, `2.5.3`, `3.3.1`, `3.3.2`, `4.1.2`.
- Rozhodnutí: pole jména uvádí, že je veřejné, a e-mail vysvětluje svůj neveřejný účel. Nápověda u chyby zůstane dostupná spolu s chybou. U přezdívky a slugu je popsán veřejný dopad, u moderace podmínky schválení. Číselný odkaz obsahuje ve svém názvu číslo a počet stran, aktuální strana není odkaz. Mezery v řadě nejsou ovládací prvky. Odkazy „Zobrazit novinku“ rozlišuje i titulek. Bez zvýšení stavu v hlavní matici.
- Automatizovaný důkaz: `build/unit_tests.php` ověřuje jméno, e-mail účtu a krátké i dlouhé stránkování. `build/runtime_audit.php` kontroluje formuláře, nápovědy a veřejné načítání komentářů. `build/rc_public_identity_http.php` a `build/http_integration.php` rozlišují hosta, vlastní účet, moderátora a autora bez jména, ověřují chyby a vazby polí.
- Ověření v prohlížeči 12. 12. 2026: na localhostu po Enteru na odkazu Archiv zůstalo v hledání Anket `0` i v odkazu zpět. V Novinkách měl první Tab cíl „Přeskočit na obsah“. Z číselného odkazu přešel Tab na „Starší“, Enter otevřel druhou stránku. Strom přístupnosti obsahoval „Stránka 2 z 2“, „Novější“ na první stranu a odlišné titulky u odkazů „Zobrazit novinku“.
- Ruční ověření nebo zbývající riziko: čtení nápověd a chyb v NVDA/Firefox, seznam odkazů, viditelný fokus a zalomení při 400 % podle `manual-test-protocol.md`. Automatické testy nedokládají reálný výstup čtečky ani chování vlastních motivů.

### 2026-12-12: Údržba webu, přístup k RSS a samostatný přepis

- Datum a rozsah: RC2-94 až RC2-100. Nastavení údržby, systémová stránka, App Market, RSS, mapa webu, kapitoly a přepis podcastu.
- Dotčená kritéria: `1.3.1`, `1.4.10`, `2.4.1`, `2.4.2`, `2.4.4`, `2.4.7`, `3.3.2`, `4.1.2`.
- Rozhodnutí: obě pole nastavení mají nápovědu. Zpráva pro návštěvníky má neprázdný výchozí text, zachová řádky a dovolí zalomení dlouhého slova. Přepis poskytuje přeskočení na obsah, nadpis a návrat s názvem epizody. Náhledy, strojové výstupy a stav údržby nemění ovládání veřejných formulářů. Bez zvýšení stavu v hlavní matici.
- Automatizovaný důkaz: `build/rc_maintenance_http.php` kontroluje nápovědu a zprávy pro jednotlivé role. `build/http_integration.php` ověřuje vazby nadpisu, cíl přeskočení, stylopis, návrat na epizodu a nedostupnost skrytého přepisu. Testy RSS načítají výsledné XML, test Koše ověřuje přítomnost cílů v mapě webu.
- Ověření v prohlížeči 12. 12. 2026: na lokální stránce údržby první Tab vybral odkaz „Přeskočit na obsah“, Enter přesunul fokus na hlavní oblast `#obsah`. Při šířce 320 CSS px byl fokus viditelný a výchozí zpráva nevyžadovala vodorovný posuv.
- Zbývající ruční ověření: NVDA ve Firefoxu, dlouhá vlastní zpráva, přepis a zvětšení 200–400 % podle protokolu. Vlastní přepis a alternativy vložených médií jsou odpovědností autora.

### 2026-12-12: Viditelnost alb, popisy fotografií a dostupné cíle

- Datum a rozsah: Galerie, náhledy, widgety, výběr obsahu, dynamické karty, vyhledávání a obnova nastavení v požadavku. RC2-88 až RC2-93.
- Dotčená kritéria: `1.1.1`, `1.3.1`, `1.4.1`, `2.4.4`, `2.4.6`, `3.3.2`, `4.1.2`.
- Rozhodnutí: odkaz na album pojmenovává viditelný nadpis, obálka má prázdný alt. Samostatná fotografie přebírá vlastní alternativní text. Zděděné skrytí je pojmenované textem a přehled nenabízí nefunkční veřejný odkaz. Odkazy na nedostupné položky nemají zůstávat ve výsledcích a dynamických kartách. Beze změny stavu v matici.
- Automatizovaný důkaz: `build/rc2_modules_http.php` kontroluje nadpisy a obálky, popis na detailu, v albu, widgetu, článku i JSON výběru a stav v administraci. `build/rc_bulk_trash_http.php` ověřuje odebrání a návrat výsledků. `build/unit_tests.php` pokrývá skloňování počtů i vypnuté moduly.
- Výběr alba: stav je součástí textu volby, nápověda popisuje dopad neveřejného alba. Ztracená volba nerozšíří zdroj widgetu. `build/rc2_modules_http.php` ověřuje vazbu nápovědy, text stavu a explicitní změnu rozsahu. Oprava mezipaměti nemění ovládání.
- Ruční ověření nebo zbývající riziko: není ověřeno s NVDA a zvětšením. Výstižnost popisu je odpovědností autora, zejména u starších fotografií bez vyplněného alternativního textu.

### 2026-12-12: Galerie, obnova hierarchie a výběr pro ZIP

- Datum a rozsah: přesun alb, podalb a fotografií, skupiny filtrů, obnova a trvalé smazání, export ZIP. RC2-86 a RC2-87.
- Dotčená kritéria: `1.3.1`, `2.1.1`, `2.4.6`, `2.5.3`, `3.3.1`, `3.3.2`, `3.3.3`, `3.3.4`, `4.1.2`, `4.1.3`.
- Rozhodnutí: popis před potvrzením rozlišuje přesun a export. Fotografie má potvrzení vázané na řádek, pojmenovanou skupinu a chybu. Obnova je výslovná pro každou položku. Koš textem vysvětluje pořadí při blokované obnově a trvalém odstranění. Beze změny stavu v matici.
- Automatizovaný důkaz: `build/rc2_modules_http.php` ověřuje odmítnutí nepotvrzené akce, popisek a chybový stav, obsah ZIPu, dostupnost fotografie, pořadí obnovy i ochranu originálu. `build/rc2_modules_selftest.php` ověřuje i neaktuální editor, `build/runtime_audit.php` návaznost na bezpečný úklid.
- Ruční ověření nebo zbývající riziko: ověřit se čtečkou rozlišení fotografie, přechod mezi výběrem a akcemi, oznámení chyby u podalba a přehled Koše při zvětšení.

### 2026-12-12: Obnovitelné hromadné akce a potvrzení u konkrétního řádku

- Datum a rozsah: Stránky, Události, Vývěska, Ke stažení, jídelní lístky a Ankety, související přehledy, schvalování Vývěsky a Koš. Registr RC2-79 až RC2-85.
- Dotčená kritéria: `1.3.1`, `2.1.1`, `2.4.6`, `2.5.3`, `3.3.1`, `3.3.2`, `3.3.3`, `3.3.4`, `4.1.2`, `4.1.3`.
- Rozhodnutí: přesun výběru do Koše je vratný. Stav obsahu je textový, filtry mají pojmenovanou skupinu a výsledek akce se zobrazí po návratu. U stránky a ankety se potvrzuje konkrétní položka i bez JavaScriptu. Chyba patří k příslušnému políčku a nepřebírá se starý souhlas. Koš upozorňuje na dopad trvalého smazání. Bez zvýšení stavu v hlavní matici.
- Automatizovaný důkaz: `build/rc_bulk_trash_http.php` a `build/http_integration.php` ověřují přesuny, obnovu, zachování dat, názvy ovládacích prvků a vazby chyb v HTML. Doplňují je `build/unit_tests.php`, `build/rc_download_integrity_selftest.php` a kontrola `rc2_bulk_trash_contract` v runtime auditu.
- Ruční ověření nebo zbývající riziko: s NVDA a Firefoxem projít výběr klávesnicí, rozlišení řádků, opravu nepotvrzené akce, oznámení výsledku a návrat k výběru. Zbývá ověřit také zoom a přeskupení obsahu v úzkém okně.

### 2026-12-12: FAQ, hromadný Koš a schvalování obsahu

- Datum a rozsah: editor, kategorie a přehled FAQ, hromadné akce FAQ a Novinek, schvalovací fronta a přehledy administrace. Registr RC2-72 až RC2-78.
- Dotčená kritéria: `1.3.1`, `2.1.1`, `2.4.6`, `2.5.3`, `3.3.1`, `3.3.2`, `3.3.3`, `3.3.4`, `3.3.7`, `4.1.2`, `4.1.3`.
- Rozhodnutí: otázky mají textový stav, pojmenované filtrování, konkrétní názvy akcí a potvrzení svázané s otázkou. Výběr se nemaže nevratně. Chyba zachová hodnoty, nikoli souhlas; nedostupná otázka zobrazí pouze odeslané texty s vysvětlením a zakázaným uložením. Pole odpovědi je dostupné i bez JS. Po inicializaci vizuálního editoru přebírá název, povinnost a popis chyby editovatelná oblast. Neaktuální schválení má textové upozornění. Bez zvýšení stavu v hlavní matici.
- Automatizovaný důkaz: `build/rc_faq_integrity_http.php`, `build/rc_news_integrity_http.php`, `build/http_integration.php`, `build/unit_tests.php` a `rc2_faq_and_approval_integrity` v runtime auditu. HTTP/DOM kontroluje skutečné cíle ARIA, prázdnou odpověď, textovou zálohu, zachování hodnot, neobnovené potvrzení, dostupné akce podle role, Koš a návrat po chybě. `build/rc_editor_autosave_selftest.js` spouští skutečné skripty s náhradou Quillu i bez něj. Ověřuje přenos popisku a chyb a obnovu obsahu i prázdné odpovědi v zobrazeném poli.
- Ruční ověření nebo zbývající riziko: NVDA ve Firefoxu, ovládání Quillu a jeho lišty klávesnicí, návrat po chybě, zoom a reflow zůstávají k průchodu. Automatické testy nedokládají úplnou shodu s WCAG.

### 2026-12-12: RC audit Novinek, spolehlivé uložení a potvrzený Koš

- Datum a rozsah: `admin/news_save.php`, `admin/news_form.php`, přehled a samostatný přesun Novinek do Koše, snapshot revizí. Registr: `docs/rc2-module-audit-2026-09.md`, RC2-67 až RC2-71. Schéma, veřejné URL ani `VERSION` se nemění.
- Dotčená kritéria: `1.3.1`, `3.3.1`, `3.3.3`, `3.3.4`, `3.3.7`, `4.1.2`, `4.1.3`.
- Rozhodnutí: provozní chyba zachovává běžné texty, metadata a publikační data pro konkrétní editor, nikoli CSRF nebo souhlasy. Nedostupná novinka poskytne texty k záchraně, alert a nedostupné tlačítko s existujícím popisem; neodhalí cizí uložený obsah. Smazání má vlastní fieldset/legend, label s názvem novinky, čerstvý checkbox `confirm_news_delete_ID` a field-level chybu. Filtr má pojmenovaný fieldset ve stávajícím vizuálním stylu. Koncept je pojmenován textem a lze jej filtrovat; publikovaný stav autora se při běžné editaci tiše neztratí. Stav hlavní WCAG matice se nezvyšuje na Supports.
- Automatizovaný důkaz: `build/rc_news_integrity_http.php` volá skutečné handlery, vyvolává cílené chyby MySQL zápisu, revizí a redirectu a porovnává řádky včetně tokenu i historie. DOM ověřuje jedinečné cíle ARIA, zachování dat, chyby a čerstvé potvrzení. Scénáře pokrývají vlastní/cizí novinku pod autorem, zákaz obejití schválení, Koš, HTTP metody, CSRF a vypnutý modul. `build/unit_tests.php` ověřuje snapshot publikačních dat bez náhledového tokenu. Zapojení chrání `build/runtime_audit.php`; vše běží v `composer ci:module-ready`.
- Ruční ověření nebo zbývající riziko: NVDA/Firefox, klávesnice, zoom/reflow a vlastní šablony zůstávají ručním krokem. DOM není certifikace. Sekvenční HTTP scénáře ani locking read nedokazují slučování souběžných editací; content lock a domluva autorů zůstávají důležité. Doručení moderátorského e-mailu se tímto blokem neprohlašuje za ověřené.

### 2026-10-19: Jednotný čas viditelnosti Vývěsky

- Rozsah: kontrola přílohy `board/file.php`, administrační náhled/evidence zveřejnění, schválení/obnova/hromadné změny a odběratelská notifikace. RC2-66 v modulovém RC auditu.
- Dotčená kritéria: `1.3.1`, `2.4.4`, `3.3.1`, `4.1.2`, `4.1.3`; souborové a publikační chování musí odpovídat odkazům a stavu ve výpisu. Vzhled, názvy ovládacích prvků, focus ani souhlas se nemění.
- Rozhodnutí: PHP kontrola obdrží aktuální čas ze stejné databáze, která řídí zveřejnění ve výpisu. Pure helper nadále umožňuje explicitní hodiny a kompatibilní výchozí použití; skutečné DB workflow předávají SQL čas. Ochrana neveřejných souborů, oprávnění, canonical URL a veřejný archiv zůstávají zachované. Nejde o změnu globálního pásma instalace.
- Automatizovaný důkaz: `build/rc_board_clock_selftest.php` vykonává produkční PHP visibility a transition helpery proti skutečnému SQL predikátu v izolované SQLite, při třech PHP pásmech a pevném DB čase přes půlnoc. Běží i v numeric-string PDO režimu. `build/rc_board_integrity_http.php` ověřuje skutečný download GET/HEAD pro veřejný dokument, plánování, ukončení, Koš, archiv a správce. Lokální úplná integrace před opravou skutečně selhala na veřejném downloadu při PHP UTC a MySQL pražském čase; nejde pouze o hypotetický rozdíl hodin. Runtime audit hlídá i předávání DB času v call sites.
- Omezení: testy nemění pásmo serveru ani neposílají reálné e-maily. Ruční NVDA, klávesnice, zoom a hostingový cron/SMTP zůstávají otevřené; žádný stav hlavního ACR se nezvyšuje na Supports jen kvůli automatickému průchodu.

### 2026-10-18: Vyhledávání veřejného obsahu v editoru

- Datum a rozsah: 2026-10-18; `admin/content_reference_search.php`, skutečné výsledky všech stávajících zdrojů pickeru, jejich veřejná viditelnost a společné řazení; RC2-56 až RC2-59 v `docs/rc2-module-audit-2026-09.md`.
- Dotčená kritéria: `1.3.1`, `2.4.4`, `2.4.6`, `3.2.2`, `4.1.2`, `4.1.3`.
- Rozhodnutí: oprava dat musí zachovat stávající názvy, cíle odkazů, strukturu JSON a vkládací akce, nikoli znovu navrhovat dialog nebo přidávat rušivé hlášení každého znaku. Soukromý obsah se nesmí nabízet jako veřejný cíl ani správci. Aktivní archivované cíle se nesmí zaměnit za neveřejný obsah. Nevzniká nový souhlas, datově měnící endpoint, focus model ani CSS; žádné kritérium se automaticky nezvyšuje na Supports.
- Automatizovaný důkaz: `build/rc_content_picker_http.php` používá skutečný endpoint pod vlastním běžným autorským účtem a označené MySQL fixtures napříč všemi stávajícími typy zdrojů. Ověřuje konkrétní výsledky a canonical URL, obě varianty filtru, Koš/stavy/časy, rodiče, vypnuté moduly, globální vs. blogovou stránku, veřejný archiv, limit a JSON whitelist. Skutečný formulář novinky kontroluje pojmenovaný dialog, labely, fieldset/legend, atomický stav a existující jedinečné ARIA reference. `build/rc_content_picker_selftest.php` vykonává produkční řadicí blok, časový helper i přípravu kompaktního kandidáta s izolovaným zachycením projekce; skutečnou projekci ověřuje HTTP, nikoli tento izolovaný stub. Regrese jsou součástí `composer ci:module-ready` a doplňuje je runtime kontrakt.
- Ruční ověření nebo zbývající riziko: NVDA/Firefox, pořadí/nezakrytí fokusu, návrat do textarea a custom themes zůstávají v ručním protokolu. DOM/JSON test není důkazem průchodu čtečkou ani certifikace WCAG. Picker nevytváří veřejnou URL pro soukromý koncept a neslibuje editorská oprávnění k nalezenému veřejnému obsahu. Pozdější skrytí nebo smazání cíle může už vložený odkaz zneplatnit; nejde o trvalé zveřejnění snapshotu obsahu.

### 2026-10-18: RC audit editoru a obrázků Míst

- Datum a rozsah: 2026-10-18; `admin/place_save.php`, `admin/place_form.php`, sdílená obnova formuláře, úklid obrázků v Koši a `places/image.php`. Registr nálezů: `docs/rc2-module-audit-2026-09.md`, RC2-51 až RC2-55.
- Dotčená kritéria: `1.1.1`, `1.3.1`, `3.3.1`, `3.3.3`, `3.3.4`, `3.3.7`, `4.1.2`, `4.1.3`.
- Rozhodnutí: chyba zachovává běžné hodnoty a checkbox zveřejnění jen pro konkrétní editor, nikoli souhlas s odebráním obrázku, cestu souboru či starý CSRF token. Odebrání má vlastní label, nápovědu a skutečný ARIA cíl chyby; souhrn chyby je textový alert. Po odstranění nebo přesunu místa do Koše zůstávají zadané texty dostupné k záchraně, ale uložení je nedostupné s odkazem na vysvětlení. Obrázek se nesmí ztratit při rollbacku ani při smazání jiné sdílející položky. Nevzniká nový focus model, vzhled ani změna veřejných URL; hlavní ACR stav se nezvyšuje na Supports.
- Automatizovaný důkaz: `build/rc_place_integrity_selftest.php` vykonává produkční flash a souborové helpery nad vlastními soubory a SQLite, včetně jednorázovosti, ID scope, whitelistu, variant a referencí v Koši; opakuje se s číselnými PDO řetězci. `build/rc_place_integrity_http.php` vykonává skutečný multipart upload, řízené MySQL chyby revize/redirectu/založení, obnovu zadaných hodnot, odmítnutí starého souhlasu, existenci a jedinečnost ARIA cílů, sdílený obrázek a poslední purge, chybné cesty a CSRF. `build/runtime_audit.php` hlídá bootstrap a propojení ochrany s testy. Vše je součástí `composer ci:module-ready`.
- Ruční ověření nebo zbývající riziko: NVDA/Firefox, klávesnice, zoom/reflow a vlastní šablony vyžadují ruční ověření; test DOM není certifikace WCAG. File input uživatel vybírá znovu. Nativní symlinky ověřuje Linux CI; Windows bez příslušných oprávnění je netvrdí jako otestované. DB a filesystem nejsou distribuovaná transakce, pád procesu a souběžný externí import zůstávají provozním rizikem. Tento blok neslibuje ověření všech souběhů ani doručování oznámení e-mailem.

### 2026-10-18: Vývěska, kontrolované přílohy a neplatné souborové reference

- Datum a rozsah: download přílohy, checksum evidence, cílené mazání a JSON import Vývěsky; serverová pravidla Apache, testovací router a Nginx dokumentace.
- Dotčená kritéria: `1.3.1`, `3.3.1`, `3.3.3`, `3.3.4`, `4.1.2`.
- Rozhodnutí: nezavádí se nový formulář, focus model ani vizuální ovládání. Existující odkazy na kontrolovaný download zůstávají; neplatná nebo neveřejná příloha vrátí stejnou bezpečnou odpověď jako chybějící soubor. Import sdělí počet vynechaných neplatných referencí ve stávajícím textovém souhrnu, bez vypisování podstrčených názvů. Veřejné ilustrace nejsou privátní média. Oprava nemění stav hlavní WCAG matice ani neprohlašuje Supports.
- Automatizovaný důkaz: `build/rc_board_file_boundary_selftest.php` vykonává produkční file helpery a importní blok nad vlastním izolovaným filesystemem a SQLite; chrání sentinelové soubory, běžné české názvy a cleanup poslední reference. Linux CI ověřuje skutečné symlinky včetně odkazu adresáře mimo kořen. `build/rc_board_integrity_http.php` ověřuje GET/HEAD, veřejný archiv, koncept, skrytí, začátek/konec publikace, Koš, vypnutí modulu, oprávněného správce, odmítnutí chybných názvů a blokování přímého PDF při zachování ilustrace. Stávající DOM/ARIA testy editoru zůstávají. `build/runtime_audit.php` a router selftest chrání zapojení; izolovaný souborový test se opakuje s číselnými PDO řetězci.
- Ruční ověření nebo zbývající riziko: NVDA, konkrétní vlastní šablony a serverová konfigurace hostingu zůstávají ručním ověřením. Windows bez oprávnění pro symlinky není důkazem nativního symlink scénáře, ten je povinný na Linux CI. Neprobíhá hromadný úklid historických uploadů ani migrace obsahu a tato změna není certifikace.

### 2026-10-18: Vývěska, zachování editoru a čerstvá potvrzení newsletteru

- Datum a rozsah: administrační editor, kopie a Koš Vývěsky, ukládání evidence zveřejnění a souborů; validační návrat rozesílky a jednotlivé i hromadné znovuodeslání potvrzení newsletteru. Registr nálezů: `docs/rc2-module-audit-2026-09.md`.
- Dotčená kritéria: `1.3.1`, `3.3.1`, `3.3.3`, `3.3.4`, `3.3.7`, `4.1.2`, `4.1.3`.
- Rozhodnutí: odmítnutý editor musí zachovat texty, data a běžné checkboxy pro konkrétní položku, ale nikdy ne starý souhlas s mazáním nebo rozesíláním. Souhlas s přesunem do Koše má řádkový review, vlastní label, serverové ověření a skutečný ARIA cíl chyby. Chybný publikační čas má field-level vysvětlení. Nový file input nelze za uživatele obnovit; tento limit formulář textově vysvětluje. Při selhání transakce se nesmí předstírat uložená změna ani odstranit původní příloha. Nemění se focus model, CSS, veřejné URL ani globální ACR stav.
- Automatizovaný důkaz: `build/rc_board_newsletter_integrity_selftest.php` vykonává produkční handlery a helpery nad izolovanou SQLite, kontroluje rollback, původní bajty virtuálních uploadů, ID-scoped jednorázovou obnovu, běžné checkboxy, vyloučení čerstvých/legacy souhlasů, skutečnou šablonu a existující ARIA reference. Test není simulovaným důkazem reálného InnoDB souběhu. `build/rc_board_integrity_http.php` používá skutečné uploady a řízenou chybu MySQL evidence omezenou vlastním ID; ověřuje editaci, mazání, obnovu, sdílený obrázek, purge a validační návrat newsletteru bez rozeslání. Testy jsou součástí `composer ci:module-ready` a izolovaná sada se opakuje s číselnými PDO řetězci.
- Ruční ověření nebo zbývající riziko: NVDA/Firefox, klávesnice, zoom/reflow, souborové vstupy, konkrétní chybová hlášení a hostingové cron/log/SMTP ověření zůstávají otevřené. Úprava není certifikace ani důvod zvýšit kritéria na Supports. E-mailové doručení a databázový commit nejsou distribuovaná exactly-once transakce; velké rozesílky a jejich fronta nejsou součástí tohoto bloku.

### 2026-10-05: RC audit ukládání Chatu, Ke stažení a Událostí

- Datum a rozsah: veřejné zprávy a odpovědi Chatu, retenční úklid a administrační uložení/mazání Ke stažení a Událostí. Registr nálezů a konkrétní výsledky: `docs/rc2-module-audit-2026-09.md`.
- Dotčená kritéria: `1.3.1`, `3.3.1`, `3.3.3`, `3.3.4`, `3.3.7`, `4.1.2`, `4.1.3`.
- Rozhodnutí: provozní chyba zápisu nesmí předstírat úspěch ani uložit jen část změny. Veřejný Chat zachová text a oznámí chybu ve stávajícím pojmenovaném alertu; pokud během odesílání zmizí oprávněný veřejný cíl, skryje původní obsah, zachová rozepsanou odpověď a zakáže nové odeslání. Zápis a úklid používají stejný parent-first zámek. Notifikační chyba po uložení se nevydává za neuloženou zprávu. Nevzniká nový časový limit, ovládací model ani automaticky obnovený souhlas; hlavní ACR se nezvyšuje na Supports.
- Automatizovaný důkaz: `build/rc_chat_integrity_selftest.php` vykonává produkční helpery, rollback a šablonu včetně zachování escapovaného textu, labelů a existujících ARIA cílů. SQLite instrumentace dokazuje pořadí SQL, nikoli reálný souběh. `build/rc_chat_mysql_selftest.php` používá dva skutečné procesy a starý REPEATABLE READ snapshot; HTTP `rc2_chat_integrity_http` vyvolává chybu historie v reálném handleru a ověřuje zachované hodnoty, alert i přesný DB rollback. Nové izolované testy Ke stažení a Událostí a jejich integrační výsledky jsou popsané v registru; runtime audit hlídá produkční napojení a Composer sady.
- Ruční ověření nebo zbývající riziko: NVDA/Firefox a klávesnicí projít neúspěšné odeslání, chybu editoru, chování souborového vstupu a review mazání; ověřit reflow a hostingový cron/log smoke. Automatické důkazy nejsou ručním průchodem ani potvrzením skutečné doručitelnosti SMTP. Math captcha zůstává existujícím mechanismem, tento blok ji neprohlašuje za univerzálně přístupnou. Souběžné textové změny se automaticky neslučují.

### 2026-10-05: navazující RC audit Rezervací, médií Food a odběru Vývěsky

- Datum a rozsah: veřejné ověřovací otázky, odběr/odhlášení Vývěsky, ruční rezervace, blokované dny, intervalové rezervace, schválení a no-show, cron připomínek a kontrola použití obrázků Food. Nálezy RC2-20 až RC2-29 v `docs/rc2-module-audit-2026-09.md`.
- Dotčená kritéria: `1.1.1`, `1.3.1`, `2.1.1`, `3.3.1`, `3.3.2`, `3.3.3`, `3.3.4`, `3.3.7`, `4.1.2`, `4.1.3`.
- Rozhodnutí: matematické ověření dál používá existující textovou otázku a field-level chybu; opravuje se pouze nepravdivé přijetí nečíselné odpovědi. Tento blok neprohlašuje matematickou captchu za univerzálně přístupnou náhradu bez bariér. Vývěska při selhání zápisu zachová e-mail a kategorie a ukáže stávající atomický alert; starý potvrzovací odkaz nezneplatní opakovaná žádost. Odhlášení při provozní chybě doporučí použít tentýž odkaz později. Rezervační přehled nesmí předstírat souhlas za uživatele, vede na existující review formulář. Volitelná pole zůstávají volitelná; interval nabízí platný koncový čas a no-show respektuje stejnou časovou podmínku na serveru i v rozhraní. Obrázek položky Food je použitý obsah a zůstává chráněný před odstraněním nebo skrytím. Hlavní ACR se tím nezvyšuje na Supports.
- Automatizovaný důkaz: `build/unit_tests.php` ověřuje striktní jednorázovou captchu; `build/rc_board_subscription_selftest.php` ověřuje atomické zápisy/mazání na dočasných MySQL tabulkách v obou PDO režimech. HTTP odběr testuje správné číslo s připojeným textem, opakovanou registraci, původní token, kategorie a vyvolané selhání kategoriového zápisu se zachovaným přístupným formulářem. Navazující rezervační a media testy jsou uvedené s výsledky v modulovém auditním dokumentu; runtime audit hlídá jejich produkční napojení.
- Ruční ověření nebo zbývající riziko: s NVDA/Firefox projít chybu odběru, změnu rozsahu odhlášením a novým přihlášením, interval končící začátkem sousední rezervace a schvalovací odkaz v přehledu. Automatická kontrola není ruční průchod, skutečné doručení SMTP ani potvrzení úplné WCAG shody. Zámky serializují běžný souběh připomínek; po pádu procesu mezi přijetím e-mailu SMTP serverem a potvrzením databáze nelze garantovat přesně jedno doručení.

### 2026-10-02: bezpečné souborové reference a ZIP export Galerie

- Datum a rozsah: veřejný obrázkový endpoint Galerie, JSON import fotografií, ZIP export alb a hromadné mazání alb/fotografií; nálezy RC2-14 a RC2-15 v `docs/rc2-module-audit-2026-09.md`.
- Dotčená kritéria: `1.1.1`, `3.3.1`, `3.3.4`, `4.1.3`; nevzniká nový ovládací model ani změna alt textů.
- Rozhodnutí: poškozená importovaná reference se nesmí změnit v čtení nebo odstranění jiného souboru. Import textově oznámí počet odmítnutých fotografií ve stávajícím výsledku; normální obrázek a bezpečný fallback miniatury zůstávají. ZIP používá přenositelné relativní názvy, nemění veřejný název alba a zachovává review/čerstvé potvrzení kritické akce. Hlavní ACR se tím nezvyšuje na Supports.
- Automatizovaný důkaz: unit testy validátoru názvů, izolované vykonání endpointu a cleanup helperu nad sentinel souborem mimo galerii, kontrola skutečných cest a neplatných odkazů. Selhání mazání zachová soubor a zapíše strukturovaný log bez celé cesty. Linux CI navíc testuje nativní symlink; Windows používá simulaci odmítnutého odkazu a adresáře kvůli systémovému oprávnění. `rc2_gallery_file_boundaries_http` provádí GET/HEAD, bezpečný fallback, JSON import, rozbor skutečného ZIPu, vypnutý modul a oba potvrzené bulk cleanupy s nezměněným okolním souborem. Runtime guardrail hlídá napojení všech těchto operací.
- Ruční ověření nebo zbývající riziko: NVDA/Firefox a klávesnicí ověřit stávající review exportu a textový výsledek importu; v archivu zkontrolovat české názvy běžných alb. Tyto ruční scénáře ani úplná WCAG shoda nejsou automatickým testem prohlášeny za hotové. Ochrana se týká cest a souborů Galerie, nikoli úplné transakční atomicity všech hromadných operací CMS.

### 2026-10-03: Recepty, atomické změny a ochrana rozepsaných hodnot

- Datum a rozsah: publikace, zakládání, revize, strukturální editor a vlastní koš Receptů; RC2-16 až RC2-19 v `docs/rc2-module-audit-2026-09.md`.
- Dotčená kritéria: `1.3.1`, `3.3.1`, `3.3.3`, `3.3.4`, `3.3.7`, `4.1.2`, `4.1.3`.
- Rozhodnutí: selhání více souvisejících zápisů nesmí ponechat částečný recept, nepravdivou zálohu ani změněné pořadí. Chyba vrátí stávající editor se zachovanými údaji a textovým alertem; hlavní formulář při chybě ukládání označí stav field-level vysvětlením. Flash je omezený konkrétním receptem. Zůstávají CSRF, capability, čerstvé potvrzení mazání a nativní ovládací model bez nové JS závislosti nebo časového limitu. Databázové schéma se nemění; hlavní ACR se nezvyšuje na Supports.
- Sdílené helpery `lib/revisions.php` a `lib/presentation.php` mají volitelný striktní režim pro atomické receptové operace. Při selhání revize či redirect cleanupu vrátí chybu transakci volajícího; ostatní moduly zachovávají původní best-effort chování. Test vykonává také skutečné sdílené helpery a ověřuje obě varianty, nikoli pouze náhradu jejich návratových hodnot.
- Automatizovaný důkaz: `build/rc_recipe_integrity_selftest.php`, také s PDO číselnými řetězci, vykonává skutečné handlery s chybou revize, výchozí skupiny, pořadí i cleanupu; `build/rc_recipe_mysql_selftest.php` ověřuje tři skutečné dvouprocesové souběhy. HTTP `rc2_recipe_integrity_http` vyvolá chybu strukturálního zápisu a revize, ověří rollback, zachované hodnoty, alert, field-level chybu a všechny ARIA cíle i izolaci flash mezi dvěma editory. Runtime audit hlídá napojení.
- Ruční ověření nebo zbývající riziko: s NVDA/Firefox projít chybu publikace bez ingredience, chybu ukládání a bezpečné opakování; klávesnicí projít mazání a obnovu. Transakce neslučuje souběžné textové změny a nenahrazuje upozornění na content lock. Ruční testy ani úplná WCAG shoda nejsou tímto záznamem prohlášeny za provedené.

### 2026-10-02: souběh Anket, ochrana koše a zpracování starého FAQ formuláře

- Datum a rozsah: veřejné hlasování, editor a trvalé mazání Anket, koš napříč moduly, zpětná vazba FAQ přes legacy URL; nálezy RC2-09 až RC2-13 v `docs/rc2-module-audit-2026-09.md`.
- Dotčená kritéria: `1.3.1`, `3.3.1`, `3.3.3`, `3.3.4`, `3.3.7`, `4.1.2`, `4.1.3`.
- Rozhodnutí: databázová chyba má pravdivou hlášku, odmítnuté hlasování zachová existující volby a fieldset odkazuje na skutečné vysvětlení v atomickém alertu. Souběh nesmí změnit uložený výběr ani odstranit odhlasovanou možnost; koš musí ověřit stav před datovým dopadem. FAQ nezahodí POST při navigačním přesměrování a chybný formulář ponechá poznámku. Nevzniká nový ovládací model, časový limit ani databázové schéma; globální ACR se nezvyšuje na Supports.
- Automatizovaný důkaz: `build/rc2_modules_selftest.php` vykonává produkční helpery a šablonu, kontroluje ARIA cíle, zachování checkboxů, odmítnutí aktivní ankety v koši a rollback více zápisů i mazání; opakuje se s PDO číselnými řetězci. `build/rc_poll_mysql_selftest.php` ověřuje sedm skutečných dvouprocesových souběhů se starým REPEATABLE READ snapshotem. HTTP kontroluje zachování voleb, FAQ legacy GET/POST, CSRF, validační poznámku a deduplikaci. Runtime audit hlídá napojení helperů a testů.
- Ruční ověření nebo zbývající riziko: s NVDA/Firefox ověřit přečtení chyby u skupiny voleb, zachovaný výběr a opravené odeslání; klávesnicí projít FAQ s neplatnou odpovědí. Ruční test čtečkou ani vizuální reflow nebyl tímto záznamem proveden. Dávkové mazání je atomické pro jednotlivou anketu, ne pro celý výběr více anket.
- Doplněný důkaz koše: `build/rc2_modules_http.php` odesílá potvrzené POSTy s aktivními fixtures všech 14 typů koše a porovnává rodiče, revize i související data. U Food ověřuje chybějící potvrzení a pomocí skutečného MySQL triggeru selhání až po úklidu vazeb, následný úplný rollback a úspěšné smazání. Existující review text, potvrzovací checkbox a návrat na textovou chybu se nemění; automatizace nenahrazuje ruční kontrolu smazávané položky.

### 2026-09-05: modulový audit pro RC.2

- Datum a rozsah: historie revizí napříč moduly, Galerie, Ankety, poptávky Food a potvrzení kontaktního formuláře. Registr nálezů: `docs/rc2-module-audit-2026-09.md`.
- Dotčená kritéria: `1.3.1`, `2.1.1`, `3.3.1`, `3.3.2`, `3.3.3`, `3.3.4`, `3.3.7`, `4.1.2`, `4.1.3`.
- Rozhodnutí: odmítnuté zadání se zachovává, množství se nemění bez vědomí návštěvníka, chyby jsou přiřazené konkrétním vstupům a oznámení rozlišuje uložení od doručení e-mailu. Registr revizí vyhodnocuje skutečná oprávnění před načtením historie. Bez nového ovládacího modelu, JS závislosti nebo databázové změny; hlavní ACR se nepovyšuje na Supports.
- Automatizovaný důkaz: `build/rc2_modules_selftest.php` vykonává skutečné helpery, save handlery a šablony, kontroluje existující ARIA cíle a jednorázovou obnovu polí; běží i s PDO číselnými řetězci. `build/rc2_modules_http.php` a `build/http_integration.php` ověřují oprávnění a neplatné množství přes HTTP. `build/runtime_audit.php` hlídá jejich integraci.
- Ruční ověření nebo zbývající riziko: s NVDA/Firefox ověřit oznámení chyby množství a selhání notifikace; bez JS projít chybu licence fotografie a času ankety včetně zachování zadání. Mobilní reflow, zoom a vlastní šablony zůstávají ručním ověřením; tyto testy nejsou tímto záznamem prohlášeny za provedené.

### 2026-09-05: vydání 5.0.0-rc.1 a čistota balíčku

- Datum a rozsah: dokumentace nasazení RC, vynechání lokálních agentních metadat, cache a integrity snapshotu z distribuce a bezpečný úklid dočasného balicího adresáře.
- Dotčená kritéria: bez nové změny uživatelského rozhraní; omezení předchozího RC auditu včetně přístupného opakovaného přihlášení zůstávají platná.
- Rozhodnutí: RC je výslovně prerelease. Synchronizace `Version evaluated` release skriptem nepředstavuje nové ruční testování ani zvýšení stavu shody. Hosting lze ověřit až po nahrání; příručka uvádí kontrolu i návrat ze zálohy.
- Automatizovaný důkaz: release package audit s negativními mutacemi a release smoke test skutečně vytvořených lokálních artefaktů v ZIPu i source archive; před vydáním je vyžadován `composer ci:full`.
- Ruční ověření nebo zbývající riziko: NVDA/Firefox, klávesnice, zoom/reflow, kontrast vlastní šablony a produkční e-maily zůstávají otevřené. Nevydáváme certifikaci ani stabilní 5.0.0.

### 2026-09-05: RC audit editorů, médií a provozních akcí

- Datum a rozsah: autosave a obnova editorů, validační návraty, publikace a náhledy, náhrady médií, rezervace, ankety, newsletter, schránka a přihlášení včetně starší instalace před migrací; podrobný registr RC-01 až RC-45 je v `docs/rc-audit-2026-09.md`.
- Dotčená kritéria: `2.1.1`, `2.2.1`, `2.4.3`, `3.3.1`, `3.3.3`, `3.3.4`, `3.3.7`, `4.1.2`, `4.1.3`.
- Rozhodnutí: jednoznačné runtime chyby se opravují bez zjednodušování autorizace a bez odstraňování chybových stavů. U odmítnuté akce zůstává původní obsah a soubor zachovaný, hláška odpovídá skutečnému výsledku a návrat obsahuje vyplněné hodnoty. Potvrzené nálezy jsou zároveň v hlavním backlogu; globální stavy shody se automaticky nezvyšují.
- Automatizovaný důkaz: `composer test:rc-core`, `composer test:rc-runtime`, `rc_publication_window_http` a stávající runtime/HTTP sada. Skutečný JavaScript schránky je testovaný při zamítnutí oprávnění, selhání fallbacku i úspěchu a při navrácení fokusu; databázové testy používají izolované tabulky či vlastní uklizené fixtures.
- Následné RC-44 mění pouze vývojové audity a DB test, nikoli produkční formuláře, oprávnění ani schéma. `repository_guardrails_audit_selftest.php` prokazuje pokrytí nových souborů v pěti auditech i vynechání ignorované konfigurace; 26 MySQL kontrol rezervací zůstává zelených. Stav WCAG/ACR se tím nemění.
- Následné RC-45 řeší pouze přenositelnost testů mezi PDO ovladači, bez změny produkčního rozhraní a stavů WCAG/ACR. Automatizovaný důkaz doplňuje `rc_pdo_fetch_selftest.php`: opakuje šest sad s číselnými řetězci, včetně ochrany rozepsaných hodnot, souborů a chybových návratů.
- Ruční ověření nebo zbývající riziko: s NVDA/Firefox zopakovat obnovu dlouhého editoru, chyby polí a odmítnutí datových akcí; provést 400% reflow a kontrast aktivní šablony. Změna relací/2FA RC-02/03 byla výslovně schválena. HTTP `rc_session_security_http` ověřuje zneplatnění při změně účtu a desetiminutovou platnost druhého faktoru; nejde o časový limit editoru. Existující relace se po aktualizaci znovu přihlásí, proto před nasazením uložit rozpracovaný obsah. Ruční ověření přístupného opakovaného přihlášení zůstává podmínkou RC.

### 2026-07-24: platformně nezávislá validace serverových URL

- Datum a rozsah: sdílená SSRF ochrana pro serverové načítání vzdálených URL, zejména import fotografií z eStránek.
- Dotčená kritéria: bez přímého dopadu na WCAG 2.2 A/AA; nepřímo souvisí se stabilitou administračního workflow.
- Rozhodnutí: validátor nyní binárně rozpozná IPv4 adresu vloženou do IPv6 a ověří její skutečný rozsah stejně na Windows i Linuxu. Nemění se formulář, popis pole, klávesové ovládání, fokus, chybové hlášky ani časový limit, proto se stav hlavní WCAG matice nemění.
- Automatizovaný důkaz: unit testy pokrývají textový i hexadecimální IPv4-mapped loopback, veřejnou mapovanou adresu, literal host i celé URL; runtime guardraily vyžadují explicitní rozbalení mapované IPv4 před kontrolou soukromých a rezervovaných rozsahů.
- Ruční ověření nebo zbývající riziko: žádný nový přístupnostní scénář není nutný. Funkční import finální veřejné HTTPS URL zůstává vhodné ověřit na cílovém hostingu podle existujícího protokolu; redirecty zůstávají z bezpečnostních důvodů zakázané.

### 2026-07-22: přehled využití zdrojů Ke stažení

- Datum a rozsah: read-only sekce `Ke stažení` v detailních administračních statistikách, veřejné metriky na detailu položky a bezpečný externí redirect endpoint.
- Dotčená kritéria: `1.3.1`, `1.3.2`, `2.4.4`, `2.4.6`, `3.2.2` a `4.1.2`.
- Rozhodnutí: dosavadní čítače veřejných lokálních downloadů a otevření externích zdrojů u aktuálně zveřejněných položek se zobrazují samostatně a odděleně od návštěvnosti za zvolené období. Sekce má skutečný nadpis, tabulka je pojmenovaná přes `aria-labelledby`, používá caption a sloupcové hlavičky a viditelný text vysvětluje význam obou metrik. Externí CTA zachovává svůj srozumitelný název, před aktivací zobrazuje cílovou doménu a oznamuje nové okno; interní read-only endpoint pouze načte uložený bezpečný cíl, započítá veřejný GET a přesměruje bez další volby nebo změny kontextu formuláře. Stav hlavní WCAG matice se nemění.
- Automatizovaný důkaz: runtime guardrail kontroluje lokální preflight před čítačem, uložený a normalizovaný externí cíl, bezpečné hlavičky, oddělené metriky, heading-backed tabulku a canonical odkazy; HTTP scénáře ověřují GET/HEAD chování obou endpointů, zachování čítače při chybějícím souboru, veřejný detail, statistiky i skrytí sekce při vypnutém modulu.
- Ruční ověření nebo zbývající riziko: s NVDA/Firefox a pouze klávesnicí ověřit veřejná tlačítka, oddělené metriky detailu a průchod administrační tabulkou. Otevření externího zdroje je pouze počet veřejných přesměrování a neprokazuje dokončený download na vzdáleném webu; `nofollow` omezuje běžné roboty, ale neodfiltruje veškeré automatizované požadavky.

### 2026-07-22: bezpečná baseline integrity a vzdálený import fotografií

- Datum a rozsah: administrační kontrola integrity souborů a dávkový downloader fotografií z eStránek.
- Dotčená kritéria: `1.3.1`, `3.3.1`, `3.3.3`, `3.3.4`, `4.1.2` a `4.1.3`.
- Rozhodnutí: obnova integrity baseline nově popisuje nevratný dopad, používá fieldset s viditelným legendem, vyžaduje serverově ověřený checkbox a při odmítnutí nebo chybě zápisu vrátí atomický alert a field-level vazbu bez změny snapshotu nebo audit logu. Kontrola už nevynechává veřejné PHP šablony ani případné PHP a ochranné `.htaccess` soubory v `uploads/`. Downloader fotografií zachovává stejný field-level chybový vzor a přesněji vysvětluje povolený veřejný cíl i požadavek cURL. Stav hlavní WCAG matice se nemění; `3.3.4` zůstává `Partially Supports`, protože širší produktové ověření pokračuje.
- Automatizovaný důkaz: unit testy normalizace serverového fetch cíle, runtime `estranky_photo_guardrails` a integrity guardraily a HTTP scénáře `admin_import_error_suggestions_http` a `integrity_snapshot_error_prevention_http`.
- Ruční ověření nebo zbývající riziko: s NVDA/Firefox a pouze klávesnicí ověřit chybějící potvrzení i chybu nezapisovatelného privátního úložiště; downloader vyzkoušet s konečnou HTTPS URL eStránek. Redirecty jsou bezpečnostně zakázané, takže správce musí zadat finální URL.

### 2026-07-17: textové oddělení metadat widgetu Ke stažení

- Datum a rozsah: homepage varianta veřejného widgetu Nejnovější položky ke stažení, konkrétně řádek typu položky, verze, data vydání a platformy.
- Dotčená kritéria: 1.3.1 a 1.3.2.
- Rozhodnutí: sousední elementy metadat byly vizuálně oddělené pouze CSS vlastností gap, ale jejich textový obsah neobsahoval mezery, takže NVDA spojovalo například verzi a datum. Widget nově skládá metadata do jediné textové posloupnosti se skutečnými mezerami. Stav hlavní WCAG matice se nemění, protože jde o lokální regresní opravu již podporované struktury.
- Automatizovaný důkaz: unit sekce widget metadata semantics ověřuje přesný text Software 0.10.1 17. června 2026, 00:00 Android; runtime audit widget_registry hlídá použití sdíleného helperu a skutečného textového oddělovače v rendereru.
- Ruční ověření nebo zbývající riziko: na veřejné homepage ověřit s NVDA/Firefox plynulé čtení celé karty a správné pauzy mezi typem, verzí, datem a platformou; sidebar/footer varianta už používá textové oddělovače a nebyla měněna.

### 2026-07-10: retrospektiva rozšíření Podcastů

- Datum a rozsah: rozšíření Podcastů o kapitoly, osoby/hosty a poslechové platformy v commitech `5b2a1872`, `83d89d72` a `bf505d06` a následné opravy.
- Dotčená kritéria: `1.3.1`, `2.1.1`, `2.4.3`, `3.3.1`, `3.3.2`, `3.3.3`, `3.3.4`, `4.1.2` a `4.1.3`.
- Rozhodnutí: původní rozšíření přidalo nové administrační formuláře a testy bez současného záznamu dopadu do ACR. Commit `0b0dbfcc` později doplnil konkrétní návrhy oprav pro validační chyby, ale mazání kapitol, osob a platforem stále spoléhalo jen na klientské `data-confirm`. Aktuální náprava proto přidává serverové review-and-confirm checkboxy, přesný PRG návrat, textové atomické alerty a field-level vazby. Stav `3.3.4` zůstává `Partially Supports`, protože širší produktové a ruční ověření pokračuje.
- Automatizovaný důkaz: runtime `podcast_source_guardrails`, HTTP `podcast_metadata_delete_error_prevention_http` a selftest change-aware conformance auditu, který reprodukuje původní variantu citlivé podcastové změny s automatickým testem, ale bez accessibility impact review.
- Ruční ověření nebo zbývající riziko: později projít s NVDA/Firefox a pouze klávesnicí chybu chybějícího potvrzení i potvrzené mazání každého ze tří typů metadat; viz `manual-test-protocol.md`.
