<?php
$photo = $photo ?? [];
$photoSearch = (string)($photoSearch ?? '');
$album = $album ?? [];
$trail = $trail ?? [];
$galleryPath = (string)($galleryPath ?? (BASE_URL . '/gallery/index.php'));
$photoTitle = (string)($photoTitle ?? ($photo['label'] ?? 'Fotografie'));
$prevPhoto = $prevPhoto ?? null;
$nextPhoto = $nextPhoto ?? null;
$relatedPhotos = $relatedPhotos ?? [];
$copyUrl = (string)($copyUrl ?? ($photo['public_url'] ?? ''));
$backPath = (string)($backPath ?? ($album['public_path'] ?? (BASE_URL . '/gallery/index.php')));
$photoPosition = $photoPosition ?? null;
$photoCount = (int)($photoCount ?? 0);
?>
<div class="listing-shell">
  <section class="surface surface--accent" aria-labelledby="gallery-photo-title">
    <h2 id="gallery-photo-breadcrumb-heading" class="sr-only">Drobečková navigace</h2>
    <nav aria-labelledby="gallery-photo-breadcrumb-heading">
      <ol class="breadcrumb-list">
        <li><a href="<?= h($galleryPath) ?>">Galerie</a></li>
        <?php foreach ($trail as $crumb): ?>
          <li><a href="<?= h((string)$crumb['public_path']) ?>"><?= h((string)$crumb['name']) ?></a></li>
        <?php endforeach; ?>
        <li aria-current="page"><?= h($photoTitle) ?></li>
      </ol>
    </nav>

    <p class="section-kicker">Fotografie</p>
    <h1 id="gallery-photo-title" class="section-title section-title--hero"><?= h($photoTitle) ?></h1>

    <p class="meta-row meta-row--tight">
      <span>Album <?= h((string)($album['name'] ?? 'Galerie')) ?></span>
      <?php if ($photoPosition !== null && $photoCount > 0): ?>
        <span>Fotografie <?= (int)$photoPosition ?> z <?= $photoCount ?><?= $photoSearch !== '' ? ' ve výsledcích hledání „' . h($photoSearch) . '“' : '' ?></span>
      <?php endif; ?>
    </p>

    <?php if (!empty($searchExpired)): ?>
      <p>Fotografie už neodpovídá hledání. Navigace teď prochází celé album.</p>
    <?php endif; ?>

    <figure class="photo-figure" aria-labelledby="gallery-photo-caption">
      <img class="photo-figure__image" src="<?= h((string)$photo['image_url']) ?>" alt="<?= h((string)$photo['alt_text_resolved']) ?>">
      <figcaption id="gallery-photo-caption" class="<?= $photo['caption_text'] !== '' ? 'photo-figure__caption' : 'sr-only' ?>">
        <?= h($photo['caption_text'] !== '' ? (string)$photo['caption_text'] : $photoTitle) ?>
      </figcaption>
    </figure>

    <?php if ((string)($photo['description'] ?? '') !== '' || (string)($photo['credit'] ?? '') !== '' || (string)($photo['license_label'] ?? '') !== '' || (string)($photo['license_url'] ?? '') !== '' || (string)($photo['taken_at_label'] ?? '') !== '' || (string)($photo['location_label'] ?? '') !== ''): ?>
      <section class="gallery-photo-info" aria-labelledby="gallery-photo-info-heading">
        <h2 id="gallery-photo-info-heading" class="section-title">Informace o fotografii</h2>
        <?php if ((string)($photo['description'] ?? '') !== ''): ?>
          <p><?= h((string)$photo['description']) ?></p>
        <?php endif; ?>
        <dl class="info-list">
          <?php if ((string)($photo['taken_at_label'] ?? '') !== ''): ?>
            <div>
              <dt>Datum pořízení</dt>
              <dd><?= h((string)$photo['taken_at_label']) ?></dd>
            </div>
          <?php endif; ?>
          <?php if ((string)($photo['location_label'] ?? '') !== ''): ?>
            <div>
              <dt>Místo</dt>
              <dd><?= h((string)$photo['location_label']) ?></dd>
            </div>
          <?php endif; ?>
          <?php if ((string)($photo['credit'] ?? '') !== ''): ?>
            <div>
              <dt>Kredit</dt>
              <dd><?= h((string)$photo['credit']) ?></dd>
            </div>
          <?php endif; ?>
          <?php if ((string)($photo['license_label'] ?? '') !== '' || (string)($photo['license_url'] ?? '') !== ''): ?>
            <div>
              <dt>Licence</dt>
              <dd>
                <?php if ((string)($photo['license_url'] ?? '') !== ''): ?>
                  <a href="<?= h((string)$photo['license_url']) ?>" target="_blank" rel="noopener noreferrer"><?= h((string)($photo['license_label'] !== '' ? $photo['license_label'] : 'Licence fotografie')) ?><?= newWindowLinkSrOnlySuffix() ?></a>
                <?php else: ?>
                  <?= h((string)$photo['license_label']) ?>
                <?php endif; ?>
              </dd>
            </div>
          <?php endif; ?>
        </dl>
      </section>
    <?php endif; ?>

    <h2 id="gallery-photo-nav-heading" class="sr-only">Navigace mezi fotografiemi</h2>
    <nav class="button-row button-row--start" aria-labelledby="gallery-photo-nav-heading">
      <?php if ($prevPhoto !== null): ?>
        <a class="button-secondary" href="<?= h((string)$prevPhoto['public_path']) ?>"><span aria-hidden="true">← </span>Předchozí<span class="sr-only"> fotografie: <?= h((string)$prevPhoto['label']) ?></span></a>
      <?php else: ?>
        <span class="button-secondary button-secondary--disabled" aria-hidden="true">← Předchozí</span>
      <?php endif; ?>

      <?php if ($nextPhoto !== null): ?>
        <a class="button-secondary" href="<?= h((string)$nextPhoto['public_path']) ?>">Následující<span class="sr-only"> fotografie: <?= h((string)$nextPhoto['label']) ?></span><span aria-hidden="true"> →</span></a>
      <?php else: ?>
        <span class="button-secondary button-secondary--disabled" aria-hidden="true">Následující →</span>
      <?php endif; ?>

      <a class="button-secondary" href="<?= h($backPath) ?>"><?= $photoSearch !== '' ? 'Zpět na výsledky v albu' : 'Zpět do alba' ?> <span class="sr-only"><?= h((string)$album['name']) ?></span></a>
      <?php if ($photoSearch !== ''): ?>
        <a class="button-secondary" href="<?= h($wholeAlbumPath ?? galleryAlbumPublicPath($album)) ?>">Celé album<span class="sr-only"> <?= h((string)$album['name']) ?></span></a>
      <?php endif; ?>
      <?php if ($copyUrl !== ''): ?>
        <button type="button" class="button-secondary js-copy-link" data-url="<?= h($copyUrl) ?>">Kopírovat odkaz<span class="sr-only"> na fotografii</span></button>
      <?php endif; ?>
    </nav>
  </section>

  <?php if (!empty($relatedPhotos)): ?>
    <section class="surface" aria-labelledby="gallery-related-title">
      <div class="section-heading">
        <div>
          <h2 id="gallery-related-title" class="section-title"><?= $photoSearch !== '' ? 'Další fotografie ve výsledcích' : 'Další fotografie v albu' ?></h2>
        </div>
      </div>

      <div class="gallery-grid gallery-grid--photos">
        <?php foreach ($relatedPhotos as $relatedIndex => $relatedPhoto): ?>
          <?php $relatedCaptionId = 'gallery-related-photo-caption-' . (int)($relatedPhoto['id'] ?? $relatedIndex); ?>
          <figure class="card gallery-photo-card" aria-labelledby="<?= h($relatedCaptionId) ?>">
            <a class="gallery-card__link" href="<?= h((string)$relatedPhoto['public_path']) ?>">
              <?php if ($relatedPhoto['label'] !== $relatedPhoto['alt_text_resolved']): ?>
                <span class="sr-only"><?= h((string)$relatedPhoto['label']) ?>: </span>
              <?php endif; ?>
              <img class="gallery-card__image" src="<?= h((string)$relatedPhoto['thumb_url']) ?>" alt="<?= h((string)$relatedPhoto['alt_text_resolved']) ?>">
            </a>
            <?php if ($relatedPhoto['caption_text'] !== ''): ?>
              <figcaption id="<?= h($relatedCaptionId) ?>" class="gallery-photo-card__caption"><?= h((string)$relatedPhoto['caption_text']) ?></figcaption>
            <?php else: ?>
              <figcaption id="<?= h($relatedCaptionId) ?>" class="sr-only"><?= h((string)$relatedPhoto['label']) ?></figcaption>
            <?php endif; ?>
          </figure>
        <?php endforeach; ?>
      </div>
    </section>
  <?php endif; ?>
</div>
