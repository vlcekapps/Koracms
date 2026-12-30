# Manual Accessibility Test Protocol

Tento protokol popisuje ruční ověření pro `wcag-22-aa-conformance.md`. Ruční test je povinný pro kritéria, která nejde spolehlivě uzavřít čistě statickým auditem.

## Traceability stavů Partially Supports

| Kritéria | Ruční scénář |
|---|---|
| 1.2.1, 1.2.2, 1.2.3, 1.2.5 | Veřejné scénáře 8-10: přepis, titulky, audio description, jazyk a kvalita author contentu. |
| 1.3.5 | Veřejný scénář 6 a administrační scénář 1: autofill, správce hesel a TOTP. |
| 1.4.3, 1.4.10, 1.4.11, 1.4.12, 1.4.13 | Prostředí pro zoom/text spacing a administrační scénáře 23-24 pro reflow, kontrast a hover/focus obsah. |
| 2.1.1, 2.2.1, 2.4.3, 2.4.11, 2.5.3, 2.5.8 | Obecný keyboard-only průchod, re-auth scénář 7, řazení 22, reflow 23 a label-in-name scénář 25. |
| 3.1.2, 3.2.6 | Veřejné scénáře 3 a 10 a administrační scénáře 4-5 pro help mechanismy a jazyk částí. |
| 3.3.3, 3.3.4, 3.3.7 | Veřejné chybové/předvyplňovací scénáře 5-6 a 11-12 a administrační validační, destruktivní, exportní a e-mailové scénáře 1, 6-21 a 26-28. |

Úplnost tohoto seznamu vůči aktuální matici kontroluje `build/accessibility_conformance_audit.php`.

Aktuální ruční evidence:

- 2026-07-04: čistý HTML editor dostal helper `Jazyk části textu` pro vložení `<span lang="…">` kolem vybraného úseku. Runtime audit hlídá zdrojový markup, JS a CSS; od 2026-07-10 guardrail pokrývá i veřejně renderované taxonomické HTML popisy. Ručně zbývá ověřit použití helperu s klávesnicí/NVDA a kvalitu skutečného author contentu.
- 2026-07-04: vznikl `author-content-checklist.md` pro redakční kontrolu alt textů, médií, titulků, přepisů, jazyka částí, odkazů, nadpisů, tabulek, barev a externích embedů. Ručně zbývá projít reprezentativní publikovaný obsah a potvrdit, že nálezy jsou správně tříděné na core CMS defect, theme defect a author-content issue.
- 2026-07-04: browser průchod při 320 px ověřil admin stránky media, widgets, statistics, Form Builder, přehled formulářů, comments, contact, chat, reservations, food, downloads, gallery, importy, content picker a reprezentativní dlouhé formuláře page/blog/news/event/download/gallery/food/board/FAQ/place/polls/reservations/podcast. Nalezený horizontální scroll rootu ve statistikách, přehledu formulářů, food/downloads/gallery a podcastech i main-level scroll u contact/chat a dlouhých fieldsetů byl opravený přes `.table-responsive`, posílené CSS containment, wrapper skrytých datových tabulek grafů a sdílené CSS pro fieldset/form controls; admin hledání mělo viditelný focus a ověřené samostatné cíle neměly pod 24 px. Zbylý ruční průchod se týká hlavně 400 % zoomu, custom modulů, sticky/anchor skoků a keyboard-only/NVDA kombinací.
- 2026-07-05: audio/video snippety podporují odkaz na přepis přes `transcript`; přímý video shortcode podporuje WebVTT titulky přes `captions`, `srclang` a `caption_label` i audio-description stopu přes `descriptions` a `description_label`; knihovna médií přijímá `.vtt` soubory. Unit a runtime testy hlídají HTML výstup; ručně zbývá ověřit timing, jazyk, kvalitu titulků/přepisů/popisu a chování v prohlížeči se čtečkou.
- 2026-07-04: podcastové epizody mají modelované pole `transcript` pro textovou alternativu audia; unit testy helperů a runtime veřejného detailu hlídají, že se přepis vykreslí jako samostatná sekce. Ručně zbývá ověřit kvalitu skutečných přepisů a další média mimo podcastový modul.
- 2026-07-04: runtime `contrast_focus_guardrails` automaticky měří baseline kontrast pro default theme, admin layout a standalone login: textové páry, stavové hlášky, skip link, focus tokeny a hranice inputů/tlačítek. Ruční kontrastní průchod zůstává povinný pro custom theme settings, hover/disabled stavy, ikony a progress bary.
- 2026-07-04: auth flow pro WCAG 2.2 `3.3.8 Accessible Authentication (Minimum)` potvrzen jako funkční se správcem hesel, TOTP jednorázovým kódem, tokenovým resetem a chybovými stavy; opakovat při změnách auth/session chování.
- 2026-07-06: re-auth ochrana dlouhých admin editací pro WCAG `2.2.1 Timing Adjustable` má automatizovaný guardrail: autosave drží recovery kopii při submitu, content-lock heartbeat oznamuje 401 přes live region a admin login oznamuje návrat na původní stránku i možnost lokálního záložního konceptu. Ručně zbývá projít reálný session timeout s NVDA/keyboard-only, 2FA pending session, více panelů a stav bez dostupného localStorage.
- 2026-07-04: command centrum, widget dialog a content/media picker potvrzené bez regrese při ručním keyboard-only/NVDA průchodu; opakovat při změnách JS dialogů, focus trapu nebo admin layoutu.
- 2026-07-05: administrace má jednotnou stránku `Nápověda a podpora` ve stabilní spodní navigaci. Runtime `admin_consistent_help_guardrails` a HTTP `admin_consistent_help_http` hlídají link order, read-only route guard, nadpisové sekce a inventář podpory; ručně zbývá potvrdit průchod s klávesnicí/NVDA a veřejné/theme help mechanismy.
- 2026-07-05: výchozí veřejná šablona má ve footeru navigaci `Pomoc a kontakt` pro Kontakt a Chat podle zapnutých modulů. Runtime `public_consistent_help_guardrails` a HTTP `public_consistent_help_http` hlídají default public baseline; od 2026-07-10 stejné guardraily pokrývají i bundled/portable static theme inheritance. Ručně zbývá potvrdit čtení a focus ve footeru a samostatně projít případné provozní PHP úpravy šablony mimo portable model.
- 2026-07-06: automatizované guardraily pro WCAG 2.2 `1.3.5 Identify Input Purpose` pokrývají auth flow, veřejný kontakt, food objednávky, guest rezervace a Form Builder renderer včetně jména, e-mailu, telefonu, URL, organizace, pracovní pozice, data narození a jasně pojmenovaných adresních polí. Ručně zbývá ověřit, že Firefox/Chrome a používaný správce hesel nebo autofill tato metadata skutečně nabízejí bez matoucích návrhů.
- 2026-07-08: automatizovaný guardrail pro WCAG `3.3.4 Error Prevention` pokrývá trvalé smazání v administrativním Koši, změnu role existujícího uživatelského účtu, individuální mazání uživatelského účtu, individuální mazání nepoužitého média, odeslání newsletter rozesílky, hromadné akce nad odběrateli newsletteru, datově dopadající importy, stavové změny rezervací v administraci, ruční SQL zálohu databáze, hlavní JSON export CMS, CSV export odpovědí Form Builderu, CSV export statistik obsahu, hromadné akce nad odpověďmi Form Builderu, hromadné smazání/ZIP export alb galerie, ZIP export šablony a sdílené hromadné mazání běžných admin modulů přes `bulkActions()`. HTTP scénáře ověřují review text u konkrétní položky, povinný potvrzovací checkbox, serverové odmítnutí nepotvrzeného purge, potvrzené trvalé smazání, review aktuální/nové role, odmítnutí nepotvrzené změny role, uloženou potvrzenou změnu, odmítnutí nepotvrzeného smazání uživatele bez změny účtu/zkratky/logu, potvrzené smazání uživatele s cleanupem zkratek, odmítnutí nepotvrzeného smazání média bez změny DB záznamu, fyzického souboru nebo audit logu, potvrzené smazání média s cleanupem souboru, review počtu příjemců newsletteru, odmítnutí nepotvrzené rozesílky bez zápisu do historie, odmítnutí nepotvrzeného bulk delete bez smazání odběratele, odmítnutí validního JSON importu bez změny nastavení nebo newsletter historie, odmítnutí nepotvrzeného schválení rezervace bez změny stavu nebo historie, odmítnutí nepotvrzené SQL zálohy bez stažení nebo audit logu, odmítnutí nepotvrzeného JSON exportu bez attachmentu nebo audit logu, odmítnutí nepotvrzeného CSV exportu odpovědí bez attachmentu nebo audit logu, odmítnutí nepotvrzeného CSV exportu statistik obsahu bez attachmentu nebo audit logu, odmítnutí nepotvrzeného bulk delete odpovědi bez smazání odpovědi nebo audit logu, odmítnutí nepotvrzeného ZIP exportu galerie bez attachmentu/logu, odmítnutí nepotvrzeného ZIP exportu šablony bez attachmentu/logu, odmítnutí nepotvrzeného bulk delete alba bez smazání/logu a odmítnutí nepotvrzeného FAQ bulk delete bez smazání otázky/logu. Ručně zbývá produktově projít další právně/datově kritické akce mimo koš, role, individuální mazání uživatelů, média, importy, stavové změny rezervací, SQL zálohu, hlavní JSON export CMS, CSV export odpovědí Form Builderu, CSV export statistik obsahu, ZIP export šablony, hromadné akce odpovědí Form Builderu, hromadné akce galerie a sdílené generic bulk delete flow.
- 2026-07-13: hromadný přesun článků do Koše má samostatný automatizovaný `3.3.4` guardrail. Runtime `article_bulk_delete_error_prevention_guardrails` zakazuje fyzické mazání článku, souborů a vazeb; HTTP `article_bulk_delete_error_prevention_http` ověřuje review, serverový checkbox, přístupný chybový stav, zachovaný viditelný výběr, nulovou změnu bez potvrzení, vratný transakční soft delete i podvržené cizí ID v autorském scope. Ručně zbývá scénář 26 projít s NVDA/keyboard-only; vizuální stránka se ověří později s vidícím testerem.
- 2026-07-13: individuální přesun článku do Koše má samostatný automatizovaný `3.3.4` guardrail. Runtime `article_delete_error_prevention_guardrails` odděluje vratný soft delete od permanentního cleanupu v Koši; HTTP `article_delete_error_prevention_http` ověřuje review, dynamický serverový checkbox, field-level chybu, veřejné 404, zachování všech reprezentativních vazeb a souborů, obnovu i autorský scope. Ručně zbývá scénář 27 projít s NVDA/keyboard-only; vizuální stránka se ověří později s vidícím testerem.
- 2026-07-13: individuální e-mailové odpovědi z Kontaktu, Chatu a Form Builderu mají automatizovaný `3.3.4` guardrail. Runtime `admin_field_error_guardrails` hlídá review příjemce a účinků, dynamické potvrzení, zachování draftu a serverové pořadí před e-mailem/webhookem; HTTP scénáře všech tří inboxů ověřují nulovou změnu bez potvrzení i potvrzený stav, historii a audit. Ručně zbývá scénář 28 projít s NVDA/keyboard-only.
- 2026-07-09: trvalé smazání v Koši má zpřesněnou automatizovanou evidenci chybového stavu: nepotvrzený purge se vrací na konkrétní položku, checkbox `confirm_permanent_delete` má `aria-invalid`, `aria-describedby` na review text a field-level chybu a HTTP ověřuje, že bez potvrzení nevznikne `trash_purge` audit log. Ručně zbývá ověřit, že NVDA/keyboard-only po návratu oznámí alert, konkrétní checkbox, review text a lokální chybu srozumitelně u jedné položky v delším koši.
- 2026-07-08: individuální mazání odběratele newsletteru má samostatný automatizovaný guardrail pro WCAG `3.3.4`: přehled i detail odběratele zobrazují review dopadu na aktivní odběr a zachování historie rozesílek, nepotvrzený POST bez `confirm_newsletter_subscriber_delete_<id>` vrací atomický alert a field-level chybu bez smazání odběratele nebo audit logu a potvrzený POST projde přes PRG stav. Ruční průchod newsletteru potvrzený 2026-07-09 pokrývá čtení review textu, checkboxu a opravy chyby; opakovat při změnách newsletter workflow.
- 2026-07-09: newsletter workflow je ručně potvrzené bez zjištěné regrese. Evidence navazuje na automatizované guardraily pro veřejný odběr, captcha chyby, tokenové potvrzení/odhlášení, administrační composer, hromadné akce a individuální mazání odběratele; další ruční kolo je potřeba až při změně newsletteru nebo sdílených stavových hlášek.
- 2026-07-09: širší ruční NVDA průchod bez nahlášené regrese pokryl blogy, nastavení, editaci dlouhých formulářů, odstraňování a přeskupování widgetů, statické stránky i stránky blogu, statistiky, hledání v administraci včetně command palety, focus order a připínání/odepínání položek z osobního dashboardu. Evidence uzavírá samostatné screen-reader follow-upy pro tato workflow v aktuálním ACR draftu; opakovat při změnách blogu, nastavení, widgetů, stránek, statistik, command centra, pořadí fokusu nebo osobních zkratek. Vizuální 400% zoom, kontrast, hover/ikonové stavy a custom theme varianty zůstávají samostatné ruční oblasti.
- 2026-07-09: mazání témat kontaktu a chatu má samostatný automatizovaný guardrail pro WCAG `3.3.4`: řádkové akce zobrazují review dopadu na veřejný kontaktní formulář nebo chat a existující zprávy, nepotvrzený POST bez `confirm_contact_topic_delete_<id>` nebo `confirm_chat_topic_delete_<id>` vrací atomický alert a field-level chybu bez smazání tématu, odpojení vazby zprávy nebo audit logu a potvrzený POST projde přes PRG stav. Ručně zbývá ověřit čtení review textu, checkboxu a opravy chyby s NVDA/keyboard-only.
- 2026-07-09: mazání rezervačních kategorií a míst má samostatný automatizovaný guardrail pro WCAG `3.3.4`: řádkové akce zobrazují review počtu navázaných rezervačních zdrojů a dopadu na existující zdroje/rezervace, nepotvrzený POST bez `confirm_res_category_delete_<id>` nebo `confirm_res_location_delete_<id>` vrací atomický alert a field-level chybu bez smazání číselníku, odpojení vazby zdroje nebo audit logu a potvrzený POST projde přes PRG stav. Ručně zbývá ověřit čtení review textu, checkboxu a opravy chyby s NVDA/keyboard-only.
- 2026-07-09: mazání kategorií vývěsky a typů akcí má samostatný automatizovaný guardrail pro WCAG `3.3.4`: řádkové akce zobrazují review počtu navázaných položek/odběrů nebo událostí, nepotvrzený POST bez `confirm_board_category_delete_<id>` nebo `confirm_event_type_delete_<id>` vrací atomický alert a field-level chybu bez smazání taxonomie, odpojení vazby nebo audit logu a potvrzený POST projde přes PRG stav. Ručně zbývá ověřit čtení review textu, checkboxu a opravy chyby s NVDA/keyboard-only.
- 2026-07-09: mazání blogových kategorií, štítků a sérií článků má samostatný automatizovaný guardrail pro WCAG `3.3.4`: řádkové akce zobrazují review počtu navázaných článků a u kategorií i podkategorií, nepotvrzený POST bez `confirm_blog_category_delete_<id>`, `confirm_blog_tag_delete_<id>` nebo `confirm_blog_series_delete_<id>` vrací atomický alert a field-level chybu bez smazání taxonomie, odpojení článků, podkategorií nebo sériových/štítkových vazeb a bez audit logu. Ručně zbývá ověřit čtení review textu, checkboxu a opravy chyby s NVDA/keyboard-only.
- 2026-07-09: mazání FAQ kategorií má samostatný automatizovaný guardrail pro WCAG `3.3.4`: řádkové akce zobrazují review počtu navázaných otázek a podkategorií, nepotvrzený POST bez `confirm_faq_category_delete_<id>` vrací atomický alert a field-level chybu bez smazání kategorie, odpojení otázek, přesunu podkategorií nebo audit logu a potvrzený POST projde přes PRG stav. Ručně zbývá ověřit čtení review textu, checkboxu a opravy chyby s NVDA/keyboard-only.
- 2026-07-09: mazání celého blogu má samostatný automatizovaný guardrail pro WCAG `3.3.4`: přehled blogů zobrazuje review počtu článků, kategorií, štítků, sérií a týmových přiřazení, nepotvrzený POST bez `confirm_blog_delete_<id>` vrací atomický alert a field-level chybu bez přesunu obsahu, smazání sérií, zrušení týmu, smazání blogu nebo audit logu. Potvrzený průchod běží v transakci a HTTP ověřuje přesun obsahu do fallback blogu. Ručně zbývá ověřit čtení review textu, checkboxu a opravy chyby s NVDA/keyboard-only.
- 2026-07-09: mazání rezervačního zdroje má samostatný automatizovaný guardrail pro WCAG `3.3.4`: přehled zdrojů zobrazuje review počtu budoucích nezrušených rezervací, vazeb na místa, pravidel otevírací doby, slotů a blokovaných dnů, nepotvrzený POST bez `confirm_res_resource_delete_<id>` vrací atomický alert a field-level chybu bez zrušení rezervací, smazání dostupnosti, zdroje nebo audit logu. Potvrzený průchod běží v transakci a HTTP ověřuje zrušení budoucí rezervace i cleanup dostupnosti. Ručně zbývá ověřit čtení review textu, checkboxu a opravy chyby s NVDA/keyboard-only.
- 2026-07-09: mazání celého Form Builder formuláře má samostatný automatizovaný guardrail pro WCAG `3.3.4`: přehled formulářů zobrazuje review veřejné URL, počtu polí, odpovědí, historie odpovědí a dopadu na přílohy, nepotvrzený POST bez `confirm_form_delete_<id>` vrací atomický alert a field-level chybu bez smazání formuláře, polí, odpovědí, historie nebo audit logu. Potvrzený průchod maže databázová data v transakci a HTTP ověřuje cleanup. Ručně zbývá ověřit čtení review textu, checkboxu a opravy chyby s NVDA/keyboard-only.
- 2026-07-09: individuální mazání odpovědi Form Builderu má samostatný automatizovaný guardrail pro WCAG `3.3.4`: přehled odpovědí i detail odpovědi zobrazují review reference, stavu, interní historie a příloh, nepotvrzený POST bez `confirm_form_submission_delete_<id>` vrací atomický alert a field-level chybu bez smazání odpovědi, historie, příloh nebo audit logu. Potvrzený průchod maže databázová data v transakci a HTTP ověřuje přehled, detail i cleanup. Ručně zbývá ověřit čtení review textu, checkboxu a opravy chyby s NVDA/keyboard-only.
- 2026-07-09: odebrání widgetu má samostatný automatizovaný guardrail pro WCAG `3.3.4`: přehled widgetů zobrazuje review názvu, typu, zóny a dopadu na veřejné zobrazení, nepotvrzený POST bez `confirm_widget_delete_<id>` vrací atomický alert a field-level chybu bez smazání widgetu nebo audit logu a potvrzený POST projde přes PRG stav. Ručně zbývá ověřit čtení review textu, checkboxu a opravy chyby s NVDA/keyboard-only.
- 2026-07-06: CSV export agregovaných výsledků anket má pro WCAG `3.3.4` samostatný review krok: GET zobrazí téma ankety, typ hlasování, viditelnost výsledků, počet hlasujících a vybraných odpovědí, nepotvrzený POST s chybějícím `confirm_poll_results_csv_export` vrátí atomický alert a field-level chybu bez attachmentu nebo audit logu a potvrzený POST stáhne bezpečný CSV attachment bez raw IP hashů nebo voter hashů. Ručně zbývá ověřit oznámení review textu a chybového stavu s NVDA/keyboard-only.
- 2026-07-08: CSV export statistik obsahu má pro WCAG `3.3.4` samostatný review krok: GET zobrazí interní metriky výkonu obsahu, období, filtr modulu, počet řádků a upozornění na redakční/provozní citlivost agregovaných dat, nepotvrzený POST s chybějícím `confirm_statistics_content_csv_export` vrátí atomický alert a field-level chybu bez attachmentu nebo audit logu a potvrzený POST stáhne bezpečný CSV attachment bez raw IP hashů, user-agentů nebo referrer tokenů. Ručně zbývá ověřit oznámení review textu a chybového stavu s NVDA/keyboard-only.
- 2026-07-09: CSV export audit logu má pro WCAG `3.3.4` samostatný review krok: GET zobrazí citlivost provozních a bezpečnostních záznamů, aktuální filtr a počet řádků, nepotvrzený POST s chybějícím `confirm_audit_log_csv_export` vrátí atomický alert a field-level chybu bez attachmentu nebo audit logu a potvrzený POST stáhne bezpečný CSV attachment. Ručně zbývá ověřit oznámení review textu a chybového stavu s NVDA/keyboard-only.
- 2026-07-06: ZIP export šablony má pro WCAG `3.3.4` samostatný review krok: správa šablon popíše přenos manifestu, uložené vizuální konfigurace a statických assetů, nepotvrzený POST s chybějícím `confirm_theme_export` vrátí atomický alert a field-level chybu bez attachmentu nebo audit logu a potvrzený POST stáhne bezpečný ZIP attachment. Ručně zbývá ověřit oznámení review textu a chybového stavu s NVDA/keyboard-only.
- 2026-07-06: mazání jednotlivého přesměrování má pro WCAG `3.3.4` samostatný review krok: řádková akce používá POST formulář, review staré/nové cesty, checkbox `confirm_redirect_delete_<id>`, textový alert a field-level chybu. HTTP ověřuje, že bez potvrzení se redirect nesmaže ani nezapíše audit log a s potvrzením projde PRG stav. Ručně zbývá ověřit čtení review textu, checkboxu a opravy chyby s NVDA/keyboard-only.
- 2026-07-06: mazání uživatelského účtu má pro WCAG `3.3.4` samostatný review krok: řádková akce používá POST formulář, review dopadu na přístup do CMS a osobní administrační zkratky, checkbox `confirm_user_delete_<id>`, textový alert a field-level chybu. HTTP ověřuje, že bez potvrzení se účet nesmaže, zkratka zůstane a audit log se nezapíše; s potvrzením se účet i osobní zkratka odstraní a vznikne audit log `user_delete`. Ručně zbývá ověřit čtení review textu, checkboxu a opravy chyby s NVDA/keyboard-only.
- 2026-07-06: mazání nepoužitého média má pro WCAG `3.3.4` samostatný review krok: karta média popisuje odstranění souboru, metadat a odvozených miniatur, checkbox `confirm_media_delete_<id>`, textový alert a field-level chybu. HTTP ověřuje, že bez potvrzení se nesmaže DB záznam, fyzický soubor ani audit log; s potvrzením se médium odstraní a vznikne audit log `media_delete`. Ručně zbývá ověřit čtení review textu, checkboxu a opravy chyby s NVDA/keyboard-only.
- 2026-07-06: automatizovaný guardrail pro WCAG 2.2 `3.3.7 Redundant Entry` pokrývá veřejný kontakt, Food objednávku, přihlášené veřejné rezervace, veřejný chat, odpovědi v chatu a blogové komentáře: `currentUserContactDefaults()` čte jméno, e-mail a telefon z profilu, HTTP integrace ověřuje předvyplnění v renderu kontaktu/Food/chatu/blogového komentáře, zachování ručně upravených POST hodnot po chybě a u rezervací také uložení kontaktního snapshotu bez opakované kontaktní výzvy nebo captchy. Ručně zbývá projít širší auth/objednávková/custom flow, okrajové rezervační scénáře a potvrdit, že předvyplnění nebo vynechání opakovaného zadání není matoucí na sdíleném zařízení.
- 2026-07-04: runtime `text_spacing_guardrails` hlídá core CSS proti zápornému `letter-spacing`, textovému ořezu přes ellipsis/line clamp a `!important` zámkům na text-spacing vlastnostech. Ručně zbývá browser průchod s text-spacing override.
- 2026-07-04: runtime `public_error_suggestion_guardrails` a HTTP integrace hlídají, že veřejná matematická ověřovací otázka v kontaktu, newsletteru, odběru vývěsky, Food objednávkách, guest rezervacích a Form Builderu vrací field-level chybu s konkrétním návrhem opravy. Guest rezervace navíc mapují chyby jména, e-mailu, telefonu, počtu osob a slotu/času na konkrétní ovládací prvky. Ručně zbývá širší copy pass administračních a custom validačních hlášek.
- 2026-07-08: blog má modulovou přílohu `docs/accessibility/modules/blog.md`. Veřejný komentářový formulář u článku má automatický HTTP důkaz pro souhrnný alert, field-level chyby jména, e-mailu, textu komentáře a captchy i sdílenou akční captcha hlášku; ručně zbývá projít celý blogový detail s NVDA/Firefox, dlouhou osnovou, sérií a souvisejícími články.
- 2026-07-04: unit testy Form Builder error suggestions, runtime `public_forms_http_guardrails` a HTTP `public_form_submit_http` hlídají, že custom povinná, e-mailová, URL, výběrová a upload pole Form Builderu vrací konkrétní field-level návrhy oprav a po neúspěšném odeslání nezanechají uloženou neplatnou přílohu.
- 2026-07-04: runtime `admin_field_error_guardrails` hlídá, že URL chyby v administraci míst a podcastů radí použít http/https adresu, doménu bez schématu nebo prázdné volitelné pole místo obecného „platný formát“.
- 2026-07-04: runtime `admin_field_error_guardrails` hlídá také plánovací datum/čas chyby u stránek, článků, novinek, událostí, anket, rezervačních zdrojů a podcastových epizod. Text musí poradit výběr platné hodnoty v poli datum/čas, prázdné volitelné plánování, odstranění prázdného řádku nebo opravu pořadí začátku/konce.
- 2026-07-04: runtime `admin_field_error_guardrails` hlídá také vybrané administrační e-mailové chyby. Text musí poradit úplnou adresu ve tvaru `jmeno@example.cz`, prázdné volitelné pole nebo jedinečnost přihlašovací adresy.
- 2026-07-04: runtime `admin_field_error_guardrails` hlídá také běžné datumové chyby ve vývěsce, jídelních lístcích a položkách ke stažení. Text musí poradit výběr kalendářního data, prázdné volitelné pole nebo opravu pořadí od/do; datum vydání u downloadů musí mít field-level chybu přes `aria-describedby`.
- 2026-07-04: runtime `admin_field_error_guardrails` hlídá také zdrojové chyby položek ke stažení. Text musí poradit lokální soubor nebo externí odkaz, http/https nebo doménový tvar URL, prázdné volitelné URL pole a přesný 64znakový SHA-256 checksum; field-level chyby musí být přes `aria-describedby` navázané na existující prvky.
- 2026-07-05: editor rezervačního zdroje už pro klientské chyby hromadného generátoru slotů a přidání blokovaného dne nepoužívá prohlížečový `alert()`. Runtime `admin_field_error_guardrails` hlídá inline textové `role="alert"` prvky, konkrétní návrhy oprav, focus na dotčené pole a zákaz návratu starých alertů.
- 2026-07-05: sdílené administrační AJAX řazení už při uložení nebo selhání nevyvolává prohlížečový `alert()`. Runtime `admin_field_error_guardrails` hlídá vloženou textovou hlášku s `role="status"` / `role="alert"`, `aria-atomic="true"`, konkrétní retry text při selhání a zákaz návratu starého alertu.
- 2026-07-05: runtime `admin_field_error_guardrails` hlídá také reply formuláře v detailech kontaktu, chatu a odpovědi Form Builderu. Při prázdném předmětu nebo textu odpovědi musí být souhrnný alert doplněný field-level chybou u obou polí přes existující `aria-describedby`, `aria-invalid` a konkrétní návrh opravy.
- 2026-07-05: runtime `admin_field_error_guardrails` a HTTP `form_issue_preset_http` hlídají také GitHub issue bridge v detailu odpovědi Form Builderu. Chyba vytvoření issue musí navázat repozitář, název a tělo issue na field-level text; chyba ručního napojení musí navázat URL existující issue. Všechny odkazy přes `aria-describedby` musí mířit na existující prvky.
- 2026-07-05: runtime `admin_field_error_guardrails` a HTTP `form_issue_preset_http` hlídají také hlavní chybové stavy editoru Form Builderu. Název, slug, notifikační e-mail, pole pro potvrzovací e-mail odesílateli a webhook URL musí mít souhrnný alert, `aria-invalid`, existující `aria-describedby` a konkrétní návrh opravy.
- 2026-07-05: runtime `admin_field_error_guardrails` a HTTP scénář blogových statických stránek hlídají také hlavní chybové stavy editoru statických stránek. Název, slug, přiřazený blog, plánované publikování a plánované zrušení publikace musí mít souhrnný alert, `aria-invalid`, existující `aria-describedby` a konkrétní návrh opravy.
- 2026-07-05: runtime `admin_field_error_guardrails` a HTTP `faq_categories_feedback_http` hlídají také hlavní chybové stavy editoru FAQ. Otázka, odpověď a slug veřejné stránky musí mít souhrnný atomický alert, field-level text a konkrétní návrh opravy; odkazy přes `aria-describedby` musí mířit na existující prvky.
- 2026-07-05: runtime `admin_field_error_guardrails` a HTTP `faq_categories_feedback_http` hlídají také hlavní chybové stavy editoru FAQ kategorií. Název, slug a meta title musí mít souhrnný atomický alert, field-level text a konkrétní návrh opravy; odkazy přes `aria-describedby` musí mířit na existující prvky.
- 2026-07-05: runtime `admin_field_error_guardrails` a HTTP `blog_taxonomy_landing_http` hlídají také hlavní chybové stavy blogových kategorií a štítků. Povinný název a duplicitní slug musí mít souhrnný atomický alert, field-level text a konkrétní návrh opravy; odkazy přes `aria-describedby` musí mířit na existující prvky.
- 2026-07-05: runtime `admin_field_error_guardrails` a HTTP `downloads_catalog_versions_http` hlídají také hlavní chybové stavy kategorií a sérií ke stažení. Prázdný název, nepoužitelný nebo duplicitní slug a příliš dlouhý meta title kategorie musí mít souhrnný atomický alert, field-level text a konkrétní návrh opravy; odkazy přes `aria-describedby` musí mířit na existující prvky.
- 2026-07-08: runtime `downloads_source_guardrails` a HTTP `downloads_catalog_versions_http` hlídají také mazání kategorií a sérií Ke stažení. Formuláře musí mít review počtu navázaných položek, u série i aktuálních verzí, checkbox `confirm_download_category_delete_<id>` nebo `confirm_download_series_delete_<id>`, textový alert a field-level chybu u checkboxu při chybějícím potvrzení; nepotvrzený POST nesmí změnit vazby ani audit log.
- 2026-07-05: runtime `admin_field_error_guardrails` a HTTP scénáře `board_save_http`, `events_types_places_recurrence_http`, `contact_topics_and_reply_http`, `chat_topics_threads_support_http` a `reservations_http` hlídají také kategorie vývěsky, typy akcí, témata kontaktu/chatu a rezervační kategorie/místa. Povinné názvy, nepoužitelné nebo duplicitní slugy a příliš dlouhý meta title musí mít souhrnný atomický alert, field-level text, existující `aria-describedby` cíle a zachované hodnoty tam, kde se po chybě formulář znovu vykreslí.
- 2026-07-05: runtime `admin_field_error_guardrails` a HTTP scénáře `blog_article_series_http`, `blog_static_pages_http`, `reservations_http`, `podcast_admin_validation_http` a `newsletter_compose_validation_http` hlídají také série článků, externí odkazy blogu, základní chyby rezervačních zdrojů, podcastové pořady a newsletter composer. Chybové stavy musí mít atomický souhrnný alert, `aria-invalid`, existující `aria-describedby` cíle a konkrétní field-level návrh opravy.
- 2026-07-10: runtime `podcast_source_guardrails` a HTTP `podcast_admin_validation_http` nově pokrývají také editory kapitol, osob a platforem podcastu. Serverové chybové stavy musí zachovat odeslané hodnoty, obejít obecnou nativní URL validaci přes `novalidate`, navázat dotčené pole na existující field-level text a poradit přijatelný čas, název, http/https nebo doménový tvar, prázdné volitelné URL pole nebo úpravu existující duplicitní položky.
- 2026-07-10: mazání podcastových kapitol, osob a platforem má automatizovaný `3.3.4` review-and-confirm guardrail. Runtime `podcast_source_guardrails` a HTTP `podcast_metadata_delete_error_prevention_http` ověřují konkrétní dopad, serverový checkbox, návrat ke stejné položce, atomický alert, field-level chybu, zachování dat/logu bez potvrzení i potvrzený PRG průchod. Ručně zbývá oznámení a opravu chyby projít s NVDA/keyboard-only.
- 2026-07-10: runtime `admin_field_error_guardrails` a HTTP `food_structured_items_http` pokrývají field-level chyby strukturovaných sekcí a položek jídelních lístků i jejich trvalé mazání. Automatický scénář ověřuje konkrétní radu, zachování hodnot, review položky/sekce, počet odstraňovaných položek, serverové odmítnutí bez potvrzení, transakční cleanup, audit log, PRG a zachování souboru média.
- 2026-07-05: runtime `admin_field_error_guardrails` a HTTP scénáře `forms_nav_http`, `redirects_validation_http`, `gallery_metadata_http` a `reservations_http` hlídají také hlavní navigační externí odkazy, přesměrování, alba galerie, fotografie galerie a ruční vytvoření rezervace. Chyby názvu, interní cesty/URL, slugu, nadřazeného alba, licence, data pořízení, zdroje, uživatele/hosta, data/času a konfliktu rezervace musí mít atomický alert, `aria-invalid`, existující `aria-describedby` cíle, konkrétní návrh opravy a zachované hodnoty tam, kde se formulář po chybě znovu vykreslí.
- 2026-07-06: runtime `contrast_focus_guardrails` a `admin_mobile_reflow_guardrails` hlídají další vizuální admin baseline: dark-mode info panely a inline štítky, forced-colors fallback, focus/anchor scroll-margin, disabled ovládací prvky bez opacity dimmingu, minimální checkbox/radio velikost, 28px řadicí cíle a mobilní kolaps theme/checkbox/summary gridů i vybraných flex řádků. Ruční kolo se proto soustředí hlavně na reálný 400% zoom, forced-colors v prohlížeči, custom moduly, ikony, progress bary a sticky/anchor kombinace.
- 2026-07-05: runtime `admin_field_error_guardrails` a HTTP scénáře `blog_related_articles_http`, `blog_management_validation_http`, `board_save_http`, `food_structured_items_http` a `poll_voting_modes_http` hlídají také editor článku, správu blogů, položky vývěsky, jídelní/nápojové lístky a ankety. Povinné hodnoty, slugy, cizí taxonomie/série, datum vyvěšení, kategorie, limity možností a vícevýběrové ankety musí mít atomický alert, field-level text s konkrétním návrhem opravy, existující `aria-describedby` cíle a zachované hodnoty tam, kde se formulář po chybě znovu vykreslí.
- 2026-07-05: runtime `admin_field_error_guardrails` a HTTP `admin_validation_a11y_http` hlídají také profil správce, správu uživatelských účtů, nastavení webu a správu šablon. E-mail, heslo, kontrolní heslo, autor, TOTP kód, název webu, veřejný název vývěsky, GitHub repozitář, logo/favicona, aktivní šablona, theme settings a theme ZIP import/export musí mít atomický alert, field-level text, existující `aria-describedby` cíle a konkrétní návrh opravy.
- 2026-07-04: runtime `admin_field_error_guardrails` hlídá také vybrané obrazové upload chyby v článcích, vývěsce, událostech, místech a downloadech. Text musí poradit JPEG/PNG/GIF/WebP, zákaz SVG a prázdné volitelné pole; download náhled musí mít field-level chybu přes existující `aria-describedby`.
- 2026-07-04: runtime `admin_field_error_guardrails` hlídá také neobrazové upload chyby u přílohy vývěsky a audio souboru podcastové epizody. Text musí poradit povolené dokumentové/audio formáty, prázdné volitelné pole a u podcastu alternativu externího audio odkazu.
- 2026-07-08: při ručním testu uploadů ověřte, že limit v obecných nastaveních CMS mění nápovědu a validační texty knihovny médií, hromadného uploadu galerie a výchozího limitu nových souborových polí Form Builderu; PHP `upload_max_filesize` a `post_max_size` musí být na hostingu alespoň stejně vysoké.
- 2026-07-04: runtime `media_library_guardrails` hlídá, že hromadný upload a náhrada souboru v knihovně médií po redirectu nezůstávají jen ve flash alertu. File input musí dostat field-level chybu přes existující `aria-describedby` a text musí poradit podporovaný formát do nastaveného limitu uploadu, zákaz SVG, u náhrady stejnou MIME rodinu a u veřejných souborů stejnou příponu.
- 2026-07-04: runtime `admin_field_error_guardrails` a HTTP `admin_import_error_suggestions_http` hlídají importní formuláře. JSON import, WordPress WXR, eStránky XML a downloader fotografií musí po chybě zobrazit alert, field-level chybu přes existující `aria-describedby` a konkrétní opravu pro exportní soubor, UTF-8 nebo URL webu.

