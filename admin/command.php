<?php

require_once __DIR__ . '/layout.php';
requireLogin(BASE_URL . '/admin/login.php');

$pdo = db_connect();
$input = siteSearchInput($_GET['q'] ?? '', true);
$query = $input['query'];
$partial = false;
$shortcutsAvailable = true;
$incomplete = $pinsLoaded = false;
$results = $input['error'] === '' ? adminCommandSearch($pdo, $query, 40, $partial, $shortcutsAvailable) : [];
$pinnedItems = $shortcutsAvailable ? adminCommandPinnedItems($pdo, adminCommandCurrentUserId(), $incomplete, $pinsLoaded) : [];
$currentUrl = BASE_URL . '/admin/command.php' . ($query !== '' ? '?q=' . rawurlencode($query) : '');

adminHeader('Hledání v administraci');
?>

<p class="admin-description">Najděte administrační sekci, rychlou akci nebo konkrétní obsah k úpravě. Výsledky respektují vaše oprávnění a zapnuté moduly.</p>

<form action="<?= h(BASE_URL . '/admin/command.php') ?>" method="get" role="search" aria-labelledby="admin-command-page-heading" class="admin-command-page-search">
  <h2 id="admin-command-page-heading" class="sr-only">Hledat v administraci</h2>
  <fieldset class="admin-filter-fieldset">
    <legend class="sr-only">Vyhledávání</legend>
    <label for="admin-command-page-q">Hledaný výraz</label>
    <input type="search" id="admin-command-page-q" name="q" value="<?= h($query) ?>" class="admin-search-input" maxlength="200" autocomplete="off" placeholder="Například článek, média, nastavení nebo rezervace"
           aria-describedby="command-page-help<?= $input['error'] !== '' ? ' command-page-error' : '' ?>"<?= $input['error'] !== '' ? ' aria-invalid="true"' : '' ?>>
    <button type="submit" class="btn">Hledat</button>
    <p id="command-page-help" class="field-help">Pro hledání v obsahu zadejte alespoň 2 znaky, nejvýše 200. Prázdné pole zobrazí doporučené položky.</p>
    <?php if ($input['error'] !== ''): ?>
      <p class="field-error" id="command-page-error" role="alert"><?= h($input['error']) ?></p>
    <?php endif; ?>
  </fieldset>
</form>

<?php if (!$pinsLoaded): ?>
  <p role="status">Osobní zkratky nejsou nyní dostupné. Odkazy můžete otevřít i bez připnutí.</p>
<?php elseif ($incomplete): ?>
  <p role="status">Některé zkratky se nepodařilo načíst. Zkuste to později.</p>
<?php endif; ?>
<?php if ($pinnedItems !== []): ?>
<section class="admin-section-spaced" aria-labelledby="admin-command-pinned-heading">
  <h2 id="admin-command-pinned-heading">Moje zkratky</h2>
  <ul class="admin-command-results">
    <?php foreach ($pinnedItems as $item): ?>
      <li class="admin-command-result">
        <a href="<?= h((string)$item['url']) ?>"><?= h(adminCommandDisplayLabel($item)) ?></a>
        <?php if (isset($item['context'])): ?>
          <span class="admin-inline-meta"><?= h((string)$item['description']) ?></span>
        <?php endif; ?>
        <?php if (!isset($item['context']) && $item['badge'] !== ''): ?>
          <span class="admin-inline-meta"><?= h((string)$item['badge']) ?></span>
        <?php endif; ?>
        <form method="post" action="<?= h(BASE_URL . '/admin/shortcut.php') ?>" class="admin-command-pin-form">
          <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
          <input type="hidden" name="action" value="unpin">
          <input type="hidden" name="item_type" value="<?= h((string)$item['type']) ?>">
          <input type="hidden" name="item_key" value="<?= h((string)$item['key']) ?>">
          <input type="hidden" name="redirect" value="<?= h($currentUrl) ?>">
          <button type="submit" class="btn btn-muted">Odepnout<span class="sr-only"> zkratku <?= h(adminCommandDisplayLabel($item)) ?></span></button>
        </form>
      </li>
    <?php endforeach; ?>
  </ul>
</section>
<?php endif; ?>

<?php if ($input['error'] === ''): ?>
<section class="admin-section-spaced" aria-labelledby="admin-command-results-heading">
  <h2 id="admin-command-results-heading"><?= $query !== '' ? 'Výsledky hledání' : 'Doporučené položky' ?></h2>
  <?php if ($partial): ?>
    <p role="status">Některé části administrace se nepodařilo prohledat. Zkuste hledání později.</p>
  <?php endif; ?>
  <?php if ($results === [] && !$partial): ?>
    <p role="status">Nic odpovídajícího se nenašlo.</p>
  <?php elseif ($results !== []): ?>
    <p>Počet zobrazených výsledků: <?= count($results) ?>.</p>
    <ul class="admin-command-results">
      <?php foreach ($results as $item): ?>
        <li class="admin-command-result">
          <div class="admin-command-result__body">
            <a href="<?= h((string)$item['url']) ?>"><?= h(adminCommandDisplayLabel($item)) ?></a>
            <?php if (!isset($item['context']) && $item['badge'] !== ''): ?>
              <span class="admin-inline-meta"><?= h((string)$item['badge']) ?></span>
            <?php endif; ?>
            <p><?= h((string)$item['description']) ?></p>
          </div>
          <?php if ($pinsLoaded && !empty($item['pin_available'])): ?>
            <form method="post" action="<?= h(BASE_URL . '/admin/shortcut.php') ?>" class="admin-command-pin-form">
              <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
              <input type="hidden" name="action" value="<?= !empty($item['pinned']) ? 'unpin' : 'pin' ?>">
              <input type="hidden" name="item_type" value="<?= h((string)$item['type']) ?>">
              <input type="hidden" name="item_key" value="<?= h((string)$item['key']) ?>">
              <input type="hidden" name="redirect" value="<?= h($currentUrl) ?>">
              <button type="submit" class="btn"><?= !empty($item['pinned']) ? 'Odepnout' : 'Připnout' ?><span class="sr-only"> zkratku <?= h(adminCommandDisplayLabel($item)) ?></span></button>
            </form>
          <?php endif; ?>
        </li>
      <?php endforeach; ?>
    </ul>
  <?php endif; ?>
</section>

<?php endif; ?>
<?php adminFooter(); ?>
