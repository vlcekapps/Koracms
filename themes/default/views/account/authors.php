<div class="page-stack">
  <section class="surface" aria-labelledby="authors-title">
    <div class="section-heading">
      <div>
        <h1 id="authors-title" class="section-title section-title--hero">Autoři</h1>
        <p class="section-subtitle">Poznejte autory a jejich veřejný obsah.</p>
      </div>
      <?php if ($blogEnabled && !empty($navigationBlog)): ?>
        <a class="section-link" href="<?= h(blogIndexPath($navigationBlog)) ?>"><?= h($navigationBlog['name']) ?> <span aria-hidden="true">→</span></a>
      <?php endif; ?>
    </div>

    <?php if ($authors === []): ?>
      <p class="empty-state">Zatím tu nejsou žádní veřejní autoři.</p>
    <?php else: ?>
      <div class="card-grid">
        <?php foreach ($authors as $author): ?>
          <?php $authorTitleId = 'author-card-title-' . (string)$author['author_slug']; ?>
          <article class="card" aria-labelledby="<?= h($authorTitleId) ?>">
            <div class="card__body">
              <div class="author-panel">
                <div class="author-panel__media">
                  <?php if ($author['author_avatar_url'] !== ''): ?>
                    <img
                      class="author-avatar"
                      src="<?= h($author['author_avatar_url']) ?>"
                      alt="Profilová fotografie autora <?= h($author['author_display_name']) ?>"
                      loading="lazy">
                  <?php else: ?>
                    <div class="author-avatar author-avatar--placeholder" aria-hidden="true">
                      <?= h(mb_strtoupper(mb_substr($author['author_display_name'], 0, 1))) ?>
                    </div>
                  <?php endif; ?>
                </div>
                <div class="author-panel__content">
                  <h2 id="<?= h($authorTitleId) ?>" class="card__title">
                    <a href="<?= h($author['author_public_path']) ?>"><?= h($author['author_display_name']) ?></a>
                  </h2>
                  <p class="meta-row meta-row--tight">
                    <span><?= h((string)($author['content_summary'] ?? authorContentSummaryLabel($author))) ?></span>
                  </p>
                  <?php if (!empty($author['author_bio'])): ?>
                    <p><?= h(mb_strimwidth(normalizePlainText((string)$author['author_bio']), 0, 220, '...', 'UTF-8')) ?></p>
                  <?php endif; ?>
                  <div class="button-row button-row--start">
                    <a class="button-primary" href="<?= h($author['author_public_path']) ?>">Profil autora<span class="sr-only">: <?= h($author['author_display_name']) ?></span></a>
                    <?php if ($blogEnabled && (int)($author['article_count'] ?? 0) > 0): ?>
                      <a class="button-secondary" href="<?= h($author['author_public_path']) ?>?typ=clanky#author-content-title">Články autora<span class="sr-only">: <?= h($author['author_display_name']) ?></span></a>
                    <?php endif; ?>
                    <?php if (!empty($author['news_enabled']) && (int)($author['news_count'] ?? 0) > 0): ?>
                      <a class="button-secondary" href="<?= h(BASE_URL) ?>/news/index.php?autor=<?= rawurlencode((string)$author['author_slug']) ?>">Novinky autora<span class="sr-only">: <?= h($author['author_display_name']) ?></span></a>
                    <?php endif; ?>
                  </div>
                </div>
              </div>
            </div>
          </article>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </section>
</div>
