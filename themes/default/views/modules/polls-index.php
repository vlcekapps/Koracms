<?php
$isEmbedded = !empty($isEmbedded);
$q = trim((string)($q ?? ''));
$searchValue = $searchValue ?? $q;
$searchError = $searchError ?? '';
$selectedOptionIds = $selectedOptionIds ?? [];
$pollContext = $pollContext ?? ($isEmbedded ? ['embed' => '1'] : []);
?>
<div class="<?= $isEmbedded ? 'listing-shell listing-shell--embed' : 'listing-shell' ?>">
  <?php if ($poll !== null): ?>
    <?php
      $multipleMode = pollAllowsMultipleChoices($poll);
      $maxChoices = pollConfiguredMaxChoices($poll, count($options));
      $resultDenominator = $multipleMode ? (int)($voterCount ?? 0) : (int)($totalVotes ?? 0);
      $resultsVisible = !empty($resultsVisible);
      $description = trim((string)($poll['description'] ?? ''));
      ?>
    <section class="surface<?= $isEmbedded ? ' surface--embed' : '' ?>" aria-labelledby="poll-title">
      <div class="section-heading">
        <div>
          <p class="section-kicker">Anketa</p>
          <h1 id="poll-title" class="section-title <?= $isEmbedded ? 'section-title--compact' : 'section-title--hero' ?>"><?= h((string)$poll['question']) ?></h1>
        </div>
      </div>

      <?php $pollFeedbackIdSuffix = (int)($poll['id'] ?? 0); ?>
      <?php if ($voted): ?>
        <div class="status-message status-message--success" role="status" aria-atomic="true" aria-labelledby="poll-vote-success-message-<?= $pollFeedbackIdSuffix ?>">
          <p id="poll-vote-success-message-<?= $pollFeedbackIdSuffix ?>">Váš hlas byl zaznamenán. Děkujeme!</p>
        </div>
      <?php endif; ?>

      <?php if ($voteErrorMessage !== ''): ?>
        <div class="status-message status-message--error" role="alert" aria-atomic="true" aria-labelledby="poll-vote-error-message-<?= $pollFeedbackIdSuffix ?>">
          <p id="poll-vote-error-message-<?= $pollFeedbackIdSuffix ?>"><?= h($voteErrorMessage) ?></p>
        </div>
        <?php if ($showForm && !empty($choiceError)): ?>
          <a href="#poll-options">Opravit výběr</a>
        <?php endif; ?>
      <?php endif; ?>

      <?php if ($description !== ''): ?>
        <p class="section-subtitle"><?= nl2br(h($description), false) ?></p>
      <?php endif; ?>

      <?php if ($showForm): ?>
        <p id="poll-vote-policy" class="poll-note">
          Z jedné IP adresy lze hlasovat jen jednou. Hlas nelze změnit.
          <?= match ($poll['results_visibility'] ?? 'after_vote') {
              'hidden' => 'Výsledky nejsou veřejné.',
              'closed' => 'Výsledky budou dostupné po uzavření ankety.',
              'always' => 'Výsledky jsou veřejné i před hlasováním.',
              default => 'Výsledky uvidíte po hlasování nebo po uzavření ankety.',
          } ?>
        </p>
        <?php if ($resultsVisible): ?>
          <a href="#poll-results-title">Přejít na výsledky</a>
        <?php endif; ?>
        <form method="post" action="<?= h(pollPublicPath($poll, $pollContext)) ?>" class="form-stack poll-vote-form" aria-labelledby="poll-title" aria-describedby="poll-vote-policy" novalidate>
          <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
          <input type="hidden" name="ballot_review" value="<?= h(pollBallotReview($poll, $options)) ?>">
          <?= honeypotField() ?>

          <fieldset id="poll-options" tabindex="-1" class="form-fieldset"<?= $voteErrorMessage !== '' ? ' aria-describedby="poll-vote-error-message-' . $pollFeedbackIdSuffix . '"' : '' ?>>
            <legend><?= $multipleMode && $maxChoices > 1 ? 'Vyberte jednu nebo více možností' : 'Vyberte jednu možnost' ?></legend>
            <?php if ($multipleMode): ?>
              <p id="poll-choice-limit" class="field-help">Můžete vybrat nejvýše <?= (int)$maxChoices ?> <?= $maxChoices === 1 ? 'možnost' : ($maxChoices <= 4 ? 'možnosti' : 'možností') ?>.</p>
            <?php endif; ?>

            <div class="stack-list">
              <?php foreach ($options as $index => $option): ?>
                <label class="choice-card" for="poll-option-<?= (int)$option['id'] ?>">
                  <input
                    type="<?= $multipleMode ? 'checkbox' : 'radio' ?>"
                    id="poll-option-<?= (int)$option['id'] ?>"
                    name="<?= $multipleMode ? 'option_ids[]' : 'option_id' ?>"
                    value="<?= (int)$option['id'] ?>"
                    <?= in_array((int)$option['id'], $selectedOptionIds, true) ? ' checked' : '' ?>
                    <?= !$multipleMode && $index === 0 ? ' aria-required="true"' : '' ?>
                    <?= $multipleMode ? '' : ' required' ?>
                    <?php if (!empty($choiceError) && $voteErrorMessage !== ''): ?>
                      aria-invalid="true" aria-describedby="<?= $multipleMode ? 'poll-choice-limit ' : '' ?>poll-vote-error-message-<?= $pollFeedbackIdSuffix ?>"
                    <?php elseif ($multipleMode): ?>
                      aria-describedby="poll-choice-limit"
                    <?php endif; ?>
                  >
                  <span><?= h((string)$option['option_text']) ?></span>
                </label>
              <?php endforeach; ?>
            </div>

            <div class="button-row button-row--start">
              <button type="submit" name="vote" value="1" class="button-primary">Hlasovat</button>
            </div>
          </fieldset>
        </form>
      <?php endif; ?>

      <?php if ($resultsVisible): ?>
        <section aria-labelledby="poll-results-title">
          <h2 id="poll-results-title" tabindex="-1" class="section-title section-title--compact">Výsledky</h2>
          <?php if ($resultDenominator === 0): ?>
            <p class="poll-note"><?= $isActive ? 'Zatím nikdo nehlasoval.' : 'V této anketě nikdo nehlasoval.' ?></p>
          <?php elseif ($multipleMode): ?>
            <p class="poll-note">Procenta udávají podíl hlasujících, kteří vybrali danou odpověď. Součet může být vyšší než 100 %.</p>
          <?php endif; ?>

          <div class="poll-results" role="list" aria-labelledby="poll-results-title">
            <?php foreach ($options as $option): ?>
              <?php
                $percentage = pollResultPercentage((int)$option['vote_count'], $resultDenominator);
                $optionLabelId = 'poll-result-option-' . (int)$option['id'];
                $optionValueId = 'poll-result-value-' . (int)$option['id'];
                ?>
              <div class="poll-result" role="listitem">
                <div class="poll-result__header">
                  <span id="<?= h($optionLabelId) ?>"><?= h((string)$option['option_text']) ?></span>
                  <span id="<?= h($optionValueId) ?>"><?= str_replace('.', ',', (string)$percentage) ?>&nbsp;% (<?= h(pollVoteSelectionLabel((int)$option['vote_count'], $multipleMode)) ?>)</span>
                </div>
                <progress
                  class="poll-result__track"
                  value="<?= h((string)$percentage) ?>"
                  max="100"
                  aria-labelledby="<?= h($optionLabelId . ' ' . $optionValueId) ?>"
                ><?= $percentage ?> %</progress>
              </div>
            <?php endforeach; ?>
          </div>

          <?php if ($multipleMode): ?>
            <p><strong>Hlasujících: <?= (int)$voterCount ?>. Vybraných odpovědí: <?= (int)$totalVotes ?>.</strong></p>
          <?php else: ?>
            <p><strong>Celkem hlasů: <?= (int)$totalVotes ?></strong></p>
          <?php endif; ?>

        </section>
      <?php elseif (!$showForm): ?>
        <section aria-labelledby="poll-results-hidden-title">
          <h2 id="poll-results-hidden-title" class="section-title section-title--compact"><?= ($poll['results_visibility'] ?? '') === 'closed' ? 'Výsledky budou dostupné po uzavření ankety' : 'Výsledky nejsou veřejné' ?></h2>
        </section>
      <?php endif; ?>

      <?php if (!$isActive): ?>
        <p class="poll-note">Tato anketa je uzavřena.</p>
      <?php elseif ($hasVoted && !$voted && $voteErrorMessage === ''): ?>
        <p class="poll-note">Z této IP adresy už bylo hlasováno.</p>
      <?php endif; ?>

      <?php if (!$isEmbedded): ?>
        <div class="article-actions">
          <a class="button-secondary" href="<?= h(appendUrlQuery(BASE_URL . '/polls/index.php', $pollContext)) ?>"><span aria-hidden="true">←</span> <?= !empty($archiv) ? 'Zpět do archivu anket' : 'Zpět na přehled anket' ?></a>
        </div>
      <?php endif; ?>
    </section>
  <?php else: ?>
    <?php
      $activeUrl = appendUrlQuery(BASE_URL . '/polls/index.php', array_filter([
          'q' => $q !== '' ? $q : null,
      ], static fn ($value): bool => $value !== null));
      $archiveUrl = appendUrlQuery(BASE_URL . '/polls/index.php', array_filter([
          'archiv' => '1',
          'q' => $q !== '' ? $q : null,
      ], static fn ($value): bool => $value !== null));
      $clearUrl = $archiv ? BASE_URL . '/polls/index.php?archiv=1' : BASE_URL . '/polls/index.php';
      $pagerBaseUrl = BASE_URL . '/polls/index.php?';
      $pagerParams = array_filter([
          'archiv' => $archiv ? '1' : null,
          'q' => $q !== '' ? $q : null,
      ], static fn ($value): bool => $value !== null);
      if ($pagerParams !== []) {
          $pagerBaseUrl .= http_build_query($pagerParams) . '&';
      }
      ?>
    <section class="surface" aria-labelledby="polls-title">
      <div class="section-heading">
        <div>
          <p class="section-kicker">Zapojte se</p>
          <h1 id="polls-title" class="section-title section-title--hero"><?= $archiv ? 'Archiv anket' : 'Ankety' ?></h1>
        </div>
      </div>

      <h2 id="polls-filter-heading" class="sr-only">Filtr anket</h2>
      <nav aria-labelledby="polls-filter-heading">
        <ul class="chip-list">
          <?php if ($archiv): ?>
            <li><a class="chip-link" href="<?= h($activeUrl) ?>">Aktivní ankety</a></li>
            <li><span class="chip-link" aria-current="page">Archiv</span></li>
          <?php else: ?>
            <li><span class="chip-link" aria-current="page">Aktivní ankety</span></li>
            <li><a class="chip-link" href="<?= h($archiveUrl) ?>">Archiv</a></li>
          <?php endif; ?>
        </ul>
      </nav>

      <h2 id="poll-search-heading" class="sr-only">Hledání v anketách</h2>
      <form method="get" class="listing-filters" role="search" aria-labelledby="poll-search-heading">
        <?php if ($archiv): ?>
          <input type="hidden" name="archiv" value="1">
        <?php endif; ?>
        <fieldset class="form-fieldset button-row button-row--start button-row--filters">
          <legend class="sr-only"><?= $archiv ? 'Hledání v archivu anket' : 'Hledání v aktivních anketách' ?></legend>
          <div>
            <label for="poll-search">Hledat v anketách</label>
            <input type="search" id="poll-search" name="q" maxlength="200" value="<?= h($searchValue) ?>" placeholder="Otázka nebo popis"<?= $searchError !== '' ? ' aria-invalid="true" autofocus aria-describedby="poll-search-error"' : '' ?>>
            <?php if ($searchError !== ''): ?>
              <p class="field-error" id="poll-search-error"><?= h($searchError) ?></p>
            <?php endif; ?>
          </div>
          <button type="submit" class="button-secondary">Hledat</button>
          <?php if ($q !== '' || $searchError !== ''): ?>
            <a class="button-secondary" href="<?= h($clearUrl) ?>">Zrušit hledání</a>
          <?php endif; ?>
        </fieldset>
      </form>

      <?php if ($searchError === '' && empty($polls)): ?>
        <p class="empty-state">
          <?php if ($q !== ''): ?>
            Pro zvolený dotaz jsme nenašli žádné ankety.
          <?php elseif ($archiv): ?>
            Žádné uzavřené ankety.
          <?php else: ?>
            Žádné aktivní ankety.
          <?php endif; ?>
        </p>
      <?php elseif (!empty($polls)): ?>
        <p>Počet anket: <?= (int)($resultCount ?? count($polls)) ?>. Strana <?= (int)$page ?> z <?= (int)$totalPages ?>.</p>
        <div class="stack-list">
          <?php foreach ($polls as $listPoll): ?>
            <?php
              $pollTitleId = 'poll-card-title-' . (int)$listPoll['id'];
              $detailUrl = appendUrlQuery((string)$listPoll['public_path'], $pollContext);
              ?>
            <article class="card poll-card" aria-labelledby="<?= h($pollTitleId) ?>">
              <div class="card__body">
                <h2 id="<?= h($pollTitleId) ?>" class="card__title">
                  <a href="<?= h($detailUrl) ?>"><?= h((string)$listPoll['question']) ?></a>
                </h2>

                <p class="meta-row meta-row--tight">
                  <span><?= h((string)($listPoll['state_label'] ?? 'Anketa')) ?></span>
                  <?php if (!empty($listPoll['results_visible'])): ?>
                    <span>Hlasujících: <?= (int)$listPoll['voter_count'] ?></span>
                  <?php endif; ?>
                  <span><?= h((string)($listPoll['vote_mode_label'] ?? 'Jedna možnost')) ?></span>
                  <span>Vytvořeno: <time datetime="<?= h(str_replace(' ', 'T', (string)$listPoll['created_at'])) ?>"><?= formatCzechDate((string)$listPoll['created_at']) ?></time></span>
                  <?php if (!empty($listPoll['end_date'])): ?>
                    <span>Konec: <?= formatCzechDate((string)$listPoll['end_date']) ?></span>
                  <?php endif; ?>
                </p>

                <?php if (($listPoll['excerpt'] ?? '') !== ''): ?>
                  <p><?= h((string)$listPoll['excerpt']) ?></p>
                <?php endif; ?>

                <div class="button-row button-row--start">
                  <?php
                    $canVote = empty($listPoll['has_voted']) && !$archiv && ($listPoll['state'] ?? '') === 'active';
              $actionLabel = $canVote ? 'Hlasovat' : (!empty($listPoll['results_visible']) ? 'Zobrazit výsledky' : 'Detail ankety');
              ?>
                  <a class="button-secondary" href="<?= h($detailUrl) ?>"><?= h($actionLabel) ?><span class="sr-only">: <?= h((string)$listPoll['question']) ?></span></a>
                </div>
              </div>
            </article>
          <?php endforeach; ?>
        </div>

        <?= renderPager($page, $totalPages, $pagerBaseUrl, 'Stránkování anket') ?>
      <?php endif; ?>
    </section>
  <?php endif; ?>
</div>