## Prostředí

- Windows + Firefox + NVDA.
- Windows + Chrome nebo Edge bez čtečky pro keyboard-only a zoom.
- Windows Voice Access nebo kontrola accessibility tree pro `2.5.3 Label in Name`.
- Zoom 200 % a 400 %.
- Viewport 320 px šířky a běžný desktop.
- Vypnutá myš nebo test bez použití myši.

Pro WCAG `1.4.12 Text Spacing` použít bookmarklet, devtools nebo uživatelský stylesheet s ekvivalentem:

```css
* {
  line-height: 1.5 !important;
  letter-spacing: 0.12em !important;
  word-spacing: 0.16em !important;
}

p {
  margin-bottom: 2em !important;
}
```

## Obecná pravidla průchodu

- Testovat čistou instalaci i reprezentativní web s obsahem.
- U každého nálezu uložit URL, krok, očekávané chování, skutečné chování a dotčené WCAG kritérium.
- Pokud je chyba v obsahu autora, označit ji jako author-content issue, ne jako core CMS defect.
- Author-content issue posuzovat podle `author-content-checklist.md`: alt text, obrázek s textem, přepis, titulky, jazyk části, text odkazu, tabulka, barva, vlastní HTML, PDF nebo externí embed.
- Pokud chyba vzniká v core UI nebo default šabloně, založit opravnou položku v `a11y-remediation-backlog.md`.
- Při návrhu nového modulu projít tento protokol ještě před implementací a označit scénáře, které modul rozšiřuje nebo které bude potřeba doplnit.

## Scénáře veřejného webu

