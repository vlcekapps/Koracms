<?php
$hasTranscript = $episode['transcript_plain'] !== '';
$episodeHeroImageUrl = (string)($episode['display_image_url'] ?? '');
$episodeHeroAlt = (string)($episode['image_url'] ?? '') !== ''
    ? (string)$episode['title']
    : (string)$show['title'];
?>
<div class="listing-shell">
  <section class="surface surface--accent" aria-labelledby="podcast-episode-title">
    <h2 id="podcast-episode-breadcrumb-heading" class="sr-only">Drobečková navigace</h2>
    <nav aria-labelledby="podcast-episode-breadcrumb-heading">
      <ol class="breadcrumb-list">
        <li><a href="<?= h($indexUrl ?? BASE_URL . '/podcast/index.php') ?>">Podcasty</a></li>
        <li><a href="<?= h($showBackUrl ?? (string)$show['public_path']) ?>"><?= h((string)$show['title']) ?></a></li>
        <li aria-current="page"><?= h((string)$episode['title']) ?></li>
      </ol>
    </nav>

    <div class="podcast-hero">
      <?php if ($episodeHeroImageUrl !== ''): ?>
        <div class="podcast-cover podcast-cover--large">
          <img src="<?= h($episodeHeroImageUrl) ?>" alt="<?= h($episodeHeroAlt) ?>" loading="lazy">
        </div>
      <?php endif; ?>

      <div class="podcast-hero__copy">
        <h1 id="podcast-episode-title" class="section-title section-title--hero"><?= h((string)$episode['title']) ?></h1>
        <p class="meta-row">
          <a href="<?= h($showBackUrl ?? (string)$show['public_path']) ?>"><?= h((string)$show['title']) ?></a>
          <?php if ((int)$episode['season_num'] > 0): ?>
            <span>Sezóna <?= (int)$episode['season_num'] ?></span>
          <?php endif; ?>
          <?php if (!empty($episode['episode_num'])): ?>
            <span>Epizoda <?= (int)$episode['episode_num'] ?></span>
          <?php endif; ?>
          <?php if ((string)$episode['display_date'] !== ''): ?>
            <time datetime="<?= h(str_replace(' ', 'T', (string)$episode['display_date'])) ?>">
              <?= h(formatCzechDate((string)$episode['display_date'])) ?>
            </time>
          <?php endif; ?>
          <?php if ((string)$episode['duration'] !== ''): ?>
            <span><?= h((string)$episode['duration']) ?></span>
          <?php endif; ?>
        </p>

        <?php if ((string)$episode['audio_src'] !== ''): ?>
          <p id="podcast-episode-player-label" class="sr-only">Přehrávač epizody <?= h((string)$episode['title']) ?></p>
          <audio id="podcast-episode-player" controls preload="metadata" class="audio-player" aria-labelledby="podcast-episode-player-label">
            <source src="<?= h((string)$episode['audio_src']) ?>">
            Váš prohlížeč nepodporuje přehrávání audia.
          </audio>
          <p><a href="<?= h((string)$episode['audio_src']) ?>">Stáhnout nebo otevřít audio<span class="sr-only">: <?= h((string)$episode['title']) ?></span></a></p>
        <?php elseif (!empty($episode['audio_unavailable'])): ?>
          <p>Nahrávka teď není dostupná. Zkuste to prosím později.</p>
        <?php else: ?>
          <p>Nahrávka teď není dostupná.</p>
        <?php endif; ?>
        <?php if (!$hasTranscript): ?>
          <p>Přepis této epizody není k dispozici.</p>
        <?php endif; ?>

        <div class="button-row button-row--start">
          <a class="button-secondary" href="<?= h($showBackUrl ?? (string)$show['public_path']) ?>"><span aria-hidden="true">&larr;</span> Zpět na pořad</a>
          <?php if ($hasTranscript): ?>
            <a class="button-secondary" href="#podcast-episode-transcript">Přejít na přepis</a>
          <?php endif; ?>
          <a class="button-secondary" href="<?= h($feedUrl) ?>">RSS feed<span class="sr-only">: <?= h((string)$show['title']) ?></span></a>
          <?php if (!empty($show['website_url'])): ?>
            <a class="button-secondary" href="<?= h((string)$show['website_url']) ?>" target="_blank" rel="noopener noreferrer">Web pořadu<?= newWindowLinkSrOnlySuffix() ?></a>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </section>

  <section class="surface" aria-labelledby="podcast-episode-detail">
    <div class="section-heading">
      <div>
        <h2 id="podcast-episode-detail" class="section-title">Popis epizody</h2>
      </div>
    </div>

    <?php if (trim((string)$episode['description']) !== ''): ?>
      <div class="prose episode-detail__content"><?= renderContent((string)$episode['description']) ?></div>
    <?php else: ?>
      <p class="empty-state">Tato epizoda zatím nemá doplněný podrobný popis.</p>
    <?php endif; ?>
  </section>

  <?php if (!empty($chapters)): ?>
    <section class="surface" aria-labelledby="podcast-episode-chapters">
      <div class="section-heading">
        <div>
          <h2 id="podcast-episode-chapters" class="section-title">Kapitoly epizody</h2>
        </div>
      </div>
      <ol class="listing-list">
        <?php foreach ($chapters as $chapter): ?>
          <?php $chapterUrl = normalizePodcastChapterUrl((string)($chapter['url'] ?? '')); ?>
          <li>
            <strong><?= h(podcastChapterTimeLabel($chapter['start_time_seconds'])) ?> – <?= h((string)$chapter['title']) ?></strong>
            <?php if ($chapterUrl !== ''): ?>
              <a href="<?= h($chapterUrl) ?>" target="_blank" rel="noopener noreferrer">Související odkaz<span class="sr-only">: <?= h((string)$chapter['title']) ?></span><?= newWindowLinkSrOnlySuffix() ?></a>
            <?php endif; ?>
          </li>
        <?php endforeach; ?>
      </ol>
    </section>
  <?php endif; ?>

  <?php if (!empty($people)): ?>
    <section class="surface" aria-labelledby="podcast-episode-people">
      <div class="section-heading">
        <div><h2 id="podcast-episode-people" class="section-title">Hosté a tvůrci epizody</h2></div>
      </div>
      <ul class="listing-list">
        <?php foreach ($people as $person): ?>
          <?php
          $personImage = normalizePodcastPersonUrl((string)($person['image_url'] ?? ''));
            $personProfile = normalizePodcastPersonUrl((string)($person['profile_url'] ?? ''));
            ?>
          <li>
            <?php if ($personImage !== ''): ?>
              <img src="<?= h($personImage) ?>" alt="" loading="lazy" class="avatar avatar--small">
            <?php endif; ?>
            <strong><?= h((string)$person['name']) ?></strong>
            <span><?= h(podcastPersonRoleLabel((string)$person['role_key'])) ?></span>
            <?php if ($personProfile !== ''): ?>
              <a href="<?= h($personProfile) ?>" target="_blank" rel="noopener noreferrer">Veřejný profil<span class="sr-only">: <?= h((string)$person['name']) ?></span><?= newWindowLinkSrOnlySuffix() ?></a>
            <?php endif; ?>
          </li>
        <?php endforeach; ?>
      </ul>
    </section>
  <?php endif; ?>

  <?php if ($hasTranscript): ?>
    <section class="surface" aria-labelledby="podcast-episode-transcript">
      <div class="section-heading">
        <div>
          <h2 id="podcast-episode-transcript" tabindex="-1" class="section-title">Přepis epizody</h2>
        </div>
      </div>

      <div class="prose episode-detail__content"><?= renderContent((string)$episode['transcript']) ?></div>
    </section>
  <?php endif; ?>

  <?php if (!empty($previousEpisode) || !empty($nextEpisode)): ?>
    <nav class="surface" aria-labelledby="podcast-episode-navigation-title">
      <div class="section-heading">
        <div><h2 id="podcast-episode-navigation-title" class="section-title">Další poslech</h2></div>
      </div>
      <div class="button-row button-row--start">
        <?php if (!empty($previousEpisode)): ?>
          <a class="button-secondary" href="<?= h((string)$previousEpisode['public_path']) ?>"><span aria-hidden="true">&larr;</span> Předchozí: <?= h((string)$previousEpisode['title']) ?></a>
        <?php endif; ?>
        <?php if (!empty($nextEpisode)): ?>
          <a class="button-secondary" href="<?= h((string)$nextEpisode['public_path']) ?>">Další: <?= h((string)$nextEpisode['title']) ?> <span aria-hidden="true">&rarr;</span></a>
        <?php endif; ?>
      </div>
    </nav>
  <?php endif; ?>
</div>
