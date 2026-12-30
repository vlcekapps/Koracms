<?php
$cards = $cards ?? [];
$filterType = (string)($filterType ?? 'vse');
$searchQuery = (string)($searchQuery ?? '');
$searchError = (string)($searchError ?? '');
$dayError = (string)($dayError ?? '');
$typeError = (string)($typeError ?? '');
$scopeError = (string)($scopeError ?? '');
$invalidFilter = $searchError !== '' || $dayError !== '' || $typeError !== '' || $scopeError !== '';
$scope = (string)($scope ?? 'all');
$scopeLinks = $scopeLinks ?? [];
$filterSummary = $filterSummary ?? [];
$filterSummaryLabel = implode(', ', $filterSummary);
$resultCountLabel = (string)($resultCountLabel ?? '');
$pagerHtml = (string)($pagerHtml ?? '');
$hasActiveFilters = !empty($hasActiveFilters);
$clearUrl = (string)($clearUrl ?? (BASE_URL . '/food/archive.php'));
$pageHeading = (string)($pageHeading ?? 'Archiv lístků');
$foodFilters = is_array($foodFilters ?? null) ? $foodFilters : normalizeFoodStructuredFilters([]);
$foodFilterHiddenFields = is_array($foodFilterHiddenFields ?? null) ? $foodFilterHiddenFields : [];
$foodFilterClearUrl = (string)($foodFilterClearUrl ?? $clearUrl);
$servingDateFilter = normalizeFoodServingDate((string)($servingDateFilter ?? ''));
$currentUrl = appendUrlQuery(BASE_URL . '/food/index.php', foodStructuredFilterQueryParams($foodFilters) + foodServingDateQueryParams($servingDateFilter));
$currentUrl .= $filterType === 'beverage' ? '#beverage' : ($filterType === 'food' ? '#food' : '');
?>
<div class="listing-shell">
  <section class="surface" aria-labelledby="food-archive-title">
    <div class="section-heading">
      <div>
        <p class="section-kicker">Přehled lístků</p>
        <h1 id="food-archive-title" class="section-title section-title--hero"><?= h($pageHeading) ?></h1>
      </div>
    </div>

    <div class="button-row button-row--start">
      <a class="button-secondary" href="<?= h($currentUrl) ?>"><span aria-hidden="true">&larr;</span> Aktuální lístek</a>
    </div>

    <?php if ($scopeLinks !== [] && !$invalidFilter): ?>
      <h2 id="food-archive-scope-heading" class="sr-only">Rozsah výpisu lístků</h2>
      <nav class="tab-nav" aria-labelledby="food-archive-scope-heading">
        <?php foreach ($scopeLinks as $scopeLink): ?>
          <a class="tab-nav__link<?= !empty($scopeLink['active']) ? ' is-active' : '' ?>"
             href="<?= h((string)$scopeLink['url']) ?>"
             <?= !empty($scopeLink['active']) ? 'aria-current="page"' : '' ?>>
            <?= h((string)$scopeLink['label']) ?>
            <span class="tab-nav__count"><?= h((string)($scopeLink['count'] ?? 0)) ?></span>
          </a>
        <?php endforeach; ?>
      </nav>
    <?php endif; ?>

    <form class="filter-bar filter-bar--stack" action="<?= BASE_URL ?>/food/archive.php" method="get" role="search" aria-labelledby="food-archive-legend">
      <fieldset class="filter-bar__fieldset">
        <legend id="food-archive-legend" class="filter-bar__legend">Filtrovat lístky</legend>

        <div class="filter-grid">
          <div class="form-group">
            <label for="food-archive-q">Hledat v lístcích</label>
            <input
              id="food-archive-q"
              class="form-control"
              type="search"
              name="q"
              maxlength="200"
              aria-describedby="food-archive-help<?= $searchError !== '' ? ' food-archive-q-error' : '' ?>"<?= $searchError !== '' ? ' aria-invalid="true"' : '' ?>
              value="<?= h($searchQuery) ?>"
            >
            <small id="food-archive-help">Hledejte v lístku i v názvech a popisech položek. Nejvýše 200 znaků.</small>
            <?php if ($searchError !== ''): ?>
              <p id="food-archive-q-error" class="field-error" role="alert" aria-atomic="true"><?= h($searchError) ?></p>
            <?php endif; ?>
          </div>

          <div class="form-group">
            <label for="food-archive-type">Typ lístku</label>
            <select id="food-archive-type" class="form-control" name="typ"<?= $typeError !== '' ? ' aria-invalid="true" aria-describedby="food-archive-type-error"' : '' ?>>
              <option value="vse"<?= $filterType === 'vse' ? ' selected' : '' ?>>Vše</option>
              <option value="food"<?= $filterType === 'food' ? ' selected' : '' ?>>Jídelní lístky</option>
              <option value="beverage"<?= $filterType === 'beverage' ? ' selected' : '' ?>>Nápojové lístky</option>
            </select>
            <?php if ($typeError !== ''): ?>
              <p id="food-archive-type-error" class="field-error" role="alert" aria-atomic="true"><?= h($typeError) ?></p>
            <?php endif; ?>
          </div>

          <div class="form-group">
            <label for="food-archive-day">Den podávání</label>
            <input id="food-archive-day" class="form-control" type="date" name="den" value="<?= h($servingDateFilter) ?>"<?= $dayError !== '' ? ' aria-invalid="true" aria-describedby="food-archive-day-error"' : '' ?>>
            <?php if ($dayError !== ''): ?>
              <p id="food-archive-day-error" class="field-error" role="alert" aria-atomic="true"><?= h($dayError) ?></p>
            <?php endif; ?>
          </div>
        </div>

        <?php if ($scopeError !== ''): ?>
          <label for="food-archive-scope">Období lístků</label>
          <select id="food-archive-scope" name="scope" class="form-control" aria-invalid="true" aria-describedby="food-archive-scope-error">
            <?php foreach ($scopeLinks as $scopeLink): ?>
              <option value="<?= h($scopeLink['key']) ?>"<?= $scopeLink['active'] ? ' selected' : '' ?>><?= h($scopeLink['label']) ?></option>
            <?php endforeach; ?>
          </select>
          <p id="food-archive-scope-error" class="field-error" role="alert" aria-atomic="true"><?= h($scopeError) ?></p>
        <?php else: ?>
          <input type="hidden" name="scope" value="<?= h($scope) ?>">
        <?php endif; ?>
        <?php foreach (foodStructuredFilterQueryParams($foodFilters) as $name => $values): ?>
          <?php foreach ((array)$values as $value): ?>
            <input type="hidden" name="<?= h($name) ?><?= is_array($values) ? '[]' : '' ?>" value="<?= h((string)$value) ?>">
          <?php endforeach; ?>
        <?php endforeach; ?>

        <div class="button-row button-row--start">
          <button class="button-primary" type="submit">Použít filtr</button>
          <?php if ($hasActiveFilters || $invalidFilter): ?>
            <a class="button-secondary" href="<?= h($clearUrl) ?>">Zrušit všechny filtry</a>
          <?php endif; ?>
        </div>
      </fieldset>
    </form>

    <?php if (!$invalidFilter): ?>
    <?php
    $foodFilterAction = BASE_URL . '/food/archive.php';
        $foodFilterTitleId = 'food-archive-structured-filter-title';
        $foodFilterShowSummary = false;
        require __DIR__ . '/food-filters.php';
        ?>

    <h2 id="food-archive-results" class="section-title section-title--compact" tabindex="-1">Výsledky v archivu</h2>
    <?php if ($filterSummaryLabel !== ''): ?>
      <p class="meta-row meta-row--tight">
        <strong>Aktivní filtry:</strong>
        <span><?= h($filterSummaryLabel) ?></span>
      </p>
    <?php endif; ?>

    <?php if ($resultCountLabel !== ''): ?>
      <p class="meta-row meta-row--tight" role="status">
        <span><?= h($resultCountLabel) ?></span>
      </p>
    <?php endif; ?>

    <?php if (empty($cards)): ?>
      <p class="empty-state">
        <?= h($hasActiveFilters ? 'Pro zadaný filtr se nenašel žádný lístek.' : 'Zatím tu nejsou žádné zveřejněné lístky.') ?>
      </p>
    <?php else: ?>
      <div class="card-grid card-grid--compact">
        <?php foreach ($cards as $cardIndex => $card): ?>
          <?php $foodCardTitleId = 'food-card-title-' . (int)$cardIndex; ?>
          <article class="card<?= (string)($card['state_key'] ?? '') === 'current' ? ' card--highlighted' : '' ?>" aria-labelledby="<?= h($foodCardTitleId) ?>">
            <div class="card__body">
              <p class="meta-row meta-row--tight">
                <span class="pill"><?= h((string)($card['type_label'] ?? 'Lístek')) ?></span>
                <span><?= h((string)($card['state_label'] ?? 'Platí nyní')) ?></span>
              </p>

              <h3 id="<?= h($foodCardTitleId) ?>" class="card__title">
                <a href="<?= h((string)($card['listing_path'] ?? $card['public_path'])) ?>"><?= h((string)$card['title']) ?></a>
              </h3>

              <p class="meta-row meta-row--tight"><?= h((string)$card['validity_label']) ?></p>

              <?php if (!empty($card['description'])): ?>
                <p><?= h((string)$card['description']) ?></p>
              <?php endif; ?>

              <?php if (!empty($card['has_structured_items'])): ?>
                <?php
                  $previewLabels = [];
                  foreach ($card['sections'] as $previewSection) {
                      foreach ($previewSection['items'] as $previewItem) {
                          $previewLabel = (string)$previewItem['title'];
                          if ((int)$previewItem['is_available'] !== 1) {
                              $previewLabel .= ' (nedostupné)';
                          } elseif (!foodItemIsAvailable($previewItem)) {
                              $previewLabel .= ' (všechny varianty nedostupné)';
                          }
                          $previewLabels[] = $previewLabel;
                          if (count($previewLabels) === 3) {
                              break 2;
                          }
                      }
                  }
            $structuredCount = foodCardStructuredItemCount($card['sections']);
            ?>
                <p class="meta-row meta-row--tight">
                  <span><?= h($structuredCount === 1 ? '1 položka lístku' : $structuredCount . ($structuredCount < 5 ? ' položky lístku' : ' položek lístku')) ?></span>
                  <?php if ($previewLabels !== []): ?>
                    <span><?= h(implode(', ', $previewLabels)) ?></span>
                  <?php endif; ?>
                </p>
              <?php endif; ?>

              <div class="button-row button-row--start">
                <a class="button-secondary" href="<?= h((string)($card['listing_path'] ?? $card['public_path'])) ?>">Zobrazit lístek<span class="sr-only">: <?= h((string)$card['title']) ?></span></a>
              </div>
            </div>
          </article>
        <?php endforeach; ?>
      </div>

      <?php if ($pagerHtml !== ''): ?>
        <div class="listing-shell__pager">
          <?= $pagerHtml ?>
        </div>
      <?php endif; ?>
    <?php endif; ?>
    <?php endif; ?>
  </section>
</div>