1. Otevřít homepage a přes skip link přejít na obsah.
2. Projít hlavní navigaci, vyhledávání, footer widgety a sociální odkazy jen klávesnicí.
3. Ve footeru ověřit navigaci `Pomoc a kontakt`: čtečka má ohlásit nadpis, odkazy Kontakt a Chat mají být ve stejném pořadí na homepage i na jiné veřejné stránce a nemají se zobrazit, pokud jsou oba moduly vypnuté. U aktivní ne-default portable/static šablony ověřit stejný průchod; u ručně psané PHP šablony nebo provozního override patičky zapsat samostatný nález nebo výjimku.
4. Otevřít blog index, článek s osnovou, kategorii, štítek a sérii.
5. Odeslat blogový komentář se správnými i chybnými hodnotami. U chybné captchy, prázdného jména, neplatného e-mailu a prázdného komentáře ověřit souhrnný `role="alert"`, field-level text u konkrétního pole, `aria-invalid`, `aria-describedby` na existující prvek a zachování vyplněných hodnot.
6. Otevřít Form Builder formulář, způsobit chybu, opravit ji a odeslat; u polí pro jméno, e-mail, telefon, URL, firmu, pracovní pozici, datum narození, ulici, PSČ, město, kraj a zemi ověřit, že prohlížeč nebo správce hesel nabídne odpovídající autofill a že pole typu `Adresa webu` se nechová jako poštovní adresa. U prázdného povinného textu, výběru, souhlasu a uploadu, neplatného e-mailu, neplatné URL, nepovolené výběrové hodnoty, chybné přílohy a chybné ověřovací otázky ověřit, že čtečka oznámí field-level text s konkrétním návrhem opravy.
7. Otevřít galerie album a detail fotografie, ověřit alt text, figcaption a metadata.
8. Otevřít media/PDF/audio/video snippet a ověřit názvy iframe/playerů. U přímého videa s WebVTT titulky a audio-description stopou ověřit, že prohlížeč nabízí stopy se správným jazykem a názvem; u audio/video snippetu s `transcript` ověřit dosažitelný odkaz na přepis.
9. Otevřít podcastovou epizodu s vyplněným přepisem a ověřit, že čtečka oznámí sekci `Přepis epizody` jako textovou alternativu audia; u externích video embedů ověřit titulky nebo popsanou odpovědnost autora.
10. Projít reprezentativní článek nebo stránku podle `author-content-checklist.md`: obrázky s alt textem, obrázky s textem, cizojazyčný úsek s `lang`, srozumitelné odkazy, nadpisy, tabulky, barvu, vlastní HTML a externí embed. Stejnou kontrolu jazyka části textu udělat u alespoň jednoho veřejného taxonomického popisu, například blogové kategorie, štítku/série, kategorie vývěsky, typu akce nebo kategorie/série Ke stažení.
11. Otevřít ankety, FAQ feedback, chat, kontakt a newsletter subscribe; jako přihlášený veřejný uživatel ověřit, že kontaktní formulář předvyplní známé jméno a e-mail, ale dovolí hodnoty upravit a po validační chybě je nepřepíše zpět profilem.
12. Otevřít board, downloads, events, places, reservations a food detail; u guest rezervace vyvolat chybnou ověřovací otázku a ověřit field-level text s návrhem opravy u pole captcha. U Food objednávky jako přihlášený veřejný uživatel ověřit předvyplněné jméno, e-mail a telefon, ruční úpravu a zachování upravených hodnot po chybě.
13. Ověřit 404, 429, potvrzení e-mailu, odhlášení newsletteru a maintenance stránku.

## Scénáře administrace

1. Přihlášení, registrace, 2FA, tokenový reset hesla a odhlášení bez myši; registrace a žádost o reset nesmí vyžadovat matematickou CAPTCHA ani jiný kognitivní test. V Mém profilu vyvolat chybu e-mailu, hesla, kontrolního hesla, veřejného autora a TOTP ověřovacího kódu; souhrnný alert má být atomický, dotčená pole mají mít `aria-invalid`, `aria-describedby` na existující nápovědu/chybu a konkrétní návrh opravy.
2. Dashboard: Moje zkratky, fronta ke schválení, poslední aktivita a statistiky.
3. Levá navigace a command centrum přes `Ctrl+K`.
4. Otevřít `Nápověda a podpora` ze spodní části administrační navigace, ověřit stabilní pořadí před odkazy `Web` a `Odhlásit se`, dosažitelnost jen klávesnicí, smysluplné nadpisy sekcí a odkazy na command centrum, profil, kontaktní workflow, nastavení a dokumentaci.
5. Media/content picker: otevření, hledání, změna typu výsledku, vložení a zavření; v čistém HTML editoru vybrat cizojazyčný text, použít helper `Jazyk části textu`, ověřit vložení `<span lang="en">…</span>`, live oznámení a zachování fokusu. Stejný průchod zopakovat v některém taxonomickém editoru, jehož popis se veřejně renderuje jako HTML.
6. Widget dialog: otevření, změna typu widgetu, focus trap, uložení, návrat fokusu. V přehledu widgetů zkusit odebrání aktivního widgetu bez `confirm_widget_delete_<id>`: čtečka má oznámit review názvu, typu, zóny a dopadu na veřejné zobrazení, textový alert a field-level chybu u checkboxu, widget ani audit log se nesmí změnit; s potvrzením se má zobrazit PRG stav `Widget byl odebrán.`.
7. Editor blogového článku, správa blogů, blogových kategorií/štítků, sérií článků, externích odkazů blogu, statické stránky, novinky, FAQ a FAQ kategorií: dlouhá editace, content lock heartbeat, uložení, re-auth po vypršení session a chybové stavy. Při re-auth scénáři rozepsat obsah, nechat session vypršet, ověřit textové live upozornění heartbeat 401, odeslat formulář, potvrdit návratový status na admin loginu, znovu se přihlásit, vrátit se na původní stránku a ověřit nabídku recovery konceptu, obnovení i zahození bez rozbitých `aria-describedby` vazeb. Stejný scénář zopakovat s 2FA pending session, ve dvou panelech a v soukromém okně nebo se zablokovaným localStorage, pokud to prohlížeč dovolí. Ve správě blogů ověřit prázdný název, prázdný/rezervovaný/duplicitní slug a zachování rozepsaných hodnot. U editoru článku ověřit chybějící titulek a text, nepoužitelný slug, cizí kategorii, cizí související článek a cizí sérii; u statické stránky ověřit chyby názvu, slugu, přiřazeného blogu, plánovaného publikování a plánovaného zrušení publikace; u novinky ověřit chybějící titulek/text a nepoužitelný nebo duplicitní slug; u blogových kategorií a štítků ověřit prázdný název a duplicitní slug; u série článků prázdný název; u externího odkazu blogu prázdný název a neplatnou URL; u FAQ ověřit prázdnou otázku/odpověď a neplatný nebo duplicitní slug; u FAQ kategorií ověřit prázdný název, slug bez použitelného znaku, duplicitní slug a příliš dlouhý meta title. Souhrnný `role="alert"` má upozornit na dotčené pole, pole má mít `aria-invalid`, `aria-describedby` na existující nápovědu/chybu a text má radit konkrétní opravu.
   - U editoru se zámkem zrušit odchod ze stránky a ověřit, že obnova pokračuje. Přerušit spojení na dva pokusy: ohlásí se jednou, bez přesunu z pole, po návratu spojení varování zmizí. Po více než 15 minutách bez obnovy otevřít záznam jako druhý redaktor. Prvnímu se po návratu spojení má objevit instrukce k porovnání verzí, ne hlášení o úspěšném uložení. Upozornění na neplatné přihlášení nesmí slibovat dostupnost konceptu.
   U převodu článku na stránku otevřít kontrolní obrazovku a ověřit, že NVDA oznámí zdroj, cíl, změnu veřejné adresy, přenášená data a počty komentářů, štítků, sérií a souvisejících vazeb. Odeslání bez `confirm_article_to_page_<id>` musí jednou oznámit atomický alert, navázat checkbox na existující review a field-level chybu a nezměnit data ani audit log; `Zrušit převod` musí vrátit beze změny. Po potvrzení ověřit PRG status v editoru nové stránky, původní článek v Koši a po jeho obnovení zachované komentáře i vazby. Stejně projít převod stránky na článek s `confirm_page_to_article_<id>`, cílovým blogem, původní stránkou v Koši a upozorněním, že obnovení zdroje samo neodstraní nově vytvořený záznam. Autor bez `content_manage_shared` nesmí převodovou akci vidět ani provést přímým POST požadavkem.
8. Form Builder: přidání pole, změna typu pole, chybové stavy, náhled a odpovědi. U editoru formuláře ověřit chyby názvu, slugu, notifikačního e-mailu, potvrzovacího e-mailového pole a webhook URL: souhrnný `role="alert"` má upozornit na dotčené pole, pole má mít `aria-invalid`, `aria-describedby` na existující nápovědu/chybu a text má radit konkrétní opravu. V přehledu odpovědí otevřít CSV export, ověřit, že nejdřív čtečka oznámí review citlivosti odpovědí a aktuálního filtru, bez `confirm_form_submissions_csv_export` se nestáhne soubor ani nevznikne audit log a chyba se oznámí jako atomický alert i field-level chyba u checkboxu; s potvrzením se stáhne CSV attachment. Ve stejném přehledu vybrat jednu nebo více odpovědí a zkusit změnu stavu i trvalé smazání bez `confirm_form_submissions_bulk_action`: čtečka má oznámit textový alert a field-level chybu u checkboxu, odpověď/stav/přílohy/historie ani audit log se nesmí změnit; s potvrzením se akce provede a vrátí PRG stav.
   V přehledu formulářů zkusit smazání celého formuláře bez `confirm_form_delete_<id>`: čtečka má oznámit review veřejné URL, počtu polí, odpovědí, historie odpovědí a dopadu na přílohy, textový alert a field-level chybu u checkboxu; formulář, pole, odpovědi, historie ani audit log se nesmí změnit. S potvrzením se má zobrazit PRG stav `Formulář byl smazán.` a data formuláře se mají odstranit.
   V přehledu odpovědí i detailu jedné odpovědi zkusit individuální smazání bez `confirm_form_submission_delete_<id>`: čtečka má oznámit review reference, stavu, počtu záznamů interní historie a příloh, textový alert a field-level chybu u checkboxu; odpověď, historie, přílohy ani audit log se nesmí změnit. S potvrzením se má zobrazit PRG stav `Odpověď formuláře byla smazána.` a data odpovědi se mají odstranit.
9. Admin tabulky s hromadnými akcemi: media, comments, contact, chat, statistics, audit log. Ve statistikách otevřít kontrolu CSV exportu obsahu a zkusit stažení bez `confirm_statistics_content_csv_export`: čtečka má oznámit review interních metrik, atomický alert a field-level chybu u checkboxu, CSV se nesmí stáhnout ani zapsat do audit logu; s potvrzením se stáhne attachment. V Audit logu otevřít `Zkontrolovat CSV export` nad nefiltrovaným i filtrovaným výpisem a zkusit stažení bez `confirm_audit_log_csv_export`: čtečka má oznámit citlivost provozních záznamů, aktuální filtr, atomický alert a field-level chybu u checkboxu, CSV se nesmí stáhnout ani zapsat do audit logu; s potvrzením se stáhne attachment. U FAQ nebo jiného běžného modulu se sdíleným `bulkActions()` vybrat jednu položku a zkusit hromadné smazání bez `confirm_bulk_delete`: čtečka má oznámit review text a field-level chybu u checkboxu, položka ani audit log se nesmí změnit; s potvrzením se akce provede a vrátí PRG stav.
10. V detailu kontaktní zprávy, chat zprávy a odpovědi Form Builderu zkusit odeslat e-mailovou odpověď bez předmětu nebo bez textu. Ověřit souhrnný `role="alert"`, field-level chybu u předmětu i textu, `aria-invalid`, `aria-describedby` na existující prvky a konkrétní radu doplnit předmět nebo text odpovědi. V detailu odpovědi Form Builderu navíc vyvolat chybu vytvoření GitHub issue a chybu napojení existující issue; ověřit stejný pattern u repozitáře, názvu issue, těla issue a URL existující issue. V newsletter composeru ověřit prázdný předmět a text rozesílky se stejnou vazbou na dotčená pole.
   V přehledu newsletteru i detailu odběratele zkusit individuální smazání bez `confirm_newsletter_subscriber_delete_<id>`: čtečka má oznámit review dopadu, textový alert a field-level chybu u checkboxu, odběratel ani audit log se nesmí změnit; s potvrzením se má zobrazit PRG stav `Odběratel byl smazán.`.
11. Upload a editace média včetně alt textu, licence, kolekce, alb a fotografií. V knihovně médií najít nepoužitý soubor a zkusit individuální smazání bez `confirm_media_delete_<id>`: čtečka má oznámit review souboru/metadat/miniatur, atomický alert a field-level chybu u checkboxu, DB záznam ani fyzický soubor se nesmí odstranit a audit log se nesmí změnit; s potvrzením se médium smaže s PRG stavem. U alba galerie ověřit prázdný název, duplicitní slug, nepoužitelné nadřazené album a neplatnou výchozí licenci; u fotografie galerie ověřit duplicitní slug, neplatnou licenci a neplatné datum pořízení. Souhrnný alert má být atomický, dotčené pole má mít `aria-invalid`, `aria-describedby` na existující nápovědu/chybu a text má radit konkrétní opravu. V přehledu alb vybrat jedno nebo více alb a zkusit ZIP export i smazání bez `confirm_gallery_albums_bulk_action`: čtečka má oznámit review a field-level chybu u checkboxu, ZIP se nesmí stáhnout, album/fotky/revize se nesmí odstranit a audit log se nesmí změnit; s potvrzením se ZIP stáhne nebo smazání projde s PRG stavem.
12. Nastavení webu, nastavení modulů, správa uživatelů, vzhled/šablony, hlavní navigace, přesměrování, Koš, import/export a migrace. U nového uživatelského účtu ověřit neplatný e-mail, krátké heslo, neshodné kontrolní heslo, slug veřejného autora a web autora. U nastavení webu ověřit prázdný název webu, příliš dlouhý veřejný název vývěsky, neplatný GitHub repozitář a nepovolené logo/faviconu. U šablon ověřit neplatnou aktivní šablonu, neplatnou barvu v theme settings, prázdný nebo chybný ZIP import a neplatnou šablonu pro export. U ZIP exportu šablony zkusit stažení bez `confirm_theme_export`: čtečka má oznámit review přenášené konfigurace, atomický alert a field-level chybu u checkboxu; ZIP se nesmí stáhnout ani zapsat do audit logu, s potvrzením se stáhne attachment. U hlavní navigace ověřit externí odkaz bez názvu a s neplatnou URL; u přesměrování ověřit prázdnou/neplatnou starou cestu, prázdnou/neplatnou novou cestu, shodné cesty a duplicitní starou cestu. V Koši ověřit, že řádek trvale mazané položky čtečka oznámí s typem, názvem a datem smazání, že purge bez potvrzovacího checkboxu neprojde, oznámí atomický alert i field-level chybu u konkrétního checkboxu a že potvrzení je zřetelně nevratné. U ruční SQL zálohy databáze ověřit, že review text jasně říká citlivost exportu, stažení bez potvrzovacího checkboxu zůstane na HTML chybě bez downloadu a čtečka oznámí souhrnný alert i field-level chybu u checkboxu; s potvrzením se stáhne SQL attachment. U hlavního JSON exportu ověřit, že obrazovka nejdřív popíše citlivé části exportu, například zprávy, komentáře, volitelně přenášené potvrzené odběratele bez tokenů; bez `confirm_json_export` se nestáhne soubor, nevznikne audit log a čtečka oznámí alert i field-level chybu u checkboxu; s potvrzením se stáhne JSON attachment. Souhrnný alert má být atomický, dotčené pole má mít `aria-invalid`, `aria-describedby` na existující nápovědu/chybu a odeslané hodnoty se mají po chybě zachovat.
   U přesměrování navíc zkusit smazání jednoho řádku bez `confirm_redirect_delete_<id>`: čtečka má oznámit review staré/nové cesty, textový alert a field-level chybu u checkboxu, přesměrování ani audit log se nesmí změnit; s potvrzením se má zobrazit PRG stav `Přesměrování smazáno.`.
   U správy uživatelů navíc zkusit smazání běžného účtu bez `confirm_user_delete_<id>`: čtečka má oznámit review e-mailu/role/přiřazených blogů a dopad na osobní administrační zkratky, textový alert a field-level chybu u checkboxu, účet, zkratky ani audit log se nesmí změnit; s potvrzením se má zobrazit PRG stav `Uživatelský účet byl smazán.` a osobní zkratky účtu mají být uklizené.

13. U míst a podcastů zadat neplatnou URL do volitelného URL pole a ověřit, že field-level chyba vysvětluje povolený http/https nebo doménový tvar a možnost pole vynechat. U místa navíc ověřit chybějící název, nepoužitelný nebo duplicitní slug a souřadnice mimo povolený rozsah. U podcastového pořadu navíc ověřit chybějící název, nepoužitelný nebo duplicitní slug, RSS limit a cover obrázek. U podcastové epizody ověřit chybějící název, nepoužitelný nebo duplicitní slug, audio upload, externí audio URL, obrázek epizody a plánované publikování. V editorech kapitol, osob a platforem vyvolat neplatný čas kapitoly, prázdný název, neplatnou URL a duplicitní začátek nebo platformu; s NVDA a jen klávesnicí potvrdit jediné oznámení atomického alertu, `aria-invalid`, vazbu na existující field-level text, zachování ostatních hodnot a srozumitelný konkrétní návrh opravy. U existující kapitoly, osoby a platformy následně odeslat smazání bez příslušného `confirm_podcast_*_delete_<id>`: review musí pojmenovat položku a dopad, alert i lokální chyba se mají oznámit u checkboxu a záznam ani audit log se nesmí změnit. Po zaškrtnutí se odstraní jen vybraná metadata a zobrazí se PRG stav.
14. U administračních e-mailových polí zadat neúplnou hodnotu bez domény nebo zavináče a ověřit, že chyba radí úplnou adresu ve tvaru `jmeno@example.cz`; u volitelných polí možnost pole vynechat a u přihlašovacího e-mailu jedinečnost adresy.
15. U běžných datumových polí ve vývěsce, jídelních lístcích, událostech a downloadech zadat neplatné datum a ověřit, že chyba radí kalendářní datum, prázdné volitelné pole nebo opravu pořadí od/do; u data vydání ověřit i field-level chybu a `aria-describedby`. U položky vývěsky ověřit prázdný nadpis a datum vyvěšení, nepoužitelný slug a neexistující kategorii; u jídelního/nápojového lístku ověřit prázdný název, nepoužitelný slug a neplatné pořadí dat. U události ověřit chybějící název a datum začátku, nepoužitelný nebo duplicitní slug, konec před začátkem, neplatnou registrační URL, neexistující typ akce, neexistující místo a neplatné opakování.
   Ve správě strukturovaného jídelního lístku vyvolat chybu názvu sekce/položky, data a času podávání, sekce, ceny, výživových údajů a obrázku. Ověřit jedno oznámení atomického alertu, konkrétní field-level radu, existující `aria-describedby` cíle a zachování ostatních hodnot. U samostatné položky i sekce se dvěma položkami zkusit smazání bez potvrzení: čtečka má oznámit review obsahu, metadat a počtu položek, checkbox s lokální chybou a zachování dat, médií i audit logu; s potvrzením se mají odstranit jen databázové záznamy a vrátit PRG stav.
   V detailu Food objednávkové poptávky změnit stav nejprve bez potvrzení. Před odesláním musí být čitelné referenční číslo, aktuální stav, interní auditní dopad a informace, že se neposílá automatický e-mail. Po odmítnutí má NVDA jednou oznámit atomický alert, zachovat vybraný nový stav a navázat checkbox přes `aria-describedby` na review i lokální chybu; stav poptávky ani auditní log se nesmí změnit. Potom zopakovat změnu s potvrzením a ověřit PRG stav, nový stav a jediný auditní záznam. Samostatně odeslat nepovolenou hodnotu stavu a ověřit field-level chybu u výběru bez změny dat.
