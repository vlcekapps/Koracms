<?php
$places = $places ?? [];
$searchQuery = (string)($searchQuery ?? '');
$kindOptions = is_array($kindOptions ?? null) ? $kindOptions : placeKindOptions();
$selectedKind = (string)($selectedKind ?? 'all');
$categoryOptions = $categoryOptions ?? [];
$selectedCategory = (string)($selectedCategory ?? '');
$localityOptions = $localityOptions ?? [];
$selectedLocality = (string)($selectedLocality ?? '');
$filterErrors = $filterErrors ?? [];
$errorAttributes = static fn (string $name): string => isset($filterErrors[$name])
    ? ' aria-invalid="true" aria-describedby="places-error-' . h($name) . '"'
    : '';
$filterSummary = $filterSummary ?? [];
$filterSummaryLabel = implode(', ', $filterSummary);
$resultCountLabel = (string)($resultCountLabel ?? '');
$pagerHtml = (string)($pagerHtml ?? '');
$hasActiveFilters = !empty($hasActiveFilters);
$clearUrl = (string)($clearUrl ?? (BASE_URL . '/places/index.php'));
$listingQuery = is_array($listingQuery ?? null) ? $listingQuery : [];
?>
<div class="listing-shell">
  <section class="surface" aria-labelledby="places-title">
    <div class="section-heading">
      <div>
        <p class="section-kicker">Tipy na výlet a služby</p>
        <h1 id="places-title" class="section-title section-title--hero">Zajímavá místa</h1>
      </div>
    </div>

    <form class="filter-bar filter-bar--stack" action="<?= h(BASE_URL . '/places/index.php') ?>" method="get">
      <fieldset class="filter-bar__fieldset">
        <legend class="filter-bar__legend">Filtrovat adresář míst</legend>

        <?php if ($filterErrors !== []): ?>
          <div class="status-message status-message--error" role="alert" aria-atomic="true" aria-labelledby="places-filter-error-title">
            <p id="places-filter-error-title">Filtr nelze použít. Opravte výběr nebo zrušte filtr.</p>
            <ul>
              <?php foreach ($filterErrors as $name => $message): ?>
                <li id="places-error-<?= h($name) ?>"><?= h($message) ?></li>
              <?php endforeach; ?>
            </ul>
          </div>
        <?php endif; ?>

        <div class="filter-grid">
          <div class="form-group">
            <label for="places-search-q">Hledat v místech</label>
            <input
              id="places-search-q"
              class="form-control"
              type="search"
              name="q"<?= $errorAttributes('q') ?>
              maxlength="200"
              value="<?= h($searchQuery) ?>"
              placeholder="Název, popis, adresa nebo lokalita"
            >
          </div>

          <div class="form-group">
            <label for="places-filter-kind">Typ místa</label>
            <select id="places-filter-kind" class="form-control" name="kind"<?= $errorAttributes('kind') ?>>
              <option value="all">Všechny typy</option>
              <?php foreach ($kindOptions as $kindKey => $kindMeta): ?>
                <option value="<?= h((string)$kindKey) ?>" <?= $selectedKind === (string)$kindKey ? 'selected' : '' ?>>
                  <?= h((string)($kindMeta['label'] ?? $kindKey)) ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>

          <div class="form-group">
            <label for="places-filter-category">Kategorie</label>
            <select id="places-filter-category" class="form-control" name="category"<?= $errorAttributes('category') ?>>
              <option value="">Všechny kategorie</option>
              <?php foreach ($categoryOptions as $categoryOption): ?>
                <option value="<?= h((string)$categoryOption) ?>" <?= $selectedCategory === (string)$categoryOption ? 'selected' : '' ?>>
                  <?= h((string)$categoryOption) ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>

          <div class="form-group">
            <label for="places-filter-locality">Lokalita</label>
            <select id="places-filter-locality" class="form-control" name="locality"<?= $errorAttributes('locality') ?>>
              <option value="">Všechny lokality</option>
              <?php foreach ($localityOptions as $localityOption): ?>
                <option value="<?= h((string)$localityOption) ?>" <?= $selectedLocality === (string)$localityOption ? 'selected' : '' ?>>
                  <?= h((string)$localityOption) ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>

        <div class="button-row button-row--start">
          <button class="button-primary" type="submit">Použít filtr</button>
          <?php if ($hasActiveFilters): ?>
            <a class="button-secondary" href="<?= h($clearUrl) ?>">Zrušit filtr</a>
          <?php endif; ?>
        </div>
      </fieldset>
    </form>

    <?php if ($filterSummaryLabel !== ''): ?>
      <p class="meta-row meta-row--tight">
        <strong>Aktivní filtry:</strong>
        <span><?= h($filterSummaryLabel) ?></span>
      </p>
    <?php endif; ?>

    <?php if ($filterErrors === [] && $resultCountLabel !== ''): ?>
      <p class="meta-row meta-row--tight">
        <span><?= h($resultCountLabel) ?></span>
      </p>
    <?php endif; ?>

    <?php if ($filterErrors === [] && $places === []): ?>
      <p class="empty-state">
        <?= h($hasActiveFilters ? 'Pro zvolený filtr se nenašla žádná místa.' : 'Zatím tu nejsou žádná zveřejněná místa.') ?>
      </p>
    <?php elseif ($places !== []): ?>
      <div class="card-grid">
        <?php foreach ($places as $place): ?>
          <?php
          $placeTitleId = 'place-card-title-' . (int)$place['id'];
            $placePath = placePublicPath($place, $listingQuery);
            $placeAddress = (string)($place['full_address'] ?? '');
            $placeLabel = (string)$place['name'] . ($placeAddress !== '' ? ', ' . $placeAddress : '');
            ?>
          <article class="card card--rich place-card" aria-labelledby="<?= h($placeTitleId) ?>">
            <?php if ((string)($place['image_url'] ?? '') !== ''): ?>
              <a class="card__media" href="<?= h($placePath) ?>">
                <img src="<?= h((string)$place['image_url']) ?>" alt="<?= h($placeLabel) ?>" loading="lazy">
              </a>
            <?php endif; ?>

            <div class="card__body">
              <p class="meta-row meta-row--tight">
                <span class="pill"><?= h((string)($place['place_kind_label'] ?? 'Místo')) ?></span>
                <?php if ((string)($place['category'] ?? '') !== ''): ?>
                  <span><?= h((string)$place['category']) ?></span>
                <?php endif; ?>
                <?php if ((string)($place['locality'] ?? '') !== ''): ?>
                  <span><?= h((string)$place['locality']) ?></span>
                <?php endif; ?>
              </p>

              <h2 id="<?= h($placeTitleId) ?>" class="card__title">
                <a href="<?= h($placePath) ?>"><?= h((string)$place['name']) ?><?php if ($placeAddress !== ''): ?><span class="sr-only">, <?= h($placeAddress) ?></span><?php endif; ?></a>
              </h2>

              <?php if ((string)($place['excerpt_plain'] ?? '') !== ''): ?>
                <p class="card__description"><?= h((string)$place['excerpt_plain']) ?></p>
              <?php endif; ?>

              <?php if ($placeAddress !== ''): ?>
                <p class="meta-row meta-row--tight"><span><?= h($placeAddress) ?></span></p>
              <?php endif; ?>

              <div class="card__actions">
                <a class="section-link" href="<?= h($placePath) ?>">Zobrazit místo<span class="sr-only">: <?= h($placeLabel) ?></span> <span aria-hidden="true">→</span></a>
                <?php if ((string)($place['url'] ?? '') !== ''): ?>
                  <a class="section-link" href="<?= h((string)$place['url']) ?>" target="_blank" rel="noopener noreferrer">Navštívit web<span class="sr-only">: <?= h($placeLabel) ?></span><?= newWindowLinkSrOnlySuffix() ?> <span aria-hidden="true">→</span></a>
                <?php endif; ?>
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
  </section>
</div>
