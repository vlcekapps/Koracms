<?php
$listingQuery = $listingQuery ?? [];
$categoryQuery = array_diff_key($listingQuery, ['kat' => true, 'strana' => true]);
$filterErrors = $filterErrors ?? [];
$boardLabel = $boardLabel ?? boardModulePublicLabel();
$emptyMessage = $emptyState ?? boardModuleListingEmptyState();
$filterSummaryLabel = implode(', ', $filterSummary ?? []);
$hasItems = !empty($items ?? []);
$scopeLinks = $scopeLinks ?? [];
$categories = $categories ?? [];
$monthOptions = $monthOptions ?? [];
$searchQuery = (string)($searchQuery ?? '');
$selectedCategoryId = $selectedCategoryId ?? null;
$selectedMonth = (string)($selectedMonth ?? '');
$clearUrl = (string)($clearUrl ?? (BASE_URL . '/board/index.php'));
$pageHeading = (string)($pageHeading ?? $boardLabel);
$activeCategory = is_array($activeCategory ?? null) ? $activeCategory : null;
$activeCategoryDescription = $activeCategory !== null ? trim((string)($activeCategory['description'] ?? '')) : '';
?>
<div class="listing-shell">
  <section class="surface" aria-labelledby="board-title">
    <div class="section-heading">
      <div>
        <p class="section-kicker"><?= h(boardModuleSectionKicker()) ?></p>
        <h1 id="board-title" class="section-title section-title--hero"><?= h($pageHeading) ?></h1>
      </div>
    </div>

    <?php if ($activeCategoryDescription !== ''): ?>
      <div class="prose article-shell__lead">
        <?= renderContent($activeCategoryDescription) ?>
      </div>
    <?php endif; ?>

    <p class="button-row button-row--start">
      <a class="button-secondary" href="<?= BASE_URL ?>/board/subscribe.php">Odebírat nové položky vývěsky</a>
    </p>

    <?php if ($filterErrors !== []): ?>
      <div class="status-message status-message--error" role="alert" aria-atomic="true" aria-labelledby="board-filter-error-title">
        <p id="board-filter-error-title"><strong>Výpis se nepodařilo filtrovat.</strong> Opravte výběr nebo zrušte filtr.</p>
        <ul>
          <?php if (isset($filterErrors['scope'])): ?>
            <li id="board-error-scope"><?= h($filterErrors['scope']) ?></li>
          <?php endif; ?>
          <?php if (isset($filterErrors['q'])): ?>
            <li id="board-error-q"><?= h($filterErrors['q']) ?></li>
          <?php endif; ?>
          <?php if (isset($filterErrors['month'])): ?>
            <li id="board-error-month"><?= h($filterErrors['month']) ?></li>
          <?php endif; ?>
        </ul>
      </div>
    <?php endif; ?>

    <?php if ($scopeLinks !== []): ?>
      <h2 id="board-scope-heading" class="sr-only">Rozsah výpisu vývěsky</h2>
      <nav class="tab-nav" aria-labelledby="board-scope-heading"<?php if (isset($filterErrors['scope'])): ?> aria-describedby="board-error-scope"<?php endif; ?>>
        <?php foreach ($scopeLinks as $scopeLink): ?>
          <a class="tab-nav__link<?= !empty($scopeLink['active']) ? ' is-active' : '' ?>"
             href="<?= h((string)$scopeLink['url']) ?>"
             <?= !empty($scopeLink['active']) && !isset($filterErrors['scope']) ? 'aria-current="page"' : '' ?>>
            <?= h((string)$scopeLink['label']) ?>
            <?php if ($filterErrors === []): ?>
              <span class="tab-nav__count"><span class="sr-only">Počet položek: </span><?= h((string)($scopeLink['count'] ?? 0)) ?></span>
            <?php endif; ?>
          </a>
        <?php endforeach; ?>
      </nav>
    <?php endif; ?>

    <form class="filter-bar filter-bar--stack" action="<?= BASE_URL ?>/board/index.php" method="get">
      <fieldset class="filter-bar__fieldset">
        <legend class="filter-bar__legend">Filtrovat položky vývěsky</legend>

        <div class="filter-grid">
          <div class="form-group">
            <label for="board-search-q">Hledat ve vývěsce</label>
            <input
              id="board-search-q"
              class="form-control"
              type="search"
              name="q"
              value="<?= h($searchQuery) ?>"
              placeholder="Název, text, kontakt nebo příloha"
              aria-describedby="board-search-help<?= isset($filterErrors['q']) ? ' board-error-q' : '' ?>"
              <?php if (isset($filterErrors['q'])): ?>aria-invalid="true"<?php endif; ?>
            >
            <small id="board-search-help" class="field-help">Hledá se včetně názvu kategorie a názvu přílohy. Nejvýše 200 znaků.</small>
          </div>

          <div class="form-group">
            <label for="board-filter-category">Kategorie</label>
            <select id="board-filter-category" class="form-control" name="kat">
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
            <label for="board-filter-month">Období vyvěšení</label>
            <select id="board-filter-month" class="form-control" name="month"
              <?php if (isset($filterErrors['month'])): ?>aria-invalid="true" aria-describedby="board-error-month<?= !empty($monthsUnavailable) ? ' board-month-notice' : '' ?>"
              <?php elseif (!empty($monthsUnavailable)): ?>aria-describedby="board-month-notice"<?php endif; ?>>
              <option value="">Všechna období</option>
              <?php foreach ($monthOptions as $monthOption): ?>
                <?php $monthKey = (string)($monthOption['key'] ?? ''); ?>
                <option value="<?= h($monthKey) ?>" <?= $selectedMonth === $monthKey ? 'selected' : '' ?>>
                  <?= h((string)($monthOption['label'] ?? $monthKey)) ?>
                </option>
              <?php endforeach; ?>
            </select>
            <?php if (!empty($monthsUnavailable)): ?>
              <small id="board-month-notice" class="field-help">Nabídku měsíců se nepodařilo načíst. Pro změnu období zkuste stránku načíst znovu.</small>
            <?php endif; ?>
          </div>
        </div>

        <input type="hidden" name="scope" value="<?= h((string)($scope ?? 'current')) ?>">

        <div class="button-row button-row--start">
          <button class="button-primary" type="submit">Použít filtr</button>
          <?php if (!empty($hasActiveFilters)): ?>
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

    <?php if ($filterErrors === [] && !empty($resultCountLabel)): ?>
      <p class="meta-row meta-row--tight">
        <span><?= h((string)$resultCountLabel) ?></span>
      </p>
    <?php endif; ?>

    <?php if (!$hasItems && $filterErrors === []): ?>
      <p class="empty-state">
        <?php if (!empty($otherScopeUrl)): ?>
          <?php if ($scope === 'current'): ?>
            Odpovídající položky jsou pouze v archivu. <a href="<?= h($otherScopeUrl) ?>">Zobrazit archivní položky</a>
          <?php else: ?>
            Odpovídající položky jsou pouze v aktuálním výpisu. <a href="<?= h($otherScopeUrl) ?>">Zobrazit aktuální položky</a>
          <?php endif; ?>
        <?php else: ?>
          <?= h(!empty($hasActiveFilters) ? 'Pro zadaný filtr se nenašla žádná položka vývěsky.' : $emptyMessage) ?>
        <?php endif; ?>
      </p>
    <?php elseif ($hasItems): ?>
      <div class="stack-sections">
        <?php $groupIndex = 0;
        foreach (($itemsGrouped ?? []) as $categoryName => $files): ?>
          <section aria-labelledby="board-group-<?= $groupIndex ?>">
            <?php if (!empty($showCategoryHeadings)): ?>
              <h2 id="board-group-<?= $groupIndex ?>" class="section-title section-title--compact"><?= h((string)$categoryName) ?></h2>
            <?php else: ?>
              <h2 id="board-group-<?= $groupIndex ?>" class="sr-only">Položky: <?= h((string)$categoryName) ?></h2>
            <?php endif; ?>

            <ul class="link-list" role="list">
              <?php foreach ($files as $document): ?>
                <?php $detailUrl = boardPublicPath($document, $listingQuery); ?>
                <li class="link-list__item board-item">
                  <?php if ((string)($document['image_url'] ?? '') !== ''): ?>
                    <div class="board-item__media">
                      <img class="board-item__image" src="<?= h((string)$document['image_url']) ?>" alt="" loading="lazy">
                    </div>
                  <?php endif; ?>

                  <div class="board-item__content">
                    <a class="link-list__title" href="<?= h($detailUrl) ?>">
                      <?= h((string)($document['title'] ?? '')) ?>
                    </a>

                    <p class="meta-row meta-row--tight board-item__flags">
                      <span class="pill"><?= h((string)($document['board_type_label'] ?? 'Položka')) ?></span>
                      <?php if ((int)($document['is_pinned'] ?? 0) === 1): ?>
                        <span class="pill">Důležité</span>
                      <?php endif; ?>
                      <?php if ((string)($document['category_name'] ?? '') !== ''): ?>
                        <?php
                        $documentCategory = [
                            'id' => (int)($document['category_id'] ?? 0),
                            'slug' => (string)($document['category_slug'] ?? ''),
                        ];
                          ?>
                        <?php if ($documentCategory['id'] > 0 && $activeCategory === null): ?>
                          <a class="pill" href="<?= h(boardCategoryPath($documentCategory, $categoryQuery)) ?>"><?= h((string)$document['category_name']) ?></a>
                        <?php else: ?>
                          <span class="pill"><?= h((string)$document['category_name']) ?></span>
                        <?php endif; ?>
                      <?php endif; ?>
                      <?php if ((string)($document['posted_date'] ?? '') !== ''): ?>
                        <span>Vyvěšeno <time datetime="<?= h((string)$document['posted_date']) ?>"><?= formatCzechDate((string)$document['posted_date']) ?></time></span>
                      <?php endif; ?>
                      <?php if (!empty($document['removal_date'])): ?>
                        <?php $isArchived = $document['removal_date'] < ($document['board_today'] ?? ''); ?>
                        <?php if ($isArchived): ?><span class="pill">Archivní položka</span><?php endif; ?>
                        <span><?= $isArchived ? 'Sejmuto' : 'Datum sejmutí' ?> <time datetime="<?= h((string)$document['removal_date']) ?>"><?= formatCzechDate((string)$document['removal_date']) ?></time></span>
                      <?php endif; ?>
                    </p>

                    <?php if ((string)($document['excerpt_plain'] ?? '') !== ''): ?>
                      <p class="board-item__summary"><?= h((string)$document['excerpt_plain']) ?></p>
                    <?php endif; ?>

                    <?php if (!empty($document['has_contact'])): ?>
                      <p class="board-item__contact">
                        <strong>Kontakt:</strong>
                        <?php if ((string)($document['contact_name'] ?? '') !== ''): ?>
                          <span><?= h((string)$document['contact_name']) ?></span>
                        <?php endif; ?>
                        <?php if ((string)($document['contact_phone'] ?? '') !== ''): ?>
                          <span><a href="tel:<?= h(preg_replace('/\s+/', '', (string)$document['contact_phone'])) ?>"><?= h((string)$document['contact_phone']) ?></a></span>
                        <?php endif; ?>
                        <?php if ((string)($document['contact_email'] ?? '') !== ''): ?>
                          <span><a href="mailto:<?= h((string)$document['contact_email']) ?>"><?= h((string)$document['contact_email']) ?></a></span>
                        <?php endif; ?>
                      </p>
                    <?php endif; ?>

                    <?php if (!empty($document['has_attachment'])): ?>
                      <p class="meta-row meta-row--tight"><?= h(formatFileSize((int)$document['file_size'])) ?></p>
                    <?php elseif (!empty($document['attachment_notice'])): ?>
                      <p><?= h((string)$document['attachment_notice']) ?></p>
                    <?php endif; ?>

                    <div class="button-row button-row--start">
                      <?php if ($listingQuery !== []): ?>
                        <a class="section-link" href="<?= h(boardPublicPath($document)) ?>">Trvalý odkaz bez filtrů<span class="sr-only">: <?= h((string)$document['title']) ?></span></a>
                      <?php else: ?>
                        <a class="section-link" href="<?= h($detailUrl) ?>">Zobrazit detail<span class="sr-only">: <?= h((string)$document['title']) ?></span> <span aria-hidden="true">→</span></a>
                      <?php endif; ?>
                      <?php if (!empty($document['has_attachment'])): ?>
                        <a class="section-link" href="<?= h(moduleFileUrl('board', (int)$document['id'])) ?>" download="<?= h((string)$document['original_name']) ?>">Stáhnout přílohu<span class="sr-only">: <?= h((string)$document['title']) ?></span> <span aria-hidden="true">→</span></a>
                      <?php endif; ?>
                    </div>
                  </div>
                </li>
              <?php endforeach; ?>
            </ul>
          </section>
        <?php $groupIndex++; endforeach; ?>
      </div>

      <?php if (!empty($pagerHtml)): ?>
        <div class="listing-shell__pager">
          <?= $pagerHtml ?>
        </div>
      <?php endif; ?>
    <?php endif; ?>
  </section>
</div>