16. U položek ke stažení ověřit prázdný název, nepoužitelný nebo duplicitní slug, neexistující sérii, chybějící zdroj, neplatný externí odkaz, neplatnou domovskou stránku projektu, neplatný SHA-256 checksum a nepovolený upload. Každá chyba musí mít srozumitelný form-level alert i field-level text, `aria-describedby` na existující prvek, zachovanou hodnotu pole a konkrétní opravu: název položky, jedinečný slug, existující série nebo žádná série, lokální soubor nebo externí URL, http/https nebo doména bez schématu, prázdné volitelné URL pole, případně přesně 64 znaků `0-9` a `a-f`. V administraci kategorií a sérií ke stažení navíc ověřit prázdný název, nepoužitelný nebo duplicitní slug a příliš dlouhý meta title kategorie; souhrnný alert má být atomický a čtečka má oznámit konkrétní field-level návrh opravy. U existující kategorie a série s navázanými položkami zkusit smazání bez potvrzovacího checkboxu: čtečka má oznámit review počtu navázaných položek, textový alert a field-level chybu u checkboxu, vazby položek ani audit log se nesmí změnit; s potvrzením se kategorie/série smaže a položky zůstanou zachované bez dané vazby. Stejný ruční průchod zopakovat u kategorií vývěsky, typů akcí, témat kontaktu/chatu a rezervačních kategorií/míst: zkontrolovat povinný název, slugové chyby, existující `aria-describedby` cíle a zachování rozepsaných hodnot po chybě. U kategorie vývěsky navíc zkusit smazání bez `confirm_board_category_delete_<id>`: čtečka má oznámit review počtu navázaných položek a odběrů, textový alert a field-level chybu u checkboxu, kategorie, vazba položky, vazba odběru ani audit log se nesmí změnit; s potvrzením se kategorie smaže a položky/odběry zůstanou zachované bez dané vazby. U typu akce zkusit smazání bez `confirm_event_type_delete_<id>`: čtečka má oznámit review počtu navázaných událostí, textový alert a field-level chybu u checkboxu, typ, vazba události ani audit log se nesmí změnit; s potvrzením se typ smaže a události zůstanou zachované bez typu. U tématu kontaktu a chatu navíc zkusit smazání bez `confirm_contact_topic_delete_<id>` nebo `confirm_chat_topic_delete_<id>`: čtečka má oznámit review dopadu na veřejný formulář/chat a existující zprávy, textový alert a field-level chybu u checkboxu, téma, vazba zprávy ani audit log se nesmí změnit; s potvrzením se téma smaže a existující zprávy zůstanou zachované bez vazby. U rezervační kategorie a místa zkusit smazání bez `confirm_res_category_delete_<id>` nebo `confirm_res_location_delete_<id>`: čtečka má oznámit review počtu navázaných zdrojů, textový alert a field-level chybu u checkboxu, číselník, vazba zdroje ani audit log se nesmí změnit; s potvrzením se číselník smaže a zdroje/rezervace zůstanou zachované bez dané vazby. U blogové kategorie, štítku a série článků zkusit smazání bez `confirm_blog_category_delete_<id>`, `confirm_blog_tag_delete_<id>` nebo `confirm_blog_series_delete_<id>`: čtečka má oznámit review počtu navázaných článků a u kategorie i podkategorií, textový alert a field-level chybu u checkboxu, taxonomie, články, podkategorie, štítkové/sériové vazby ani audit log se nesmí změnit; s potvrzením se vazby odpojí a obsah zůstane zachovaný bez dané taxonomie nebo série. U FAQ kategorie zkusit smazání bez `confirm_faq_category_delete_<id>`: čtečka má oznámit review počtu navázaných otázek a podkategorií, textový alert a field-level chybu u checkboxu, kategorie, otázky, podkategorie ani audit log se nesmí změnit; s potvrzením se otázky odpojí od kategorie, podkategorie se přesunou na kořen a obsah zůstane zachovaný.
17. U obrazových uploadů v článku, vývěsce, události, místě a downloadu zkusit nepovolený formát včetně SVG. Ověřit form-level alert i field-level text, zachované hodnoty, existující `aria-describedby`, radu JPEG/PNG/GIF/WebP, výslovné odmítnutí SVG a možnost volitelné pole nechat prázdné; u download náhledu ověřit i novou lokální chybu u pole.
18. U přílohy vývěsky a audio souboru podcastové epizody zkusit nepovolený formát. Ověřit form-level alert i field-level text, existující `aria-describedby`, radu povolených formátů, zachované hodnoty a možnost nechat volitelné pole prázdné; u podcastu ověřit i srozumitelnou alternativu externího audio odkazu.
19. V knihovně médií odeslat prázdný hromadný upload, SVG nebo nepodporovaný soubor a ověřit, že po redirectu existuje form-level alert i field-level chyba u `media_files` s `aria-invalid` a `aria-describedby` na existující text. V detailu média zkusit náhradu souborem mimo MIME rodinu nebo s jinou příponou veřejného souboru a ověřit stejný pattern u `replacement_file`.
20. U importů odeslat prázdný JSON import, prázdný WordPress WXR import, prázdný eStránky XML import a u downloaderu fotek kombinaci prázdného XML/neplatné URL. Ověřit `role="alert"`, field-level text u konkrétního pole, existující `aria-describedby`, zachování zadané URL u downloaderu a srozumitelnou opravu: exportní soubor, platné UTF-8 nebo http/https/doménový tvar URL. U JSON importu, finálního WordPress náhledu, eStránky XML importu a downloaderu fotografií také ověřit, že validní zdroj bez potvrzovacího checkboxu neprojde, čtečka oznámí konkrétní field-level chybu a review text jasně říká, jaký zápis dat nebo souborů se má spustit.
21. U plánování publikace, ukončení publikace, rezervační dostupnosti a časových rozsahů zadat neplatnou datum/čas hodnotu a ověřit, že chyba radí použít ovladač datum/čas, nechat volitelné pole prázdné, odstranit prázdný řádek nebo opravit pořadí začátku a konce. V editoru rezervačního zdroje navíc ověřit chybějící název, nepoužitelný slug, kapacitu a předstih připomínky; každá chyba musí být navázaná na dotčené pole a radit konkrétní opravu. V ručním vytvoření rezervace ověřit chybějící zdroj, chybějícího uživatele u registrované rezervace, chybějící jméno hosta, prázdné datum/čas, konec před začátkem a konflikt s existující rezervací; každá chyba musí mít field-level text u dotčených polí a zachované odeslané hodnoty. V detailu rezervace vyzkoušet schválení, zamítnutí, zrušení, dokončení a no-show bez potvrzovacího checkboxu: čtečka má oznámit textový alert, konkrétní checkbox má mít field-level chybu a stav ani historie rezervace se nesmí změnit; s potvrzením se změna zapíše a vrátí PRG stav. V editoru ankety ověřit chybějící otázku a dvě možnosti, více než deset možností, limit vícevýběrové ankety mimo rozsah, odebrání možnosti s uloženými hlasy a nepoužitelný slug. U ankety s hlasy otevřít kontrolu CSV exportu výsledků a zkusit stažení bez `confirm_poll_results_csv_export`: čtečka má oznámit review agregovaných výsledků, atomický alert a field-level chybu u checkboxu; CSV se nesmí stáhnout ani zapsat do audit logu, s potvrzením se stáhne attachment bez raw hashů. Vyvolat také klientskou chybu hromadného generátoru slotů a přidání blokovaného dne bez data; ověřit, že se nezobrazí prohlížečový alert, ale inline `role="alert"` text s návrhem opravy a focus zůstane na poli, které je potřeba opravit.
22. U řaditelných administračních seznamů, například blogů, použít tlačítka Nahoru/Dolů, klávesovou zkratku Ctrl+šipka i drag/drop. Ověřit, že úspěšné uložení pořadí vytvoří textovou status hlášku, simulované selhání sítě nebo serveru vytvoří inline `role="alert"` s retry textem a nikde se nezobrazí prohlížečový alert.
23. Při 320 px šířce a 400 % zoomu ověřit, že admin navigace nepřekrývá hlavní obsah, tabulky rolují jen ve své ose, dlouhé fieldsety nevyvolávají horizontální scroll hlavního obsahu, action rows zůstávají ovladatelné, theme katalogy, checkbox skupiny a souhrnné karty padají do jednoho sloupce, flex řádky s daty/volbami se nesrážejí přes sebe a focus není schovaný mimo viditelný scroll; po 320px ověření hlavních hustých tabulek a reprezentativních dlouhých formulářů pokračovat hlavně přes 400 % zoom, custom moduly, sticky/anchor skoky a keyboard-only/NVDA kombinace.
24. Pro `1.4.13 Content on Hover or Focus` projít tooltipy, rozbalovací nápovědu, picker/dialog doplňky a další překryvný obsah myší i klávesnicí. Obsah musí jít zavřít bez přesunu fokusu, zůstat dostupný při přesunu ukazatele nad něj a nezmizet dřív, než jej uživatel zavře, přesune focus nebo přestane platit jeho obsah; nesmí zakrýt ovládání bez dostupné cesty ven.
25. Pro `2.5.3 Label in Name` použít Windows Voice Access, případně porovnat viditelný text s accessibility tree. U reprezentativních tlačítek a odkazů v navigaci, dialozích, formulářích, tabulkách a řádkových akcích musí hlasový příkaz podle celého viditelného textu prvek aktivovat; hidden suffix pro nové okno smí viditelný název pouze rozšířit, ne nahradit.
26. V přehledu článků vybrat vlastní článek s obrázkem, komentářem, štítkem, sérií, souvisejícím článkem a revizí. Nejprve aktivovat `Přesunout vybrané do Koše` bez `confirm_article_bulk_delete`: NVDA má oznámit atomický alert, checkbox má mít `aria-invalid` a popis přes existující review i field-level chybu, viditelný výběr má zůstat zaškrtnutý a článek, soubor, vazby ani audit log se nesmí změnit. Potom potvrzení zaškrtnout, akci zopakovat a ověřit textový PRG stav, zmizení článku z veřejného webu, jeho přítomnost v Koši a po obnovení zachované soubory, komentáře, štítky, série, související vazby, revize i redirecty. Stejný průchod provést jako autor nad vlastním článkem; cizí článek se nesmí zobrazit ani být součástí částečně provedené akce. Výsledek zapsat k `3.3.4`.
27. U jednoho vlastního publikovaného článku se stejnými reprezentativními vazbami aktivovat řádkové `Přesunout do Koše` bez `confirm_article_delete_<id>`. NVDA má přečíst konkrétní review zachovaných dat, jednou oznámit atomický alert a u checkboxu oznámit `aria-invalid`, review i lokální chybu; článek musí zůstat veřejný a žádná vazba, soubor, redirect ani audit log se nesmí změnit. Potom checkbox zaškrtnout, akci zopakovat a ověřit textový PRG stav, skutečnou 404 na běžném veřejném detailu i dříve vytvořené preview URL, položku v Koši a po obnovení opět 200 na obou URL se zachovaným obrázkem, komentáři, štítky, sériemi, souvisejícími články, revizemi a redirecty. Zopakovat jako autor u vlastního článku a ověřit, že přímý požadavek na cizí článek neprovede žádnou změnu. U druhého reprezentativního článku nakonec v Koši potvrdit trvalé smazání a ověřit textový PRG stav, odstranění řádku, vazeb, redirectu, obrázku, miniatur, WebP a responsive variant. Focus order řádkových akcí musí zůstat logický. Výsledek zapsat k `3.3.4`.

### Doplňkový průchod trvalého mazání komentářů

V přehledu komentářů nejprve u jednoho řádku odešlete trvalé smazání bez `confirm_comment_delete_<id>`. NVDA má jednou oznámit textový alert, checkbox má mít `aria-invalid` a popis přes review i lokální chybový text; komentář ani audit log se nesmí změnit. Potom checkbox zaškrtněte, odešlete formulář a ověřte stav `Komentář byl trvale smazán.`. Stejný průchod zopakujte hromadně bez a s `confirm_comment_bulk_delete`; výběr komentářů, filtr a hledaný dotaz musí zůstat srozumitelné a potvrzená cesta má oznámit výsledný stav. Historický přímý endpoint je pokrytý automatizovaně a nemá vlastní samostatný ovládací prvek v UI. Ruční výsledek zapište k `3.3.4`.

### Doplňkový průchod trvalého mazání kontaktních a chatových zpráv

1. V přehledu a detailu kontaktní zprávy odešlete individuální smazání bez `confirm_contact_delete_<id>`. NVDA má jednou oznámit atomický alert, konkrétní dopad a lokální chybu u checkboxu; zpráva ani audit log se nesmí změnit. Po potvrzení ověřte PRG stav a odstranění pouze zvolené zprávy.
2. V přehledu kontaktu vyberte více zpráv a odešlete hromadné smazání bez a s `confirm_contact_bulk_delete`. Bez potvrzení musí zůstat výběr i data beze změny a chyba musí být navázaná na bulk checkbox; potvrzená cesta má oznámit skutečný počet odstraněných zpráv.
3. V detailu chatové zprávy odešlete smazání jedné odpovědi bez `confirm_chat_reply_delete_<id>`. Ověřte alert, review, field-level chybu a zachování odpovědi, historie i audit logu. Po potvrzení se odstraní jen odpověď, vznikne jediný historický záznam o odstranění a zobrazí se PRG stav.
4. U chatové zprávy s odpověďmi a historií odešlete smazání bez `confirm_chat_delete_<id>`. Review musí výslovně popsat odstranění celé zprávy, odpovědí a historie; bez potvrzení se žádná z těchto dat ani audit log nesmí změnit. Po potvrzení ověřte transakční odstranění všech souvisejících záznamů a jediný auditní záznam.
5. V přehledu chatu zopakujte stejný průchod hromadně bez a s `confirm_chat_bulk_delete`. Historické přímé endpointy kontaktu a chatu jsou pokryté automatizovaně a nemají samostatný UI ovládací prvek. Ruční výsledek zapište k `3.3.4`.

### Doplňkový průchod trvalého mazání navigačních odkazů

1. V **Navigace webu** otevřete existující vlastní odkaz. V kontrolním bloku musí NVDA oznámit název, cílovou adresu, stav a nevratný dopad na hlavní navigaci. Odešlete formulář bez `confirm_nav_link_delete_<id>`: čtečka má jednou oznámit atomický alert, checkbox má mít `aria-invalid` a popis přes review i lokální chybu; odkaz, `nav_order_unified` ani audit log se nesmí změnit.
2. Zaškrtněte potvrzení a odešlete znovu. Ověřte PRG stav `Externí odkaz byl smazán.`, odstranění pouze zvoleného odkazu a zachování ovladatelného pořadí ostatních položek.
3. Ve **Stránky a odkazy blogu** zopakujte průchod bez a s `confirm_blog_nav_link_delete_<id>`. Review musí navíc pojmenovat blog a dopad na jeho samostatné pořadí; bez potvrzení se nesmí změnit odkaz ani audit log, po potvrzení se mají zbývající stránky a odkazy seřadit bez mezery.
4. Ověřte jen klávesnicí, že se lze z kontrolního bloku vrátit přes `Zrušit smazání`, focus order zůstává logický a globální odkaz nelze omylem smazat z blogové obrazovky ani blogový odkaz z globální obrazovky. Oddělení scope je pokryté automatizovaně, ruční průchod potvrzuje srozumitelnost kontextu.

### Doplňkový průchod změn přístupů k blogu

1. Jako správce jednoho konkrétního blogu otevřete **Tým blogu**. NVDA má přečíst review dopadu na přidávané a odebírané přístupy, tabulkové popisky zařazení i rolí a potvrzovací checkbox. Odešlete změnu bez `confirm_blog_members_save`: jednou se má oznámit atomický alert, checkbox má mít `aria-invalid` a popis přes review i lokální chybu, rozepsané členství a role se mají zachovat a uložený tým ani audit log se nesmí změnit.
2. Zvolte neplatnou roli simulovaným POST požadavkem nebo testovacím nástrojem. Server nesmí roli tiše změnit na autora; po návratu má být chyba navázaná na konkrétní výběr role a žádná část týmu se nesmí uložit.
3. Otevřete stejný tým ve dvou panelech. V prvním změnu potvrďte, ve druhém pak odešlete starší formulář. Druhý požadavek musí oznámit, že tým mezitím změnil jiný požadavek, zachovat novější uložený stav a vyžádat novou kontrolu; focus order musí zůstat logický.
4. V aktuálním formuláři potvrďte přidání, odebrání i změnu role. Ověřte jediný PRG status, přesně očekávané přístupy a to, že správce omezený na jeden blog nemůže změnit tým jiného blogu ani podvrženým `blog_id`.
5. Jako globální správce otevřete starší blog bez evidovaného zakladatele. Review musí výslovně oznámit trvalý auditní údaj a to, že doplnění samo nepřidá členství. Bez `confirm_blog_creator_backfill` se údaj ani audit log nesmí změnit a výběr uživatele se musí zachovat s field-level chybou; po potvrzení se zakladatel uloží právě jednou, oznámí se PRG status a původní tým zůstane beze změny. Výsledek zapište k `3.3.4`.

### Potvrzení při obnově lokálního konceptu

Implementace opravena 2026-09-05, nový ruční průchod zatím neproveden. Kritéria: `3.3.4`, `4.1.3`, s regresí zachování rozepsaných dat při re-auth (`2.2.1`). Použijte testovací formulář nebo newsletter se smyšlenými daty; neprovádějte skutečnou rozesílku ani mazání.

1. Napište obsah, změňte běžné datové checkboxy a zaškrtněte potvrzení kritické akce. Vyčkejte na autosave. Aktuální potvrzení se nesmí samo zrušit a čtečka nemá při psaní ani průběžném ukládání hlásit novou výzvu. Nový lokální koncept nesmí obsahovat potvrzení akce.
2. Nabídněte obnovu běžného i recovery konceptu z posledního odeslání. Samotné zobrazení nabídky ani akce **Zahodit** nesmí změnit rozpracovaný formulář. Po **Obnovit** se má vrátit text, běžné zaškrtnuté i nezaškrtnuté volby, radio a vícenásobné výběry, ale potvrzení se musí zrušit a vyžadovat znovu. S NVDA/Firefox ověřte jediné zdvořilé oznámení „Koncept byl obnoven. Před odesláním znovu potvrďte kontrolu akce.“ a přístup klávesnicí k obsahu i novému potvrzení. U formuláře bez potvrzovacích polí se tato výzva neoznamuje.
3. S pomocí vývojáře připravte starší koncept s `__chk_confirm_newsletter_send_1: "1"` nebo jiným původním potvrzením. Obnova nesmí převzít souhlas ani přepsat odesílanou hodnotu checkboxu přímým starším klíčem; musí vyžadovat čerstvou kontrolu i při existujícím zaškrtnutí. Ověřte také vlastní název označený `data-autosave-confirmation` a potvrzení připojené atributem `form`; samostatné formuláře na stejné stránce nesmí změnit stav.
4. Po obnově bez nového potvrzení vyvolejte pouze bezpečné serverové odmítnutí, například prázdné nebo nepotvrzené odeslání testovacího newsletteru. Musí se oznámit field-level chyba a nesmí vzniknout rozesílka ani historie. Zopakujte obnovu po návratu z přihlášení; ověřte zachovaný obsah, nepřevzaté potvrzení a možnost jej vědomě zaškrtnout znovu.

