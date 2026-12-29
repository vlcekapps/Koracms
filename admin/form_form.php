<?php
require_once __DIR__ . '/layout.php';
require_once __DIR__ . '/../lib/form_definition.php';
requireModuleEnabled('forms');
requireCapability('content_manage_shared', 'Přístup odepřen.');

$pdo = db_connect();
$flash = is_array($_SESSION['form_flash'] ?? null) ? $_SESSION['form_flash'] : [];
unset($_SESSION['form_flash']);
$id = inputInt('get', 'id');

$form = null;
$fields = [];
$fieldTypes = formFieldTypeDefinitions();
$fieldLayoutWidths = formFieldLayoutWidthDefinitions();
$defaultUploadMaxSizeMb = koraDefaultUploadMaxSizeMb();
$conditionOperators = formConditionOperatorDefinitions();
$successBehaviors = formSuccessBehaviorDefinitions();
$webhookEventDefinitions = formWebhookEventDefinitions();
$presetKey = '';
$presetDefinition = null;
if ($id !== null) {
    $stmt = $pdo->prepare("SELECT * FROM cms_forms WHERE id = ?");
    $stmt->execute([$id]);
    $form = $stmt->fetch() ?: null;

    if ($form) {
        $fStmt = $pdo->prepare("SELECT * FROM cms_form_fields WHERE form_id = ? ORDER BY sort_order, id");
        $fStmt->execute([$id]);
        $fields = $fStmt->fetchAll();
    }
} else {
    $requestedPreset = is_string($_GET['preset'] ?? null) ? trim($_GET['preset']) : '';
    $presetDefinition = formPresetDefinition($requestedPreset);
    if ($presetDefinition !== null) {
        $presetKey = $requestedPreset;
    }
}

if (isset($_GET['id']) && !$form) {
    $_SESSION['admin_content_error'] = 'Formulář už není dostupný.';
    header('Location: ' . BASE_URL . '/admin/forms.php');
    exit;
}
$listReturn = formOverviewReturn(internalRedirectTarget(is_string($_GET['redirect'] ?? null) ? $_GET['redirect'] : '', BASE_URL . '/admin/forms.php'));
$returnParams = $listReturn === BASE_URL . '/admin/forms.php' ? [] : ['redirect' => $listReturn];
$storedForm = $form;
$formRevision = $form ? formDefinitionRevision($form, $fields) : '';
$draftKey = is_string($_GET['draft'] ?? null) ? $_GET['draft'] : '';
$recovery = $_SESSION['form_editor_recovery'][$draftKey] ?? null;
unset($_SESSION['form_editor_recovery'][$draftKey]);
$draft = $recovery && $recovery['id'] === $id ? $recovery['draft'] : null;
$err = $draft ? $recovery['error'] : (is_string($_GET['err'] ?? null) ? trim($_GET['err']) : '');
$conflict = $draft && ($err === 'changed' || $draft['revision'] !== $formRevision);
if ($conflict) {
    $err = 'changed';
}
$extraErrors = [
    'changed' => 'Někdo mezitím změnil formulář nebo jeho pole. Vaše změny se neuložily. Porovnejte rozepsané hodnoty s aktuální verzí níže.',
    'incomplete' => 'Server nepřijal všechna pole. Nic se neuložilo. Vraťte se zpět a ověřte s administrátorem limit počtu polí (max_input_vars).',
    'fields' => 'Zkontrolujte typ a popisky polí. Každé pole potřebuje popisek dlouhý 1 až 255 znaků.',
    'options' => 'U výběru, jedné volby nebo více voleb doplňte do pole Možnosti výběru alespoň jednu možnost. Jednotlivé možnosti oddělte znakem |.',
    'condition' => 'Zkontrolujte volby „Zobrazit jen když“. Řídicí pole nesmí být sekce, nesmí být odebrané a podmínky nesmí tvořit kruh.',
    'webhook_secret' => 'Při změně adresy zadejte nový klíč, nebo potvrďte odebrání původního. Obě možnosti nelze použít současně.',
    'save' => 'Formulář se nepodařilo uložit. Zkontrolujte jeho stav a nastavení polí.',
];
$restore = $draft && !$conflict && $err !== 'incomplete';
$newField = $restore ? $draft['new'] : [];
if ($restore && $form) {
    $form = array_replace($form, $draft['values']);
    foreach ($fields as $i => $field) {
        $fields[$i] = array_replace($field, $draft['fields'][$field['id']] ?? []);
    }
}
$successMessage = trim((string)($flash['success'] ?? ''));
$formNotificationEmailErrorMessage = 'Zadejte úplnou e-mailovou adresu pro notifikaci ve tvaru jmeno@example.cz, nebo pole nechte prázdné.';
$fieldErrorMap = [
    'required' => ['title'],
    'slug' => ['slug'],
    'notification_email' => ['notification_email'],
    'submitter_email_field' => ['submitter_email_field'],
    'webhook_url' => ['webhook_url'],
    'webhook_secret' => ['webhook_secret'],
];
if (!isset($fieldErrorMap[$err]) && !isset($extraErrors[$err])) {
    $err = '';
}
$fieldErrorMessages = [
    'title' => 'Doplňte název formuláře. Bude použitý v administraci, nadpisu veřejné stránky i v e-mailových šablonách.',
    'slug' => 'Zadejte jiný slug, nebo pole nechte prázdné a CMS vytvoří volnou adresu z názvu formuláře.',
    'notification_email' => $formNotificationEmailErrorMessage,
    'submitter_email_field' => 'Vyberte uložené e-mailové pole formuláře. Pokud tu žádné není, nejdřív přidejte pole typu e-mail a formulář znovu uložte.',
    'webhook_url' => 'Zadejte úplnou HTTPS adresu veřejně dostupného endpointu, například https://example.com/hooks/forms; localhost a privátní síť nejsou povolené.',
];
$pageTitle = $form
    ? 'Upravit formulář – ' . mb_strimwidth((string)$form['title'], 0, 60, '…', 'UTF-8')
    : ($presetDefinition !== null ? 'Nový formulář – ' . (string)$presetDefinition['label'] : 'Nový formulář');
