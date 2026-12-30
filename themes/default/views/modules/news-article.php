<?php $isPreview = $isPreview ?? false; ?>
<div class="article-layout">
  <article class="surface" aria-labelledby="novinka-nadpis">
    <?php if ($isPreview): ?>
      <p class="section-kicker">Náhled novinky</p>
      <p>Toto je neveřejný náhled. Odkaz na něj nesdílejte.</p>
    <?php else: ?>
      <?= newsStructuredData($news) ?>
      <p class="section-kicker">Aktualita</p>
    <?php endif; ?>
    <header class="section-heading">
      <div>
        <h1 id="novinka-nadpis" class="section-title section-title--hero"><?= h((string)$news['title']) ?></h1>
        <p class="meta-row">
          <time datetime="<?= h(str_replace(' ', 'T', (string)$news['created_at'])) ?>"><?= formatCzechDate((string)$news['created_at']) ?></time>
          <?php if (!empty($news['author_public_path'])): ?>
            <a href="<?= h($news['author_public_path']) ?>"><?= h($news['author_display_name']) ?></a>
          <?php elseif (trim((string)($news['author_name'] ?? '')) !== ''): ?>
            <span><?= h($news['author_name']) ?></span>
          <?php endif; ?>
        </p>
      </div>
    </header>

    <div class="prose article-shell__content">
      <?= renderContent((string)$news['content']) ?>
    </div>

    <div class="article-actions">
      <a class="button-secondary" href="<?= h(appendUrlQuery(BASE_URL . '/news/index.php', $listingQuery ?? [])) ?>"><span aria-hidden="true">&larr;</span> Zpět na novinky</a>
      <?php if (!$isPreview): ?>
        <button
          type="button"
          class="button-secondary js-copy-link"
          data-url="<?= h(newsPublicUrl($news)) ?>"
        >Kopírovat odkaz<span class="sr-only"> na novinku</span></button>
      <?php endif; ?>
    </div>
  </article>
</div>