### Přeskočení na obsah (RC2-167)

Na veřejné stránce, v administraci, při přihlášení včetně druhého kroku a na testovací instalaci a migraci aktivujte odkaz „Přeskočit na obsah“ klávesou Enter. Zkontrolujte přesun fokusu na hlavní obsah, ohlášení čtečkou a přechod na první dostupný ovládací prvek obsahu pomocí Tab. Při běžném procházení bez přeskočení nesmí přibýt zastávka na samotném kontejneru. Instalaci ani migraci kvůli této zkoušce nepotvrzujte.

### Vložený obsah (RC2-420 až RC2-422)

1. V článku se dvěma staršími videi projděte s NVDA ve Firefoxu nadpisy, rámce a odkazy. Ověřte rozlišení videí, přímé otevření, návrat, vstup i výstup klávesami Tab a Shift+Tab. Zopakujte při blokování obsahu třetích stran.
2. Na stejném webu projděte vloženou anketu a formulář se zapnutým přesměrováním. Ověřte přeskočení na obsah, chybu, opravu, přečtení potvrzení a přechod odkazem „Pokračovat“ mimo rámec. Otevřete tentýž formulář samostatně a ověřte obvyklé přesměrování.
3. U náhledu PDF ověřte viditelný fokus a přímý odkaz i v prohlížeči bez podpory náhledu. Při zvětšení 200 a 400 % musí jít z každého rámce odejít i pokračovat v článku klávesnicí.

### Formuláře a jejich přenos (RC2-407 až RC2-419)

1. Jen klávesnicí a s NVDA ve Firefoxu odkryjte dvě navázaná pole, vyplňte je, skryjte první a odešlete. Ověřte, že neaktivní větev neblokuje odeslání. Zopakujte bez JavaScriptu.
2. Vynechte povinnou skupinu a zadejte chybné ověření. Ověřte fokus souhrnu, odkazy ke konkrétním volbám, zachování odpovědí a nutnost znovu vybrat soubory a potvrdit souhlas.
3. Vyhledejte formulář podle čísla a stavu, otevřete odpovědi, vraťte se a zkontrolujte návrat do filtru. Při 200 a 400 % ověřte fokus a ovladatelnost tabulky. Na testovacím formuláři zkontrolujte dopad smazání bez potvrzení.
4. Ve dvou kartách změňte stejné pole. Druhá nesmí přepsat první. Porovnejte rozepsané hodnoty, zkuste chybný e-mail i změnu adresy webhooku. Ověřte nápovědu, nepředvyplněný klíč a prázdné potvrzení odebrání.
5. Na testovací instalaci projděte čtení nápověd přenosu, import bez volby a s volbou definic. Zkontrolujte počty a neaktivní stav, opakujte import bez změny místních dat.

### Newsletter, přenos JSON a účet obchodu (RC2-393 až RC2-406)

1. Na testovacím webu projděte klávesnicí odběr s chybným e-mailem a captchou. S NVDA a Firefoxem ověřte chybu u pole, její opravu a jedinou stejnou zprávu o přijetí pro novou i existující adresu.
2. V administraci vyhledejte adresu s podtržítkem. Otevřete detail, vraťte se a zkuste aktivaci bez druhého potvrzení. Ověřte návrat k výběru bez souhlasu i bez JavaScriptu. V testovací poště simulujte částečné selhání.
3. Projděte volby exportu a importu jako hlavní a běžný správce. Na kopii webu ověřte čtení názvů, nápovědy a seznamu výsledků přenosu. Zkontrolujte, že čtečka nepředčítá souhrn dvakrát.
4. V editoru platební metody zadejte rozdílné číslo a IBAN, přejděte z chyby k poli a opravte je. U existující metody s neshodou porovnejte text o nedostupnosti v přehledu a nabídku v pokladně. Ověřte také 200–400 % a šířku 320 CSS px, viditelný fokus a čitelnost dlouhých údajů.

### Galerie a Appmarket (RC2-376 až RC2-392)

1. Klávesnicí s NVDA projděte druhou stranu vyhledaných alb, v albu vyhledejte snímky a po přechodu na další fotografii se vraťte přes drobečkovou navigaci. Ověřte popis odkazu i zachování obou filtrů.
2. Vyzkoušejte chybnou licenci, souběžné uložení alba a souhrn importu starší galerie na testovacím webu. Ověřte, že konflikt nezpůsobí ztrátu čitelnosti rozepsaných hodnot.
3. V Appmarketu vyberte obrázky a zadejte dvě chybné adresy. Ověřte názvy odkazů na chyby, návrat k polím, vybrané obrázky a text místo odkazu u nedostupné aplikace. Opakujte při zvětšení 200 a 400 %.

### Knihovna médií (RC2-364 až RC2-375)

Podle [postupu pro média](modules/media.md) ověřit klávesnicí a v NVDA názvy akcí dvou různých souborů, chybu licence, potvrzení zveřejnění a smazání, změnu média i kolekce ve dvou kartách. Při zvětšení na 200 a 400 % zkontrolovat čitelnost celého názvu a dosažitelnost všech voleb. Zapsat prohlížeč, verzi čtečky a výsledek.

### Chat a Kontakt (RC2-352 až RC2-363)

1. Klávesnicí a s NVDA ve Firefoxu vyhledejte v tématu dvě zprávy, změňte řazení a otevřete vlákno ze druhé stránky. Rozlište odkazy podle názvu. Při návratu ověřte stránku, hledání, řazení, místo ve výpisu a další krok klávesou Tab.
2. Odešlete neúplnou odpověď. Zkontrolujte souhrn, propojení chyby s polem a zachování textu. U soukromého dotazu přečtěte kód a ověřte, že obnovení nic neodešle a jiný profil prohlížeče kód nezobrazí.
3. V obou editorech témat otevřete dvě karty. V první uložte změnu, ve druhé upravte popis a zkuste uložit. Najděte hlášení a vlastní text. Zopakujte se starým seznamem a smazáním; změněné téma musí zůstat. Při zvětšení 400 % zkontrolujte dostupnost ovládacích prvků a čitelnost chyb.

### Rezervace (RC2-340 až RC2-351)

1. Projděte kalendář klávesnicí a v NVDA s Firefoxem. Rozlište plný den, uzávěrku a volný den. Otevřete budoucí měsíc a z formuláře se vraťte na nadpis téhož kalendáře.
2. U služby s přestávkou zkontrolujte, že oba výběry času odkazují na volné intervaly. Vyzkoušejte rezervaci končící na začátku jiné rezervace a chybu v počtu osob. Ověřte zachování poznámky.
3. V administraci vygenerujte časy dvakrát, odeberte poslední čas a blokaci. Ověřte návrat fokusu, čtení změny bez přerušování při psaní a při zvětšení 200 a 400 % dosažitelnost všech akcí.
4. Na testovací kopii překročte limit polí a ověřte, že zůstal původní rozvrh. Při importu zdroje se shodným slugem ověřte čitelnost souhrnu a nedotčené místní časy.

### Jídelní lístky (RC2-328 až RC2-339)

1. Jen klávesnicí a s NVDA ve Firefoxu rozlište dvě stejnojmenná jídla v různých dnech. Zkontrolujte u množství cenu, variantu a čas.
2. Vyberte neslučitelné termíny, potom během vyplňování změňte cenu v administraci. Ověřte srozumitelnou chybu, zachování kontaktu a možnost opravy bez nechtěného uložení.
3. Při zvětšení 200 a 400 % projděte filtrovaný seznam s více než 25 poptávkami. Rozlište detaily podle referencí. Ve dvou oknech změňte stejnou poptávku; druhá změna nesmí přepsat první ani převzít potvrzení.
4. Na testovací kopii importujte starší lístek. Přečtěte souhrn a ověřte, že se lístek nezveřejnil bez kontroly.

### Recepty (RC2-316 až RC2-327)

1. Klávesnicí zvolte kategorii a hledání, otevřete recept, přepočítejte porce a vraťte se na stejnou stránku výsledků. Zkontrolujte, že název odkazu EPUB vystihuje rozsah.
2. V NVDA s Firefoxem porovnejte dva recepty v seznamu. Ověřte rozlišení akcí, chybu porcí a potvrzení vyprázdnění; při obnovení se hlášení nemá opakovat.
3. Při 200 a 400 % v administraci zkontrolujte čitelnost stavů, focus, pořadí kategorií a možnost zachránit text po zániku cíle. Přenos a mazání zkoušejte jen na zkušební kopii.

### Novinky a plánování (RC2-306 až RC2-315)

1. V NVDA s Firefoxem vyhledejte novinku podle autora, přejděte na druhou stránku a otevřete detail. Ověřte návrat se stejnými filtry a zrušení samotného autora.
2. V administraci projděte tabulku po tlačítkách. Ověřte název novinky u každé akce, nikoli jen slovo Duplikovat. Naplánovaná zpráva nesmí nabízet neplatný odkaz na web.
3. Pouze klávesnicí zadejte konec shodný se začátkem. Zkontrolujte hlášení obou polí, zachování obsahu a opravu bez ztráty textu. Zopakujte při 200 a 400 % a šířce 320 CSS px.
4. V testovací instalaci porovnejte koncept, schválený časový plán a vypnuté zveřejnění stránky po dvou bězích cronu. V přehledu importu ověřte srozumitelnost informace o neúplných datech.

### Znalostní báze (RC2-294 až RC2-303)

1. Pouze klávesnicí a s NVDA ve Firefoxu vyberte jednu ze dvou stejně nazvaných kategorií. Na druhé stránce výsledků přepněte režim, zavřete a znovu otevřete odpověď. V seznamu odkazů rozlište otázky. Vraťte se přes související detail.
2. Odešlete poznámku bez hlasu. Ověřte zachování textu, čtení chyby u volby a jediné poděkování po opravě. Změňte odpověď ve druhém okně a ověřte požadavek na nové přečtení.
3. Bez schvalovacího práva ověřte upozornění u stavu. Ve dvou oknech změňte přiřazení otázky a zkuste odstranit kategorii se starým potvrzením. Ověřte alert a nové nezaškrtnuté potvrzení.
4. Zopakujte při 200 a 400 % a šířce 320 CSS px, sledujte fokus, zalamování názvů a dostupnost tlačítek.

### Ke stažení (RC2-284 až RC2-293)

1. Při 200 a 400 % a šířce 320 CSS px vyfiltrujte klávesnicí katalog, otevřete druhou stránku, detail a sérii. Zkontrolujte viditelný fokus i návrat na stejnou stránku výsledků.
2. V NVDA a Firefoxu projděte seznam odkazů dvou stejně nazvaných vydání. Poslechněte název, verzi a informaci o novém okně externího cíle.
3. Odeberte ve druhém okně kategorii rozpracované položky, uložte editor a ověřte hlášení i zachování obsahu. Změňte složení série před potvrzením smazání. Ověřte, že nové potvrzení není předem zaškrtnuté a čtečka oznámí i počet v koši.

### Podcasty (RC2-274 až RC2-283)

1. V katalogu vyhledejte pořad, zvolte kategorii, sezónu a epizodu. NVDA ve Firefoxu: v seznamu odkazů rozlište pořady, RSS, epizody, kapitoly a profily. Ověřte skok na nadpis přepisu a další Tab; bez přepisu odkaz nesmí být.
2. Vraťte se na pořad a do katalogu. Zkontrolujte zachovanou stránku i výběr, také při zvětšení 200 a 400 % a šířce 320 CSS px.
3. Na testovací kopii vyvolejte chybu editoru po potvrzení odebrání souboru. Text zůstane, potvrzení ne. Změňte v jiné kartě seznam epizod, zkontrolujte odmítnutí starého potvrzení a oznámení chyby.
4. Přesuňte epizodu a poté pořad do koše. Obnovte pořad a ověřte, že původně smazaná epizoda čeká na vlastní obnovu. Viz [příloha](modules/podcasts.md).

### Události (RC2-262 až RC2-273)

1. Bez myši ve Firefoxu s NVDA změňte typ akce, přečtěte nápovědu a přejděte na správu typů. Odkaz musí zůstat dosažitelný. Na veřejném detailu ověřte, že vypnutý typ není odkaz.
2. Jako schvalující zadejte stejné časy publikace a stažení. Zkontrolujte zachované hodnoty, čtení chyb u obou polí a úspěšné uložení po opravě. Bez práva schvalovat musí být před uložením jasné, že se akce skryje.
3. Na testovacích datech otevřete typ ve dvou kartách. Po změně v první nesmí druhá přepsat aktuální typ. Před smazáním přesuňte jednu akci do koše z jiné karty. Přečtěte nové počty a ověřte, že je nutné čerstvé potvrzení.
4. Na testovací instalaci importujte starší export bez údaje o koši. Vyhledejte souhrn, ověřte čitelnost počtu konceptů a chybějících vazeb. V Chrome při 200 % a 400 % zkontrolujte čitelnost a viditelný fokus v editoru i tabulce typů.
5. Ve výpisu akcí vyberte vlastní typ se slugem `all`, otevřete akci a vraťte se odkazem z detailu. Ověřte zachování výběru a rozdíl proti volbě Všechny typy.
6. RC2-273: při úpravě akce vyberte Bez přiřazeného typu, uložte ji a znovu otevřete. Ověřte klávesnicí a čtečkou, že se volba zachovala, nápověda předchozího typu zmizela a odkaz na správu je dostupný.

### Vývěska (RC2-253 až RC2-261)

1. V NVDA / Firefox a bez myši na testovacím webu otevřete odběr. Ověřte název skupiny, jednotlivé volby a možnost všech oznámení i na webu bez kategorií. Odešlete prázdný i rozporný výběr. Najděte chybu, zachovaný e-mail a volby.
2. V druhé kartě odstraňte jednu z vybraných testovacích kategorií. Ověřte, že nová žádost není uložena, stále platná volba zůstala označená a odběr všech kategorií se sám nezapnul.
3. Ve správě projděte odkazy a tlačítka podle názvu kategorie. Změňte kategorii nebo vazby ve druhé kartě a ověřte, že nelze potvrdit zastaralý stav. Při zvětšení 200 a 400 % zkontrolujte čitelnost počtů, chyby a dostupnost návratu k aktuálním údajům.
4. Přejmenujte adresu kategorie a zkuste tu původní použít u nové kategorie. Ověřte, že čtečka u pole Slug oznámí chybu, nový název zůstal vyplněný a starý odkaz dál vede na přejmenovanou kategorii.

### Přenos blogů (RC2-245 až RC2-252)

1. Na testovací kopii bez myši otevřete Import / Export. Ověřte v NVDA / Firefox popisek výběru souboru a dopad přepsání nastavení u samostatné volby před potvrzením. Odešlete bez souhlasu a najděte konkrétní chybu.
2. S připraveným souborem obsahujícím kolizi zkontrolujte po importu čitelnost počtů přidaných a přeskočených položek, návrat k výběru souboru a nezaškrtnuté potvrzení.
3. Na testovací instalaci se simulovanou chybou čtení exportu ověřte, že se nestáhne soubor, chyba není připsána potvrzení a návod je čitelný i při zvětšení na 400 %.

### Ankety (RC2-235 až RC2-244)

Bez myši překročte limit výběru, opravte jej a hlasujte. Ověřte oznámení chyby i úspěchu, skryté počty, čtení zamčených voleb v editoru a odmítnutí zastaralého exportu. Dále podle [scénářů modulu](modules/polls.md).

### Tým blogu (RC2-228 až RC2-234)

Použijte testovací blog a dva stejně pojmenované účty. Klávesnicí a s NVDA/Firefox ověřte jméno i číslo u výběru člena a role, chybu při pokusu otevřít zápis se členy a nové potvrzení po opravě. Po změně týmu v druhé kartě nesmí zůstat starý návrh. Po odebrání vlastní role ověřte zprávu na nástěnce. Opakujte při zvětšení 200–400 %. Viz [Blog](modules/blog.md).

### Widgety a blogy (RC2-220 až RC2-227)

Projít [ruční přijetí](modules/widgets.md) včetně zón, výchozího blogu, editace bez skriptu, souběžné úpravy a vnořeného výběru obsahu. Zapsat polohu fokusu po každém Escape a obsah oznámení čtečky.

### Navigace (RC2-214 až RC2-219)

Podle [scénářů navigace](modules/navigation.md) projít hlavní menu, blog a oba editory se skriptem i bez něj. Zapsat polohu fokusu při krajním přesunu, slyšené hlášení a chování při souběžné změně odkazu.

### Přesměrování (RC2-209 až RC2-213)

Podle [scénářů přesměrování](modules/redirects.md) projít hledání, druhou stránku, opravu neplatné cesty a smazání ve dvou kartách. Zapsat kombinaci čtečky a prohlížeče, fokus po návratu a chování dlouhých adres při zvětšení.

### Galerie (RC2-204 až RC2-208)

1. Bez myši otevřete 18. výsledek hledání v albu, pokračujte na další snímek a vraťte se do alba. Ověřte druhou stranu, zachovaný dotaz, název odkazu na licenci bez popisku a nepřítomnost skrytých fotografií.
2. S NVDA a Firefoxem projděte záhlaví, výběr stránky, názvy akcí a přechod 25. snímku dolů na další stránku. Zkontrolujte cíl a čtecí kurzor. S filtrem má být vysvětleno, jak se k řazení vrátit.
3. Vraťte starou kartu po souběžné úpravě. Zkuste i chybu pořadí a společné nahrání platného a chybného obrázku. Ověřte srozumitelnost zprávy, vazbu chyby na pole a možnost opravit jen chybný soubor. Opakujte při 200 % a 400 % a šířce 320 CSS px. [Rozsah a důkazy](modules/gallery.md).

### Import z WordPressu (RC2-489)

Na testovací kopii webu otevřít náhled WXR. Bez myši zkontrolovat instrukce u cíle, rozlišení globálních stránek a časový limit. Odeslat bez souhlasu, ověřit čtení chyby i zachování výběru. Ve druhé kartě vytvořit nový náhled. První nesmí nic importovat ani zrušit druhý. Druhý zrušit bez zaškrtnutí souhlasu.

### Hlasování, komentáře a FAQ (RC2-483 až RC2-487)

Použijte vlastní testovací data, dvě relace, klávesnici a NVDA s Firefoxem. Při zvětšení na 200 a 400 % zkontrolujte posun tabulek i viditelnost fokusu. Zapište konkrétní obrazovku, hlášení a případnou překážku.

1. V první relaci otevřete anketu, ve druhé změňte instrukce. Odešlete původní volbu. Ověřte chybu bez započtení hlasu. Hlasujte znovu nad aktuálním zadáním. Po obnovení nebo otevření odkazu ve druhé relaci se poděkování nemá opakovat. Zkontrolujte oznámení uzavření i bez veřejných výsledků.
2. Vyberte komentáře k veřejnému i neveřejnému článku. Ověřte vysvětlení, proč nelze schválit celou skupinu, a po odznačení překážky dostupnost schválení. Zaškrtněte potvrzení smazání, přejděte jinam a vraťte se historií. Ověřte, že se neobnovil souhlas, aniž byste mazání odeslali.
3. Ve FAQ přejděte na druhou stránku přes filtr nadřazené kategorie. Jednu otázku otevřete ve dvou relacích. Po uložení v první ověřte, že druhá nepřepíše změny, zpřístupní rozepsaný text a ohlásí otevření aktuální verze v novém panelu. Ověřte návrat k filtrům i odmítnutí zastaralé dávky jako celku.
4. Na veřejném detailu FAQ rozepsanou poznámku odešlete až po změně odpovědi správcem. Zkontrolujte zachovaný text, volbu, přístupnost chyby a po nové kontrole jediné potvrzení. Na hostingu zopakujte s aktivní cache, která nesmí předávat formulář jiné relaci.

