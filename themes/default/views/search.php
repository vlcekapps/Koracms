<div class="search-shell">
  <section class="surface surface--narrow" aria-labelledby="search-title">
    <h1 id="search-title" class="section-title section-title--hero">Vyhledávání</h1>
    <p class="section-subtitle">Najděte články, novinky, stránky a další obsah napříč celým webem.</p>

    <h2 id="search-form-title" class="sr-only">Hledání na webu</h2>
    <form method="get" role="search" class="form-stack" aria-labelledby="search-form-title">
      <fieldset class="widget-form-fieldset">
        <legend class="sr-only">Hledaný výraz</legend>
        <div class="search-form-row">
          <div class="field">
            <label for="q">Hledat na webu</label>
            <input type="search" id="q" name="q" class="form-control" required minlength="2" maxlength="200"
                   aria-describedby="search-help<?= $searchError !== '' ? ' search-error' : '' ?>"<?= $searchError !== '' ? ' aria-invalid="true"' : '' ?>
                   value="<?= h($q) ?>">
          </div>
          <button type="submit" class="button-primary">Hledat</button>
        </div>
        <small id="search-help">Zadejte 2 až 200 znaků.</small>
        <?php if ($searchError !== ''): ?>
          <p id="search-error" class="field-error" role="alert"><?= h($searchError) ?></p>
        <?php endif; ?>
      </fieldset>
    </form>
  </section>

  <?php if ($q !== '' && $searchError === ''): ?>
    <section class="surface" aria-labelledby="search-results-title">
      <div class="section-heading">
        <div>
          <h2 id="search-results-title" class="section-title">Výsledky pro „<?= h($q) ?>“</h2>
        </div>
      </div>

      <?php if ($searchPartial): ?>
        <p role="status">Některé části webu se nepodařilo prohledat. Zkuste hledání později.</p>
      <?php endif; ?>
      <?php if (empty($results) && !$searchPartial): ?>
        <p class="empty-state">Žádné výsledky pro <strong><?= h($q) ?></strong>.</p>
      <?php elseif (!empty($results)): ?>
        <p class="section-subtitle">Zobrazeno <?= h($resultCountLabel) ?> pro hledaný výraz <strong><?= h($q) ?></strong>.</p>
        <div class="result-list">
          <?php foreach ($results as $resultIndex => $result): ?>
            <?php $resultTitleId = 'search-result-title-' . (int)$resultIndex; ?>
            <article class="result-item" aria-labelledby="<?= h($resultTitleId) ?>">
              <p class="meta-row meta-row--tight">
                <span class="pill"><?= h(typeLabel($result['type'])) ?></span>
              </p>
              <h3 id="<?= h($resultTitleId) ?>" class="result-item__title">
                <a href="<?= h(resultUrl($result)) ?>"><?= h($result['title']) ?></a>
              </h3>
              <?php if (!empty($result['perex'])): ?>
                <p class="result-item__excerpt"><?= h(mb_substr(normalizePlainText($result['perex']), 0, 200)) ?></p>
              <?php endif; ?>
            </article>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </section>
  <?php endif; ?>
</div>
