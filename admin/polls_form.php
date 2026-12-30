<?php
require_once __DIR__ . '/layout.php';
requireCapability('content_manage_shared', 'Přístup odepřen. Pro správu anket nemáte potřebné oprávnění.');

requireModuleEnabled('polls');
requireHttpMethods(['GET', 'HEAD']);
$pdo = db_connect();
$id = inputInt('get', 'id');
$backUrl = internalRedirectTarget(is_string($_GET['redirect'] ?? null) ? trim($_GET['redirect']) : '', BASE_URL . '/admin/polls.php');
$poll = null;
$options = [];

if (isset($_GET['id']) && $id === null) {
    header('Location: ' . $backUrl);
    exit;
}
if ($id !== null) {
    $stmt = $pdo->prepare("SELECT * FROM cms_polls WHERE id = ? AND deleted_at IS NULL");
    $stmt->execute([$id]);
    $poll = $stmt->fetch() ?: null;
    if (!$poll) {
        $_SESSION['admin_content_error'] = 'Anketa už není dostupná. Ověřte, zda není v Koši.';
        header('Location: ' . $backUrl);
        exit;
    }

    $options = pollCountedOptions($pdo, $id);
}

$pollReview = $poll ? pollEditorReview($poll, $options) : '';
$selectionCount = (int)array_sum(array_column($options, 'vote_count'));
$voterCount = (int)($options[0]['voter_count'] ?? 0);
$locked = $selectionCount > 0;
$savedOptions = $options;
$err = is_string($_GET['err'] ?? null) ? trim($_GET['err']) : '';
$poll = $poll ?: [
    'question' => '',
    'slug' => '',
    'description' => '',
    'vote_mode' => 'single',
    'max_choices' => null,
    'results_visibility' => 'after_vote',
    'status' => 'active',
    'start_date' => null,
    'end_date' => null,
    'meta_title' => '',
    'meta_description' => '',
];
$poll = hydratePollPresentation($poll);
$savedPoll = $poll;
$flashValues = adminEditorFormFlashTake('poll', $id);
$flash = $_SESSION['cms_poll_options_flash'][$id ?? 'new'] ?? null;
unset($_SESSION['cms_poll_options_flash'][$id ?? 'new']);
$flashOptions = $flash['options'] ?? null;
if ($id !== null && $flashValues !== [] && ($flash['review'] ?? null) !== $pollReview) {
    $flashOptions = null;
    $flashValues = [];
    $err = 'changed';
}
if ($locked) {
    unset($flashValues['question'], $flashValues['vote_mode'], $flashValues['max_choices']);
    $flashOptions = null;
}
foreach (['status' => ['active', 'closed'], 'results_visibility' => array_keys(pollResultsVisibilityOptions()),
    'vote_mode' => array_keys(pollVoteModeOptions())] as $setting => $permitted) {
    if (isset($flashValues[$setting]) && !in_array($flashValues[$setting], $permitted, true)) {
        unset($flashValues[$setting]);
    }
}
$dateFields = [];
foreach (['start', 'end'] as $datePrefix) {
    $savedTimestamp = !empty($poll[$datePrefix . '_date']) ? strtotime((string)$poll[$datePrefix . '_date']) : false;
    $dateFields[$datePrefix . '_date'] = $savedTimestamp !== false ? date('Y-m-d', $savedTimestamp) : '';
    $dateFields[$datePrefix . '_time'] = $savedTimestamp !== false ? date('H:i', $savedTimestamp) : '';
}
if ($flashValues !== []) {
    $poll = array_replace($poll, $flashValues);
    $dateFields = array_replace($dateFields, array_intersect_key($flashValues, $dateFields));
}
if (is_array($flashOptions)) {
    $options = $flashOptions;
}
while (count($options) < 2 && !$locked) {
    $options[] = ['id' => 0, 'option_text' => ''];
}

