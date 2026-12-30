<div class="search-shell">
  <section class="surface surface--narrow" aria-labelledby="search-title">
    <h1 id="search-title" class="section-title section-title--hero">Vyhledávání</h1>
    <p class="section-subtitle">Najděte články, novinky, stránky a další obsah napříč celým webem.</p>

    <h2 id="search-form-title" class="sr-only">Hledání na webu</h2>
    <form action="<?= h(BASE_URL . '/search.php') ?>" method="get" role="search" class="form-stack" aria-labelledby="search-form-title">
      <fieldset class="widget-form-fieldset">
        <legend class="sr-only">Hledaný výraz a typ obsahu</legend>
        <div class="search-form-row">
          <div class="field">
            <label for="q">Hledat na webu</label>
            <input type="search" id="q" name="q" class="form-control" required minlength="2" maxlength="200"
                   aria-describedby="search-help<?= $searchError !== '' ? ' search-error' : '' ?>"<?= $searchError !== '' ? ' aria-invalid="true"' : '' ?>
                   value="<?= h($q) ?>">
            <small id="search-help">Zadejte 2 až 200 znaků.</small>
            <?php if ($searchError !== ''): ?>
              <p id="search-error" class="field-error" role="alert"><?= h($searchError) ?></p>
            <?php endif; ?>
          </div>
          <?php if (count($searchTypes ?? []) > 1 || !empty($typeError)): ?>
            <div class="field">
              <label for="search-type">Typ obsahu</label>
              <select id="search-type" name="type" class="form-control" required<?= $typeError !== '' ? ' aria-invalid="true" aria-describedby="search-type-error"' : '' ?>>
                <?php if ($typeError !== ''): ?>
                  <option value="" selected disabled>Vyberte typ obsahu</option>
                <?php endif; ?>
                <option value="all"<?= $typeError === '' && $searchType === 'all' ? ' selected' : '' ?>>Všechny typy</option>
                <?php foreach ($searchTypes as $type => $label): ?>
                  <option value="<?= h($type) ?>"<?= $searchType === $type ? ' selected' : '' ?>><?= h($label) ?></option>
                <?php endforeach; ?>
              </select>
              <?php if ($typeError !== ''): ?>
                <p id="search-type-error" class="field-error" role="alert"><?= h($typeError) ?></p>
              <?php endif; ?>
            </div>
          <?php endif; ?>
          <button type="submit" class="button-primary">Hledat</button>
        </div>
      </fieldset>
    </form>
  </section>

  <?php if ($q !== '' && $searchError === '' && empty($typeError)): ?>
    <section class="surface" aria-labelledby="search-results-title">
      <div class="section-heading">
        <div>
          <h2 id="search-results-title" class="section-title" tabindex="-1">Výsledky pro „<?= h($q) ?>“<?php if (($searchType ?? 'all') !== 'all'): ?>, typ: <?= h($searchTypes[$searchType]) ?><?php endif; ?></h2>
          <?php if (($searchType ?? 'all') !== 'all'): ?>
            <a href="<?= h($allTypesUrl) ?>">Hledat ve všech typech obsahu</a>
          <?php endif; ?>
        </div>
      </div>

      <?php if ($searchPartial): ?>
        <p role="status">Některé části webu se nepodařilo prohledat. Zkuste hledání později.</p>
      <?php endif; ?>
      <?php if (empty($results) && !$searchPartial): ?>
        <p class="empty-state">Žádné výsledky pro <strong><?= h($q) ?></strong>. Zkuste kratší nebo jiný výraz.</p>
      <?php elseif (!empty($results)): ?>
        <p class="section-subtitle">
          Nalezeno <?= h($resultCountLabel) ?>.
          <?php if ($pagination['totalPages'] > 1): ?>
            Strana <?= $pagination['page'] ?> z <?= $pagination['totalPages'] ?>.
          <?php endif; ?>
        </p>
        <div class="result-list">
          <?php foreach ($results as $resultIndex => $result): ?>
            <?php
            $resultTitleId = 'search-result-title-' . (int)$resultIndex;
              $resultType = typeLabel($result['type']);
              $resultTitle = trim((string)$result['title']);
              $excerpt = normalizePlainText((string)($result['perex'] ?? ''));
              $resultContext = trim((string)($result['blog_name'] ?? $result['show_title'] ?? ''));
              if ($resultTitle === '') {
                  $resultTitle = $resultType . ' č. ' . (int)$result['id'];
              }
              $linkLabel = $resultTitle . ', ' . $resultType . ($resultContext !== '' ? ', ' . $resultContext : '');
              ?>
            <article class="result-item" aria-labelledby="<?= h($resultTitleId) ?>">
              <p class="meta-row meta-row--tight">
                <span class="pill"><?= h($resultType) ?></span>
                <?php if ($resultContext !== ''): ?><span><?= h($resultContext) ?></span><?php endif; ?>
              </p>
              <h3 id="<?= h($resultTitleId) ?>" class="result-item__title">
                <a href="<?= h(resultUrl($result)) ?>" aria-label="<?= h($linkLabel) ?>"><?= h($resultTitle) ?></a>
              </h3>
              <?php if ($excerpt !== ''): ?>
                <p class="result-item__excerpt"><?= h(mb_substr($excerpt, 0, 200)) ?></p>
              <?php endif; ?>
            </article>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
      <?php if (($pagination['totalPages'] ?? 1) > 1): ?>
        <?= renderPager($pagination['page'], $pagination['totalPages'], $pagerBaseUrl, 'Stránkování výsledků vyhledávání', 'Předchozí strana', 'Další strana', 'search-results-title') ?>
      <?php endif; ?>
    </section>
  <?php endif; ?>
</div>
