<?php
$renderAuthorName = static function (array $article): string {
    if (empty($article['author_name'])) {
        return '';
    }

    $label = h((string)$article['author_name']);
    if (!empty($article['author_public_path'])) {
        return '<a href="' . h((string)$article['author_public_path']) . '">' . $label . '</a>';
    }

    return '<span>' . $label . '</span>';
};

$showAuthorPanel = !empty($article['author_public_path'])
    && (
        !empty($article['author_bio'])
        || !empty($article['author_website_url'])
        || !empty($article['author_avatar_url'])
    );
$articleContentHtml = isset($articleContentHtml) ? (string)$articleContentHtml : renderContent((string)($article['content'] ?? ''));
$articleToc = isset($articleToc) && is_array($articleToc) ? $articleToc : [];
$commentFieldErrors = isset($commentFieldErrors) && is_array($commentFieldErrors) ? $commentFieldErrors : [];
$commentErrorId = static function (string $field): string {
    $errorIds = [
        'author_name' => 'comment-author-name-error',
        'author_email' => 'comment-author-email-error',
        'comment' => 'comment-body-error',
        'captcha' => 'comment-captcha-error',
    ];

    return $errorIds[$field] ?? ('comment-' . str_replace('_', '-', $field) . '-error');
};
$commentFieldAttributes = static function (string $field, array $describedBy = []) use ($commentFieldErrors, $commentErrorId): string {
    $ids = array_values(array_filter($describedBy, static fn ($id): bool => is_string($id) && $id !== ''));
    $hasError = isset($commentFieldErrors[$field]) && (string)$commentFieldErrors[$field] !== '';
    if ($hasError) {
        $ids[] = $commentErrorId($field);
    }

    $attributes = '';
    if ($hasError) {
        $attributes .= ' aria-invalid="true"';
    }
    if ($ids !== []) {
        $attributes .= ' aria-describedby="' . h(implode(' ', array_unique($ids))) . '"';
    }

    return $attributes;
};
$renderCommentFieldError = static function (string $field) use ($commentFieldErrors, $commentErrorId): void {
    if (!isset($commentFieldErrors[$field]) || (string)$commentFieldErrors[$field] === '') {
        return;
    }
    echo '<small id="' . h($commentErrorId($field)) . '" class="help-text field-error">' . h((string)$commentFieldErrors[$field]) . '</small>';
};
?>
<div class="article-layout">
  <article class="surface" aria-labelledby="clanek-nadpis">
    <p class="section-kicker">Článek</p>
    <header class="section-heading">
      <div>
        <h1 id="clanek-nadpis" class="section-title section-title--hero"><?= h($article['title']) ?></h1>
        <p class="meta-row">
          <?php if (!empty($article['category'])): ?>
            <a class="pill" href="<?= h(blogCategoryPath($blog, [
                'id' => (int)$article['category_id'],
                'name' => (string)$article['category'],
                'slug' => (string)($article['category_slug'] ?? ''),
            ])) ?>"><?= h($article['category']) ?></a>
          <?php endif; ?>
          <time datetime="<?= h(str_replace(' ', 'T', $article['created_at'])) ?>"><?= formatCzechDate($article['created_at']) ?></time>
          <?php if (!empty($article['author_name'])): ?>
            <?= $renderAuthorName($article) ?>
          <?php endif; ?>
          <span><?= h(articleReadingMeta(($article['perex'] ?? '') . ($article['content'] ?? ''), (int)($article['view_count'] ?? 0))) ?></span>
        </p>
      </div>
    </header>

    <?php if (!empty($article['image_file'])): ?>
      <img src="<?= BASE_URL ?>/uploads/articles/<?= rawurlencode($article['image_file']) ?>"
           alt="<?= h($article['title']) ?>" class="article-cover" loading="lazy">
    <?php endif; ?>

    <?php if (!empty($article['perex'])): ?>
      <p class="article-summary"><strong><?= h($article['perex']) ?></strong></p>
    <?php endif; ?>

    <?php if (count($articleToc) >= 2): ?>
      <nav class="article-toc" aria-labelledby="article-toc-heading">
        <h2 id="article-toc-heading" class="section-title section-title--compact">V tomto článku</h2>
        <ol class="article-toc__list">
          <?php foreach ($articleToc as $tocItem): ?>
            <?php
              $tocLevel = max(2, min(3, (int)($tocItem['level'] ?? 2)));
              $tocId = trim((string)($tocItem['id'] ?? ''));
              $tocTitle = trim((string)($tocItem['title'] ?? ''));
              if ($tocId === '' || $tocTitle === '') {
                  continue;
              }
              ?>
            <li class="article-toc__item article-toc__item--level-<?= $tocLevel ?>">
              <a href="#<?= h($tocId) ?>"><?= h($tocTitle) ?></a>
            </li>
          <?php endforeach; ?>
        </ol>
      </nav>
    <?php endif; ?>

    <div class="prose article-shell__content">
      <?= $articleContentHtml ?>
    </div>

    <?php if (!empty($tags)): ?>
      <h2 id="blog-article-tags-heading" class="sr-only">Tagy článku</h2>
      <nav aria-labelledby="blog-article-tags-heading">
        <ul class="chip-list">
          <?php foreach ($tags as $tag): ?>
            <li><a class="chip-link" href="<?= h(blogTagPath($blog, $tag)) ?>">#<?= h($tag['name']) ?></a></li>
          <?php endforeach; ?>
        </ul>
      </nav>
    <?php endif; ?>

    <?php if (!empty($articleSeries)): ?>
      <section class="surface surface--accent" aria-labelledby="blog-article-series-heading">
        <p class="section-kicker">Série článků</p>
        <h2 id="blog-article-series-heading" class="section-title">Tento článek je součástí série</h2>
        <?php foreach ($articleSeries as $seriesIndex => $seriesRow): ?>
          <?php $seriesTitleId = 'blog-article-series-title-' . (int)$seriesRow['id']; ?>
          <section class="form-stack" aria-labelledby="<?= h($seriesTitleId) ?>">
            <h3 id="<?= h($seriesTitleId) ?>" class="section-title section-title--compact">
              <a href="<?= h(blogSeriesPath($blog, $seriesRow)) ?>"><?= h((string)$seriesRow['title']) ?></a>
            </h3>
            <?php if (trim((string)($seriesRow['description'] ?? '')) !== ''): ?>
              <p><?= h((string)$seriesRow['description']) ?></p>
            <?php endif; ?>
            <ol class="link-list">
              <?php foreach (($seriesRow['items'] ?? []) as $seriesItem): ?>
                <li>
                  <?php if ((int)$seriesItem['id'] === (int)$article['id']): ?>
                    <span aria-current="page"><?= h((string)$seriesItem['title']) ?></span>
                  <?php else: ?>
                    <a href="<?= h(articlePublicPath($seriesItem)) ?>"><?= h((string)$seriesItem['title']) ?></a>
                  <?php endif; ?>
                </li>
              <?php endforeach; ?>
            </ol>
            <?php if (!empty($seriesRow['previous_article']) || !empty($seriesRow['next_article'])): ?>
              <nav class="button-row button-row--start" aria-labelledby="blog-article-series-neighbours-<?= (int)$seriesIndex ?>">
                <h4 id="blog-article-series-neighbours-<?= (int)$seriesIndex ?>" class="sr-only">Navigace mezi díly série <?= h((string)$seriesRow['title']) ?></h4>
                <?php if (!empty($seriesRow['previous_article'])): ?>
                  <a class="button-secondary" href="<?= h(articlePublicPath($seriesRow['previous_article'])) ?>">Předchozí díl</a>
                <?php endif; ?>
                <?php if (!empty($seriesRow['next_article'])): ?>
                  <a class="button-secondary" href="<?= h(articlePublicPath($seriesRow['next_article'])) ?>">Další díl</a>
                <?php endif; ?>
              </nav>
            <?php endif; ?>
          </section>
        <?php endforeach; ?>
      </section>
    <?php endif; ?>

    <?php if ($showAuthorPanel): ?>
      <section class="surface surface--accent" aria-labelledby="autor-clanku-nadpis">
        <div class="author-panel">
          <div class="author-panel__media">
            <?php if (!empty($article['author_avatar_url'])): ?>
              <img
                class="author-avatar"
                src="<?= h((string)$article['author_avatar_url']) ?>"
                alt="Profilová fotografie autora <?= h((string)$article['author_display_name']) ?>"
                loading="lazy">
            <?php else: ?>
              <div class="author-avatar author-avatar--placeholder" aria-hidden="true">
                <?= h(mb_strtoupper(mb_substr((string)$article['author_display_name'], 0, 1))) ?>
              </div>
            <?php endif; ?>
          </div>
          <div class="author-panel__content">
            <p class="section-kicker">Autor článku</p>
            <h2 id="autor-clanku-nadpis" class="section-title">O autorovi</h2>
            <p class="author-panel__name"><?= h((string)$article['author_display_name']) ?></p>
            <?php if (!empty($article['author_bio'])): ?>
              <div class="prose author-panel__bio">
                <?= renderContent((string)$article['author_bio']) ?>
              </div>
            <?php endif; ?>
            <div class="button-row button-row--start">
              <a class="button-primary" href="<?= h((string)$article['author_public_path']) ?>">Profil autora</a>
              <?php if (!empty($article['author_website_url'])): ?>
                <a class="button-secondary" href="<?= h((string)$article['author_website_url']) ?>" target="_blank" rel="noopener noreferrer">Web autora<?= newWindowLinkSrOnlySuffix() ?></a>
              <?php endif; ?>
            </div>
          </div>
        </div>
      </section>
    <?php endif; ?>

    <div class="article-actions">
      <a class="button-secondary" href="<?= h(blogIndexPath($blog)) ?>"><span aria-hidden="true">←</span> Zpět na seznam článků</a>
      <button type="button" class="button-secondary js-copy-link"
              data-url="<?= h(articlePublicUrl($article)) ?>">Kopírovat odkaz<span class="sr-only"> na článek</span></button>
    </div>
  </article>

  <?php if (!empty($related)): ?>
  <section class="surface" aria-labelledby="souvisejici-clanky-nadpis">
    <div class="section-heading">
      <div>
        <p class="section-kicker">Další čtení</p>
        <h2 id="souvisejici-clanky-nadpis" class="section-title">Související články</h2>
      </div>
    </div>
    <div class="card-grid">
      <?php foreach ($related as $relatedArticle): ?>
        <?php $relatedTitleId = 'related-article-title-' . (int)$relatedArticle['id']; ?>
        <article class="card" aria-labelledby="<?= h($relatedTitleId) ?>">
          <?php if (!empty($relatedArticle['image_file'])): ?>
            <img src="<?= BASE_URL ?>/uploads/articles/<?= rawurlencode($relatedArticle['image_file']) ?>"
                 alt="<?= h($relatedArticle['title']) ?>" class="card__image" loading="lazy">
          <?php endif; ?>
          <h3 id="<?= h($relatedTitleId) ?>" class="card__title">
            <a href="<?= h(articlePublicPath($relatedArticle)) ?>"><?= h($relatedArticle['title']) ?></a>
          </h3>
          <?php if (!empty($relatedArticle['perex'])): ?>
            <p class="card__excerpt"><?= h(mb_strimwidth(normalizePlainText((string)$relatedArticle['perex']), 0, 150, '…', 'UTF-8')) ?></p>
          <?php endif; ?>
          <p class="meta-row"><time datetime="<?= h(str_replace(' ', 'T', $relatedArticle['created_at'])) ?>"><?= formatCzechDate($relatedArticle['created_at']) ?></time></p>
        </article>
      <?php endforeach; ?>
    </div>
  </section>
  <?php endif; ?>

  <section class="surface" aria-labelledby="komentare-nadpis">
    <div class="section-heading">
      <div>
        <p class="section-kicker">Diskuse</p>
        <?php $commentTotal = $commentTotal ?? count($comments); ?>
        <h2 id="komentare-nadpis" class="section-title" tabindex="-1">Komentáře<?= $commentTotal > 0 ? ' (' . (int)$commentTotal . ')' : '' ?></h2>
        <?php if ($commentsState['enabled'] && $commentTotal > 0): ?>
          <a href="#pridat-komentar-nadpis">Přejít na formulář komentáře</a>
        <?php endif; ?>
      </div>
    </div>

    <?php if ($commentResult === 'pending'): ?>
      <div class="status-message status-message--success" role="status" aria-atomic="true" aria-labelledby="comment-pending-message">
        <p id="comment-pending-message">Komentář byl přijat a čeká na schválení. Děkujeme!</p>
      </div>
    <?php elseif ($commentResult === 'approved'): ?>
      <div class="status-message status-message--success" role="status" aria-atomic="true" aria-labelledby="comment-approved-message">
        <p id="comment-approved-message">Komentář byl zveřejněn. Děkujeme!</p>
      </div>
    <?php endif; ?>

    <?php if (empty($comments)): ?>
      <p class="empty-state">Zatím tu nejsou žádné komentáře.</p>
    <?php else: ?>
      <div class="comments-list">
        <?php foreach ($comments as $commentIndex => $comment): ?>
          <?php $commentTitleId = 'comment-author-' . (int)($comment['id'] ?? $commentIndex); ?>
          <article class="comment-card" aria-labelledby="<?= h($commentTitleId) ?>">
            <p class="meta-row meta-row--tight">
              <strong id="<?= h($commentTitleId) ?>"><?= h(trim((string)$comment['author_name']) !== '' ? $comment['author_name'] : 'Anonymní čtenář') ?></strong>
              <time datetime="<?= h(str_replace(' ', 'T', $comment['created_at'])) ?>"><?= formatCzechDate($comment['created_at']) ?></time>
            </p>
            <p class="comment-text"><?= h($comment['content']) ?></p>
          </article>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
    <?= $commentPager ?? '' ?>
  </section>

  <section class="surface surface--narrow" aria-labelledby="pridat-komentar-nadpis">
    <p class="section-kicker">Zapojte se</p>
    <h2 id="pridat-komentar-nadpis" class="section-title" tabindex="-1">Přidat komentář</h2>

    <?php if (!empty($commentErrors)): ?>
      <div id="comment-errors" class="status-message status-message--error" role="alert" aria-atomic="true" aria-labelledby="comment-errors-heading">
        <p id="comment-errors-heading" class="sr-only">Komentář se nepodařilo odeslat</p>
        <ul>
          <?php foreach ($commentErrors as $error): ?><li><?= h($error) ?></li><?php endforeach; ?>
        </ul>
      </div>
    <?php endif; ?>

    <?php if (!$commentsState['enabled']): ?>
      <div class="status-message status-message--info" role="status" aria-atomic="true" aria-labelledby="comments-unavailable-message">
        <p id="comments-unavailable-message"><?= h($commentsState['message']) ?></p>
      </div>
    <?php else: ?>
    <form method="post" action="<?= h($commentFormAction ?? '#pridat-komentar-nadpis') ?>" novalidate class="form-stack"<?php if (!empty($commentErrors)): ?> aria-describedby="comment-errors"<?php endif; ?>>
      <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
      <?= honeypotField() ?>

      <fieldset class="form-fieldset">
        <legend>Přidat komentář</legend>

        <div class="field">
          <label for="author_name">Jméno <span aria-hidden="true">*</span></label>
          <input type="text" id="author_name" name="author_name" class="form-control" required
                 aria-required="true" maxlength="100" autocomplete="name" value="<?= h($formData['author_name']) ?>"<?= $commentFieldAttributes('author_name', ['comment-author-name-help']) ?>>
          <small id="comment-author-name-help" class="help-text">Toto jméno bude u komentáře veřejné. Můžete použít přezdívku.</small>
          <?php $renderCommentFieldError('author_name'); ?>
        </div>

        <div class="field">
          <label for="author_email">E-mail</label>
          <input type="email" id="author_email" name="author_email" class="form-control" maxlength="255"
                 autocomplete="email"<?= $commentFieldAttributes('author_email', ['comment-author-email-help']) ?>
                 value="<?= h($formData['author_email']) ?>">
          <small id="comment-author-email-help" class="help-text">Nepovinné pole. E-mail slouží k moderaci a případnému oznámení o schválení. U komentáře se nezveřejní.</small>
          <?php $renderCommentFieldError('author_email'); ?>
        </div>

        <div class="field">
          <label for="comment">Komentář <span aria-hidden="true">*</span></label>
          <textarea id="comment" name="comment" class="form-control" required
                    aria-required="true"<?= $commentFieldAttributes('comment', ['comment-length-help']) ?>><?= h($formData['comment']) ?></textarea>
          <small id="comment-length-help" class="help-text">Nejvýše 10 000 znaků.</small>
          <?php $renderCommentFieldError('comment'); ?>
        </div>

        <div class="field">
          <input type="hidden" name="captcha_id" value="<?= h((string)($captchaId ?? '')) ?>">
          <label for="captcha">Ověření: kolik je <?= h($captchaExpr) ?>? <span aria-hidden="true">*</span></label>
          <input type="text" id="captcha" name="captcha" class="form-control form-control--compact" required
                 aria-required="true" inputmode="numeric" autocomplete="off"<?= $commentFieldAttributes('captcha') ?>>
          <?php $renderCommentFieldError('captcha'); ?>
        </div>

        <div class="button-row button-row--start">
          <button type="submit" class="button-primary">Odeslat komentář</button>
        </div>
      </fieldset>
    </form>
    <?php endif; ?>
  </section>
</div>