$newFieldDefaultSort = $fields !== [] ? (max(array_map(static fn (array $field): int => (int)$field['sort_order'], $fields)) + 1) : 0;
$formDefaults = $presetDefinition['form'] ?? [];
if ($restore && !$form) {
    $formDefaults = array_replace($formDefaults, $draft['values']);
}
$presetFields = (array)($presetDefinition['fields'] ?? []);
$fieldSourceForOptions = $fields !== [] ? $fields : $presetFields;
$emailFieldOptions = formEmailFieldOptions($fieldSourceForOptions);
$defaultSubmitterEmailField = trim((string)($formDefaults['submitter_email_field'] ?? ''));
$submitterEmailFieldValue = trim((string)($form['submitter_email_field'] ?? $defaultSubmitterEmailField));
if ($submitterEmailFieldValue === '' && $defaultSubmitterEmailField !== '' && array_key_exists($defaultSubmitterEmailField, $emailFieldOptions)) {
    $submitterEmailFieldValue = $defaultSubmitterEmailField;
}
if ($submitterEmailFieldValue === '' && count($emailFieldOptions) === 1) {
    $submitterEmailFieldValue = (string)array_key_first($emailFieldOptions);
}
if ($submitterEmailFieldValue !== '' && !array_key_exists($submitterEmailFieldValue, $emailFieldOptions)) {
    if ($defaultSubmitterEmailField !== '' && array_key_exists($defaultSubmitterEmailField, $emailFieldOptions)) {
        $submitterEmailFieldValue = $defaultSubmitterEmailField;
    } elseif (count($emailFieldOptions) === 1) {
        $submitterEmailFieldValue = (string)array_key_first($emailFieldOptions);
    } else {
        $submitterEmailFieldValue = '';
    }
}
$submitterConfirmationSubjectValue = (string)($form['submitter_confirmation_subject'] ?? ($formDefaults['submitter_confirmation_subject'] ?? ''));
$submitterConfirmationMessageValue = (string)($form['submitter_confirmation_message'] ?? ($formDefaults['submitter_confirmation_message'] ?? ''));
$successBehaviorValue = normalizeFormSuccessBehavior(
    (string)($form['success_behavior'] ?? ($formDefaults['success_behavior'] ?? '')),
    (string)($form['redirect_url'] ?? ($formDefaults['redirect_url'] ?? ''))
);
$successPrimaryLabelValue = (string)($form['success_primary_label'] ?? ($formDefaults['success_primary_label'] ?? ''));
$successPrimaryUrlValue = (string)($form['success_primary_url'] ?? ($formDefaults['success_primary_url'] ?? ''));
$successSecondaryLabelValue = (string)($form['success_secondary_label'] ?? ($formDefaults['success_secondary_label'] ?? ''));
$successSecondaryUrlValue = (string)($form['success_secondary_url'] ?? ($formDefaults['success_secondary_url'] ?? ''));
$webhookEnabledValue = (int)($form['webhook_enabled'] ?? ($formDefaults['webhook_enabled'] ?? 0)) === 1;
$webhookUrlValue = (string)($form['webhook_url'] ?? ($formDefaults['webhook_url'] ?? ''));
$hasWebhookSecret = (string)($storedForm['webhook_secret'] ?? '') !== '';
$webhookEventsValue = formWebhookEventList((string)($form['webhook_events'] ?? ($formDefaults['webhook_events'] ?? '')));
$canManageFormIntegrations = currentUserHasCapability('settings_manage');
$conditionalFieldOptions = [];
foreach ($fieldSourceForOptions as $candidateField) {
    $candidateName = trim((string)($candidateField['name'] ?? ''));
    if ($candidateName === '' || ($candidateField['field_type'] ?? '') === 'section') {
        continue;
    }
    $candidateLabel = trim((string)($candidateField['label'] ?? ''));
    $conditionalFieldOptions[$candidateName] = $candidateLabel !== '' ? $candidateLabel : $candidateName;
}
$formPreviewData = [
    'title' => (string)($form['title'] ?? ($formDefaults['title'] ?? '')),
    'success_message' => (string)($form['success_message'] ?? ($formDefaults['success_message'] ?? '')),
];
$submitterConfirmationPreview = formSubmitterConfirmationPreview(
    $formPreviewData,
    $fieldSourceForOptions,
    $submitterConfirmationSubjectValue,
    $submitterConfirmationMessageValue
);
$fieldEditorLegend = static function (array $field, int $index): string {
    $fieldLabel = trim((string)($field['label'] ?? ''));
    if ($fieldLabel !== '') {
        return 'Nastavení pole: ' . $fieldLabel;
    }

    return 'Nastavení pole č. ' . ($index + 1);
};

adminHeader($pageTitle);
?>

<?php if ($successMessage !== ''): ?>
  <p class="success" role="status"><?= h($successMessage) ?></p>
<?php endif; ?>
<?php if (isset($extraErrors[$err])): ?>
  <p role="alert" class="error" id="form-error" aria-atomic="true"><?= h($extraErrors[$err]) ?></p>
<?php elseif ($err === 'required'): ?>
  <p role="alert" class="error" id="form-error" aria-atomic="true">Formulář nejde uložit bez názvu. U pole Název formuláře je konkrétní nápověda.</p>
<?php elseif ($err === 'slug'): ?>
  <p role="alert" class="error" id="form-error" aria-atomic="true">Slug formuláře není možné použít. U pole Slug (URL) je konkrétní nápověda.</p>
<?php elseif ($err === 'notification_email'): ?>
  <p role="alert" class="error" id="form-error" aria-atomic="true">E-mail pro notifikaci nemá platný tvar. U pole je konkrétní nápověda.</p>
<?php elseif ($err === 'submitter_email_field'): ?>
  <p role="alert" class="error" id="form-error" aria-atomic="true">Potvrzovací e-mail potřebuje pole s e-mailovou adresou odesílatele. U výběru je konkrétní nápověda.</p>
<?php elseif ($err === 'webhook_url'): ?>
  <p role="alert" class="error" id="form-error" aria-atomic="true">Webhook URL není možné použít. U pole Adresa webhooku je konkrétní nápověda.</p>
<?php endif; ?>
<?php if ($draft): ?>
  <?php if (!$restore): ?>
    <details>
      <summary>Rozepsané hodnoty ke zkopírování</summary>
      <label for="previous-form-values">Původní návrh bez klíče a voleb k odstranění</label>
      <textarea id="previous-form-values" rows="10" readonly><?= h(formEditorDraftText($draft)) ?></textarea>
    </details>
  <?php else: ?>
    <p>Rozpracované údaje zůstaly ve formuláři. Případný nový podpisový klíč zadejte znovu a odebrání polí či klíče znovu potvrďte.</p>
  <?php endif; ?>
<?php endif; ?>

<div class="button-row">
  <a href="<?= h($listReturn) ?>" class="btn">Zpět na formuláře</a>
  <?php if (!$form && $presetDefinition !== null): ?>
    <a href="<?= h(appendUrlQuery('form_form.php', $returnParams)) ?>" class="btn">Běžný nový formulář</a>
  <?php endif; ?>
  <?php if ($form): ?>
    <a href="<?= h(appendUrlQuery('form_submissions.php', ['id' => (int)$form['id']] + $returnParams)) ?>" class="btn">Odpovědi formuláře</a>
    <?php if ((int)($storedForm['is_active'] ?? 0) === 1): ?>
      <a href="<?= h(formPublicPath($storedForm)) ?>" class="btn" target="_blank" rel="noopener noreferrer">Zobrazit na webu<?= newWindowLinkSrOnlySuffix() ?></a>
    <?php endif; ?>
  <?php endif; ?>
</div>

<?php if ($form): ?>
  <p class="section-subtitle">Upravte nastavení formuláře, jeho pole, sekce, rozložení a to, co se má stát po úspěšném odeslání.</p>