$pollTimingErrorMessage = 'Začátek a konec ankety musí být platné datum a čas. Vyplňte datum a čas v příslušných polích, nebo časové omezení nechte prázdné.';
$pollRangeErrorMessage = 'Konec ankety musí být později než začátek. Upravte datum nebo čas začátku či konce.';
$formError = match ($err) {
    'required' => 'Anketu nejde uložit bez otázky a alespoň dvou možností odpovědi. U zvýrazněných polí je konkrétní nápověda.',
    'max_options' => 'Anketa má příliš mnoho možností odpovědi. U sekce Možnosti odpovědi je konkrétní nápověda.',
    'invalid_options' => 'Možnosti odpovědi obsahují neplatné nebo opakované identifikátory. Anketa nebyla změněna.',
    'max_choices' => 'Limit vícevýběrové ankety není použitelný. U pole Maximální počet vybraných možností je konkrétní nápověda.',
    'has_votes' => 'Anketa už má hlasy. Otázku, možnosti ani pravidla výběru nelze měnit. Zkontrolujte ostatní změny a uložte je znovu.',
    'changed' => 'Anketa se mezitím změnila. Starší návrh nebyl uložen. Zkontrolujte aktuální údaje a změny zadejte znovu.',
    'incomplete' => 'Formulář nepřišel celý nebo obsahoval neplatné údaje. Zkontrolujte pole a odešlete jej znovu.',
    'few_options' => 'Doplňte alespoň dvě možnosti odpovědi.',
    'no_question' => 'Doplňte otázku ankety.',
    'option_length' => 'Zkraťte dlouhou možnost odpovědi na nejvýše 500 znaků.',
    'question', 'meta_title', 'meta_description' => 'Zkraťte text v označeném poli.',
    'status', 'vote_mode', 'results_visibility' => 'Neplatné nastavení ankety. Zkontrolujte označené pole.',
    'slug' => 'Slug ankety není použitelný nebo už existuje. U pole Slug veřejné stránky je konkrétní nápověda.',
    'dates' => $pollTimingErrorMessage,
    'range' => $pollRangeErrorMessage,
    'save' => 'Anketu se nepodařilo uložit. Zkuste to prosím znovu.',
    default => '',
};
$fieldErrorMap = [
    'required' => ['question', 'options'],
    'max_options' => ['options'],
    'invalid_options' => ['options'],
    'max_choices' => ['max_choices'],
    'few_options' => ['options'],
    'option_length' => ['options'],
    'no_question' => ['question'],
    'question' => ['question'],
    'meta_title' => ['meta_title'],
    'meta_description' => ['meta_description'],
    'status' => ['status'],
    'vote_mode' => ['vote_mode'],
    'results_visibility' => ['results_visibility'],
    'slug' => ['slug'],
    'dates' => ['start_date', 'start_time', 'end_date', 'end_time'],
    'range' => ['start_date', 'start_time', 'end_date', 'end_time'],
];
$fieldErrorMessages = [
    'question' => $err === 'question' ? 'Otázka může mít nejvýše 500 znaků.' : 'Doplňte otázku tak, jak ji návštěvník uvidí na webu.',
    'slug' => 'Použijte jedinečný slug z malých písmen, číslic a pomlček, nebo upravte otázku pro automatické vytvoření.',
    'max_choices' => 'Zadejte celé číslo alespoň 2 a nejvýše tolik, kolik má anketa možností.',
    'dates' => $pollTimingErrorMessage,
    'range' => $pollRangeErrorMessage,
];
$optionsErrorMessage = match ($err) {
    'required', 'few_options' => 'Doplňte alespoň dvě neprázdné možnosti odpovědi.',
    'option_length' => 'Každá odpověď smí mít nejvýše 500 znaků.',
    'max_options' => 'Nechte nejvýše deset možností odpovědi a přebytečné řádky odeberte.',
    'invalid_options' => 'Každá existující možnost musí patřit k této anketě a být uvedena jen jednou. Uchovejte rozepsané texty a znovu otevřete editor.',
    default => '',
};

