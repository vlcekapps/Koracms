<?php
$items = $items ?? [];
?>
<div class="listing-shell">
  <section class="surface" aria-labelledby="download-series-heading">
    <div class="section-heading">
      <div>
        <p class="section-kicker">Série ke stažení</p>
        <h1 id="download-series-heading" class="section-title section-title--hero"><?= h((string)$series['title']) ?></h1>
      </div>
    </div>

    <?php if (trim((string)($series['description'] ?? '')) !== ''): ?>
      <div class="prose prose--lead">
        <?= renderContent((string)$series['description']) ?>
      </div>
    <?php endif; ?>

    <?php if ($items === []): ?>
      <p class="empty-state">V této sérii zatím nejsou žádné veřejně dostupné položky.</p>
    <?php else: ?>
      <section aria-labelledby="download-series-items-title">
        <h2 id="download-series-items-title" class="section-title section-title--compact">Verze v této sérii</h2>
        <div class="card-grid card-grid--compact">
          <?php foreach ($items as $download): ?>
            <?php $downloadTitleId = 'download-series-card-title-' . (int)$download['id']; ?>
            <article class="card card--rich" aria-labelledby="<?= h($downloadTitleId) ?>">
              <?php if ($download['image_url'] !== ''): ?>
                <a class="card__media" href="<?= h(downloadPublicPath($download, $catalogQuery ?? [])) ?>">
                  <img src="<?= h((string)$download['image_url']) ?>" alt="<?= h(downloadLinkLabel($download)) ?>">
                </a>
              <?php endif; ?>
              <div class="card__body">
                <p class="card__eyebrow">
                  <?= h((string)$download['download_type_label']) ?>
                  <?php if ((int)$download['is_current_version'] === 1): ?>
                    · Aktuální verze
                  <?php endif; ?>
                </p>
                <h3 id="<?= h($downloadTitleId) ?>" class="card__title">
                  <a href="<?= h(downloadPublicPath($download, $catalogQuery ?? [])) ?>"><?= h((string)$download['title']) ?><?php if ($download['version_label'] !== ''): ?><span class="sr-only">, verze <?= h((string)$download['version_label']) ?></span><?php endif; ?></a>
                </h3>
                <p class="meta-row meta-row--tight">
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
    <?php endif; ?>

    <p class="admin-fieldset-spaced"><a href="<?= h($catalogBackUrl ?? BASE_URL . '/downloads/index.php') ?>"><span aria-hidden="true">←</span> Zpět na přehled ke stažení</a></p>
  </section>
</div>
