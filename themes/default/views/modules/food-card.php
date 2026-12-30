<?php
$backUrl = (string)($backUrl ?? (BASE_URL . '/food/archive.php'));
$backLabel = (string)($backLabel ?? 'Zpět do archivu');
$foodFilters = is_array($foodFilters ?? null) ? $foodFilters : normalizeFoodStructuredFilters([]);
$archiveContext = $archiveContext ?? [];
$dayError = (string)($dayError ?? '');
$currentUrl = $currentUrl ?? (BASE_URL . '/food/index.php');
$dayLinkParams = $archiveContext + foodStructuredFilterQueryParams($foodFilters);
$servingDateFilter = normalizeFoodServingDate((string)($servingDateFilter ?? ''));
$archiveUrl = $backUrl === $currentUrl
    ? appendUrlQuery(BASE_URL . '/food/archive.php', $dayLinkParams + foodServingDateQueryParams($servingDateFilter))
    : $backUrl;
$foodServingSections = is_array($card['source_sections'] ?? null) ? $card['source_sections'] : (is_array($card['sections'] ?? null) ? $card['sections'] : []);
$foodServingDates = [];
foreach ($foodServingSections as $foodServingSection) {
    $foodServingDate = normalizeFoodServingDate((string)($foodServingSection['serving_date'] ?? ''));
    if ($foodServingDate !== '' && !empty($foodServingSection['items'])) {
        $foodServingDates[$foodServingDate] = foodServingDateLabel($foodServingDate);
    }
}
$foodOrderCard = $card;
$foodOrderCard['sections'] = $foodServingSections;
$foodActiveStructuredFilter = !empty($card['structured_filter_active']) || !empty($card['serving_date_filter_active']);
?>
<div class="listing-shell">
  <section class="surface surface--accent" aria-labelledby="food-card-title">
    <h2 id="food-card-breadcrumb-heading" class="sr-only">Drobečková navigace</h2>
    <nav aria-labelledby="food-card-breadcrumb-heading">
      <ol class="breadcrumb-list">
        <li><a href="<?= h($currentUrl) ?>">Aktuální jídelní a nápojový lístek</a></li>
        <li><a href="<?= h($archiveUrl) ?>">Archiv</a></li>
        <li aria-current="page"><?= h($card['title']) ?></li>
      </ol>
    </nav>

    <p class="section-kicker"><?= h($typeLabel) ?></p>
    <h1 id="food-card-title" class="section-title section-title--hero"><?= h($card['title']) ?></h1>
    <p class="meta-row">
      <span class="pill"><?= h((string)($card['state_label'] ?? 'Platí nyní')) ?></span>
      <?php if ($card['is_current'] && $card['state_key'] === 'current'): ?>
        <span>Aktuální doporučený lístek</span>
      <?php endif; ?>
      <?php if ($validityLabel !== ''): ?>
        <span><?= h($validityLabel) ?></span>
      <?php endif; ?>
      <?php if (!empty($card['description'])): ?>
        <span><?= h($card['description']) ?></span>
      <?php endif; ?>
    </p>

    <?php if ($dayError !== ''): ?>
      <p class="field-error" role="alert" aria-atomic="true"><?= h($dayError) ?></p>
    <?php else: ?>
      <?php
      $foodFilterAction = (string)$card['public_path'];
        $foodFilterHiddenFields = $archiveContext + foodServingDateQueryParams($servingDateFilter);
        $foodFilterClearUrl = foodCardPublicPath($card, $foodFilterHiddenFields);
        $foodFilterTitleId = 'food-card-structured-filter-title';
        if ((string)$card['slug'] === '') {
            $foodFilterAction = BASE_URL . '/food/card.php';
            $foodFilterHiddenFields['id'] = (int)$card['id'];
        }
        require __DIR__ . '/food-filters.php';
        ?>
    <?php endif; ?>

    <?php if ($foodServingDates !== [] || $servingDateFilter !== '' || $dayError !== ''): ?>
      <section class="food-day-nav" aria-labelledby="food-card-day-nav-title">
        <h2 id="food-card-day-nav-title" class="section-title section-title--compact">Dny v lístku</h2>
        <?php if ($servingDateFilter !== ''): ?>
          <p>Den podávání: <?= h(foodServingDateLabel($servingDateFilter)) ?>.</p>
        <?php endif; ?>
        <nav class="tab-nav" aria-labelledby="food-card-day-nav-title">
          <a class="tab-nav__link<?= $servingDateFilter === '' && $dayError === '' ? ' is-active' : '' ?>"
             href="<?= h(foodCardPublicPath($card, $dayLinkParams)) ?>"
             <?= $servingDateFilter === '' && $dayError === '' ? 'aria-current="page"' : '' ?>>Celý lístek</a>
          <?php foreach ($foodServingDates as $foodServingDate => $foodServingDateLabel): ?>
            <?php $foodDayUrl = foodCardPublicPath($card, $dayLinkParams + ['den' => $foodServingDate]); ?>
            <a class="tab-nav__link<?= $servingDateFilter === $foodServingDate ? ' is-active' : '' ?>"
               href="<?= h($foodDayUrl) ?>"
               <?= $servingDateFilter === $foodServingDate ? 'aria-current="page"' : '' ?>>
              <?= h($foodServingDateLabel) ?>
            </a>
          <?php endforeach; ?>
        </nav>
      </section>
    <?php endif; ?>

    <?php if ($dayError === ''): ?>
    <?php if (!empty($card['has_structured_items'])): ?>
      <?php
          $foodStructuredSections = $card['sections'];
        $foodStructuredMenuId = 'food-card-structured-menu';
        $foodStructuredMenuHeading = 'Položky lístku';
        $foodStructuredEmptyMessage = '';
        require __DIR__ . '/food-structured-menu.php';
        ?>
    <?php elseif ($foodActiveStructuredFilter && !empty($card['has_structured_source_items'])): ?>
      <?php
        $foodStructuredSections = $card['sections'];
        $foodStructuredMenuId = 'food-card-structured-menu';
        $foodStructuredMenuHeading = 'Položky lístku';
        $foodStructuredEmptyMessage = 'Tento lístek nemá žádnou položku odpovídající filtru.';
        require __DIR__ . '/food-structured-menu.php';
        ?>
    <?php elseif ($foodActiveStructuredFilter): ?>
      <p class="empty-state">Tento lístek nemá strukturované položky, které by šlo filtrovat.</p>
    <?php endif; ?>
    <?php if (!empty($card['has_structured_items'])): ?>
      <?php if (trim((string)$card['content']) !== ''): ?>
        <section class="food-menu-notes" aria-labelledby="food-card-notes-title">
          <h2 id="food-card-notes-title" class="section-title section-title--compact">Poznámky k lístku</h2>
          <div class="prose menu-content"><?= renderContent($card['content']) ?></div>
        </section>
      <?php endif; ?>
    <?php elseif (!$foodActiveStructuredFilter): ?>
      <div class="prose menu-content">
        <?php if (trim((string)$card['content']) !== ''): ?>
          <?= renderContent($card['content']) ?>
        <?php else: ?>
          <p><em>Obsah tohoto lístku nebyl zadán.</em></p>
        <?php endif; ?>
      </div>
    <?php endif; ?>

    <?php endif; ?>
    <div class="button-row button-row--start">
      <?php if (foodCardCanAcceptOrders($foodOrderCard)): ?>
        <a class="button-primary" href="<?= BASE_URL ?>/food/order.php?slug=<?= rawurlencode((string)$card['slug']) ?>">Poptat objednávku</a>
      <?php endif; ?>
      <a class="button-secondary" href="<?= h($backUrl === $currentUrl ? $backUrl : $backUrl . '#food-archive-results') ?>"><span aria-hidden="true">&larr;</span> <?= h($backLabel) ?></a>
      <?php if ($backUrl !== $currentUrl): ?>
        <a class="button-secondary" href="<?= h($currentUrl) ?>">Aktuální lístek</a>
      <?php endif; ?>
      <span id="food-print" hidden><button type="button" class="button-secondary js-print-page">Vytisknout</button></span>
      <script nonce="<?= cspNonce() ?>">document.getElementById('food-print').hidden = false;</script>
      <noscript>Pro tisk použijte příkaz Tisk v prohlížeči.</noscript>
    </div>
  </section>
</div>