### Termíny a provoz po nasazení (RC2-477 až RC2-482)

1. Jen s testovacím účtem a zdrojem otevřete s NVDA seznam odkazů. Rozlište dva stejnojmenné termíny podle času a formátu ICS. Importujte jeden soubor a porovnejte místní čas, diakritiku, místo a poznámku k přístupnosti. Osobní pozvánku ani token nesdílejte.
2. V administraci klávesnicí při zvětšení 200 a 400 % vyvolejte obrácené období. Ověřte jediné srozumitelné upozornění, přechod na pole a čitelnost chyby. Po opravě zkontrolujte filtr připomínek, přechod na další stránku a posun tabulky bez uváznutí fokusu.
3. Na testovacím zdroji změňte v jiné kartě stav čekající rezervace. Původní potvrzení nesmí smazat zdroj, chyba musí být ohlášená a souhlas znovu nezaškrtnutý. Na zdroji skutečných zákazníků smazání nezkoušejte.
4. Po konci testovacího termínu ověřte v účtu historii ještě týž den. Po dvou bězích cronu zkontrolujte jedinou událost automatického uzavření, stav připomínky a české popisky časů v Provozu webu. Ověřte shodu časového pásma webu a CLI. Zapište výsledek bez jmen, e-mailů a tokenů.
5. Na dvou zkušebních termínech bez JavaScriptu vyzkoušejte storno z účtu a z odkazu v e-mailu. V seznamu tlačítek musí jít rozlišit termíny. Bez zaškrtnutí se nic nezruší. Po potvrzení ověřte shodu hlášky, stavu a jednoho zápisu historie. Doručení kontrolujte ve zkušební schránce, nevyvolávejte poruchu pošty na hostingu.

### Aktualizace a obrázky po obnově (RC2-472 až RC2-476)

1. Před nasazením ověřte zálohu a možnost návratu. Ponechte si aktivní relaci správce. Zkuste přečíst s NVDA a Firefoxem obě verze, legendu, varování a popis nezaškrtnuté volby. Na živém webu migraci neopakujte jen kvůli testu.
2. Po nasazení projděte klávesnicí Provoz webu, Stav aktualizace a kontrolu po nasazení. Zvětšete na 200 a 400 %. Ověřte pořadí, viditelný fokus, zalamování hodnot a nezávislost sdělení na barvě.
3. V samostatném okně vyzkoušejte přihlášení, čtení chyb, galerii, odkazy ve widgetu, obrázky receptu i kroku, jídelní lístek a App Market. Ověřte také doručení zkušebního e-mailu a první běh cronu.
4. Jen na testovací kopii ověřte odmítnutí starého potvrzení, chybějící miniaturu, samotný náhled a text bez obrázku. V knihovně a výběru ověřte názvy a dostupnost akcí před obnovou a po ní. Nic nemažte na produkci.
5. Zapište verzi CMS, prostředí, kombinaci odečítače a prohlížeče, výsledek a datum. Nezapisujte osobní data ani obsah soukromých příloh.

### Nedostupné nahrávky a přílohy (RC2-466 až RC2-471)

Na oddělené instalaci s vlastními testovacími soubory použijte klávesnici, NVDA ve Firefoxu a zvětšení 200–400 %. Zaznamenejte verze, výsledek, případný problém a kroky k zopakování.

1. Vložte do článku dvě různé epizody s přepisem. Zkontrolujte názvy přehrávačů, přehrávání, posun a pořadí fokusu. Odkaz na přepis má vést k nadpisu správné epizody.
2. U jedné epizody nechte v úložišti jen část souboru. Po novém načtení musí jít přečíst vysvětlení i přepis, ne spustit vadné audio. V editoru změňte jen popis. Potom zadejte novou externí adresu bez potvrzení odebrání. Ověřte chybu u odkazu a že se potvrzení neobnovilo samo.
3. Na Vývěsce porovnejte dokument bez přílohy s dokumentem s chybějící přílohou. Stav musí být srozumitelný i bez barvy. Po obnově ověřte stažení a nezměněnou evidenci. V editoru ověřte, že u chybějícího souboru zůstává akce pro detail, ne pro přímé stažení.
4. V odpovědi formuláře vyzkoušejte dvě stejnojmenné přílohy a mezi nimi neúplnou. Ze seznamu odkazů musí být zřejmé pole a původní číslo. Zkontrolujte i po obnově. Na kopii odpovědi ověřte počet příloh před potvrzením smazání a možnost akci zrušit.

### Zálohy a soubory ke stažení (RC2-461 až RC2-465)

1. V oddělené instalaci s více než 50 testovacími médii otevřete bez JavaScriptu Zálohu databáze. Klávesnicí přejděte k nadpisu kontroly, vyberte oblast a odešlete. Nemá se stáhnout SQL ani vyžadovat potvrzení exportu.
2. V NVDA/Firefox ověřte přesun k výsledku, srozumitelnost počtů i čísla záznamu s vadou, pokračování další dávkou a ukončení oblasti. Po neplatném výběru musí být jasné, kde jej opravit. Při zvětšení na 200 a 400 % musí být tlačítka použitelná a fokus viditelný.
3. Na testovacím webu bez místního originálu projděte položku jen se souborem a položku s externí alternativou. V katalogu, sérii, detailu, widgetu a vložené kartě má být zřejmé, co je nedostupné. Ověřte oddělené čtení verze a platformy, název hostitele a oznámení nového okna na externím odkazu. Po vrácení originálu ověřte obě akce.

### Návrat z chyby a nápověda (RC2-455 až RC2-460)

1. V testovací instalaci otevřete neexistující stránku. Zkontrolujte titulek a jediný H1, Tab a Enter na odkazu pro přeskočení, další Tab na návratu na úvod a následující hledání. Ověřte nabídku s vypnutým i zapnutým Kontaktem.
2. V testovacím formuláři používejte jen zkušební text. Po vypršení tokenu ověřte pokyn na 403, návrat prohlížečem a možnost zkopírovat text před otevřením nového formuláře. Zapište, zda prohlížeč text obnovil. Při 429 ověřte, že čas přečte NVDA jen jednou, bez automatického přesměrování.
3. Po odhlášení v jiné kartě otevřete paletu nad editorem. NVDA má oznámit nutnost nového přihlášení. Escape má vrátit fokus, nikoli změnit URL nebo obsah editoru. Zopakujte s nedostupným vyhledáváním: hláška má být jiná.
4. V administraci jako autor a správce porovnejte nápovědu. Zkontrolujte popisy cílů, označení GitHubu, postup bez připojení a přečtení kódu pro podporu. Na izolované chybové stránce 500 ověřte, že dlouhý kód při šířce 320 CSS pixelů nepřetéká.
5. Ověřte NVDA s Firefoxem, klávesnici v Chromium a zvětšení 200 i 400 %. Zaznamenejte verze, viditelnost fokusu a skutečné hlášení. Chyby záměrně nevyvolávejte v produkci.

### Provoz webu, aktivita a aktualizace (RC2-449 až RC2-454)

Na oddělené instalaci s vypnutou odchozí poštou, klávesnicí a s NVDA ve Firefoxu. Zopakovat při 200 a 400 % a šířce 320 CSS px.

1. Jako správce najděte nadpis Provoz webu. Enterem a mezerníkem otevřete a zavřete podrobnosti. Ověřte oznámení stavu rozbalení, pořadí fokusu a dvě jednoznačně pojmenované akce. Rozbalením se nic nespouští.
2. Porovnejte čerstvou instalaci, úspěšný běh a připravené testovací stavy staré zálohy, změněných souborů a chyby úlohy. Při problému se podrobnosti zobrazí bez nutnosti rozbalení. Stav musí být srozumitelný bez barvy. Čas se čte u správné kontroly a žádný neznámý údaj se netváří jako úspěch.
3. Projděte Poslední aktivitu s právem i bez práva spravovat uživatele. Ověřte záhlaví, čtení času a akce a posun tabulky klávesnicí. Bez oprávnění nesmí být přítomny ani skryté detaily. Autor bez správy nastavení nemá mít ani jeden z panelů.
4. S připravenou novější stabilní verzí ověřte, že se superadminovi zobrazí právě jeden nadpis Dostupná aktualizace a obě verze. Po načtení se nesmí změnit fokus ani znovu přečíst celá stránka.

### Šablony, integrita a changelog (RC2-444 až RC2-448)

Na testovací kopii s vypnutou produkční poštou, pouze klávesnicí, pak s NVDA a Firefoxem. Zopakovat při 200 a 400 % a šířce 320 CSS px. Zapsat prostředí, výsledek, případný rozdíl a navazující opravu.

1. Přes katalog zjistit aktivní šablonu. Při vypnutém modulu nesmí zůstat popisek bez pole. Zadat neplatný akcent, přejít z chyby na zachovaný text, opravit jej bez myši i bez JavaScriptu a spustit náhled.
2. V soukromém okně zkontrolovat nezměněný web. Ve druhé kartě vytvořit jiný náhled. Staré tlačítko jej nesmí ukončit. Uložit vzhled a vyzkoušet starší formulář i nepotvrzenou obnovu.
3. Vybrat neplatný balíček a poté validní ZIP se složkami. Ověřit název pole, čtení chyby i úspěchu a nepřevzetí dřívějšího potvrzení exportu.
4. V integritě projít rozdíly a zkusit uložit snímek bez potvrzení. Po kontrolované změně testovacího souboru zkusit původní potvrzení. Ověřit srozumitelnou výzvu k nové kontrole.
5. Na /changelog přeskočit přehled, rozbalit starší verze, dojít na 3.3.1 a vrátit se na přehled. Zkontrolovat přesun zaměření, čtení nadpisů a dlouhé řádky bez vodorovného posunu celé stránky.

### Nastavení a protokol akcí (RC2-438 až RC2-443)

1. Na testovací kopii s NVDA a Firefoxem projít bez myši odkazy na sekce nastavení a na Widgety. Vybrat profil, zaškrtnout jeho použití, zadat 101 novinek na stránku a odeslat. Ze souhrnu přejít k poli. Ověřit název, jednu nápovědu, konkrétní chybu a zrušené potvrzení. Totéž ověřit po obnově konceptu.
2. Ve dvou záložkách otevřít správu modulů. V první změnit stav modulu a uložit. Ve druhé uložit původní formulář. Očekává se srozumitelné upozornění a skutečně uložené hodnoty, nikoli druhý úspěch. Zopakovat s nastavením webu. Při neplatném logu ověřit dosažitelnost chyby i zachování původního obrázku.
3. V Audit logu zadat chybné datum, opravit je a přejít na další stránku. Zkontrolovat rozsah, názvy řádků, označení zkrácení a návrat z kontroly CSV. Zkusit export bez potvrzení. Porovnat účty s právy a bez práv ke jménům a podrobnostem.
4. Zopakovat při 200 a 400 % a šířce 320 CSS px. Ověřit viditelnost fokusu, zalomení chyb a přístup ke všem sloupcům tabulky klávesnicí. V běžném prohlížeči porovnat veřejné cíle stejně pojmenovaných článků ve dvou blozích s adresami v XML mapě.

### Instalace, přenos souborů, Koš, RSS a widgety (RC2-432 až RC2-437)

1. Na oddělené instalaci s NVDA a Firefoxem vybrat profil, uvést chybný e-mail a neshodná hesla. Projít odkazy k polím, popisy profilů, viditelnost fokusu a zopakovat bez myši při zvětšení 200–400 %. Hesla se nesmějí obnovit ze stránky.
2. V testovací kopii s různými soubory stejného jména ověřit, že první zazní informace o chybě migrace. Ověřit přístup k přehledu kroků a návrat k potvrzení bez spuštění nové migrace. Po vyřešení konfliktu ověřit oznámení úspěchu.
3. V Koši rozlišit dvě stejně pojmenované stránky, použít návrat na chybějící potvrzení a přejít z fotografie k obnově alba. Ověřit čitelnost tabulky a její posouvání.
4. V používané čtečce RSS porovnat pořadí naplánovaných novinek s články a přečíst výpis ze dvou odstavců.
5. V testovací instalaci odebrat z patičky vyhledávání a odběr. Po opakované migraci zkontrolovat seznam oblastí v NVDA a projít patičku tabulátorem. Odebrané prvky se nemají vrátit, pořadí zachovaných prvků musí zůstat stejné.

### Zálohy, statistiky a autoři (RC2-428 až RC2-431)

1. V testovací instalaci otevřít Zálohu databáze, odeslat bez potvrzení, ověřit vazbu chyby a po potvrzení stažení. Na izolované instanci bez zápisu do dočasného úložiště ověřit srozumitelnou chybu bez přílohy a bez zaškrtnutého souhlasu.
2. Ve Správě modulů změnit volby a zadat nulu dní. Přes odkaz u chyby přejít na pole. Výběr musí zůstat ve formuláři, nikoli v databázi. Po opravě zkontrolovat potvrzení uložení.
3. Ve Statistikách zaměnit data od/do a opravit je přes odkazy v souhrnu. S NVDA číst denní čísla tabulkou bez opakovaného ohlášení grafu. Ověřit název modulu, význam čísel a obě období před potvrzením CSV.
4. V seznamu odkazů NVDA porovnat jména dvou autorů, otevřít články z více blogů, změnit typ a přejít na další stranu. Při zvětšení 200–400 % ověřit čitelnost a nezakrytý fokus po přesunu na nadpis.

### Odhlášení a hledání (RC2-424 až RC2-427)

1. Jako návštěvník i redaktor projděte bez myši a bez JavaScriptu tlačítko **Odhlásit se**, starou adresu odhlášení a návrat bez odhlášení. Zkuste starý formulář po změně účtu v jiné kartě. Přečtěte chybu, ověřte zachování relace a nové odhlášení.
2. Jako autor přejděte prvním odkazem rovnou na obsah. Porovnejte v NVDA a Firefoxu odkazy na úpravu článků vlastních, cizích a mimo tým. Při 200 a 400 % a šířce 320 CSS px sledujte fokus při průchodu vpřed i zpět, včetně konce stránky.
3. Na webu vyhledejte výraz s více než deseti shodami, zvolte typ, přejděte na druhou stranu a vraťte se ke všem typům. Porovnejte názvy odkazů, titulek stránky a polohu po skoku na výsledky. Vyzkoušejte nedostupný typ.
4. V paletě a bez JavaScriptu na stránce hledání rozlište dvě stejnojmenné položky. Připněte jednu, při pomalé odezvě změňte dotaz, zkontrolujte hlášení a návrat fokusu po Escape. Na přehledu ověřte název cíle i tlačítka pro odepnutí.

### Volba přihlášení

1. Na odhlášeném webu se zapnutým Obchodem nebo Rezervacemi otevřete ve Firefoxu seznam odkazů NVDA (NVDA+F7). Bez čtení URL rozlište „Přihlášení pro návštěvníky“ a „Přihlášení do administrace“.
2. Na obou stránkách porovnejte titulek, H1, název formuláře a tlačítko. Přeskočte na obsah a klávesami Tab a Shift+Tab najděte přechod na druhý formulář před e-mailem. Ověřte viditelný fokus v obou barevných režimech a zalomení při zvětšení 200 a 400 %.
3. Vyzkoušejte chybu, opravu pomocí správce hesel a u redakčního účtu také druhý faktor. Po přihlášení se na webu nemá nabízet další přihlášení. Návštěvník najde profil a odhlášení, redakce administrační lištu s odhlášením. Mezi pokusy se odhlaste.

### Adresář uživatelů (RC2-199 až RC2-203)

Bez myši vyhledejte účty, zvolte roli a stav, přejděte na druhou stránku. V NVDA/Firefox ověřte rozlišení odkazů „Upravit“ a tlačítek „Smazat“ podle e-mailu a názvy týmů. Upravte účet, vraťte se a zkontrolujte výběr. Ve dvou kartách změňte údaje nebo členství, v původní kartě zkuste uložit či smazat. Ověřte oznámení chyby, aktuální hodnoty a nutnost nového potvrzení. Opakujte pro účet s budoucí rezervací. Při zvětšení 200–400 % ověřte dosažitelnost filtrů, hlaviček a akcí. Použijte jen testovací účty.

### Veřejný účet a správa uživatelů (RC2-194 až RC2-198)

1. Na testovacím účtu s Obchodem bez Rezervací projít z patičky do profilu a k objednávkám. Opravit neplatný telefon bez přepisování ostatních údajů. Ověřit se čtečkou NVDA ve Firefoxu a při zvětšení na 200 a 400 %.
2. Otevřít odkaz obnovy dvakrát, v první kartě opravit krátké heslo a dokončit obnovu. Ve druhé ověřit vysvětlení a odkaz na novou žádost. Ověřit vložení hesla a oznámení po změně hesla v profilu.
3. V administraci bez skriptů otevřít klávesnicí nastavení ověření. Místo obrázku použít ruční klíč, vložit chybný kód a ověřit čitelnost chyby. Po vypršení nastavení zkontrolovat nový klíč. Dokončit aktivaci na zkušebním účtu a znovu se přihlásit.
4. V editoru uživatele vyvolat chybu při změně role. Ověřit, že běžná data zůstala v odpovídajícím formuláři, ale heslo ani potvrzení změny se nevrátily.

### E-mailové odkazy a registrace (RC2-190 až RC2-193)

1. Otevřete platný odkaz, zavřete kartu bez potvrzení a ověřte, že účet ani odběr nezměnil stav.
2. Bez JavaScriptu projděte ve Firefoxu s NVDA nadpis, vysvětlení, tlačítko a odkaz zpět. Zkuste klávesnicí potvrdit, pak se vrátit. Ověřte i neplatný odkaz.
3. Projděte registraci s chybnými údaji, vazbu chyb na pole a opravu bez ztráty kontaktních údajů. Opakujte při 400 % a šířce 320 CSS px.

### Newsletter (RC2-182 až RC2-189)
Na veřejné stránce porovnejte přihlášení nové a již potvrzené testovací adresy. Ověřte stejné hlášení a srozumitelnost podmínky, kdy přijde e-mail.

1. V testovací instalaci bez skutečné pošty vyhledejte odběratele, přepněte stav a přejděte na druhou stránku. Z detailu se vraťte na stejný výběr filtrů.
2. Bez JavaScriptu projděte klávesnicí výběr a hromadnou akci. S JavaScriptem ověřte smíšený stav, zrušení potvrzení při změně výběru a po návratu zpět.
3. Ve druhé kartě potvrďte čekající odběr. Ze staré karty jej zkuste smazat. Ověřte upozornění a zachování dat. Zkontrolujte i hlášku při chybějícím potvrzení na detailu.
4. V editoru vyzkoušejte změnu příjemců, příliš dlouhý text a ztrátu posledního odběratele. Ověřte předmět, text a nutnost nové kontroly. Se simulovaným transportem porovnejte úspěch a částečný i úplný neúspěch.
5. NVDA ve Firefoxu: ověřte čtení názvů akcí, počtů a chyb. Při 200–400 % a šířce 320 CSS px zkontrolujte čitelnost tabulek, přístup ke všem tlačítkům a viditelný fokus.

### Odpovědi formulářů (RC2-174 až RC2-181)

