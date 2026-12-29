<?php
$cardTitle = (string)$cardPhoto['label'];
$cardAlt = (string)$cardPhoto['alt_text_resolved'];
$cardCaption = (string)$cardPhoto['caption_text'];
$cardPreview = (string)$cardPhoto['thumb_url'];
?>
<figure class="card gallery-photo-card" aria-labelledby="<?= h($cardCaptionId) ?>">
  <?php if ($cardPreview !== ''): ?>
    <a class="gallery-card__link" href="<?= h((string)$cardPhoto['public_path']) ?>">
      <?php if ($cardTitle !== $cardAlt): ?>
        <span class="sr-only"><?= h($cardTitle) ?>: </span>
      <?php endif; ?>
      <img class="gallery-card__image" src="<?= h($cardPreview) ?>" alt="<?= h($cardAlt) ?>">
    </a>
  <?php else: ?>
    <div class="card__body">
      <a href="<?= h((string)$cardPhoto['public_path']) ?>">Detail: <?= h($cardTitle) ?></a>
      <p>Fotografie není dostupná.</p>
      <?php if ($cardAlt !== $cardTitle && $cardAlt !== $cardCaption): ?>
        <p><?= h($cardAlt) ?></p>
      <?php endif; ?>
    </div>
  <?php endif; ?>
  <?php if ($cardCaption !== '' && ($cardPreview !== '' || $cardCaption !== $cardTitle)): ?>
    <figcaption id="<?= h($cardCaptionId) ?>" class="gallery-photo-card__caption"><?= h($cardCaption) ?></figcaption>
  <?php else: ?>
    <figcaption id="<?= h($cardCaptionId) ?>" class="sr-only"><?= h($cardTitle) ?></figcaption>
  <?php endif; ?>
</figure>
