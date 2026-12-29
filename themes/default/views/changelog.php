<?php
$versions = $changelogVersions ?? [];
$recent = array_slice($versions, 0, 4);
$older = array_slice($versions, 4);
?>
<article class="surface article-shell changelog-page" aria-labelledby="changelog-title">
  <p class="section-kicker">Kora CMS</p>
  <h1 id="changelog-title" class="section-title section-title--hero">Changelog</h1>
  <p class="section-lead">
    Změny v Kora CMS od nejnovějších po nejstarší.
    <?php if (in_array('Unreleased', array_column($versions, 'label'), true)): ?>
      Připravované změny najdete v části <span lang="en">Unreleased</span>.
    <?php endif; ?>
  </p>
  <?php if ($versions !== []): ?>
    <nav aria-labelledby="changelog-versions">
      <h2 id="changelog-versions" class="section-title" tabindex="-1">Přehled verzí</h2>
      <a class="skip-link" href="#changelog-content">Přeskočit přehled verzí</a>
      <ul class="chip-list">
        <?php foreach ($recent as $version): ?>
          <li><a class="chip-link" href="#<?= h($version['id']) ?>"><?= h($version['label']) ?></a></li>
        <?php endforeach; ?>
      </ul>
      <?php if ($older !== []): ?>
        <details>
          <summary>Starší verze (<?= count($older) ?>)</summary>
          <ul class="chip-list">
            <?php foreach ($older as $version): ?>
              <li><a class="chip-link" href="#<?= h($version['id']) ?>"><?= h($version['label']) ?></a></li>
            <?php endforeach; ?>
          </ul>
        </details>
      <?php endif; ?>
    </nav>
  <?php endif; ?>
  <div class="article-shell__content">
    <div id="changelog-content" class="prose changelog-page__content" tabindex="-1">
      <?= $changelogIntroHtml ?? $changelogHtml ?? '' ?>
      <?php foreach ($versions as $version): ?>
        <h2 id="<?= h($version['id']) ?>" tabindex="-1"><?= $version['headingHtml'] ?></h2>
        <?php if (trim($version['bodyHtml']) === ''): ?>
          <p>Pro tuto verzi nejsou uvedeny žádné změny.</p>
        <?php else: ?>
          <?= str_replace('<ul>', '<ul class="timeline-list">', $version['bodyHtml']) ?>
        <?php endif; ?>
        <p><a href="#changelog-versions">Zpět na přehled verzí</a></p>
      <?php endforeach; ?>
    </div>
  </div>
</article>
