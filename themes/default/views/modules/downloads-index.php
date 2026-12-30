<?php
$items = $items ?? [];
$grouped = $grouped ?? [];
$showCategoryHeadings = !empty($showCategoryHeadings);
$searchQuery = (string)($searchQuery ?? '');
$categories = $categories ?? [];
$activeCategory = $activeCategory ?? null;
$selectedCategoryId = $selectedCategoryId ?? null;
$selectedType = (string)($selectedType ?? 'all');
$selectedPlatform = (string)($selectedPlatform ?? '');
$selectedSource = (string)($selectedSource ?? 'all');
$featuredOnly = !empty($featuredOnly);
$platformOptions = $platformOptions ?? [];
$filterErrors = $filterErrors ?? [];
$errorAttributes = static fn (string $name): string => isset($filterErrors[$name])
    ? ' aria-invalid="true" aria-describedby="downloads-error-' . h($name) . '"'
    : '';
$filterSummary = $filterSummary ?? [];
$filterSummaryLabel = implode(', ', $filterSummary);
$resultCountLabel = (string)($resultCountLabel ?? '');
$pagerHtml = (string)($pagerHtml ?? '');
$hasActiveFilters = !empty($hasActiveFilters);
$clearUrl = (string)($clearUrl ?? (BASE_URL . '/downloads/index.php'));
$hasItems = !empty($items);
$pageHeading = (string)($pageHeading ?? 'Ke stažení');
$pageKicker = (string)($pageKicker ?? 'Dokumenty, software a materiály');
?>
<div class="listing-shell">
  <section class="surface" aria-labelledby="downloads-title">
    <div class="section-heading">
      <div>
        <p class="section-kicker"><?= h($pageKicker) ?></p>
        <h1 id="downloads-title" class="section-title section-title--hero"><?= h($pageHeading) ?></h1>
      </div>
    </div>

    <?php if (is_array($activeCategory) && trim((string)($activeCategory['description'] ?? '')) !== ''): ?>
      <div class="prose prose--lead">
        <?= renderContent((string)$activeCategory['description']) ?>
      </div>
    <?php endif; ?>

    <form class="filter-bar filter-bar--stack" action="<?= BASE_URL ?>/downloads/index.php" method="get">
      <fieldset class="filter-bar__fieldset">
        <legend class="filter-bar__legend">Filtrovat položky ke stažení</legend>

        <?php if ($filterErrors !== []): ?>
          <div class="status-message status-message--error" role="alert" aria-atomic="true" aria-labelledby="downloads-filter-error-title">
            <p id="downloads-filter-error-title">Filtr nelze použít. Opravte výběr nebo zrušte filtr.</p>
            <ul>
              <?php foreach ($filterErrors as $name => $message): ?>
                <li id="downloads-error-<?= h($name) ?>"><?= h($message) ?></li>
              <?php endforeach; ?>
            </ul>
          </div>
        <?php endif; ?>

        <div class="filter-grid">
          <div class="form-group">
            <label for="downloads-search-q">Hledat v položkách ke stažení</label>
            <input
              id="downloads-search-q"
              class="form-control"
              type="search"
              name="q"<?= $errorAttributes('q') ?>
              value="<?= h($searchQuery) ?>"
              placeholder="Název, popis, platforma nebo požadavky"
            >
          </div>

          <div class="form-group">
            <label for="downloads-filter-category">Kategorie</label>
            <select id="downloads-filter-category" class="form-control" name="kat">
              <option value="">Všechny kategorie</option>
              <?php foreach ($categories as $category): ?>
                <?php $categoryId = (int)($category['id'] ?? 0); ?>
                <option value="<?= $categoryId ?>" <?= $selectedCategoryId !== null && (int)$selectedCategoryId === $categoryId ? 'selected' : '' ?>>
                  <?= h((string)($category['name'] ?? '')) ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>

          <div class="form-group">
            <label for="downloads-filter-type">Typ</label>
            <select id="downloads-filter-type" class="form-control" name="typ"<?= $errorAttributes('typ') ?>>
              <option value="all">Všechny typy</option>
              <?php foreach (downloadTypeDefinitions() as $typeKey => $typeMeta): ?>
                <option value="<?= h($typeKey) ?>" <?= $selectedType === $typeKey ? 'selected' : '' ?>>
                  <?= h((string)($typeMeta['label'] ?? $typeKey)) ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>

          <div class="form-group">
            <label for="downloads-filter-platform">Platforma</label>
            <select id="downloads-filter-platform" class="form-control" name="platform"<?= $errorAttributes('platform') ?>>
              <option value="">Všechny platformy</option>
              <?php foreach ($platformOptions as $platformOption): ?>
                <option value="<?= h((string)$platformOption) ?>" <?= $selectedPlatform === (string)$platformOption ? 'selected' : '' ?>>
                  <?= h((string)$platformOption) ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>

          <div class="form-group">
            <label for="downloads-filter-source">Zdroj</label>
            <select id="downloads-filter-source" class="form-control" name="source"<?= $errorAttributes('source') ?>>
              <option value="all"<?= $selectedSource === 'all' ? ' selected' : '' ?>>Vše</option>
              <option value="local"<?= $selectedSource === 'local' ? ' selected' : '' ?>>Jen lokální soubor</option>
              <option value="external"<?= $selectedSource === 'external' ? ' selected' : '' ?>>Jen externí odkaz</option>
              <option value="hybrid"<?= $selectedSource === 'hybrid' ? ' selected' : '' ?>>Soubor i externí odkaz</option>
            </select>
          </div>
        </div>

        <label class="filter-option-toggle" for="downloads-filter-featured">
          <input id="downloads-filter-featured" type="checkbox" name="featured" value="1"<?= $errorAttributes('featured') ?><?= $featuredOnly ? ' checked' : '' ?>>
          Jen doporučené položky
        </label>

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

    <?php if (!$hasItems && $filterErrors === []): ?>
      <p class="empty-state">
        <?= h($hasActiveFilters ? 'Pro zadaný filtr se nenašla žádná položka ke stažení.' : 'Zatím tu nejsou žádné materiály ke stažení.') ?>
      </p>
    <?php elseif ($hasItems): ?>
      <div class="stack-sections">
        <?php $groupIndex = 0;
        foreach ($grouped as $files):
            $category = (string)($files[0]['category_name'] ?? '');
            if ($category === '') {
                $category = 'Ostatní';
            }
            ?>
          <section aria-labelledby="downloads-group-<?= $groupIndex ?>">
            <?php if ($showCategoryHeadings): ?>
              <?php
                      $categoryLink = '';
                foreach ($categories as $categoryRow) {
                    if ((int)$categoryRow['id'] === (int)($files[0]['dl_category_id'] ?? 0)) {
                        $categoryQuery = $catalogQuery ?? [];
                        unset($categoryQuery['kat'], $categoryQuery['strana']);
                        $categoryLink = appendUrlQuery(downloadCategoryPath($categoryRow), $categoryQuery);
                        break;
                    }
                }
                ?>
              <h2 id="downloads-group-<?= $groupIndex ?>" class="section-title section-title--compact">
                <?php if ($categoryLink !== ''): ?>
                  <a href="<?= h($categoryLink) ?>"><?= h($category) ?></a>
                <?php else: ?>
                  <?= h($category) ?>
                <?php endif; ?>
              </h2>
            <?php else: ?>
              <h2 id="downloads-group-<?= $groupIndex ?>" class="sr-only">Položky ke stažení</h2>
            <?php endif; ?>

            <div class="card-grid card-grid--compact">
              <?php foreach ($files as $download): ?>
                <?php $downloadTitleId = 'download-card-title-' . (int)$download['id']; ?>
                <article class="card card--rich" aria-labelledby="<?= h($downloadTitleId) ?>">
                  <?php if ($download['image_url'] !== ''): ?>
                    <a class="card__media" href="<?= h(downloadPublicPath($download, $catalogQuery ?? [])) ?>">
                      <img src="<?= h((string)$download['image_url']) ?>" alt="<?= h(downloadLinkLabel($download)) ?>">
                    </a>
                  <?php endif; ?>

                  <div class="card__body">
                    <p class="card__eyebrow"><?= h((string)$download['download_type_label']) ?></p>
                    <h3 id="<?= h($downloadTitleId) ?>" class="card__title">
                      <a href="<?= h(downloadPublicPath($download, $catalogQuery ?? [])) ?>"><?= h((string)$download['title']) ?><?php if ($download['version_label'] !== ''): ?><span class="sr-only">, verze <?= h((string)$download['version_label']) ?></span><?php endif; ?></a>
                    </h3>

                    <p class="meta-row meta-row--tight">
                      <?php if ((int)$download['is_featured'] === 1): ?>
                        <span>Doporučené</span>
                      <?php endif; ?>
                      <?php if ($download['version_label'] !== ''): ?>
                        <span>Verze <?= h((string)$download['version_label']) ?></span>
                      <?php endif; ?>
                      <?php if ($download['release_date_label'] !== ''): ?>
                        <span>Vydáno <?= h((string)$download['release_date_label']) ?></span>
                      <?php endif; ?>
                      <?php if ($download['platform_label'] !== ''): ?>
                        <span><?= h((string)$download['platform_label']) ?></span>
                      <?php endif; ?>
                      <?php if ((int)$download['file_size'] > 0): ?>
                        <span><?= h(formatFileSize((int)$download['file_size'])) ?></span>
                      <?php endif; ?>
                    </p>

                    <?php if (!empty($download['availability_notice'])): ?>
                      <p><?= h((string)$download['availability_notice']) ?></p>
                    <?php endif; ?>
                    <?php if ($download['excerpt_plain'] !== ''): ?>
                      <p class="card__description"><?= h((string)$download['excerpt_plain']) ?></p>
                    <?php endif; ?>

                    <div class="card__actions">
                      <a class="section-link" href="<?= h(downloadPublicPath($download, $catalogQuery ?? [])) ?>">Zobrazit položku<span class="sr-only">: <?= h(downloadLinkLabel($download)) ?></span> <span aria-hidden="true">→</span></a>
                      <?php if ($download['has_file']): ?>
                        <a class="section-link" href="<?= h(moduleFileUrl('downloads', (int)$download['id'])) ?>"
                           download="<?= h((string)$download['original_name']) ?>">Stáhnout soubor<span class="sr-only">: <?= h(downloadLinkLabel($download)) ?></span> <span aria-hidden="true">→</span></a>
                      <?php endif; ?>
                      <?php if ($download['has_external_url']): ?>
                        <a class="section-link" href="<?= h(downloadExternalOpenPath($download)) ?>" target="_blank" rel="nofollow noopener noreferrer">Otevřít externí odkaz na <?= h((string)$download['external_host_label']) ?><span class="sr-only">: <?= h(downloadLinkLabel($download)) ?></span><?= newWindowLinkSrOnlySuffix() ?> <span aria-hidden="true">→</span></a>
                      <?php endif; ?>
                    </div>
                  </div>
                </article>
              <?php endforeach; ?>
            </div>
          </section>
        <?php $groupIndex++; endforeach; ?>
      </div>

      <?php if ($pagerHtml !== ''): ?>
        <div class="listing-shell__pager">
          <?= $pagerHtml ?>
        </div>
      <?php endif; ?>
    <?php endif; ?>
  </section>
</div>
