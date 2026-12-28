<?php
$album = $album ?? [];
$trail = $trail ?? [];
$galleryPath = (string)($galleryPath ?? (BASE_URL . '/gallery/index.php'));
$galleryContext = $galleryContext ?? [];
$subAlbums = $subAlbums ?? [];
$photos = $photos ?? [];
$searchQuery = (string)($searchQuery ?? '');
$filterSummary = is_array($filterSummary ?? null) ? $filterSummary : [];
$resultCountLabel = (string)($resultCountLabel ?? '');
$pagerHtml = (string)($pagerHtml ?? '');
$hasActiveFilters = !empty($hasActiveFilters);
$clearUrl = (string)($clearUrl ?? galleryAlbumPublicPath($album));
?>
<div class="listing-shell">
  <section class="surface surface--accent" aria-labelledby="gallery-album-title">
    <h2 id="gallery-album-breadcrumb-heading" class="sr-only">Drobečková navigace</h2>
    <nav aria-labelledby="gallery-album-breadcrumb-heading">
      <ol class="breadcrumb-list">
        <li><a href="<?= h($galleryPath) ?>">Galerie</a></li>
        <?php foreach ($trail as $index => $crumb): ?>
          <?php $isLast = $index === count($trail) - 1; ?>
          <li<?= $isLast ? ' aria-current="page"' : '' ?>>
            <?php if ($isLast): ?>
              <?= h((string)$crumb['name']) ?>
            <?php else: ?>
              <a href="<?= h((string)$crumb['public_path']) ?>"><?= h((string)$crumb['name']) ?></a>
            <?php endif; ?>
          </li>
        <?php endforeach; ?>
      </ol>
    </nav>

    <p class="section-kicker">Album</p>
    <h1 id="gallery-album-title" class="section-title section-title--hero"><?= h((string)($album['name'] ?? 'Album')) ?></h1>
    <?php if (!empty($album['description'])): ?>
      <p class="section-subtitle"><?= h((string)$album['description']) ?></p>
    <?php endif; ?>

    <form class="filter-bar filter-bar--stack" action="<?= h(galleryAlbumPublicPath($album)) ?>" method="get" role="search" aria-labelledby="gallery-album-search-title">
      <?php if (($album['slug'] ?? '') === ''): ?>
        <input type="hidden" name="id" value="<?= (int)$album['id'] ?>">
      <?php endif; ?>
      <?php if (($galleryContext['galerie_q'] ?? '') !== ''): ?>
        <input type="hidden" name="galerie_q" value="<?= h($galleryContext['galerie_q']) ?>">
      <?php endif; ?>
      <?php if (isset($galleryContext['galerie_strana'])): ?>
        <input type="hidden" name="galerie_strana" value="<?= (int)$galleryContext['galerie_strana'] ?>">
      <?php endif; ?>
      <fieldset class="filter-bar__fieldset">
        <legend id="gallery-album-search-title" class="filter-bar__legend">Hledat v albu</legend>

        <div class="filter-grid">
          <div class="form-group">
            <label for="gallery-album-search-q">Hledat v podalbech a fotografiích</label>
            <input
              id="gallery-album-search-q"
              class="form-control"
              type="search"
              name="q"
              value="<?= h($searchQuery) ?>"
              placeholder="Název podalba, titulek nebo název souboru"
            >
          </div>
        </div>

        <div class="button-row button-row--start">
          <button class="button-primary" type="submit">Použít filtr</button>
          <?php if ($hasActiveFilters): ?>
            <a class="button-secondary" href="<?= h($clearUrl) ?>">Zrušit filtr</a>
          <?php endif; ?>
        </div>
      </fieldset>
    </form>

    <?php if ($filterSummary !== []): ?>
      <p class="meta-row meta-row--tight">
        <strong>Aktivní filtry:</strong>
        <span><?= h(implode(', ', $filterSummary)) ?></span>
      </p>
    <?php endif; ?>

    <?php if ($resultCountLabel !== ''): ?>
      <p class="meta-row meta-row--tight">
        <span><?= h($resultCountLabel) ?></span>
      </p>
    <?php endif; ?>
  </section>

  <?php if (!empty($subAlbums)): ?>
    <section class="surface" aria-labelledby="gallery-subalbums-title">
      <div class="section-heading">
        <div>
          <h2 id="gallery-subalbums-title" class="section-title">Další alba</h2>
        </div>
      </div>

      <div class="gallery-grid">
        <?php foreach ($subAlbums as $subAlbum): ?>
          <?php $subAlbumTitleId = 'gallery-subalbum-title-' . (int)$subAlbum['id']; ?>
          <article class="card gallery-card" aria-labelledby="<?= h($subAlbumTitleId) ?>">
            <a class="gallery-card__link" href="<?= h((string)$subAlbum['public_path']) ?>">
              <?php if ($subAlbum['cover_url'] !== ''): ?>
                <img class="gallery-card__image" src="<?= h((string)$subAlbum['cover_url']) ?>" alt="">
              <?php else: ?>
                <div class="gallery-card__placeholder" aria-hidden="true">Bez náhledu</div>
              <?php endif; ?>
              <div class="card__body">
                <h3 id="<?= h($subAlbumTitleId) ?>" class="card__title"><?= h((string)$subAlbum['name']) ?></h3>
                <p class="meta-row meta-row--tight">
                  <span><?= h((string)$subAlbum['photo_count_label']) ?></span>
                  <?php if ((int)$subAlbum['sub_count'] > 0): ?>
                    <span><?= h((string)$subAlbum['sub_count_label']) ?></span>
                  <?php endif; ?>
                </p>
                <?php if (!empty($subAlbum['description'])): ?>
                  <p><?= h((string)$subAlbum['description']) ?></p>
                <?php endif; ?>
              </div>
            </a>
          </article>
        <?php endforeach; ?>
      </div>
    </section>
  <?php endif; ?>

  <?php if (!empty($photos)): ?>
    <section class="surface" aria-labelledby="gallery-photos-title">
      <div class="section-heading">
        <div>
          <h2 id="gallery-photos-title" class="section-title">Fotografie</h2>
        </div>
      </div>

      <div class="gallery-grid gallery-grid--photos">
        <?php foreach ($photos as $photoIndex => $photo): ?>
          <?php $photoCaptionId = 'gallery-photo-caption-' . (int)($photo['id'] ?? $photoIndex); ?>
          <figure class="card gallery-photo-card" aria-labelledby="<?= h($photoCaptionId) ?>">
            <a class="gallery-card__link" href="<?= h((string)$photo['public_path']) ?>">
              <?php if ($photo['label'] !== $photo['alt_text_resolved']): ?>
                <span class="sr-only"><?= h((string)$photo['label']) ?>: </span>
              <?php endif; ?>
              <img class="gallery-card__image" src="<?= h((string)$photo['thumb_url']) ?>" alt="<?= h((string)$photo['alt_text_resolved']) ?>">
            </a>
            <?php if ($photo['caption_text'] !== ''): ?>
              <figcaption id="<?= h($photoCaptionId) ?>" class="gallery-photo-card__caption"><?= h((string)$photo['caption_text']) ?></figcaption>
            <?php else: ?>
              <figcaption id="<?= h($photoCaptionId) ?>" class="sr-only"><?= h((string)$photo['label']) ?></figcaption>
            <?php endif; ?>
          </figure>
        <?php endforeach; ?>
      </div>

      <?php if ($pagerHtml !== ''): ?>
        <div class="listing-shell__pager">
          <?= $pagerHtml ?>
        </div>
      <?php endif; ?>
    </section>
  <?php endif; ?>

  <?php if (empty($subAlbums) && empty($photos)): ?>
    <section class="surface" aria-labelledby="gallery-empty-title">
      <h2 id="gallery-empty-title" class="sr-only"><?= $hasActiveFilters ? 'Hledání bez výsledků' : 'Prázdné album' ?></h2>
      <p class="empty-state"><?= h($hasActiveFilters ? 'Pro zadaný filtr se v tomto albu nic nenašlo.' : 'Toto album je zatím prázdné.') ?></p>
    </section>
  <?php endif; ?>
</div>
