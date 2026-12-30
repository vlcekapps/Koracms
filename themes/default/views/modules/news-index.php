<?php
$newsLink = static fn (array $item): string => newsPublicPath($item, $detailQuery ?? []);
$activeAuthor = is_array($activeAuthor ?? null) ? $activeAuthor : null;
$authorSlug = publicRouteSlug($authorSlug ?? null);
$authorUnavailable = $authorUnavailable ?? false;
$searchError = $searchError ?? '';
$pageHeading = trim((string)($pageHeading ?? 'Novinky'));
?>
<div class="listing-shell">
  <section class="surface" aria-labelledby="news-title">
    <div class="section-heading">
      <div>
        <h1 id="news-title" class="section-title section-title--hero"><?= h($pageHeading) ?></h1>
        <p class="section-subtitle">
          <?php if ($authorUnavailable): ?>
            Zvolený autor není veřejně dostupný. Nové hledání prohledá všechny novinky.
          <?php elseif ($activeAuthor): ?>
            Krátké zprávy a aktuality autora <?= h((string)$activeAuthor['author_display_name']) ?>.
          <?php else: ?>
            Krátké zprávy a aktuality z webu.
          <?php endif; ?>
        </p>
      </div>
      <?php if ($activeAuthor): ?>
        <a class="section-link" href="<?= h((string)$activeAuthor['author_public_path']) ?>">Profil autora <span aria-hidden="true">→</span></a>
      <?php endif; ?>
    </div>

    <h2 id="news-search-heading" class="sr-only">Hledání v novinkách</h2>
    <form method="get" class="stack stack--tight" role="search" aria-labelledby="news-search-heading">
      <fieldset class="stack stack--tight">
      <legend class="sr-only">Filtr novinek</legend>
      <?php if ($activeAuthor): ?>
        <input type="hidden" name="autor" value="<?= h($authorSlug) ?>">
      <?php endif; ?>
      <label for="news-search">Hledat v novinkách</label>
      <?php if ($searchError !== ''): ?>
        <p id="news-search-error" class="error" role="alert"><?= h($searchError) ?></p>
      <?php endif; ?>
      <div class="form-inline">
        <input
          type="search"
          id="news-search"
          name="q"
          value="<?= h((string)$q) ?>"
          maxlength="200"
          <?php if ($searchError !== ''): ?>aria-invalid="true" aria-describedby="news-search-error"<?php endif; ?>
          placeholder="Zadejte hledaný výraz"
        >
        <button type="submit" class="button-secondary">Hledat</button>
        <?php if ($q !== '' || $searchError !== ''): ?>
          <a class="button-secondary" href="<?= h(appendUrlQuery(BASE_URL . '/news/index.php', $activeAuthor ? ['autor' => $authorSlug] : [])) ?>">Zrušit hledání</a>
        <?php endif; ?>
        <?php if ($activeAuthor || $authorUnavailable): ?>
          <a class="button-secondary" href="<?= h(appendUrlQuery(BASE_URL . '/news/index.php', $searchError === '' ? ['q' => $q] : [])) ?>">Zrušit filtr autora</a>
        <?php endif; ?>
      </div>
      </fieldset>
    </form>

    <?php if (!$authorUnavailable && $searchError === '' && empty($items)): ?>
      <p class="empty-state">
        <?php if ($q !== ''): ?>
          Pro zadaný dotaz jsme nenašli žádné novinky.
        <?php elseif ($activeAuthor): ?>
          Autor zatím nemá žádné veřejně publikované novinky.
        <?php else: ?>
          Zatím tu nejsou žádné novinky.
        <?php endif; ?>
      </p>
    <?php elseif (!empty($items)): ?>
      <div class="news-stream">
        <?php foreach ($items as $item): ?>
          <?php $newsTitleId = 'news-card-title-' . (int)$item['id']; ?>
          <article class="news-item" aria-labelledby="<?= h($newsTitleId) ?>">
            <p class="meta-row meta-row--tight">
              <time datetime="<?= h(str_replace(' ', 'T', (string)$item['created_at'])) ?>"><?= formatCzechDate((string)$item['created_at']) ?></time>
              <?php if (!empty($item['author_public_path'])): ?>
                <a href="<?= h($item['author_public_path']) ?>"><?= h($item['author_display_name']) ?></a>
              <?php elseif (trim((string)($item['author_name'] ?? '')) !== ''): ?>
                <span><?= h($item['author_name']) ?></span>
              <?php endif; ?>
            </p>
            <h2 id="<?= h($newsTitleId) ?>" class="card__title">
              <a href="<?= h($newsLink($item)) ?>"><?= h((string)$item['title']) ?></a>
            </h2>
            <?php if (($item['excerpt'] ?? '') !== ''): ?>
              <p><?= h((string)$item['excerpt']) ?></p>
            <?php endif; ?>
            <p><a class="section-link" href="<?= h($newsLink($item)) ?>">Zobrazit novinku<span class="sr-only">: <?= h((string)$item['title']) ?></span> <span aria-hidden="true">&rarr;</span></a></p>
          </article>
        <?php endforeach; ?>
      </div>

      <?= renderPager($page, $pages, $pager_base_url, 'Stránkování novinek', 'Novější', 'Starší') ?>
    <?php endif; ?>
  </section>
</div>