<?php else: ?>
  <p class="section-subtitle">Nejdřív vytvořte základ formuláře. Hned po uložení budete moci přidat jeho pole, sekce, podmínky zobrazení, rozložení polí, přílohy, potvrzovací e-mail i navazující kroky po odeslání.</p>
  <?php if ($presetDefinition !== null): ?>
    <div class="notice notice-info form-builder-preset">
      <p><strong>Šablona:</strong> <?= h((string)$presetDefinition['label']) ?></p>
      <p><?= h((string)$presetDefinition['description']) ?></p>
      <?php if (!empty($presetDefinition['fields'])): ?>
        <p class="field-help form-builder-preset-list-intro">Po prvním uložení se automaticky přidají tato pole:</p>
        <ul class="field-help form-builder-preset-list">
          <?php foreach ($presetDefinition['fields'] as $presetField): ?>
            <li><?= h((string)$presetField['label']) ?> (<?= h(formFieldTypeLabel((string)$presetField['field_type'])) ?>)</li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
    </div>
  <?php endif; ?>
<?php endif; ?>

<form method="post" action="form_save.php" novalidate<?= $err !== '' ? ' aria-describedby="form-error"' : '' ?>>
  <input type="hidden" name="redirect" value="<?= h($listReturn) ?>">
  <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
  <?php if (!$form && $presetKey !== ''): ?>
    <input type="hidden" name="preset" value="<?= h($presetKey) ?>">
  <?php endif; ?>
  <?php if ($form): ?>
    <input type="hidden" name="id" value="<?= (int)$form['id'] ?>">
    <input type="hidden" name="form_revision" value="<?= h($formRevision) ?>" data-autosave-revision>
  <?php endif; ?>

  <fieldset>
    <legend>Základní údaje formuláře</legend>

    <div class="form-builder-row">
      <label for="title">Název formuláře <span aria-hidden="true">*</span></label>
      <input type="text" id="title" name="title" required aria-required="true"
             maxlength="255"<?= adminFieldAttributes('title', $err, $fieldErrorMap) ?>
             value="<?= h((string)($form['title'] ?? ($formDefaults['title'] ?? ''))) ?>" class="form-builder-control-md">
      <?php adminRenderFieldError('title', $err, $fieldErrorMap, $fieldErrorMessages['title']); ?>
    </div>

    <div class="form-builder-row">
      <label for="slug">Slug (URL)</label>
      <input type="text" id="slug" name="slug" maxlength="255"
             <?= adminFieldAttributes('slug', $err, $fieldErrorMap, ['slug-help']) ?>
             value="<?= h((string)($form['slug'] ?? ($formDefaults['slug'] ?? ''))) ?>" class="form-builder-control-md"
             >
      <small id="slug-help" class="field-help">Necháte-li prázdné, adresa se vytvoří automaticky podle názvu formuláře.</small>
      <?php adminRenderFieldError('slug', $err, $fieldErrorMap, $fieldErrorMessages['slug']); ?>
    </div>

    <div class="form-builder-row">
      <label for="description">Popis formuláře</label>
      <textarea id="description" name="description" rows="3" class="form-builder-control-md"><?= h((string)($form['description'] ?? ($formDefaults['description'] ?? ''))) ?></textarea>
    </div>

    <div class="form-builder-row">
      <label for="submit_label">Text tlačítka pro odeslání</label>
      <input type="text" id="submit_label" name="submit_label" maxlength="100"
             value="<?= h((string)($form['submit_label'] ?? ($formDefaults['submit_label'] ?? 'Odeslat formulář'))) ?>" class="form-builder-control-md"
             aria-describedby="submit-label-help">
      <small id="submit-label-help" class="field-help">Například „Odeslat hlášení“, „Nahlásit chybu“ nebo „Poslat zprávu“.</small>
    </div>

    <div class="form-builder-row">
      <label for="notification_email">E-mail pro notifikaci</label>
      <input type="email" id="notification_email" name="notification_email" maxlength="255"
             <?= adminFieldAttributes('notification_email', $err, $fieldErrorMap, ['notification-email-help']) ?>
             value="<?= h((string)($form['notification_email'] ?? ($formDefaults['notification_email'] ?? ''))) ?>" class="form-builder-control-md"
             autocomplete="email">
      <small id="notification-email-help" class="field-help">Volitelné. Když pole necháte prázdné, použije se hlavní administrátorský nebo kontaktní e-mail webu.</small>
      <?php adminRenderFieldError('notification_email', $err, $fieldErrorMap, $fieldErrorMessages['notification_email']); ?>
    </div>

    <div class="form-builder-row">
      <label for="notification_subject">Předmět notifikačního e-mailu</label>
      <input type="text" id="notification_subject" name="notification_subject" maxlength="255"
             value="<?= h((string)($form['notification_subject'] ?? ($formDefaults['notification_subject'] ?? ''))) ?>" class="form-builder-control-md"
             aria-describedby="notification-subject-help">
      <small id="notification-subject-help" class="field-help">Volitelné. Když pole necháte prázdné, použije se výchozí předmět podle názvu formuláře.</small>
    </div>

    <div class="form-builder-row">
      <label for="is_active">
        <input type="checkbox" id="is_active" name="is_active" value="1"<?= ((int)($form['is_active'] ?? ($formDefaults['is_active'] ?? 1)) === 1) ? ' checked' : '' ?> aria-describedby="is-active-help">
        Zveřejnit formulář na webu
      </label>
      <small id="is-active-help" class="field-help">Neaktivní formulář zůstane uložený, ale návštěvníci ho na webu neuvidí.</small>
    </div>

    <div class="form-builder-row">
      <label for="show_in_nav">
        <input type="checkbox" id="show_in_nav" name="show_in_nav" value="1"<?= ((int)($form['show_in_nav'] ?? ($formDefaults['show_in_nav'] ?? 0)) === 1) ? ' checked' : '' ?> aria-describedby="show-in-nav-help">
        Zobrazit formulář v navigaci webu
      </label>
      <small id="show-in-nav-help" class="field-help">Použije se jen u aktivního formuláře. Skutečné pořadí v menu upravíte na stránce <a href="<?= BASE_URL ?>/admin/menu.php">Navigace webu</a>.</small>
    </div>

    <div class="form-builder-row">
      <label for="use_honeypot">
        <input type="checkbox" id="use_honeypot" name="use_honeypot" value="1"<?= ((int)($form['use_honeypot'] ?? ($formDefaults['use_honeypot'] ?? 1)) === 1) ? ' checked' : '' ?> aria-describedby="use-honeypot-help">
        Použít antispam honeypot
      </label>
      <small id="use-honeypot-help" class="field-help">Doporučeno. Přidá skryté antispam pole, které běžný návštěvník nevidí, ale automatické roboty ho často vyplní.</small>
    </div>
  </fieldset>

  <fieldset>
    <legend>Potvrzení odesílateli</legend>

    <div class="form-builder-row">
      <label for="submitter_confirmation_enabled">
        <input type="checkbox" id="submitter_confirmation_enabled" name="submitter_confirmation_enabled" value="1"<?= ((int)($form['submitter_confirmation_enabled'] ?? ($formDefaults['submitter_confirmation_enabled'] ?? 0)) === 1) ? ' checked' : '' ?> aria-describedby="submitter-confirmation-enabled-help">
        Poslat odesílateli potvrzovací e-mail
      </label>
      <small id="submitter-confirmation-enabled-help" class="field-help">Volitelné. Po odeslání formuláře odešle potvrzení na e-mail vybraný v jednom z polí formuláře.</small>
    </div>

    <div class="form-builder-row">
      <label for="submitter_email_field">Pole s e-mailovou adresou odesílatele</label>
      <select id="submitter_email_field" name="submitter_email_field"
              <?= adminFieldAttributes('submitter_email_field', $err, $fieldErrorMap, ['submitter-email-field-help']) ?>
              class="form-builder-control-md">
        <option value="">Nevybráno</option>
        <?php foreach ($emailFieldOptions as $fieldName => $fieldLabel): ?>
          <option value="<?= h($fieldName) ?>"<?= $submitterEmailFieldValue === $fieldName ? ' selected' : '' ?>><?= h($fieldLabel) ?> (<?= h($fieldName) ?>)</option>
        <?php endforeach; ?>
      </select>
      <small id="submitter-email-field-help" class="field-help">Vyberte e-mailové pole, na které má přijít potvrzení. Když tu ještě žádné není, nejdřív ho přidejte mezi pole formuláře.</small>
      <?php adminRenderFieldError('submitter_email_field', $err, $fieldErrorMap, $fieldErrorMessages['submitter_email_field']); ?>
    </div>

    <div class="form-builder-row">
      <label for="submitter_confirmation_subject">Předmět potvrzovacího e-mailu</label>
      <input type="text" id="submitter_confirmation_subject" name="submitter_confirmation_subject" maxlength="255"
             value="<?= h($submitterConfirmationSubjectValue) ?>" class="form-builder-control-md"
             aria-describedby="submitter-confirmation-subject-help">
      <small id="submitter-confirmation-subject-help" class="field-help">Volitelné. Když pole necháte prázdné, použije se výchozí předmět podle názvu formuláře. Ukázku vidíte hned níže.</small>
    </div>

    <div class="form-builder-row">
      <label for="submitter_confirmation_message">Text potvrzovacího e-mailu</label>
      <textarea id="submitter_confirmation_message" name="submitter_confirmation_message" rows="6" class="form-builder-control-lg"
                aria-describedby="submitter-confirmation-message-help"><?= h($submitterConfirmationMessageValue) ?></textarea>
      <small id="submitter-confirmation-message-help" class="field-help">Můžete použít zástupné proměnné <code>{{site_name}}</code>, <code>{{form_title}}</code>, <code>{{success_message}}</code>, <code>{{submission_date}}</code>, <code>{{submission_reference}}</code> a také <code>{{field:nazev_pole}}</code> podle interního klíče pole.</small>
    </div>

    <section id="submitter-confirmation-preview" aria-labelledby="submitter-confirmation-preview-title" class="form-builder-preview">
      <h3 id="submitter-confirmation-preview-title" class="form-builder-preview-title">Ukázka potvrzovacího e-mailu</h3>
      <p class="field-help form-builder-help-flush">Ukázka používá názvy a vzorová data z aktuálně uložených nebo předpřipravených polí formuláře.</p>

      <div class="form-builder-row">
        <strong>Předmět</strong>
        <div id="submitter-confirmation-subject-preview" class="form-builder-preview-box"><?= nl2br(h($submitterConfirmationPreview['subject'])) ?></div>
      </div>

      <div class="form-builder-row">
        <strong>Text zprávy</strong>
        <pre id="submitter-confirmation-message-preview" class="form-builder-preview-message"><?= h($submitterConfirmationPreview['message']) ?></pre>
      </div>

      <details>
        <summary>Dostupné proměnné a jejich ukázkové hodnoty</summary>
        <ul class="form-builder-placeholder-list">
          <?php foreach ($submitterConfirmationPreview['placeholder_map'] as $token => $sampleValue): ?>
            <li><code><?= h($token) ?></code> = <?= h($sampleValue !== '' ? $sampleValue : '—') ?></li>
          <?php endforeach; ?>
        </ul>
      </details>
    </section>
  </fieldset>

  <fieldset>
    <legend>Po odeslání formuláře</legend>
    <p class="field-help">Tady určíte, co návštěvník uvidí po úspěšném odeslání a jaké další kroky mu formulář nabídne.</p>

    <div class="form-builder-row">
      <label for="success_message">Zpráva po odeslání</label>
      <textarea id="success_message" name="success_message" rows="2" class="form-builder-control-lg"
                aria-describedby="success-help"><?= h((string)($form['success_message'] ?? ($formDefaults['success_message'] ?? 'Formulář byl úspěšně odeslán. Děkujeme!'))) ?></textarea>
      <small id="success-help" class="field-help">Zobrazí se návštěvníkovi tehdy, když po odeslání zůstane na stránce formuláře.</small>
    </div>

    <div class="form-builder-row">
      <label for="success_behavior">Režim po odeslání</label>
      <select id="success_behavior" name="success_behavior" aria-describedby="success-behavior-help" class="form-builder-control-md">
        <?php foreach ($successBehaviors as $successBehaviorKey => $successBehaviorDefinition): ?>
          <option value="<?= h($successBehaviorKey) ?>"<?= $successBehaviorValue === $successBehaviorKey ? ' selected' : '' ?>><?= h((string)$successBehaviorDefinition['label']) ?></option>
        <?php endforeach; ?>
      </select>
      <small id="success-behavior-help" class="field-help">Přesměrování použijte tehdy, když má návštěvník po odeslání pokračovat na jiné interní stránce. Jinak může zůstat na místě a uvidí potvrzení i volitelná tlačítka.</small>
    </div>

    <div data-after-submit-redirect class="form-builder-row">
      <label for="redirect_url">Kam přesměrovat po odeslání</label>
      <input type="text" id="redirect_url" name="redirect_url" maxlength="500"
             value="<?= h((string)($form['redirect_url'] ?? ($formDefaults['redirect_url'] ?? ''))) ?>" class="form-builder-control-md"
             aria-describedby="redirect-url-help" placeholder="/dekujeme">
      <small id="redirect-url-help" class="field-help">Zadejte interní cestu v rámci webu, například <code>/dekujeme</code>. Použije se jen v režimu přesměrování.</small>
    </div>

    <div data-after-submit-actions class="form-builder-action-grid">
      <div>
        <label for="success_primary_label">Primární tlačítko po odeslání</label>
        <input type="text" id="success_primary_label" name="success_primary_label" maxlength="120"
               value="<?= h($successPrimaryLabelValue) ?>"
               aria-describedby="success-primary-label-help">
        <small id="success-primary-label-help" class="field-help">Volitelné. Když vyplníte jen adresu, použije se text <code>Pokračovat</code>.</small>
      </div>
      <div>
        <label for="success_primary_url">Adresa primárního tlačítka</label>
        <input type="text" id="success_primary_url" name="success_primary_url" maxlength="500"
               value="<?= h($successPrimaryUrlValue) ?>" placeholder="/"
               aria-describedby="success-primary-url-help">
        <small id="success-primary-url-help" class="field-help">Jen interní cesta v rámci webu, například <code>/</code> nebo <code>/forms/nahlaseni-chyby</code>.</small>
      </div>
      <div>
        <label for="success_secondary_label">Sekundární tlačítko po odeslání</label>
        <input type="text" id="success_secondary_label" name="success_secondary_label" maxlength="120"
               value="<?= h($successSecondaryLabelValue) ?>"
               aria-describedby="success-secondary-label-help">
        <small id="success-secondary-label-help" class="field-help">Volitelné. Když vyplníte jen adresu, použije se text <code>Další krok</code>.</small>
      </div>
      <div>
        <label for="success_secondary_url">Adresa sekundárního tlačítka</label>
        <input type="text" id="success_secondary_url" name="success_secondary_url" maxlength="500"
               value="<?= h($successSecondaryUrlValue) ?>" placeholder="/kontakt"
               aria-describedby="success-secondary-url-help">
        <small id="success-secondary-url-help" class="field-help">Volitelné. Hodí se pro návrat na domovskou stránku, další formulář nebo nápovědu.</small>
      </div>
    </div>
  </fieldset>

  <?php if ($canManageFormIntegrations): ?>
  <fieldset>
    <legend>Webhooky a automatizace</legend>
    <p class="field-help">Webhook umí po klíčových událostech formuláře poslat JSON do externí služby, třeba do vlastního issue trackeru, automatizačního nástroje nebo helpdesku.</p>

    <div class="form-builder-row">
      <label for="webhook_enabled">
        <input type="checkbox" id="webhook_enabled" name="webhook_enabled" value="1"<?= $webhookEnabledValue ? ' checked' : '' ?> aria-describedby="webhook-enabled-help">
        Zapnout webhook pro tento formulář
      </label>
      <small id="webhook-enabled-help" class="field-help">Když je webhook vypnutý, formulář funguje normálně dál a žádná data nikam neposílá.</small>
    </div>

    <div class="form-builder-row">
      <label for="webhook_url">Adresa webhooku</label>
      <input type="url" id="webhook_url" name="webhook_url" maxlength="500"
             <?= adminFieldAttributes('webhook_url', $err, $fieldErrorMap, ['webhook-url-help']) ?>
             value="<?= h($webhookUrlValue) ?>" class="form-builder-control-xl"
             placeholder="https://example.test/hooks/forms">
      <small id="webhook-url-help" class="field-help">Použijte HTTPS adresu služby, která má přijímat JSON POST. Lokální a privátní adresy formulář z bezpečnostních důvodů nepovolí.</small>
      <?php adminRenderFieldError('webhook_url', $err, $fieldErrorMap, $fieldErrorMessages['webhook_url']); ?>
    </div>

    <div class="form-builder-row">
      <label for="webhook_secret">Tajný klíč pro podpis</label>
      <input type="password" id="webhook_secret" name="webhook_secret" maxlength="255" class="form-builder-control-secret"
             <?= adminFieldAttributes('webhook_secret', $err, $fieldErrorMap, ['webhook-secret-help']) ?> autocomplete="new-password">
      <small id="webhook-secret-help" class="field-help">Podpis HMAC SHA-256 v hlavičce <code>X-Kora-Signature</code>. <?= $hasWebhookSecret ? 'Klíč je uložený. Prázdné pole jej zachová, nový klíč jej nahradí. Při změně adresy klíč nahraďte nebo odeberte.' : 'Klíč je volitelný.' ?></small>
      <?php adminRenderFieldError('webhook_secret', $err, $fieldErrorMap, $extraErrors['webhook_secret']); ?>
      <?php if ($hasWebhookSecret): ?>
        <label for="confirm-clear-secret"><input type="checkbox" id="confirm-clear-secret" name="confirm_clear_webhook_secret" value="1"> Odebrat uložený podpisový klíč</label>
      <?php endif; ?>
    </div>

    <fieldset class="form-builder-event-fieldset">
      <legend>Kdy webhook spustit</legend>
      <p class="field-help form-builder-help-flush">Vyberte události, které mají do externí služby posílat nový payload.</p>
      <?php foreach ($webhookEventDefinitions as $webhookEventKey => $webhookEventDefinition): ?>
        <?php $webhookEventId = 'webhook-event-' . preg_replace('/[^a-z0-9_-]+/i', '-', $webhookEventKey); ?>
        <div class="form-builder-event-row">
          <label for="<?= h($webhookEventId) ?>" class="admin-checkbox-label">
            <input type="checkbox"
                   id="<?= h($webhookEventId) ?>"
                   name="webhook_events[]"
                   value="<?= h($webhookEventKey) ?>"<?= in_array($webhookEventKey, $webhookEventsValue, true) ? ' checked' : '' ?>>
            <?= h((string)$webhookEventDefinition['label']) ?>
          </label>
        </div>
      <?php endforeach; ?>
    </fieldset>
  </fieldset>
  <?php else: ?>
  <fieldset>
    <legend>Webhooky a automatizace</legend>
    <p class="field-help">Webhooky a GitHub bridge může nastavovat jen správce webu. Běžná práce s formulářem, poli a workflow zůstává dostupná i bez těchto integrací.</p>
  </fieldset>
  <?php endif; ?>

  <?php if ($form): ?>
  <fieldset>
    <legend>Pole a sekce formuláře</legend>
    <p class="field-help">U každého pole nastavte popisek, typ, šířku, řádek, pořadí a případné doplňující možnosti. Typ <strong>Sekce formuláře</strong> vytvoří nový blok s vlastním mezititulkem a nápovědou. Interní klíče se po uložení zachovají, takže starší odpovědi zůstanou čitelné i po úpravě formuláře.</p>

    <div id="fields-container">
      <?php foreach ($fields as $i => $field): ?>
        <?php $fieldEditorContext = $fieldEditorLegend($field, $i); ?>
        <fieldset class="field-row form-builder-field-card">
          <legend class="sr-only"><?= h($fieldEditorContext) ?></legend>
          <input type="hidden" name="fields[<?= $i ?>][id]" value="<?= (int)$field['id'] ?>">
          <div class="form-builder-field-grid">
            <div>
              <label for="field-label-<?= $i ?>">Popisek <span aria-hidden="true">*</span></label>
              <input type="text" id="field-label-<?= $i ?>" name="fields[<?= $i ?>][label]" required maxlength="255"<?= $err === 'fields' && trim((string)$field['label']) === '' ? ' aria-invalid="true" aria-describedby="form-error"' : '' ?>
                     value="<?= h((string)$field['label']) ?>">
            </div>
            <div>
              <label for="field-type-<?= $i ?>">Typ</label>
              <select id="field-type-<?= $i ?>" name="fields[<?= $i ?>][field_type]">
                <?php foreach ($fieldTypes as $type => $definition): ?>
                  <option value="<?= h($type) ?>"<?= normalizeFormFieldType((string)$field['field_type']) === $type ? ' selected' : '' ?>><?= h((string)$definition['label']) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div>
              <?php $optionsInvalid = $err === 'options' && formChoiceOptionsMissing($field['field_type'], $field['options'] ?? ''); ?>
              <label for="field-options-<?= $i ?>">Možnosti výběru</label>
              <input type="text" id="field-options-<?= $i ?>" name="fields[<?= $i ?>][options]"
                     value="<?= h((string)($field['options'] ?? '')) ?>"
                     aria-describedby="field-options-help-<?= $i ?><?= $optionsInvalid ? ' form-error' : '' ?>"<?= $optionsInvalid ? ' aria-invalid="true"' : '' ?>>
              <small id="field-options-help-<?= $i ?>" class="field-help">Použijte pro typ Výběr, Jedna volba nebo Více voleb. Jednotlivé možnosti oddělte znakem |.</small>
            </div>
            <div>
              <label for="field-placeholder-<?= $i ?>">Zástupný text</label>
              <input type="text" id="field-placeholder-<?= $i ?>" name="fields[<?= $i ?>][placeholder]"
                     value="<?= h((string)($field['placeholder'] ?? '')) ?>"
                     aria-describedby="field-placeholder-help-<?= $i ?>">
              <small id="field-placeholder-help-<?= $i ?>" class="field-help">Volitelné. Zobrazí se v poli jako krátká nápověda.</small>
            </div>
            <div>
              <label for="field-help-text-<?= $i ?>">Nápověda k poli</label>
              <input type="text" id="field-help-text-<?= $i ?>" name="fields[<?= $i ?>][help_text]"
                     value="<?= h((string)($field['help_text'] ?? '')) ?>"
                     aria-describedby="field-help-text-help-<?= $i ?>">
              <small id="field-help-text-help-<?= $i ?>" class="field-help">Volitelné. Zobrazí se pod polem jako vysvětlení nebo instrukce. U sekce funguje jako úvodní text celého bloku.</small>
            </div>
            <div>
              <label for="field-sort-<?= $i ?>">Pořadí</label>
              <input type="number" id="field-sort-<?= $i ?>" name="fields[<?= $i ?>][sort_order]" min="0"
                     value="<?= (int)$field['sort_order'] ?>" class="admin-input-xs">
            </div>
          </div>
          <div class="form-builder-field-grid form-builder-field-grid--secondary">
            <div>
              <label for="field-default-value-<?= $i ?>">Výchozí hodnota</label>
              <input type="text" id="field-default-value-<?= $i ?>" name="fields[<?= $i ?>][default_value]"
                     value="<?= h((string)($field['default_value'] ?? '')) ?>"
                     aria-describedby="field-default-value-help-<?= $i ?>">
              <small id="field-default-value-help-<?= $i ?>" class="field-help">Použijte hlavně pro skryté pole. U běžných polí jde o předvyplněný text.</small>
            </div>
            <div>
              <label for="field-accept-<?= $i ?>">Povolené typy souborů</label>
              <input type="text" id="field-accept-<?= $i ?>" name="fields[<?= $i ?>][accept_types]"
                     value="<?= h((string)($field['accept_types'] ?? '')) ?>"
                     aria-describedby="field-accept-help-<?= $i ?>">
              <small id="field-accept-help-<?= $i ?>" class="field-help">Jen pro pole Soubor. Například <code>.png,.jpg,.pdf</code> nebo <code>image/*</code>.</small>
            </div>
            <div>
              <label for="field-max-size-<?= $i ?>">Max. velikost souboru (MB)</label>
              <input type="number" id="field-max-size-<?= $i ?>" name="fields[<?= $i ?>][max_file_size_mb]" min="1" max="500"
                     value="<?= (int)($field['max_file_size_mb'] ?? $defaultUploadMaxSizeMb) ?>" class="form-builder-input-sm"
                     aria-describedby="field-max-size-help-<?= $i ?>">
              <small id="field-max-size-help-<?= $i ?>" class="field-help">Jen pro pole Soubor. Výchozí hodnota je <?= h(koraUploadMaxSizeLabel($defaultUploadMaxSizeMb)) ?>.</small>
            </div>
            <div>
              <label for="field-layout-width-<?= $i ?>">Šířka pole</label>
              <select id="field-layout-width-<?= $i ?>" name="fields[<?= $i ?>][layout_width]" aria-describedby="field-layout-width-help-<?= $i ?>">
                <?php foreach ($fieldLayoutWidths as $layoutWidth => $definition): ?>
                  <option value="<?= h($layoutWidth) ?>"<?= normalizeFormFieldLayoutWidth((string)($field['layout_width'] ?? 'full')) === $layoutWidth ? ' selected' : '' ?>><?= h((string)$definition['label']) ?></option>
                <?php endforeach; ?>
              </select>
              <small id="field-layout-width-help-<?= $i ?>" class="field-help">Určuje šířku pole na veřejné stránce formuláře.</small>
            </div>
          </div>
          <div data-condition-row class="form-builder-condition-grid">
            <div>
              <label for="field-show-if-field-<?= $i ?>">Zobrazit jen když</label>
              <select id="field-show-if-field-<?= $i ?>" name="fields[<?= $i ?>][show_if_field]" aria-describedby="field-show-if-field-help-<?= $i ?>">
                <option value="">Pole je vždy viditelné</option>
                <?php foreach ($conditionalFieldOptions as $candidateName => $candidateLabel): ?>
                  <option value="<?= h((string)$candidateName) ?>"<?= (string)($field['show_if_field'] ?? '') === (string)$candidateName ? ' selected' : '' ?>><?= h($candidateLabel) ?> (<?= h((string)$candidateName) ?>)</option>
                <?php endforeach; ?>
              </select>
              <small id="field-show-if-field-help-<?= $i ?>" class="field-help">Vyberte pole, které má řídit zobrazení tohoto pole.</small>
            </div>
            <div>
              <label for="field-show-if-operator-<?= $i ?>">Podmínka</label>
              <select id="field-show-if-operator-<?= $i ?>" name="fields[<?= $i ?>][show_if_operator]" data-condition-operator aria-describedby="field-show-if-operator-help-<?= $i ?>">
                <?php foreach ($conditionOperators as $operator => $definition): ?>
                  <option value="<?= h($operator) ?>"<?= normalizeFormConditionOperator((string)($field['show_if_operator'] ?? ''), (string)($field['show_if_value'] ?? '')) === $operator ? ' selected' : '' ?> data-requires-value="<?= !empty($definition['requires_value']) ? '1' : '0' ?>"><?= h((string)$definition['label']) ?></option>
                <?php endforeach; ?>
              </select>
              <small id="field-show-if-operator-help-<?= $i ?>" class="field-help">Vyberte, jak se má vyhodnotit hodnota řídicího pole.</small>
            </div>
            <div>
              <label for="field-show-if-value-<?= $i ?>">Požadovaná hodnota</label>
              <input type="text" id="field-show-if-value-<?= $i ?>" name="fields[<?= $i ?>][show_if_value]" data-condition-value
                     value="<?= h((string)($field['show_if_value'] ?? '')) ?>"
                     aria-describedby="field-show-if-value-help-<?= $i ?>">
              <small id="field-show-if-value-help-<?= $i ?>" class="field-help">Pro více hodnot použijte oddělovač <code>|</code>. Pro checkbox nebo souhlas použijte <code>1</code>.</small>
            </div>
          </div>
          <div class="form-builder-check-row">
            <label><input type="checkbox" name="fields[<?= $i ?>][is_required]" value="1"<?= (int)$field['is_required'] ? ' checked' : '' ?>> Povinné pole<span class="sr-only">: <?= h($fieldEditorContext) ?></span></label>
            <label><input type="checkbox" name="fields[<?= $i ?>][allow_multiple]" value="1"<?= (int)($field['allow_multiple'] ?? 0) === 1 ? ' checked' : '' ?>> Povolit více souborů<span class="sr-only">: <?= h($fieldEditorContext) ?></span></label>
            <label><input type="checkbox" name="fields[<?= $i ?>][start_new_row]" value="1"<?= (int)($field['start_new_row'] ?? 0) === 1 ? ' checked' : '' ?>> Začít na novém řádku<span class="sr-only">: <?= h($fieldEditorContext) ?></span></label>
            <label><input type="checkbox" name="fields[<?= $i ?>][delete]" data-autosave-confirmation value="1"> Odebrat pole po uložení<span class="sr-only">: <?= h($fieldEditorContext) ?></span></label>
          </div>
        </fieldset>
      <?php endforeach; ?>
    </div>

    <h3>Přidat nové pole</h3>
    <p class="field-help">Nové pole se po uložení přidá na konec formuláře. Typ <strong>Sekce formuláře</strong> použijte pro nový blok s mezititulkem a nápovědou. Pořadí, šířku i řádek pak můžete případně upravit přímo tady.</p>
    <fieldset class="form-builder-new-field">
      <legend class="sr-only">Nastavení nového pole formuláře</legend>
      <div class="form-builder-field-grid">
        <div>
          <label for="new-field-label">Popisek</label>
          <input type="text" id="new-field-label" name="new_field_label" value="<?= h((string)($newField['label'] ?? '')) ?>" maxlength="255">
        </div>
        <div>
          <label for="new-field-type">Typ</label>
          <select id="new-field-type" name="new_field_type">
            <?php foreach ($fieldTypes as $type => $definition): ?>
              <option value="<?= h($type) ?>"<?= ($newField['type'] ?? '') === $type ? ' selected' : '' ?>><?= h((string)$definition['label']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div>
          <label for="new-field-options">Možnosti výběru</label>
          <?php $newOptionsInvalid = $err === 'options' && formChoiceOptionsMissing($newField['type'] ?? '', $newField['options'] ?? ''); ?>
          <input type="text" id="new-field-options" name="new_field_options" value="<?= h((string)($newField['options'] ?? '')) ?>"
                 aria-describedby="new-field-options-help<?= $newOptionsInvalid ? ' form-error' : '' ?>"<?= $newOptionsInvalid ? ' aria-invalid="true"' : '' ?>>
          <small id="new-field-options-help" class="field-help">Použijte pro typ Výběr, Jedna volba nebo Více voleb. Jednotlivé možnosti oddělte znakem |.</small>
        </div>
        <div>
          <label for="new-field-placeholder">Zástupný text</label>
          <input type="text" id="new-field-placeholder" name="new_field_placeholder" value="<?= h((string)($newField['placeholder'] ?? '')) ?>" aria-describedby="new-field-placeholder-help">
          <small id="new-field-placeholder-help" class="field-help">Volitelné. Krátká nápověda zobrazená přímo v poli.</small>
        </div>
        <div>
          <label for="new-field-help-text">Nápověda k poli</label>
          <input type="text" id="new-field-help-text" name="new_field_help_text" value="<?= h((string)($newField['help_text'] ?? '')) ?>" aria-describedby="new-field-help-text-help">
          <small id="new-field-help-text-help" class="field-help">Volitelné. Zobrazí se pod polem jako vysvětlení nebo instrukce. U sekce funguje jako úvodní text celého bloku.</small>
        </div>
        <div>
          <label for="new-field-sort">Pořadí</label>
          <input type="number" id="new-field-sort" name="new_field_sort" min="0" value="<?= (int)($newField['sort'] ?? $newFieldDefaultSort) ?>" class="admin-input-xs">
        </div>
      </div>
      <div class="form-builder-field-grid form-builder-field-grid--secondary">
        <div>
          <label for="new-field-default-value">Výchozí hodnota</label>
          <input type="text" id="new-field-default-value" name="new_field_default_value" value="<?= h((string)($newField['default_value'] ?? '')) ?>" aria-describedby="new-field-default-value-help">
          <small id="new-field-default-value-help" class="field-help">Použijte hlavně pro skryté pole. U běžných polí jde o předvyplněný text.</small>
        </div>
        <div>
          <label for="new-field-accept">Povolené typy souborů</label>
          <input type="text" id="new-field-accept" name="new_field_accept_types" value="<?= h((string)($newField['accept_types'] ?? '')) ?>" aria-describedby="new-field-accept-help">
          <small id="new-field-accept-help" class="field-help">Jen pro pole Soubor. Například <code>.png,.jpg,.pdf</code> nebo <code>image/*</code>.</small>
        </div>
        <div>
          <label for="new-field-max-size">Max. velikost souboru (MB)</label>
          <input type="number" id="new-field-max-size" name="new_field_max_file_size_mb" min="1" max="500" value="<?= (int)($newField['max_file_size_mb'] ?? $defaultUploadMaxSizeMb) ?>" class="form-builder-input-sm"
                 aria-describedby="new-field-max-size-help">
          <small id="new-field-max-size-help" class="field-help">Jen pro pole Soubor. Výchozí hodnota je <?= h(koraUploadMaxSizeLabel($defaultUploadMaxSizeMb)) ?>.</small>
        </div>
        <div>
          <label for="new-field-layout-width">Šířka pole</label>
          <select id="new-field-layout-width" name="new_field_layout_width" aria-describedby="new-field-layout-width-help">
            <?php foreach ($fieldLayoutWidths as $layoutWidth => $definition): ?>
              <option value="<?= h($layoutWidth) ?>"<?= $layoutWidth === ($newField['layout_width'] ?? 'full') ? ' selected' : '' ?>><?= h((string)$definition['label']) ?></option>
            <?php endforeach; ?>
          </select>
          <small id="new-field-layout-width-help" class="field-help">Určuje šířku pole na veřejné stránce formuláře.</small>
        </div>
      </div>
      <div data-condition-row class="form-builder-condition-grid">
        <div>
          <label for="new-field-show-if-field">Zobrazit jen když</label>
          <select id="new-field-show-if-field" name="new_field_show_if_field" aria-describedby="new-field-show-if-field-help">
            <option value="">Pole je vždy viditelné</option>
            <?php foreach ($conditionalFieldOptions as $candidateName => $candidateLabel): ?>
              <option value="<?= h((string)$candidateName) ?>"<?= ($newField['show_if_field'] ?? '') === (string)$candidateName ? ' selected' : '' ?>><?= h($candidateLabel) ?> (<?= h((string)$candidateName) ?>)</option>
            <?php endforeach; ?>
          </select>
          <small id="new-field-show-if-field-help" class="field-help">Volitelné. Vyberte pole, které má řídit zobrazení nového pole.</small>
        </div>
        <div>
          <label for="new-field-show-if-operator">Podmínka</label>
          <select id="new-field-show-if-operator" name="new_field_show_if_operator" data-condition-operator aria-describedby="new-field-show-if-operator-help">
            <?php foreach ($conditionOperators as $operator => $definition): ?>
              <option value="<?= h($operator) ?>"<?= $operator === ($newField['show_if_operator'] ?? 'filled') ? ' selected' : '' ?> data-requires-value="<?= !empty($definition['requires_value']) ? '1' : '0' ?>"><?= h((string)$definition['label']) ?></option>
            <?php endforeach; ?>
          </select>
          <small id="new-field-show-if-operator-help" class="field-help">Vyberte, jak se má vyhodnotit hodnota řídicího pole.</small>
        </div>
        <div>
          <label for="new-field-show-if-value">Požadovaná hodnota</label>
          <input type="text" id="new-field-show-if-value" name="new_field_show_if_value" value="<?= h((string)($newField['show_if_value'] ?? '')) ?>" data-condition-value aria-describedby="new-field-show-if-value-help">
          <small id="new-field-show-if-value-help" class="field-help">Pro více hodnot použijte oddělovač <code>|</code>. Pro checkbox nebo souhlas použijte <code>1</code>.</small>
        </div>
      </div>
      <div class="form-builder-check-row">
        <label><input type="checkbox" name="new_field_required" value="1"<?= !empty($newField['required']) ? ' checked' : '' ?>> Povinné pole</label>
        <label><input type="checkbox" name="new_field_allow_multiple" value="1"<?= !empty($newField['allow_multiple']) ? ' checked' : '' ?>> Povolit více souborů</label>
        <label><input type="checkbox" name="new_field_start_new_row" value="1"<?= !empty($newField['start_new_row']) ? ' checked' : '' ?>> Začít na novém řádku</label>
      </div>
    </fieldset>
  </fieldset>
  <?php else: ?>
    <p><em>Po vytvoření formuláře budete moci přidat jeho pole, jejich pořadí i potvrzovací zprávu.</em></p>
  <?php endif; ?>

  <input type="hidden" name="form_complete" value="1">
  <div class="button-row form-builder-actions">
    <button type="submit" class="btn btn-primary"><?= $form ? 'Uložit změny' : 'Vytvořit formulář' ?></button>
    <a href="<?= h($listReturn) ?>" class="btn">Zrušit</a>
  </div>
</form>

<script nonce="<?= h(cspNonce()) ?>">
(function () {
  const subjectInput = document.getElementById('submitter_confirmation_subject');
  const messageInput = document.getElementById('submitter_confirmation_message');
  const titleInput = document.getElementById('title');
  const successMessageInput = document.getElementById('success_message');
  const subjectPreview = document.getElementById('submitter-confirmation-subject-preview');
  const messagePreview = document.getElementById('submitter-confirmation-message-preview');
  const previewMap = <?= json_encode($submitterConfirmationPreview['placeholder_map'], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_INVALID_UTF8_SUBSTITUTE) ?>;
  const defaultSubjectTemplate = <?= json_encode(defaultFormSubmitterConfirmationSubjectTemplate(), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_INVALID_UTF8_SUBSTITUTE) ?>;
  const defaultMessageTemplate = <?= json_encode(defaultFormSubmitterConfirmationMessageTemplate(), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_INVALID_UTF8_SUBSTITUTE) ?>;

  const renderTemplate = (template, map) => {
    let output = template;
    Object.entries(map).forEach(([token, value]) => {
      output = output.split(token).join(value);
    });
    return output;
  };

  const updateConfirmationPreview = () => {
    if (!subjectPreview || !messagePreview) {
      return;
    }

    const dynamicMap = {
      ...previewMap,
      '{{form_title}}': titleInput && titleInput.value.trim() !== '' ? titleInput.value.trim() : (previewMap['{{form_title}}'] || ''),
      '{{success_message}}': successMessageInput && successMessageInput.value.trim() !== '' ? successMessageInput.value.trim() : (previewMap['{{success_message}}'] || '')
    };

    const subjectTemplate = subjectInput && subjectInput.value.trim() !== '' ? subjectInput.value : defaultSubjectTemplate;
    const messageTemplate = messageInput && messageInput.value.trim() !== '' ? messageInput.value : defaultMessageTemplate;

    subjectPreview.textContent = renderTemplate(subjectTemplate, dynamicMap);
    messagePreview.textContent = renderTemplate(messageTemplate, dynamicMap);
  };

  [subjectInput, messageInput, titleInput, successMessageInput].forEach((input) => {
    if (!input) {
      return;
    }
    input.addEventListener('input', updateConfirmationPreview);
    input.addEventListener('change', updateConfirmationPreview);
  });
  updateConfirmationPreview();

  const successBehaviorSelect = document.getElementById('success_behavior');
  const redirectRow = document.querySelector('[data-after-submit-redirect]');
  const actionGrid = document.querySelector('[data-after-submit-actions]');
  const syncSuccessBehavior = () => {
    if (!successBehaviorSelect || !redirectRow || !actionGrid) {
      return;
    }

    const isRedirect = successBehaviorSelect.value === 'redirect';
    redirectRow.hidden = !isRedirect;
    redirectRow.setAttribute('aria-hidden', isRedirect ? 'false' : 'true');
    actionGrid.hidden = isRedirect;
    actionGrid.setAttribute('aria-hidden', isRedirect ? 'true' : 'false');

    redirectRow.querySelectorAll('input, select, textarea').forEach((control) => {
      if (control instanceof HTMLInputElement || control instanceof HTMLSelectElement || control instanceof HTMLTextAreaElement) {
        control.disabled = !isRedirect;
      }
    });

    actionGrid.querySelectorAll('input, select, textarea').forEach((control) => {
      if (control instanceof HTMLInputElement || control instanceof HTMLSelectElement || control instanceof HTMLTextAreaElement) {
        control.disabled = isRedirect;
      }
    });
  };

  if (successBehaviorSelect) {
    successBehaviorSelect.addEventListener('change', syncSuccessBehavior);
    syncSuccessBehavior();
  }

  document.querySelectorAll('[data-condition-row]').forEach((row) => {
    const controllerSelect = row.querySelector('select[name$="[show_if_field]"], select[name="new_field_show_if_field"]');
    const operatorSelect = row.querySelector('[data-condition-operator]');
    const valueInput = row.querySelector('[data-condition-value]');
    if (!controllerSelect || !operatorSelect || !valueInput) {
      return;
    }

    const syncConditionRow = () => {
      const hasController = controllerSelect.value.trim() !== '';
      const selectedOption = operatorSelect.options[operatorSelect.selectedIndex];
      const requiresValue = selectedOption ? selectedOption.dataset.requiresValue === '1' : true;

      operatorSelect.disabled = !hasController;
      valueInput.disabled = !hasController || !requiresValue;

      if (!hasController) {
        valueInput.value = '';
        valueInput.placeholder = 'Nejdřív vyberte řídicí pole';
      } else if (!requiresValue) {
        valueInput.value = '';
        valueInput.placeholder = 'Tato podmínka nevyžaduje konkrétní hodnotu';
      } else if (valueInput.getAttribute('placeholder') === '' || valueInput.getAttribute('placeholder') === 'Tato podmínka nevyžaduje konkrétní hodnotu' || valueInput.getAttribute('placeholder') === 'Nejdřív vyberte řídicí pole') {
        valueInput.placeholder = 'Např. Vysoká|Kritická';
      }
    };

    controllerSelect.addEventListener('change', syncConditionRow);
    operatorSelect.addEventListener('change', syncConditionRow);
    syncConditionRow();
  });
}());
</script>

<?php adminFooter(); ?>