adminHeader($id ? 'Upravit anketu' : 'Nová anketa');
?>

<?php if ($id !== null): ?>
  <p><a href="revisions.php?type=poll&amp;id=<?= (int)$id ?>">Historie revizí</a></p>
<?php endif; ?>

<?php if ($formError !== ''): ?>
  <p role="alert" class="error" id="form-error" aria-atomic="true"><?= h($formError) ?></p>
<?php endif; ?>

<p class="admin-description admin-description--flush">
  Vyplňte otázku, možnosti a případné časové omezení. Pole označená <span aria-hidden="true">*</span><span class="sr-only">hvězdičkou</span> jsou povinná.
</p>

<p><a href="<?= h($backUrl) ?>"><span aria-hidden="true">←</span> Zpět na ankety</a></p>

<form method="post" action="polls_save.php" novalidate<?= $formError !== '' ? ' aria-describedby="form-error"' : '' ?>>
  <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
  <input type="hidden" name="redirect" value="<?= h($backUrl) ?>">
  <?php if ($id !== null): ?>
    <input type="hidden" name="id" value="<?= (int)$id ?>">
    <input type="hidden" name="poll_review" value="<?= h($pollReview) ?>">
  <?php endif; ?>
  <?php if ($locked): ?>
    <p id="poll-locked" class="field-help">Anketa už má hlasy. Otázka, odpovědi a pravidla výběru jsou jen pro čtení. Pro změnu těchto údajů vytvořte novou anketu. Termíny, stav, popis a viditelnost výsledků můžete dál upravit.</p>
  <?php endif; ?>

  <fieldset>
    <legend>Anketa</legend>

    <label for="question">Otázka<?php if (!$locked): ?> <span aria-hidden="true">*</span><span class="sr-only">(povinné)</span><?php endif; ?></label>
    <input
      type="text"
      id="question"
      name="question"
      maxlength="500"
      <?= $locked ? 'readonly aria-describedby="poll-locked"' : 'required ' . adminFieldAttributes('question', $err, $fieldErrorMap) ?>
      value="<?= h((string)$poll['question']) ?>"
    >
    <?php adminRenderFieldError('question', $err, $fieldErrorMap, $fieldErrorMessages['question']); ?>

    <label for="slug">Slug veřejné stránky (volitelný)</label>
    <input
      type="text"
      id="slug"
      name="slug"
      maxlength="255"
      pattern="[a-z0-9\-]+"
      <?= adminFieldAttributes('slug', $err, $fieldErrorMap, ['poll-slug-help']) ?>
      value="<?= h((string)$poll['slug']) ?>"
    >
    <small id="poll-slug-help" class="field-help">Prázdný slug se při uložení vytvoří z otázky. Používejte malá písmena, číslice a pomlčky.</small>
    <?php adminRenderFieldError('slug', $err, $fieldErrorMap, $fieldErrorMessages['slug']); ?>

    <label for="description">Popis</label>
    <textarea id="description" name="description" rows="4" aria-describedby="poll-description-help"><?= h((string)($poll['description'] ?? '')) ?></textarea>
    <small id="poll-description-help" class="field-help">Volitelné. Ve výpisu se zobrazí úryvek, na detailu celý popis. Po změně popisu musí návštěvník s otevřeným formulářem vybrat odpověď znovu.</small>

    <label for="status">Stav</label>
    <select id="status" name="status"<?= adminFieldAttributes('status', $err, $fieldErrorMap) ?>>
      <option value="active"<?= (string)$poll['status'] === 'active' ? ' selected' : '' ?>>Aktivní</option>
      <option value="closed"<?= (string)$poll['status'] === 'closed' ? ' selected' : '' ?>>Uzavřená</option>
    </select>
    <?php adminRenderFieldError('status', $err, $fieldErrorMap, 'Vyberte stav Aktivní nebo Uzavřená.'); ?>
  </fieldset>

  <fieldset class="admin-fieldset-card admin-action-row">
    <legend>Nastavení hlasování</legend>
    <?php if ($locked): ?>
      <p>Typ hlasování: <?= h(pollVoteModeOptions()[$poll['vote_mode']]) ?>.<?php if (pollAllowsMultipleChoices($poll)): ?> Maximální počet odpovědí: <?= pollConfiguredMaxChoices($poll, count($options)) ?>.<?php endif; ?></p>
      <input type="hidden" name="vote_mode" value="<?= h((string)$poll['vote_mode']) ?>">
      <input type="hidden" name="max_choices" value="<?= h((string)($poll['max_choices'] ?? '')) ?>">
    <?php else: ?>
    <small id="poll-voting-help" class="field-help field-help--flush">Stávající jednoduché ankety používejte jako jednu možnost. Vícevýběr dovolí jednomu hlasujícímu vybrat více odpovědí najednou.</small>

    <label for="vote_mode">Typ hlasování</label>
    <select id="vote_mode" name="vote_mode"<?= adminFieldAttributes('vote_mode', $err, $fieldErrorMap, ['poll-voting-help']) ?>>
      <?php foreach (pollVoteModeOptions() as $modeValue => $modeLabel): ?>
        <option value="<?= h($modeValue) ?>"<?= (string)$poll['vote_mode'] === $modeValue ? ' selected' : '' ?>><?= h($modeLabel) ?></option>
      <?php endforeach; ?>
    </select>

    <?php adminRenderFieldError('vote_mode', $err, $fieldErrorMap, 'Vyberte jednu nebo více možností.'); ?>
    <label for="max_choices">Maximální počet vybraných možností</label>
    <input
      type="number"
      id="max_choices"
      name="max_choices"
      min="2"
      max="10"
      step="1"
      value="<?= $poll['max_choices'] !== null ? h((string)$poll['max_choices']) : '' ?>"
      <?= adminFieldAttributes('max_choices', $err, $fieldErrorMap, ['poll-max-choices-help']) ?>
    >
    <small id="poll-max-choices-help" class="field-help">Použije se jen u vícevýběrové ankety. Prázdná hodnota znamená bezpečný výchozí limit 2 možnosti.</small>
    <?php adminRenderFieldError('max_choices', $err, $fieldErrorMap, $fieldErrorMessages['max_choices']); ?>

    <?php endif; ?>
    <label for="results_visibility">Viditelnost výsledků</label>
    <select id="results_visibility" name="results_visibility"<?= adminFieldAttributes('results_visibility', $err, $fieldErrorMap, ['poll-results-visibility-help']) ?>>
      <?php foreach (pollResultsVisibilityOptions() as $visibilityValue => $visibilityLabel): ?>
        <option value="<?= h($visibilityValue) ?>"<?= (string)$poll['results_visibility'] === $visibilityValue ? ' selected' : '' ?>><?= h($visibilityLabel) ?></option>
      <?php endforeach; ?>
    </select>
    <?php adminRenderFieldError('results_visibility', $err, $fieldErrorMap, 'Vyberte, kdy se mají výsledky zobrazit.'); ?>
    <small id="poll-results-visibility-help" class="field-help">Při volbě Po hlasování uvidí výsledky po uzavření ankety i ti, kdo nehlasovali. Pokud mají výsledky zůstat jen v administraci, zvolte Neveřejné.</small>
  </fieldset>

  <fieldset class="admin-fieldset-card admin-action-row">
    <legend>Časové omezení</legend>
    <small id="poll-timing-help" class="field-help field-help--flush">Čas vyžaduje také datum. Samotné datum znamená půlnoc na začátku daného dne.</small>
    <div class="admin-form-grid admin-form-grid--end">
      <div>
        <label for="start_date">Začátek – datum</label>
        <input
          type="date"
          id="start_date"
          name="start_date"
          class="admin-input-auto"
          <?= adminFieldAttributes('start_date', $err, $fieldErrorMap, ['poll-timing-help'], 'poll-timing-error') ?>
          value="<?= h($dateFields['start_date']) ?>"
        >
      </div>
      <div>
        <label for="start_time">Začátek – čas</label>
        <input
          type="time"
          id="start_time"
          name="start_time"
          class="admin-input-auto"
          <?= adminFieldAttributes('start_time', $err, $fieldErrorMap, ['poll-timing-help'], 'poll-timing-error') ?>
          value="<?= h($dateFields['start_time']) ?>"
        >
      </div>
      <div>
        <label for="end_date">Konec – datum</label>
        <input
          type="date"
          id="end_date"
          name="end_date"
          class="admin-input-auto"
          <?= adminFieldAttributes('end_date', $err, $fieldErrorMap, ['poll-timing-help'], 'poll-timing-error') ?>
          value="<?= h($dateFields['end_date']) ?>"
        >
      </div>
      <div>
        <label for="end_time">Konec – čas</label>
        <input
          type="time"
          id="end_time"
          name="end_time"
          class="admin-input-auto"
          <?= adminFieldAttributes('end_time', $err, $fieldErrorMap, ['poll-timing-help'], 'poll-timing-error') ?>
          value="<?= h($dateFields['end_time']) ?>"
        >
      </div>
    </div>
    <?php if (adminFieldHasError('start_date', $err, $fieldErrorMap)): ?>
      <small id="poll-timing-error" class="field-help field-error">
        <?= h($fieldErrorMessages[$err] ?? '') ?>
      </small>
    <?php endif; ?>
  </fieldset>

  <fieldset id="options-fieldset" class="admin-fieldset-card admin-action-row"
            aria-describedby="<?= $locked ? 'poll-locked' : 'poll-options-help' ?><?= $optionsErrorMessage !== '' ? ' poll-options-error' : '' ?>">
    <legend>Možnosti odpovědi<?php if (!$locked): ?> <span aria-hidden="true">*</span><span class="sr-only">(povinné)</span><?php endif; ?></legend>
    <?php if ($optionsErrorMessage !== ''): ?>
      <small id="poll-options-error" class="field-help field-error"><?= h($optionsErrorMessage) ?></small>
    <?php endif; ?>
    <?php if (!$locked): ?>
      <p id="poll-options-help" class="field-help">Vyplňte 2 až 10 odpovědí. Prázdné řádky se neuloží. Po prvním hlasu se otázka i možnosti uzamknou.</p>
    <?php endif; ?>
    <div id="options-list">
      <?php foreach ($options as $index => $option): ?>
        <div class="option-row admin-option-row">
          <input type="hidden" name="option_ids[]" value="<?= (int)$option['id'] ?>">
          <label for="option_<?= $index ?>" class="sr-only">Možnost <?= $index + 1 ?></label>
          <input type="text" id="option_<?= $index ?>" name="options[]" maxlength="500"
                 value="<?= h((string)$option['option_text']) ?>" class="admin-option-row__input"
                 <?= $locked ? 'readonly' : adminFieldAttributes('options', $err, $fieldErrorMap, [], 'poll-options-error') ?>>
          <?php if (!$locked): ?>
            <button type="button" class="btn btn-danger btn-remove-option" data-poll-option-remove hidden>Odebrat<span class="sr-only"> možnost <?= $index + 1 ?></span></button>
          <?php endif; ?>
        </div>
      <?php endforeach; ?>
    </div>
    <?php if (!$locked): ?>
      <noscript>
        <?php for ($index = count($options); $index < 10; ++$index): ?>
          <input type="hidden" name="option_ids[]" value="0">
          <label for="option_<?= $index ?>">Možnost <?= $index + 1 ?></label>
          <input type="text" id="option_<?= $index ?>" name="options[]" maxlength="500">
        <?php endfor; ?>
      </noscript>
      <button type="button" id="add-option" class="btn admin-action-row" data-poll-option-add hidden>+ Přidat možnost</button>
    <?php endif; ?>
  </fieldset>

  <fieldset class="admin-fieldset-card admin-action-row">
    <legend>Vyhledávače a sdílení</legend>

    <label for="meta_title">Meta titulek</label>
    <input
      type="text"
      id="meta_title"
      name="meta_title"
      maxlength="160"
      value="<?= h((string)($poll['meta_title'] ?? '')) ?>"
      <?= adminFieldAttributes('meta_title', $err, $fieldErrorMap, ['poll-meta-title-help']) ?>
    >
    <?php adminRenderFieldError('meta_title', $err, $fieldErrorMap, 'Použijte nejvýše 160 znaků.'); ?>
    <small id="poll-meta-title-help" class="field-help">Volitelné. Pokud pole nevyplníte, použije se otázka ankety.</small>

    <label for="meta_description">Meta popis</label>
    <textarea
      id="meta_description"
      name="meta_description"
      rows="3"
      maxlength="320"
      <?= adminFieldAttributes('meta_description', $err, $fieldErrorMap, ['poll-meta-description-help']) ?>
    ><?= h((string)($poll['meta_description'] ?? '')) ?></textarea>
    <?php adminRenderFieldError('meta_description', $err, $fieldErrorMap, 'Použijte nejvýše 320 znaků.'); ?>
    <small id="poll-meta-description-help" class="field-help">Volitelné. Pokud pole nevyplníte, použije se popis ankety nebo automatický fallback.</small>
  </fieldset>

  <div class="button-row admin-fieldset-spaced">
    <button type="submit" class="btn"><?= $id !== null ? 'Uložit změny' : 'Vytvořit anketu' ?></button>
    <?php if ($id !== null && (string)$savedPoll['slug'] !== '' && (string)($savedPoll['state'] ?? '') !== 'scheduled'): ?>
      <a href="<?= h(pollPublicPath($savedPoll)) ?>" target="_blank" rel="noopener noreferrer">Zobrazit na webu<?= newWindowLinkSrOnlySuffix() ?></a>
    <?php endif; ?>
    <?php if ($id !== null): ?>
      <a href="polls_results_export.php?id=<?= (int)$id ?>">Přejít na kontrolu CSV exportu výsledků</a>
    <?php endif; ?>
    <a href="<?= h($backUrl) ?>">Zrušit</a>
  </div>