1. V NVDA a Firefoxu projděte klávesnicí filtr Všechny, druhou stránku, detail a návrat. Porovnejte počty a rozsah kontroly CSV. Ověřte pojmenování tlačítek v různých řádcích.
2. S JavaScriptem změňte výběr po potvrzení a vraťte se historií prohlížeče. Potvrzení musí být zrušené. Bez JavaScriptu použijte jednotlivé řádky a odkaz zpět k akcím.
3. V druhé kartě změňte stav nebo adresáta. Ověřte čitelnost chyby, dostupnost návrhu a nutnost nové kontroly. Neposílejte poštu reálným návštěvníkům.
4. Při 200 a 400 % a šířce 320 CSS px zkontrolujte viditelnost fokusu a vodorovný posun v oblasti tabulky.
5. Na testovacím formuláři otevřete přehled, ve druhé relaci odešlete odpověď a zkuste staré potvrzení odstranění formuláře. Ověřte oznámení chyby i dostupnost nové odpovědi. Při řízeném pozastavení zápisu veřejné odpovědi změňte pole před získáním zámku a ověřte pokyn k zachování textu.

### Chat a soukromé dotazy (RC2-168 až RC2-173)

1. V NVDA s Firefoxem vyberte soukromý dotaz, nechte prázdný e-mail a odešlete. Ověřte souhrn, konkrétní chybu při návratu na pole, zachovaný text i soukromý režim.
2. Bez myši otevřete dva stejnojmenné odesílatele. Odlište čísla zpráv i odpovědí a zkontrolujte, že čtení nemění stav. Soukromá zpráva nesmí nabízet zveřejnění.
3. Ve dvou kartách změňte poznámku, ověřte srovnání obou verzí. Po nové veřejné odpovědi nesmí projít staré smazání. Při návratu z historie požadujte nový souhlas.
4. Bez skriptů vyberte jednotlivé řádky a změňte stav. V Chrome při 200 a 400 % a šířce 320 CSS px ověřte posun tabulky, viditelný fokus, tlačítka a zprávy o výsledku.

### Kontakt a zpracování zpráv (RC2-160 až RC2-166)

Na testovací instalaci použijte klávesnici bez myši, NVDA s Firefoxem, mobilní šířku 320 CSS px a zvětšení 200–400 %. Odpovědi směrujte výhradně na testovací adresy.

1. Otevřete Kontakt bez témat a poté s více tématy s popisy. Zkontrolujte čtení názvů, popisů a chyby po vynechání tématu. Opravte chybnou captchu bez ztráty obsahu.
2. Odešlete zprávu. Ověřte oznámení výsledku a reference, obnovte stránku a přejděte na další zprávu. Potvrzení nesmí vyvolat nové odeslání ani být čitelné v jiném prohlížeči.
3. V administraci vyhledejte stejného odesílatele ve více zprávách. Změňte stavový filtr, otevřete druhou stránku a detail. Ověřte názvy tlačítek, posun tabulek a návrat ke stejnému dotazu i tématu. Zpráva označená jako nová musí po návratu zůstat nová.
4. Vyzkoušejte výběr řádků a návrat k hromadným akcím s JavaScriptem i bez něj. Ověřte ohlášení počtu a zrušení souhlasu po změně výběru se skripty. Bez potvrzení nesmí dojít ke smazání ani bez skriptů.
5. Ve dvou kartách otevřete tutéž zprávu. V první změňte stav. V druhé zkuste odeslat odpověď ze starého formuláře. Ověřte čitelnost konfliktu, návrh bez souhlasu, samostatné zobrazení poslední odpovědi a možnost znovu zkontrolovat příjemce.
6. Mezi rozepsáním a odesláním zrušte zvolené téma, také jako poslední aktivní. Text musí zůstat ve formuláři a hláška nesmí odkazovat na skryté pole. V administraci obnovte seznam s původním filtrem a vyzkoušejte zrušení jen filtru tématu.

### Diskuse a moderace komentářů (RC2-154 až RC2-159)

Na testovací instalaci připravte článek s více než 20 schválenými komentáři, opakovanými jmény a jedním čekajícím komentářem. Použijte klávesnici bez myši, NVDA s Firefoxem, mobilní šířku 320 CSS px a zvětšení 200–400 %.

1. Z první stránky diskuse přejděte na druhou. Ověřte oznámení nadpisu, aktuální stránky, pořadí a odkaz na formulář. Kontakty ani čekající příspěvek nesmí být veřejné.
2. Zašlete prázdný text, opravte jej a odešlete. Ověřte čitelnost nápovědy a chyby u textu, návrat k diskusi a rozlišení čekajícího a okamžitě schváleného příspěvku.
3. V moderaci vyhledejte opakované jméno, přepněte na Všechny a procházejte stránkami. Zkontrolujte rozsah v titulku tabulky, posun bez pasti, rozlišení akcí podle čísel a návrat od posledního řádku k akcím.
4. Vyberte několik komentářů, potvrďte smazání, pak změňte výběr. Se skripty se potvrzení zruší. Bez skriptů ověřte samostatný výběr, návrat k akcím a odmítnutí smazání bez potvrzení. Pro trvalé mazání používejte jen zkušební data.
5. Ve druhé kartě změňte stav jednoho vybraného komentáře. V původní kartě zkuste zpracovat celou dávku. Musí zaznít důvod neprovedení, nesmí se změnit ani zbývající komentáře. Po obnovení zkontrolujte zachování hledání a filtru.
6. Stáhněte článek z webu. Ověřte vysvětlení místo odkazu a schválení v přehledu komentářů. Po opětovné publikaci má být schválení čekajícího komentáře dostupné.

### Fronta ke schválení (RC2-149 až RC2-153)

1. Připravte více než 20 čekajících stránek, dvě se stejným názvem, fotografii a recept. V NVDA s Firefoxem projděte odkazy nástěnky a rychlého přehledu. Ověřte, že znáte cíl i mimo kontext řádku.
2. Klávesnicí otevřete stránku 2 typu Stránky, rozlište tlačítka podle čísla, schvalte jednu položku a ověřte hlášení i zachování filtru. Po poslední položce se zobrazí poslední dostupná strana. Zrušte filtr.
3. V okně širokém 320 CSS px a při zvětšení 200 až 400 % vyzkoušejte posun uvnitř každé pojmenované tabulky šipkami, viditelnost fokusu a odchod Tab i Shift+Tab.
4. Jako moderátor přečtěte celý dlouhý komentář a ověřte správný blog i oznámení nového okna. Ve druhé kartě změňte stav, v původní zkuste jinou akci. Ověřte oznámení konfliktu a zachování prvního rozhodnutí.
5. Jako správce rezervací otevřete detail z fronty. Bez zaškrtnutí potvrzení musí změna selhat s chybou u pole. Ověřte návrat do původního seznamu.

### Historie změn a titulky administrace (RC2-144 až RC2-148)

1. V testovacím článku použijte v názvu uvozovky, znak & a text v lomených závorkách. Ověřte v názvu okna a v nadpisu historie totožný název bez zdvojených entit.
2. S NVDA a Firefoxem projděte seznam s více než 20 změnami pomocí nadpisů a seznamu odkazů. Rozlište dvě změny téhož pole, přejděte na druhou stránku a otevřete jednu z nich.
3. Pouze klávesnicí ověřte skoky na koncový rozdíl dlouhého textu, čtení původní i nové hodnoty a návrat do správného místa v seznamu. Zkuste i přidání do prázdného pole a vymazání celé hodnoty.
4. Při zvětšení 200–400 % ověřte dlouhý název, adresu bez mezer a fokus odkazů. Ve světlém, tmavém i vynuceném barevném režimu musí být obě hodnoty rozlišitelné bez spoléhání na barvu.

### Převody článků a stránek (RC2-138 až RC2-143)

Použijte testovací blog, vlastní koncepty a NVDA s Firefoxem. Projděte oba směry převodu bez myši.

1. Uložte zdroj. Zkontrolujte název akce v seznamu a editoru, pořadí fokusu, čtení obou adres, cílového blogu a stavu zveřejnění. Při zvětšení 200–400 % ověřte zalomení dlouhé adresy a dostupnost tlačítek.
2. Pokračujte bez souhlasu. Ověřte oznámení chyby před přehledem a její vztah k potvrzení. Ve druhé kartě upravte a uložte zdroj. Původní potvrzení nesmí obsah převést; přečtěte nový přehled a ověřte, že souhlas není zaškrtnutý.
3. Použijte cílovou cestu obsazenou přesměrováním. Ověřte vysvětlení, absenci potvrzení, odkaz do původního editoru a návrat bez změny. Vyzkoušejte i příliš dlouhý součet perexu a obsahu.
4. Po odstranění překážky potvrďte převod. Ověřte stav v cílovém editoru, jediný nový záznam a možnost obnovit zdroj z Koše. Obnova nesmí odstranit cíl.

### Statické stránky a stránky blogů (RC2-131 až RC2-137)

1. Klávesnicí s NVDA ve Firefoxu otevřete globální a blogovou stránku ve dvou kartách. Ověřte název pole obsahu v textovém i vizuálním režimu. Při nedostupné knihovně musí být možné psát do textového pole.
2. V první kartě zadejte obsazený slug, ve druhé shodný začátek a konec zveřejnění. Ověřte ohlášení chyby, vazbu na konkrétní pole, zachování různých textů a správný cíl uloženého náhledu. Opravte a uložte.
3. Obnovte místní koncept ve vizuálním režimu. Zkontrolujte viditelný text a po uložení skutečný obsah stránky. Ověřte i záměrné vyprázdnění.
4. Při zvětšení 200 % a 400 % projděte filtry a akce řádků, pořadí stránek a historii. Stav musí být čitelný bez barvy, fokus viditelný a akce rozlišitelné. U ukončené stránky nesmí být odkaz na nedostupný detail.
5. Duplikujte dlouhý název, ověřte rozpoznatelnost skrytého konceptu. V historii zkontrolujte popisky termínů a absenci technických tokenů.
6. Vyhledejte jednu globální stránku. Její pořadí v tabulce musí odpovídat pozici v Navigaci webu i po vyhledání.

### Články a hromadné změny (RC2-123 až RC2-130)

Použijte testovací blogy A a B, účet autora a druhé přihlášení správce. Projděte klávesnicí včetně NVDA/Firefox, při zvětšení 200–400 % a šířce 320 CSS px.

1. V přehledu rozlište podle názvů ovládacích prvků dva články. Ověřte viditelný fokus, dosažitelnost akcí i bez JavaScriptu a čitelný počet změn po změně stavu.
2. V editoru vyberte kategorii, štítky a sérii, změňte blog A na B a zpět. Zkontrolujte výběr, související články a že nedošlo k odeslání formuláře.
3. Zadejte duplicitní slug a označte odstranění obrázku. Po chybě najděte pole podle hlášení, ověřte zachování textu a nezaškrtnuté odstranění. Zopakujte bez titulku: čtečka nesmí hlásit chybu správného textu.
4. Ověřte název, ovládání a návrat z vizuálního editoru a poté běžné textové pole bez knihovny. Psaní nemá po každém znaku ohlašovat stav.
5. Duplikujte článek a přesuňte kopii do koše. Odeberte obrázek originálu, obnovte kopii a zkontrolujte její obrázek. Čtení veřejného článku nesmí měnit datum editace.
6. Před odesláním hromadného výběru odeberte autorovi v druhé relaci přístup k jednomu z týmových blogů. Ověřte srozumitelné odmítnutí bez částečné změny a aktualizovaný seznam.
7. Otevřete v obou blozích články se stejným slugem a odlišnými titulky. Porovnejte název odkazu, titulek okna, nadpis a návrat na blog. Zkuste je přesunout do stejného blogu a ověřte, že je u cíle čitelný důvod odmítnutí.
8. Po vyřešení kolize ověřte u tlačítka přesunu informaci o zániku vazeb a po přesunu také cíl původního odkazu.

### Vyhledávání a zkratky (RC2-119 až RC2-122)

21. 12. 2026, čeká na ruční ověření. Opakujte ve Firefoxu s NVDA a samostatně klávesnicí, při 200 a 400 % a šířce 320 CSS px.

1. Z widgetu i na stránce vyhledávání ověřte pojmenování pole, délku dotazu a opravu krátkého vstupu. Otevřete také `/search.php?q=a` přímo. Zkontrolujte, že zazní konkrétní chyba, nikoli zpráva o nenalezeném obsahu.
2. Vyhledejte výraz s procentem, dlouhý titulek a dotaz bez shody. Na úzké obrazovce musí zůstat celý text čitelný bez bočního rolování.
3. V administraci napište dotaz do navigace a otevřete paletu tlačítkem. Rychle jej změňte. Enter v poli otevře seznam pro poslední výraz, ne první odkaz staršího dotazu. Při běžném psaní nemá zaznívat hlášení po každém písmenu.
4. V editoru testovacího článku otevřete paletu přes Ctrl+K mimo vstupní pole. Ověřte Tab a Shift+Tab v dialogu, název cíle na tlačítku, připnutí i odepnutí, oznámení výsledku a zachování fokusu. Escape má vrátit fokus na původní prvek. Vyčkejte na obnovení zámku a uložte článek bez ztráty změn.
5. Bez JavaScriptu ověřte hledání i akce se zkratkami na běžné stránce. U samostatného testovacího autora porovnejte nabídku vlastních článků před odebráním a po odebrání z týmu blogu, který má i jiného člena.

### Připojení existujícího GitHub issue (2026-12-12)

Ruční ověření čeká na provedení. Pracujte na testovací instalaci se smyšlenou odpovědí a kontrolovaným příjemcem webhooku. Projděte klávesnicí, s NVDA ve Firefoxu a při zvětšení 200 a 400 %.

1. Bez webhooku najděte v detailu odpovědi formulář „Připojit existující issue“. Zadejte chybnou adresu. Ověřte oznámení chyby, vazbu nápovědy na pole a možnost opravit původní hodnotu. Nevyžaduje se souhlas s přenosem dat.
2. Zapněte událost `github_issue_linked`. Ověřte, že jde přečíst příjemce a rozsah předávaných dat. Odešlete platnou adresu bez potvrzení. Musí zůstat adresa, nikoli souhlas; přechod na checkbox musí zpřístupnit i pokyn k nápravě.
3. V jiné kartě změňte cíl a původní formulář potvrďte. Očekávejte pokyn k nové kontrole, nikoli předání dat. Po novém potvrzení ověřte jednu vazbu a jeden záznam historie. Stará karta nesmí odkaz přepsat.
4. U návrhu ověřte, že čtečka u tlačítka pro otevření na GitHubu přečte upozornění na předání údajů v adrese. Kopírování nesmí otevírat novou kartu. Při simulované nedostupnosti webhooku odlište uloženou vazbu od neúspěšného doručení.
5. U testovací odpovědi s nesouladem čísla a adresy ověřte v přehledu i v detailu text „Neplatná vazba na GitHub issue“. V seznamu odkazů čtečky se chybný cíl nesmí objevit. V detailu musí být čitelný pokyn k prověření historie.

### Přímé vytvoření GitHub issue

Nový scénář z 2026-09-05, zatím ručně neprovedený. Kritéria: `1.3.1`, `3.3.1`, `3.3.3`, `3.3.4`, `4.1.2`. Použijte výhradně vlastní testovací repozitář a smyšlená data; skutečné zveřejnění a případný webhook musí tester předem vědomě schválit.

1. V detailu odpovědi Form Builderu jako správce integrací upravte repozitář, název, text a štítky. S NVDA/Firefox i pouze klávesnicí přečtěte kontrolu přímého odeslání: veřejnost podle repozitáře, osobní údaje, neodvolatelná oznámení, historie a jen při zapnuté události také webhook `github_issue_created` s daty odpovědi. Otevření návrhu na GitHubu a kopírování nemají samy issue vytvořit a nevyžadují potvrzení přímého vytvoření.
2. Při dostupném bridge odešlete bez `confirm_form_submission_issue_create_<id>`. NVDA má oznámit atomický alert a u nezaškrtnutého checkboxu chybu i kontrolní text. Nesmí vzniknout issue, vazba, historie ani webhook; všechny čtyři upravené hodnoty musí zůstat zachované i bez JavaScriptu.
3. Potvrďte návrh, ale vymažte pouze název. Po odeslání má být chybné jen toto pole, nikoli správný repozitář či tělo. Ověřte konkrétní radu, logické pořadí fokusu a existující ARIA vazby. Potvrzení nesmí po návratu zůstat zaškrtnuté.
4. Ověřte nedostupný bridge a bezpečně simulované selhání API. Návrh zůstane zachovaný; po nejednoznačném výsledku se má oznámit pokyn nejdřív zkontrolovat repozitář a existující issue připojit, ne slepě opakovat odeslání. Potvrzení vypnutého bridge se testuje vývojářským požadavkem, ne zapojením cizího produkčního účtu.
5. Až při výslovně schváleném testu externí služby potvrďte platný návrh. Ověřte shodný obsah a štítky na GitHubu, jediný odkaz/historii v CMS a případný webhook. Výsledek, konfiguraci, datum, prohlížeč a NVDA verzi zapište zvlášť; izolovaný automatický test tento reálný průchod nenahrazuje. Vizuální focus, zoom a kontrast ověří vidící tester.

### Ověření ve více kartách (RC2-110 až RC2-112)

Na testovací instalaci, bez skutečných rozesílek. Opakovat s klávesnicí, NVDA/Firefox a při zvětšení 200 a 400 %. Výsledek ručního průchodu zatím není zaznamenán.

1. Otevřít Kontakt, rozepsat zprávu, zjistit příklad. Na další kartě otevřít článek s komentáři a poté druhý Kontakt. Vrátit se do první karty a odeslat správnou odpověď. Očekává se jediná zpráva a její referenční kód.
2. Na druhé kartě Kontaktu nechat prázdný předmět, vyplnit zprávu a správný výsledek. Zkontrolovat, že souhrn nehlásí chybu ověření, odkaz přesune fokus na předmět a zpráva zůstala zachována. Po chybě přečíst aktuální příklad.
3. Ve vlastním formuláři s polem „Captcha“ zadat záměrně chybný výsledek matematické otázky. Ověřit, že čtečka přiřadí chybu jen k otázce, uživatelský text zůstane a pořadí klávesy Tab neobsahuje skryté ID. Po úspěchu ověřit v administraci skutečnou odpověď.

### Jména, komentáře a dlouhé výpisy (RC2-101 až RC2-106)

1. V NVDA a Firefoxu projděte klávesnicí článek s komentáři. U jména má zaznít, že bude veřejné, u e-mailu jeho nepovinný a neveřejný účel. Po chybě zkontrolujte nápovědu i související chybu a návrat ze souhrnu na pole.
2. Na testovacím webu porovnejte schválený komentář jako host a jako moderátor. Host nesmí najít adresu z kontaktního pole ani v seznamu odkazů. Ověřte nápovědu u volby automatického schvalování známých autorů a vyzkoušejte hosta i přihlášeného autora.
3. V profilu i editoru účtu projděte přezdívku a slug. Zkontrolujte, že náhradní podpis autora bez jména v Novinkách ani na profilu nečte přihlašovací adresu.
4. V seznamu odkazů rozlište dvě novinky podle titulku. Na výpisu s více než devíti stránkami ověřte první, prostřední a poslední stránku, vyslovení čísla a celku a správný směr časových odkazů. Výpustka ani aktuální číslo nesmí přidat zastávku tabulátoru.
5. Zkuste hledání `0` ve správě Novinek a v Anketách včetně přechodu na archiv. V šířce 320 CSS px a při zvětšení až na 400 % ověřte zalomení, viditelný fokus a čitelnost všech čísel bez oříznutí.

### Údržba webu a přepisy epizod (RC2-94 až RC2-100)

