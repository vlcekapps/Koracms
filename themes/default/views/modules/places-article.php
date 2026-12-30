<?php
$placeCategory = trim((string)($place['category'] ?? ''));
$placeLocality = trim((string)($place['locality'] ?? ''));
$placeExcerpt = normalizePlainText((string)($place['excerpt'] ?? ''));
$hasInfo = (string)($place['full_address'] ?? '') !== '' || (string)($place['url'] ?? '') !== ''
    || !empty($place['has_coordinates']) || (string)($place['opening_hours'] ?? '') !== '';
$backUrl = (string)($backUrl ?? (BASE_URL . '/places/index.php'));
?>
<div class="article-layout">
  <article class="surface" aria-labelledby="place-title">
    <p class="section-kicker"><?= h((string)($place['place_kind_label'] ?? 'Místo')) ?></p>
    <header class="section-heading">
      <div>
        <h1 id="place-title" class="section-title section-title--hero"><?= h((string)$place['name']) ?></h1>
        <?php if ($placeCategory !== '' || $placeLocality !== ''): ?>
          <p class="meta-row">
            <?php if ($placeCategory !== ''): ?>
              <span class="pill"><?= h($placeCategory) ?></span>
            <?php endif; ?>
            <?php if ($placeLocality !== ''): ?>
              <span><?= h($placeLocality) ?></span>
            <?php endif; ?>
          </p>
        <?php endif; ?>
      </div>
    </header>

    <?php if ($placeExcerpt !== ''): ?>
      <p class="article-shell__lead"><?= h($placeExcerpt) ?></p>
    <?php endif; ?>

    <?php if ((string)($place['image_url'] ?? '') !== ''): ?>
      <div class="board-detail__hero">
        <img class="board-detail__image" src="<?= h((string)$place['image_url']) ?>" alt="<?= h((string)($place['name'] ?? '')) ?>" loading="lazy">
      </div>
    <?php endif; ?>

    <?php if ($hasInfo || !empty($place['has_contact'])): ?>
      <div class="split-grid">
        <?php if ($hasInfo): ?>
          <section class="card" aria-labelledby="place-info">
            <div class="card__body">
              <h2 id="place-info" class="card__title">Praktické informace</h2>
              <?php if ((string)($place['full_address'] ?? '') !== ''): ?>
                <p><strong>Adresa:</strong> <?= h((string)$place['full_address']) ?></p>
              <?php endif; ?>
              <?php if ((string)($place['url'] ?? '') !== ''): ?>
                <p><strong>Web:</strong> <a href="<?= h((string)$place['url']) ?>" target="_blank" rel="noopener noreferrer"><?= h((string)$place['url']) ?><?= newWindowLinkSrOnlySuffix() ?></a></p>
              <?php endif; ?>
              <?php if (!empty($place['has_coordinates'])): ?>
                <p><strong>GPS:</strong> <?= h((string)$place['latitude']) ?>, <?= h((string)$place['longitude']) ?></p>
                <p><a class="section-link" href="<?= h((string)$place['map_url']) ?>" target="_blank" rel="noopener noreferrer">Otevřít v mapách<?= newWindowLinkSrOnlySuffix() ?> <span aria-hidden="true">→</span></a></p>
              <?php endif; ?>
              <?php if ((string)($place['opening_hours'] ?? '') !== ''): ?>
                <p><strong>Otevírací doba / poznámky:</strong></p>
                <div class="prose"><?= nl2br(h((string)$place['opening_hours'])) ?></div>
              <?php endif; ?>
            </div>
          </section>
        <?php endif; ?>

        <?php if (!empty($place['has_contact'])): ?>
          <section class="card" aria-labelledby="place-contact">
            <div class="card__body">
              <h2 id="place-contact" class="card__title">Kontakt</h2>
              <ul class="board-contact-list" role="list">
                <?php if ((string)($place['contact_phone'] ?? '') !== ''): ?>
                  <li>
                    <strong>Telefon:</strong>
                    <?php if (!empty($place['phone_href'])): ?>
                      <a href="<?= h($place['phone_href']) ?>"><?= h((string)$place['contact_phone']) ?></a>
                    <?php else: ?>
                      <?= h((string)$place['contact_phone']) ?>
                    <?php endif; ?>
                  </li>
                <?php endif; ?>
                <?php if ((string)($place['contact_email'] ?? '') !== ''): ?>
                  <li>
                    <strong>E-mail:</strong>
                    <?php if (!empty($place['email_href'])): ?>
                      <a href="<?= h($place['email_href']) ?>"><?= h((string)$place['contact_email']) ?></a>
                    <?php else: ?>
                      <?= h((string)$place['contact_email']) ?>
                    <?php endif; ?>
                  </li>
                <?php endif; ?>
              </ul>
            </div>
          </section>
        <?php endif; ?>
      </div>
    <?php endif; ?>

    <?php if (trim((string)($place['description'] ?? '')) !== ''): ?>
      <div class="prose article-shell__content">
        <?= renderContent((string)$place['description']) ?>
      </div>
    <?php endif; ?>

    <div class="article-actions">
      <a class="button-secondary" href="<?= h($backUrl) ?>"><span aria-hidden="true">&larr;</span> Zpět na zajímavá místa</a>
      <?php if ((string)($place['url'] ?? '') !== ''): ?>
        <a class="button-primary" href="<?= h((string)$place['url']) ?>" target="_blank" rel="noopener noreferrer">Navštívit web<?= newWindowLinkSrOnlySuffix() ?></a>
      <?php endif; ?>
      <button type="button" class="button-secondary js-copy-link"
              data-url="<?= h(placePublicUrl($place)) ?>">Kopírovat odkaz<span class="sr-only"> na místo</span></button>
    </div>
  </article>
</div>
