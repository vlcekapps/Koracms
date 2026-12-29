<?php

require_once __DIR__ . '/layout.php';
requireLogin(BASE_URL . '/admin/login.php');
requireHttpMethods(['GET', 'HEAD']);

function adminRenderHelp(string $version): void
{
    $sharedContent = currentUserHasCapability('content_manage_shared');
    $canEdit = $sharedContent
        || (currentUserHasCapability('blog_manage_own') && isModuleEnabled('blog'))
        || (currentUserHasCapability('news_manage_own') && isModuleEnabled('news'));
    $messages = currentUserHasCapability('messages_manage');
    $destinations = [];
    if ($messages && isModuleEnabled('contact')) {
        $destinations[] = [BASE_URL . '/admin/contact.php', 'Kontaktní zprávy', 'Vyhledejte dotaz a zkontrolujte stav jeho vyřízení.'];
    }
    if ($messages && isModuleEnabled('chat')) {
        $destinations[] = [BASE_URL . '/admin/chat.php', 'Chat', 'Před odpovědí ověřte, zda je konverzace veřejná.'];
    }
    if ($sharedContent && isModuleEnabled('forms')) {
        $destinations[] = [BASE_URL . '/admin/forms.php', 'Formuláře', 'U konkrétního formuláře zvolte „Odpovědi“.'];
    }
    if (currentUserHasCapability('bookings_manage') && isModuleEnabled('reservations')) {
        $destinations[] = [BASE_URL . '/admin/res_bookings.php', 'Rezervace', 'Vyhledejte rezervaci a ověřte její stav.'];
    }
    if (currentUserHasCapability('settings_manage')) {
        $destinations[] = [BASE_URL . '/admin/settings.php', 'Obecná nastavení', 'Zkontrolujte e-mail pro kontaktní formulář.'];
    }

    // release.ps1 tags both stable and prerelease builds with a single "v".
    $hasRelease = $version !== '0.0.0' && strlen($version) <= 128
        && preg_match('/\A\d+\.\d+\.\d+(?:-[0-9A-Za-z-]+(?:\.[0-9A-Za-z-]+)*)?\z/', $version) === 1;
    $ref = $hasRelease ? 'v' . $version : 'main';
    $docsBase = 'https://github.com/vlcekapps/Koracms/blob/' . $ref . '/';
    $documents = ['docs/admin-guide.md' => 'Příručka pro práci v administraci'];
    if ($canEdit) {
        $documents['docs/accessibility/author-content-checklist.md'] = 'Kontrolní seznam před zveřejněním obsahu';
    }
    $documents['docs/accessibility/wcag-22-aa-conformance.md'] = 'Stav přístupnosti podle WCAG 2.2 AA';
    $documents['docs/accessibility/manual-test-protocol.md'] = 'Jak otestovat web klávesnicí a čtečkou obrazovky';
    $documents['docs/developer-modules.md'] = 'Postup pro vývoj nového modulu';

    adminHeader('Nápověda a podpora');
    ?>

<p class="admin-description">Nabídka závisí na vašich oprávněních a zapnutých modulech. Pokud vám některá položka chybí, obraťte se na správce webu.</p>

<section class="admin-section-spaced" aria-labelledby="admin-help-start-heading">
  <h2 id="admin-help-start-heading">Rychlá orientace</h2>
  <div class="admin-summary-grid admin-stack-sm" role="list" aria-labelledby="admin-help-start-heading">
    <article class="admin-summary-card" role="listitem" aria-labelledby="admin-help-command-heading">
      <h3 id="admin-help-command-heading" class="admin-summary-card__heading">Hledání a zkratky</h3>
      <p>Zadejte alespoň dva znaky z názvu. U často používaného výsledku zvolte „Připnout“. Příště ho najdete v části „Moje zkratky“.</p>
      <p class="admin-summary-card__footer"><a class="btn" href="<?= h(BASE_URL . '/admin/command.php') ?>">Otevřít hledání</a></p>
    </article>

    <article class="admin-summary-card" role="listitem" aria-labelledby="admin-help-profile-heading">
      <h3 id="admin-help-profile-heading" class="admin-summary-card__heading">Účet a zabezpečení</h3>
      <p>V profilu můžete nastavit dvoufázové ověření. Pokud měníte jen jméno nebo e-mail, nechte pole pro nové heslo prázdná.</p>
      <p class="admin-summary-card__footer"><a class="btn" href="<?= h(BASE_URL . '/admin/profile.php') ?>">Otevřít profil</a></p>
    </article>

    <?php if ($canEdit): ?>
      <article class="admin-summary-card" role="listitem" aria-labelledby="admin-help-editorial-heading">
        <h3 id="admin-help-editorial-heading" class="admin-summary-card__heading">Redakční kontrola</h3>
        <p>Před zveřejněním zkontrolujte pořadí nadpisů a cíle odkazů. Důležité obrázky popište, k videu přidejte titulky a ke zvukové nahrávce přepis.</p>
      </article>
    <?php endif; ?>
  </div>
</section>

<section class="admin-section-spaced" aria-labelledby="admin-help-support-heading">
  <h2 id="admin-help-support-heading">Jak nahlásit chybu správci webu</h2>
  <ol class="admin-help-list">
    <li>Poznamenejte si čas chyby, název obrazovky a poslední krok. Popište, co jste očekávali a co se stalo.</li>
    <li>Pokud chybová stránka uvádí „Kód požadavku pro podporu“, opište ho přesně. Správce podle něj může dohledat chybu v záznamech.</li>
    <li>Popis a případný kód pošlete správci soukromě dohodnutou cestou. Nikdy neuvádějte hesla, přihlašovací kódy, osobní údaje ani obsah soukromých zpráv.</li>
  </ol>
</section>

<?php if ($destinations !== []): ?>
<section class="admin-section-spaced" aria-labelledby="admin-help-contact-heading">
  <h2 id="admin-help-contact-heading">Kde vyřídit požadavky návštěvníků</h2>
  <ul class="admin-help-list">
    <?php foreach ($destinations as [$url, $label, $hint]): ?>
      <li><a href="<?= h($url) ?>"><?= h($label) ?></a>: <?= h($hint) ?></li>
    <?php endforeach; ?>
  </ul>
</section>
<?php endif; ?>

<section class="admin-section-spaced" aria-labelledby="admin-help-docs-heading">
  <h2 id="admin-help-docs-heading">Dokumentace na GitHubu</h2>
  <?php if ($hasRelease): ?>
    <p>Nainstalovaná verze: <strong><?= h($version) ?></strong>. Odkazy vedou na dokumentaci vydání <strong><?= h($ref) ?></strong> bez místních úprav.</p>
  <?php else: ?>
    <p>Nainstalovanou verzi nelze určit. Dokumentace z vývojové větve <strong>main</strong> se může od vaší instalace lišit.</p>
  <?php endif; ?>
  <p>Dokumenty se nestahují automaticky. Při otevření odkazu prohlížeč neodešle GitHubu adresu administrace.</p>
  <ul class="admin-help-list">
    <?php foreach ($documents as $path => $title): ?>
      <li><a href="<?= h($docsBase . $path) ?>" rel="noopener noreferrer" referrerpolicy="no-referrer"><?= h($title) ?> (externí odkaz na GitHub)</a></li>
    <?php endforeach; ?>
  </ul>
  <p><strong>Bez internetu:</strong> v rozbaleném ZIPu vydání otevřete v textovém editoru soubor admin-guide.md ve složce docs.</p>
</section>

<?php
    adminFooter();
}

adminRenderHelp(KORA_VERSION);