</form>

<?php if ($id !== null && $selectionCount > 0): ?>
  <?php
    $multipleMode = pollAllowsMultipleChoices($savedPoll);
    $percentageDenominator = $multipleMode ? max(1, $voterCount) : max(1, $selectionCount);
    ?>
  <h2 id="poll-results-heading" class="admin-section-heading">Výsledky</h2>
  <p class="table-meta">
    Hlasujících: <?= (int)$voterCount ?>.
    Vybraných odpovědí: <?= (int)$selectionCount ?>.
    Režim: <?= h((string)($savedPoll['vote_mode_label'] ?? 'Jedna možnost')) ?>.
    <?php if ($multipleMode): ?>
      Procenta udávají podíl hlasujících, kteří vybrali danou odpověď. Součet může být vyšší než 100 %.
    <?php endif; ?>
  </p>
  <div role="list" class="admin-result-list" aria-labelledby="poll-results-heading">
    <?php foreach ($savedOptions as $option): ?>
      <?php $percentage = pollResultPercentage((int)$option['vote_count'], $percentageDenominator); ?>
      <div role="listitem" class="admin-result-item">
        <div class="admin-result-row">
          <span><?= h((string)$option['option_text']) ?></span>
          <span><?= str_replace('.', ',', (string)$percentage) ?> % (<?= h(pollVoteSelectionLabel((int)$option['vote_count'], $multipleMode)) ?>)</span>
        </div>
        <progress class="admin-progress" value="<?= h((string)$percentage) ?>" max="100" aria-hidden="true"><?= h((string)$percentage) ?> %</progress>
      </div>
    <?php endforeach; ?>
  </div>