1. Na testovací instalaci projděte ve Firefoxu s NVDA a klávesnicí nastavení údržby. Ověřte popis výjimky pro redakci i nápovědu k prázdné zprávě. Zkuste prázdný text, dva řádky a dlouhý nerozdělený řetězec.
2. Otevřete web anonymně a s účtem zákazníka. V obou případech musí být srozumitelný důvod odstávky. Ověřte první Tab, viditelný odkaz na obsah a přesun na hlavní oblast po Enteru. Při šířce 320 CSS px a zvětšení 200–400 % musí být celý text dosažitelný bez vodorovného posouvání.
3. Vypněte údržbu. Otevřete samostatný přepis z RSS. Ověřte název stránky, nadpis se jménem epizody, hlavní oblast a funkci přeskočení. Následující odkaz musí přečíst název epizody, mít viditelný fokus a vést na správnou epizodu.
4. Zopakujte kontrolu s dlouhým přepisem, českou diakritikou a dlouhými slovy. Poznamenejte zvlášť problémy šablony a problémy v autorském obsahu.

### Galerie a dostupnost odkazů (RC2-88 až RC2-93)

Ruční průchod dosud neproveden. Na testovacím webu použijte Firefox s NVDA, klávesnici a zvětšení 200 % a 400 %.

1. Připravte tři úrovně alb a fotografii s odlišným názvem, popiskem a alternativním textem. V seznamu alb i podalb poslechněte odkaz na album. Název se nemá opakovat kvůli obálce.
2. Ověřte vlastní alternativní text fotografie v albu, detailu, widgetu a galerii vložené do článku. Vložte fotografii přes editor a zkontrolujte výsledný popis.
3. Skryjte nejvyšší album. V administraci projděte filtr skrytých alb a fotografií. Důvod musí být srozumitelný bez barvy. Návštěvník nesmí najít fotografii ani její podalbum ve vyhledávání. Po zveřejnění rodiče se vraťte k fotografii.
4. Přesuňte do Koše položku Ke stažení a jídelní lístek. Vyhledejte je, projděte odkazy ve widgetu i článku a po obnově zopakujte. Zaměření musí být viditelné a nesmí zůstat prázdné odkazy.
5. Upravte widget s neveřejným albem. Poslechněte popis volby a nápovědu. Po odstranění původního alba změňte jen název widgetu. Nesmí se vybrat všechny fotografie. Přepněte na ně výslovně a ověřte výsledek na webu.

### Doplňkový průchod hromadných změn a Koše (RC2-79 až RC2-87)

Dosud neprovedeno ručně. Použijte pouze testovací obsah, Firefox s NVDA a klávesnici. Zopakujte při zvětšení 200 % a 400 %.

1. Vyfiltrujte dva podobně pojmenované záznamy ve Stránkách, Anketách a fotografiích Galerie. V seznamu tlačítek musí jít rozlišit cíl přesunu. Aktivujte řádkový přesun bez souhlasu. Najděte hlášení i nezaškrtnuté políčko se správným popisem chyby. Po potvrzení ověřte návrat k filtru a textový výsledek.
2. Vyberte více položek Ke stažení. Ověřte oznámení počtu, dostupnost akcí a potvrzení přesunu. Mezitím v druhém okně odeberte jednu vybranou položku. První okno má po odeslání vysvětlit neaktuální výběr, zbývající položky zůstanou beze změny.
3. V Koši ověřte, že potvrzení trvalého smazání ankety a jídelního lístku oznamuje také dopad na hlasy nebo objednávky. Místo smazání zvolte obnovu a zkontrolujte původní stav dat.
4. V Galerii po přesunu jedné fotografie ověřte, že chybí v ZIPu. Přesuňte celé album s podalbem. Zkuste nejprve obnovit podalbum a odstranit neprázdné album. Obě odmítnutí musí mít srozumitelné vysvětlení. Obnovte nadřazené album a potom podalbum. Dříve odebraná fotografie musí zůstat v Koši.

### Doplňkový průchod vratného mazání Míst

1. Připravte veřejné místo s obrázkem a navázanou veřejnou událostí. V přehledu Míst odešlete řádkový přesun bez `confirm_place_delete_<id>`. NVDA má jednou oznámit atomický alert; checkbox má mít `aria-invalid` a popis přes existující review i field-level chybu. Místo, obrázek, událost ani audit log se nesmí změnit.
2. Potvrzení zaškrtněte a odešlete znovu. Ověřte PRG stav, zmizení místa z veřejného i admin výpisu, nedostupnost veřejného obrázku, zachování náhradního ručně psaného místa na události a přítomnost položky v Koši. V editoru navázané události musí být původní vazba stále vybraná a srozumitelně označená jako uložená v Koši.
3. Místo obnovte. Veřejný detail, obrázek a odkaz/název místa na události se mají vrátit bez nové editace události. Focus po PRG návratech musí zůstat v logickém pořadí a stavová zpráva se má oznámit právě jednou.
4. U druhého místa zopakujte hromadný přesun bez a s `confirm_place_bulk_delete`. Po odmítnutí musí zůstat viditelný výběr, data i audit log beze změny; potvrzený průchod musí zachovat obrázek, revize, redirecty a vazbu události pro obnovu.
5. V Koši zkuste trvalý výmaz bez a s `confirm_permanent_delete`. Bez potvrzení se nic nesmí změnit a chyba musí být navázaná na checkbox konkrétního místa. Po potvrzení se má oznámit PRG stav, místo a jeho obrázek, revize a redirecty mají být odstraněné a událost má zůstat zachovaná bez interní vazby na zaniklé místo. Výsledek zapište k `3.3.4`.

### Doplňkový průchod odesílání odpovědí z inboxů

28. Připravte kontaktní zprávu, soukromý chat dotaz a odpověď Form Builderu s platnou e-mailovou adresou. V každém detailu projděte formulář jen klávesnicí: NVDA má před odesláním oznámit příjemce, nevratný e-mailový účinek a potvrzovací checkbox; u Form Builderu také interní historii a aktivní webhook `reply_sent`, pokud je nastavený. Nejprve odešlete prázdný předmět nebo text a ověřte jediný atomický alert, `aria-invalid`, vazbu jen na existující field-level chybu a zachování druhého rozepsaného pole. Potom vyplňte obě pole, ale nechte nezaškrtnuté `confirm_contact_reply_send_<id>`, `confirm_chat_reply_send_<id>` nebo `confirm_form_submission_reply_send_<id>`: checkbox musí oznámit review i lokální chybu, draft musí zůstat zachovaný a nesmí vzniknout odeslaný stav, historie odpovědi, auditní záznam ani webhook. Nakonec potvrzení zaškrtněte, znovu zkontrolujte příjemce a obsah, odešlete a ověřte právě jednu stavovou hlášku a očekávaný stav/historii. Simulované selhání doručení má zachovat předmět i text a vyžádat nové potvrzení před opakováním. Výsledek zapište k `3.3.3`, `3.3.4`, `4.1.2` a `4.1.3`.

## Scénáře pro nové moduly

Před větší implementací modulu zapsat, zda přidává nebo mění:

- veřejný výpis, detail, filtr, widget, sitemapu, RSS/ICS/CSV/PDF export nebo tokenový endpoint;
- administrační přehled, hromadné akce, dialog, picker, upload, rich text editor nebo dlouhý formulář;
- autorem dodávaný obsah, média, embedy, přílohy, alt texty, titulky, transcript nebo vlastní HTML;
- captcha/auth flow, časový limit, rate-limit, automatické přesměrování, live region nebo stavové hlášky;
- tabulky, drag/drop, ovládání pouze myší, nové barvy, nové ikony nebo význam nesený vizuálním stylem.

Každá kladná odpověď musí mít ruční testovací scénář, automatizovatelný guardrail nebo záznam v `a11y-remediation-backlog.md`.

## Kontrolní checklist

- Viditelný focus je stále vidět a není zakrytý sticky prvkem.
- Pořadí tabulátoru odpovídá vizuální a logické hierarchii.
- Žádný dialog neuzamkne klávesnici bez možnosti zavřít ho.
- Čtečka hlásí název, roli, stav a hodnotu ovládacích prvků.
- Stavové hlášky se oznámí jednou, neruší při každém napsaném znaku a klientské validační chyby nepoužívají prohlížečový alert tam, kde lze zobrazit textový inline alert.
- Každé pole má srozumitelný label a chyba je spojena s polem.
- Chybové hlášky, kde je známý opravný krok, neříkají jen „chybná hodnota“, ale stručně radí, jak pokračovat.
- Ručně vložený obsah prošel `author-content-checklist.md` a každý nález je označený jako core CMS defect, theme defect nebo author-content issue.
- Cizojazyčný úsek v author contentu i veřejně renderovaném taxonomickém popisu má odpovídající `lang`; helper `Jazyk části textu` je použitelný bez myši a nevytváří neexistující ARIA vazby.
- Autentizační flow nevyžaduje řešení hádanek, opisování CAPTCHA ani jiný kognitivní test bez alternativy.
- Správce hesel nabídne vyplnění veřejného i administračního přihlášení a rozpozná vytvoření nebo změnu hesla bez ručního přepisování.
- Autofill u veřejného kontaktu, objednávkové poptávky, guest rezervace, chatu, blogového komentáře a Form Builder formuláře nenabízí zavádějící hodnoty a u běžných osobních polí rozpozná jméno, e-mail, telefon, URL, organizaci, pracovní pozici, datum narození a adresní údaje.
- Veřejný kontakt, Food objednávka, veřejný chat, odpověď v chatu a blogový komentář nepřinutí přihlášeného veřejného uživatele znovu zadat kontaktní údaje, které CMS bezpečně zná z profilu, a po ruční úpravě nezahodí zadanou hodnotu při validační chybě.
- Trvalé smazání v Koši má před odesláním čitelný review kontext, samostatné potvrzení nevratnosti, field-level chybu u konkrétní položky po chybějícím potvrzení a serverově odmítá nepotvrzený purge bez audit logu.
- Mazání jednotlivého přesměrování má před odesláním čitelný review staré a nové cesty, samostatné potvrzení dopadu na veřejné URL a serverově odmítá nepotvrzené smazání bez změny dat nebo audit logu.
- Mazání uživatelského účtu má před odesláním čitelný review dopadu na přístup do CMS a osobní administrační zkratky, samostatné potvrzení a serverově odmítá nepotvrzené smazání bez změny účtu, zkratek nebo audit logu.
- Mazání nepoužitého média má před odesláním čitelný review souboru, metadat a odvozených miniatur, samostatné potvrzení a serverově odmítá nepotvrzené smazání bez změny DB záznamu, fyzického souboru nebo audit logu.
- Odebrání widgetu má před odesláním čitelný review názvu, typu, zóny a dopadu na veřejné zobrazení, samostatné potvrzení a serverově odmítá nepotvrzené smazání bez změny widgetu nebo audit logu.
- Mazání strukturované položky jídelního lístku má před odesláním čitelný review názvu, sekce, ceny, alergenů, výživových údajů a vazby na obrázek, samostatné potvrzení a serverově odmítá nepotvrzené smazání bez změny položky nebo audit logu.
- Mazání strukturované sekce jídelního lístku má před odesláním čitelný review názvu a počtu odstraňovaných položek, samostatné potvrzení a serverově odmítá nepotvrzené smazání bez změny sekce, jejích položek nebo audit logu; soubory médií zůstávají zachované.
- Změna stavu Food objednávkové poptávky má čitelný review reference, aktuálního stavu, auditního dopadu a absence automatického e-mailu, samostatné potvrzení a serverově odmítá nepovolený nebo nepotvrzený nový stav bez změny poptávky či auditního logu.
- Mazání jednotlivého odběratele newsletteru má před odesláním čitelný review dopadu na aktivní odběr a historii rozesílek, samostatné potvrzení a serverově odmítá nepotvrzené smazání bez změny odběratele nebo audit logu.
- Mazání kategorií a sérií Ke stažení má před odesláním čitelný review počtu navázaných položek, u série i aktuálních verzí, samostatné potvrzení a serverově odmítá nepotvrzené smazání bez změny vazeb, taxonomie nebo audit logu.
- Mazání kategorie vývěsky nebo typu akce má před odesláním čitelný review počtu navázaných položek/odběrů nebo událostí, samostatné potvrzení a serverově odmítá nepotvrzené smazání bez změny taxonomie, vazeb nebo audit logu.
- Mazání tématu kontaktu nebo chatu má před odesláním čitelný review dopadu na veřejný kontaktní formulář nebo chat a existující zprávy, samostatné potvrzení a serverově odmítá nepotvrzené smazání bez změny tématu, vazeb zpráv nebo audit logu.
- Mazání rezervační kategorie nebo místa má před odesláním čitelný review počtu navázaných rezervačních zdrojů, samostatné potvrzení a serverově odmítá nepotvrzené smazání bez změny číselníku, vazeb zdrojů nebo audit logu.
- Mazání FAQ kategorie má před odesláním čitelný review počtu navázaných otázek a podkategorií, samostatné potvrzení a serverově odmítá nepotvrzené smazání bez změny kategorie, otázek, podkategorií nebo audit logu.
- Mazání celého blogu má před odesláním čitelný review počtu článků, kategorií, štítků, sérií a týmových přiřazení, samostatné potvrzení a serverově odmítá nepotvrzené smazání bez přesunu obsahu, odstranění sérií, zrušení týmu, smazání blogu nebo audit logu.
- Individuální i hromadný přesun článků do Koše má před odesláním čitelný review zachovaných souborů a vazeb, samostatné serverové potvrzení, přístupnou field-level chybu bez změny dat a po potvrzení veřejnou 404, položku v Koši a úplnou obnovu.
- Mazání rezervačního zdroje má před odesláním čitelný review počtu budoucích nezrušených rezervací, vazeb na místa, pravidel otevírací doby, slotů a blokovaných dnů, samostatné potvrzení a serverově odmítá nepotvrzené smazání bez zrušení rezervací, odstranění dostupnosti, smazání zdroje nebo audit logu.
- Ruční SQL záloha má před stažením čitelný review citlivosti exportu, samostatné potvrzení oprávnění a serverově odmítá nepotvrzený download bez odeslání souboru.
- Hlavní JSON export CMS má před stažením čitelný review citlivých dat, samostatné potvrzení oprávnění a serverově odmítá nepotvrzený download bez attachmentu nebo audit logu.
- CSV export odpovědí Form Builderu má před stažením čitelný review citlivosti odpovědí a aktuálního filtru, samostatné potvrzení oprávnění a serverově odmítá nepotvrzený download bez attachmentu nebo audit logu.
- CSV export výsledků anket má před stažením čitelný review tématu a agregovaných výsledků, samostatné potvrzení oprávnění a serverově odmítá nepotvrzený download bez attachmentu nebo audit logu.
- CSV export statistik obsahu má před stažením čitelný review interních metrik výkonu obsahu, období, filtru a počtu řádků, samostatné potvrzení oprávnění a serverově odmítá nepotvrzený download bez attachmentu nebo audit logu.
- Hromadné akce nad odpověďmi Form Builderu mají před změnou stavu nebo trvalým smazáním čitelný review vybraných odpovědí a zvolené akce, samostatné potvrzení a serverově odmítají nepotvrzený požadavek bez změny dat nebo audit logu.
- Mazání celého Form Builder formuláře má před odesláním čitelný review veřejné URL, počtu polí, odpovědí, historie odpovědí a dopadu na přílohy, samostatné potvrzení a serverově odmítá nepotvrzený požadavek bez změny formuláře, polí, odpovědí, historie nebo audit logu.
- Hromadné smazání a ZIP export alb galerie mají před odesláním čitelný review vybraných alb a zvolené akce, samostatné potvrzení a serverově odmítají nepotvrzený požadavek bez smazání, attachmentu nebo audit logu.
- ZIP export šablony má před stažením čitelný review přenášené konfigurace a statických assetů, samostatné potvrzení oprávnění a serverově odmítá nepotvrzený download bez attachmentu nebo audit logu.
- Sdílené hromadné smazání přes `bulkActions()` má čitelný review dopadu, checkbox `confirm_bulk_delete`, field-level chybu při chybějícím potvrzení a serverově odmítá nepotvrzený požadavek bez cleanupu, smazání nebo audit logu.
- Trvalé smazání vlastního odkazu hlavní nebo blogové navigace má čitelný item-specific review názvu, cílové adresy, stavu a dopadu na správné pořadí, samostatné potvrzení a serverově odmítá nepotvrzený nebo cross-scope požadavek bez změny odkazu, pořadí nebo audit logu.
- Uložení týmu blogu a jednorázové doplnění zakladatele mají čitelný review dopadu, samostatné potvrzení, přístupnou field-level chybu a serverově odmítají nepotvrzenou, neplatnou, cross-scope nebo zastaralou změnu bez částečného zápisu či audit logu.
- TOTP pole je použitelné jen klávesnicí, rozpoznatelné jako jednorázový kód a jeho chyba se oznámí jako jeden alert.
- Tokenový reset hesla jde dokončit bez znovuzadávání údajů, které už CMS zná, a chybový token má srozumitelnou textovou zpětnou vazbu.
- Při vypršení admin session dlouhý formulář neztratí rozepsaný obsah: heartbeat oznámí vypršení přihlášení, login oznámí návrat na původní stránku a autosave recovery koncept jde obnovit nebo vědomě zahodit.
- Admin nápověda je dostupná ze stabilního místa v navigaci, má smysluplné nadpisy a nevyžaduje hledání odlišné podpory na každé obrazovce.
- Veřejný footer default i portable/static theme variant má stabilní `Pomoc a kontakt` navigaci; ručně psaná PHP šablona nebo provozní override patičky nezavádí odlišný, hůře dostupný help/contact vzor bez samostatné ACR výjimky.
- Tabulky mají caption nebo pojmenování přes skutečný nadpis.
- Odkazy otevírané v novém okně to oznamují ve svém přístupném názvu.
- Při zoomu 200 % a 400 % nedochází ke ztrátě obsahu nebo vodorovnému scrollu mimo povolené výjimky.
- Při text spacing override se text neztrácí, nepřekrývá sousední obsah, není zkrácený ellipsis/line clampem a ovládací prvky zůstávají použitelné.
- Na 320 px jsou primární akce dosažitelné a použitelné.
- Runtime audit `admin_mobile_reflow_guardrails` prochází pro admin mobilní baseline, datové tabulky, media grid, Form Builder gridy, statistics/theme/checkbox/summary gridy, forms overview tabulku, husté moduly comments/contact/chat/reservations/food/downloads/gallery/podcast, dlouhé form controls a rezervační otevírací dobu, widget řazení, cache-busting admin stylesheetu, minimální rozměr běžných tlačítek, checkbox/radio ovladačů, řadicích ovladačů, sekundárních action odkazů i přímých action odkazů v odstavcích.
- Datové tabulky mohou mít horizontální scroll, ale nesmí rozšířit celou stránku spolu se sidebar navigací ani schovat focusovaný prvek bez možnosti ho dorolovat.
- Runtime audit `contrast_focus_guardrails` prochází pro default/admin/login text, skip link, focus, hranice inputů, tlačítek a informačních panelů, info panely, inline štítky, forced-colors fallback, focus/anchor scroll-margin a disabled ovládací prvky bez opacity dimmingu.
- Runtime audit `text_spacing_guardrails` prochází pro core CSS bez záporného `letter-spacing`, textového ořezu a text-spacing `!important` zámků.
- Ručně změřené hover, active, disabled, ikony, progress bary a custom theme settings splňují AA; u textu alespoň 4.5:1, u focusu a hranic ovládacích prvků alespoň 3:1.
- Focus prstenec je při klávesnici viditelný na světlém i tmavém pozadí a nezaniká pod outline/box-shadow jiného prvku.

## Zápis výsledků

Pro každý nález použít formát:

```text
ID:
Datum:
Testovací prostředí:
URL / obrazovka:
Kroky:
Očekáváno:
Skutečnost:
WCAG:
Priorita:
Poznámka:
```

Po každém ručním kole aktualizovat `wcag-22-aa-conformance.md` a podle potřeby `acr-vpat-wcag-draft.md`.