<?php endif; ?>

<script nonce="<?= cspNonce() ?>">
(function () {
  const questionInput = document.getElementById('question');
  const slugInput = document.getElementById('slug');
  let slugManual = <?= $poll['slug'] !== '' ? 'true' : 'false' ?>;

  const slugify = (value) => value
    .toLowerCase()
    .normalize('NFD')
    .replace(/[\u0300-\u036f]/g, '')
    .replace(/[^a-z0-9]+/g, '-')
    .replace(/^-+|-+$/g, '');

  slugInput?.addEventListener('input', function () {
    slugManual = this.value.trim() !== '';
  });

  questionInput?.addEventListener('input', function () {
    if (slugManual || !slugInput) {
      return;
    }
    slugInput.value = slugify(this.value).slice(0, slugInput.maxLength).replace(/-+$/, '');
  });

  let counter = document.querySelectorAll('.option-row').length;
  const list = document.getElementById('options-list');
  const addButton = document.getElementById('add-option');
  const live = document.getElementById('a11y-live');

  if (!list || !addButton) {
    return;
  }

  function updateState() {
    const rows = list.querySelectorAll('.option-row');
    const removable = list.querySelectorAll('[data-poll-option-remove]');
    removable.forEach((button) => {
      button.hidden = false;
      button.disabled = rows.length <= 2;
    });
    addButton.hidden = false;
    addButton.disabled = rows.length >= 10;
    rows.forEach((row, index) => {
      const input = row.querySelector('input[type="text"]');
      const label = row.querySelector('label');
      const button = row.querySelector('.btn-remove-option');
      if (input) {
        input.id = 'option_' + index;
      }
      if (label) {
        label.setAttribute('for', 'option_' + index);
        label.textContent = 'Možnost ' + (index + 1);
      }
      if (button) {
        const hiddenContext = button.querySelector('.sr-only');
        if (hiddenContext) {
          hiddenContext.textContent = ' možnost ' + (index + 1);
        }
      }
    });
  }

  function addOption() {
    const rows = list.querySelectorAll('.option-row');
    if (rows.length >= 10) {
      return;
    }

    const div = document.createElement('div');
    div.className = 'option-row admin-option-row';
    div.innerHTML =
      '<input type="hidden" name="option_ids[]" value="0">' +
      '<label for="option_' + counter + '" class="sr-only">Možnost ' + (rows.length + 1) + '</label>' +
      '<input type="text" id="option_' + counter + '" name="options[]" maxlength="500" class="admin-option-row__input">' +
      '<button type="button" class="btn btn-danger btn-remove-option" data-poll-option-remove>Odebrat<span class="sr-only"> možnost ' + (rows.length + 1) + '</span></button>';
    counter += 1;
    list.appendChild(div);
    updateState();
    div.querySelector('input[type="text"]')?.focus();
    if (live) {
      live.textContent = 'Přidána nová možnost.';
    }
  }

  function removeOption(button) {
    const rows = list.querySelectorAll('.option-row');
    if (rows.length <= 2) {
      return;
    }
    const row = button.closest('.option-row');
    const previous = row?.previousElementSibling;
    row?.remove();
    updateState();
    if (previous) {
      previous.querySelector('input[type="text"]')?.focus();
    } else {
      list.querySelector('input[type="text"]')?.focus();
    }
    if (live) {
      live.textContent = 'Možnost odebrána.';
    }
  }

  addButton.addEventListener('click', addOption);
  list.addEventListener('click', function (event) {
    const button = event.target instanceof Element ? event.target.closest('[data-poll-option-remove]') : null;
    if (!button || !list.contains(button)) {
      return;
    }
    removeOption(button);
  });

  updateState();
})();
</script>

<?php adminFooter(); ?>
