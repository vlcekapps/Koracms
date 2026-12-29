<?php
$isEmbedded = !empty($isEmbedded);
$formFeedbackIdSuffix = (int)($form['id'] ?? 0);
$formSuccessMessageId = 'form-success-message-' . $formFeedbackIdSuffix;
$formErrorsId = 'form-errors-' . $formFeedbackIdSuffix;
$formErrorsHeadingId = 'form-errors-heading-' . $formFeedbackIdSuffix;
?>
<div class="<?= $isEmbedded ? 'auth-shell auth-shell--embed' : 'auth-shell' ?>">
  <section class="surface surface--narrow<?= $isEmbedded ? ' surface--embed' : '' ?>" aria-labelledby="form-title">
    <h1 id="form-title" class="section-title <?= $isEmbedded ? 'section-title--compact' : 'section-title--hero' ?>"><?= h((string)$form['title']) ?></h1>

    <?php if (trim((string)($form['description'] ?? '')) !== ''): ?>
      <p class="section-subtitle"><?= h((string)$form['description']) ?></p>
    <?php endif; ?>

    <?php if ($success): ?>
      <div class="status-message status-message--success" role="status" aria-atomic="true" aria-labelledby="<?= h($formSuccessMessageId) ?>" tabindex="-1" autofocus>
        <p id="<?= h($formSuccessMessageId) ?>"><strong><?= h(trim((string)($form['success_message'] ?? '')) !== '' ? (string)$form['success_message'] : 'Formulář byl úspěšně odeslán. Děkujeme!') ?></strong></p>
        <?php if (!empty($successActions)): ?>
          <div class="status-actions">
            <?php foreach ($successActions as $action): ?>
              <a href="<?= h((string)$action['url']) ?>"<?= $isEmbedded ? ' target="_top"' : '' ?> class="<?= ($action['variant'] ?? '') === 'primary' ? 'button-primary' : 'btn' ?>"><?= h((string)$action['label']) ?></a>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>
    <?php else: ?>
      <?php
      $fieldTargets = ['captcha' => 'captcha'];
        $fieldLabels = [];
        foreach ($fields as $item) {
            $fieldLabels[publicFormInputName((string)$item['name'])] = (string)$item['label'];
        }
        // An editor can also create a field named e.g. "topic-help" or "topic-0".
        $fieldPartId = static function (string $input, string $suffix) use ($fieldLabels): string {
            $part = $input . '-' . $suffix;
            return (isset($fieldLabels[$part]) ? 'form-part-' : 'field-') . $part;
        };
        $conditionalHints = [];
        foreach ($fields as $item) {
            $itemName = publicFormInputName((string)$item['name']);
            $itemType = normalizeFormFieldType((string)$item['field_type']);
            if (in_array($itemType, ['section', 'hidden'], true)) {
                continue;
            }
            $isGroup = in_array($itemType, ['radio', 'checkbox_group'], true);
            if (!$isGroup || formFieldOptionsList((string)($item['options'] ?? '')) !== []) {
                $fieldTargets[$itemName] = $isGroup ? $fieldPartId($itemName, '0') : 'field-' . $itemName;
            }
            if (trim((string)($item['show_if_field'] ?? '')) !== '') {
                $conditionalHints[] = $item;
            }
        }
        ?>
      <?php if (!empty($errors)): ?>
        <div id="<?= h($formErrorsId) ?>" class="status-message status-message--error" role="alert" aria-atomic="true" aria-labelledby="<?= h($formErrorsHeadingId) ?>" tabindex="-1" autofocus>
          <p id="<?= h($formErrorsHeadingId) ?>" class="sr-only">Formulář se nepodařilo odeslat</p>
          <p><strong>Před dalším odesláním zkontrolujte:</strong></p>
          <ul>
            <?php foreach ($errors as $index => $error): ?>
              <?php $target = $fieldTargets[$errorFields[$index] ?? ''] ?? ''; ?>
              <li><?php if ($target !== ''): ?><a href="#<?= h($target) ?>"><?= h($error) ?></a><?php else: ?><?= h($error) ?><?php endif; ?></li>
            <?php endforeach; ?>
            <?php foreach (($retryFields ?? []) as $retryName => $retryMessage): ?>
              <li><a href="#<?= h($fieldTargets[$retryName]) ?>"><?= h($fieldLabels[$retryName] . ': ' . $retryMessage) ?></a></li>
            <?php endforeach; ?>
          </ul>
          <?php if (empty($fieldErrors['captcha'])): ?>
            <p><a href="#captcha">Vyřešte nový příklad pro ověření proti spamu.</a></p>
          <?php endif; ?>
        </div>
      <?php endif; ?>

      <p class="help-text">Pole označená hvězdičkou (*) jsou povinná.</p>
      <?php if ($conditionalHints !== []): ?>
        <noscript>
          <p>Bez JavaScriptu se zobrazují i podmíněná pole. Vyplňte je pouze v uvedených případech. Ostatní odpovědi v těchto polích se neuloží.</p>
          <ul>
            <?php foreach ($conditionalHints as $item): ?>
              <?php
                $controllerName = publicFormInputName(trim((string)$item['show_if_field']));
                $expected = trim((string)($item['show_if_value'] ?? ''));
                $operator = normalizeFormConditionOperator((string)($item['show_if_operator'] ?? ''), $expected);
                ?>
              <li><?= h((string)$item['label']) ?>: pokud pole „<?= h($fieldLabels[$controllerName] ?? $controllerName) ?>“ <?= h(formConditionOperatorDefinitions()[$operator]['label']) ?><?= formConditionOperatorRequiresValue($operator) ? ' „' . h($expected) . '“' : '' ?>.</li>
            <?php endforeach; ?>
          </ul>
        </noscript>
      <?php endif; ?>

      <form method="post" action="<?= h(formPublicPath($form, $isEmbedded ? ['embed' => '1'] : [])) ?>" enctype="multipart/form-data" novalidate class="form-stack" aria-labelledby="form-title" data-conditional-form<?php if (!empty($errors)): ?> aria-describedby="<?= h($formErrorsId) ?>"<?php endif; ?>>
        <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
        <?php if ((int)($form['use_honeypot'] ?? 1) === 1): ?>
          <?= honeypotField() ?>
        <?php endif; ?>

        <div class="form-fieldset">
          <?php $currentFieldsContainer = null; ?>

          <?php foreach ($fields as $field): ?>
            <?php
                $fieldType = normalizeFormFieldType((string)($field['field_type'] ?? 'text'));
              $helpText = trim((string)($field['help_text'] ?? ''));

              $inputName = publicFormInputName((string)$field['name']);
              $name = h($inputName);
              $showIfField = trim((string)($field['show_if_field'] ?? ''));
              $showIfValue = trim((string)($field['show_if_value'] ?? ''));
              $showIfOperator = normalizeFormConditionOperator((string)($field['show_if_operator'] ?? ''), $showIfValue);
              $conditionalAttributes = ' data-field-name="' . $name . '"';
              if ($showIfField !== '') {
                  $conditionalAttributes .= ' data-show-if-field="' . h(publicFormInputName($showIfField)) . '" data-show-if-operator="' . h($showIfOperator) . '" data-show-if-value="' . h($showIfValue) . '"';
              }

              if ($fieldType === 'hidden') {
                  ?>
                  <input type="hidden" name="<?= $name ?>" value="<?= h(trim((string)($field['default_value'] ?? ''))) ?>"<?= $conditionalAttributes ?>>
                  <?php
                  continue;
              }

              if ($fieldType === 'section') {
                  if ($currentFieldsContainer === 'root') {
                      echo '</div>';
                  } elseif ($currentFieldsContainer === 'section') {
                      echo '</div></fieldset>';
                  }
                  $currentFieldsContainer = 'section';
                  ?>
                  <fieldset class="form-fieldset form-section-card">
                    <legend><?= h((string)$field['label']) ?></legend>
                    <?php if ($helpText !== ''): ?>
                      <p class="field-help field-help--section"><?= h($helpText) ?></p>
                    <?php endif; ?>
                    <div class="form-fields-grid">
                  <?php
                  continue;
              }

              if ($currentFieldsContainer === null) {
                  $currentFieldsContainer = 'root';
                  echo '<div class="form-fields-grid">';
              }

              $label = h((string)$field['label']);
              $required = (int)$field['is_required'];
              $defaultValue = (string)($field['default_value'] ?? '');
              $rawValue = $formData[$field['name']] ?? (
                  $fieldType === 'checkbox_group'
                  ? ($defaultValue !== '' ? formFieldOptionsList(str_replace(',', '|', $defaultValue)) : [])
                  : $defaultValue
              );
              if ($fieldType === 'consent') {
                  $rawValue = '';
              }
              if ($fieldType === 'file') {
                  $limit = max(1, (int)($field['max_file_size_mb'] ?? koraDefaultUploadMaxSizeMb()));
                  $accept = trim((string)($field['accept_types'] ?? ''));
                  $helpText = trim($helpText . ' Maximální velikost jednoho souboru: ' . $limit . ' MB.'
                      . ($accept !== '' ? ' Povolené typy: ' . $accept . '.' : '')
                      . (formFieldAllowsMultipleFiles($field) ? ' Můžete vybrat více souborů.' : ''));
              }
              if (isset($retryFields[$inputName])) {
                  $helpText = trim($helpText . ' ' . $retryFields[$inputName]);
              }
              $value = is_array($rawValue) ? '' : h((string)$rawValue);
              $fieldId = 'field-' . $name;
              $placeholder = h((string)($field['placeholder'] ?? ''));
              $fieldErrorMessages = array_values(array_filter((array)($fieldErrors[$inputName] ?? []), static fn ($message): bool => trim((string)$message) !== ''));
              $hasFieldError = $fieldErrorMessages !== [];
              $fieldHelpId = $helpText !== '' ? $fieldPartId($inputName, 'help') : '';
              $fieldErrorId = $fieldPartId($inputName, 'error');
              $describedByIds = [];
              if ($fieldHelpId !== '') {
                  $describedByIds[] = $fieldHelpId;
              }
              if ($hasFieldError) {
                  $describedByIds[] = $fieldErrorId;
              }
              $describedBy = implode(' ', $describedByIds);
              $optionList = formFieldOptionsList((string)($field['options'] ?? ''));
              $fieldLayoutWidth = normalizeFormFieldLayoutWidth((string)($field['layout_width'] ?? 'full'));
              $fieldClass = 'field form-field form-field--' . $fieldLayoutWidth . ' js-conditional-field';
              ?>

            <?php if (formFieldStartsNewRow($field)): ?>
              <div class="form-row-break" aria-hidden="true"></div>
            <?php endif; ?>

            <?php if ($fieldType === 'checkbox_group'): ?>
              <fieldset class="<?= h($fieldClass) ?> form-fieldset"<?= $conditionalAttributes ?><?= $hasFieldError ? ' aria-invalid="true"' : '' ?>>
                <legend><?= $label ?><?= $required ? ' <span aria-hidden="true">*</span> (vyberte alespoň jednu možnost)' : '' ?></legend>
                <?php foreach ($optionList as $index => $opt): ?>
                  <?php
                      $checkboxId = h($fieldPartId($inputName, (string)$index));
                    $isChecked = is_array($rawValue) && in_array($opt, $rawValue, true);
                    ?>
                  <div>
                    <label for="<?= $checkboxId ?>">
                      <input type="checkbox" id="<?= $checkboxId ?>" name="<?= $name ?>[]" value="<?= h($opt) ?>"<?= $isChecked ? ' checked' : '' ?><?= $describedBy !== '' ? ' aria-describedby="' . h($describedBy) . '"' : '' ?><?= $hasFieldError ? ' aria-invalid="true"' : '' ?>>
                      <?= h($opt) ?>
                    </label>
                  </div>
                <?php endforeach; ?>
                <?php if ($fieldHelpId !== ''): ?>
                  <small id="<?= h($fieldHelpId) ?>" class="field-help"><?= h($helpText) ?></small>
                <?php endif; ?>
                <?php if ($hasFieldError): ?>
                  <small id="<?= h($fieldErrorId) ?>" class="field-error"><?= h($fieldErrorMessages[0]) ?></small>
                <?php endif; ?>
              </fieldset>

            <?php elseif (in_array($fieldType, ['checkbox', 'consent'], true)): ?>
              <div class="<?= h($fieldClass) ?>"<?= $conditionalAttributes ?>>
                <label for="<?= $fieldId ?>">
                  <input type="checkbox" id="<?= $fieldId ?>" name="<?= $name ?>" value="1"<?= $fieldType === 'consent' ? ' data-autosave-confirmation autocomplete="off"' : '' ?><?= ((string)$rawValue) === '1' ? ' checked' : '' ?><?= $required ? ' required aria-required="true"' : '' ?><?= $describedBy !== '' ? ' aria-describedby="' . h($describedBy) . '"' : '' ?><?= $hasFieldError ? ' aria-invalid="true"' : '' ?>>
                  <?= $label ?><?= $required ? ' <span aria-hidden="true">*</span>' : '' ?>
                </label>
                <?php if ($fieldHelpId !== ''): ?>
                  <small id="<?= h($fieldHelpId) ?>" class="field-help"><?= h($helpText) ?></small>
                <?php endif; ?>
                <?php if ($hasFieldError): ?>
                  <small id="<?= h($fieldErrorId) ?>" class="field-error"><?= h($fieldErrorMessages[0]) ?></small>
                <?php endif; ?>
              </div>

            <?php elseif ($fieldType === 'select'): ?>
              <div class="<?= h($fieldClass) ?>"<?= $conditionalAttributes ?>>
                <label for="<?= $fieldId ?>"><?= $label ?><?= $required ? ' <span aria-hidden="true">*</span>' : '' ?></label>
                <select id="<?= $fieldId ?>" name="<?= $name ?>" class="form-control"<?= $required ? ' required aria-required="true"' : '' ?><?= $describedBy !== '' ? ' aria-describedby="' . h($describedBy) . '"' : '' ?><?= $hasFieldError ? ' aria-invalid="true"' : '' ?>>
                  <option value="">Vyberte možnost</option>
                  <?php foreach ($optionList as $opt): ?>
                    <option value="<?= h($opt) ?>"<?= $rawValue === $opt ? ' selected' : '' ?>><?= h($opt) ?></option>
                  <?php endforeach; ?>
                </select>
                <?php if ($fieldHelpId !== ''): ?>
                  <small id="<?= h($fieldHelpId) ?>" class="field-help"><?= h($helpText) ?></small>
                <?php endif; ?>
                <?php if ($hasFieldError): ?>
                  <small id="<?= h($fieldErrorId) ?>" class="field-error"><?= h($fieldErrorMessages[0]) ?></small>
                <?php endif; ?>
              </div>

            <?php elseif ($fieldType === 'radio'): ?>
              <fieldset class="<?= h($fieldClass) ?> form-fieldset"<?= $conditionalAttributes ?><?= $hasFieldError ? ' aria-invalid="true"' : '' ?>>
                <legend><?= $label ?><?= $required ? ' <span aria-hidden="true">*</span>' : '' ?></legend>
                <?php foreach ($optionList as $index => $opt): ?>
                  <?php $radioId = h($fieldPartId($inputName, (string)$index)); ?>
                  <div>
                    <label for="<?= $radioId ?>">
                      <input type="radio" id="<?= $radioId ?>" name="<?= $name ?>" value="<?= h($opt) ?>"<?= ($rawValue ?? '') === $opt ? ' checked' : '' ?><?= $required ? ' required aria-required="true"' : '' ?><?= $describedBy !== '' ? ' aria-describedby="' . h($describedBy) . '"' : '' ?><?= $hasFieldError ? ' aria-invalid="true"' : '' ?>>
                      <?= h($opt) ?>
                    </label>
                  </div>
                <?php endforeach; ?>
                <?php if ($fieldHelpId !== ''): ?>
                  <small id="<?= h($fieldHelpId) ?>" class="field-help"><?= h($helpText) ?></small>
                <?php endif; ?>
                <?php if ($hasFieldError): ?>
                  <small id="<?= h($fieldErrorId) ?>" class="field-error"><?= h($fieldErrorMessages[0]) ?></small>
                <?php endif; ?>
              </fieldset>

            <?php elseif ($fieldType === 'textarea'): ?>
              <div class="<?= h($fieldClass) ?>"<?= $conditionalAttributes ?>>
                <label for="<?= $fieldId ?>"><?= $label ?><?= $required ? ' <span aria-hidden="true">*</span>' : '' ?></label>
                <textarea id="<?= $fieldId ?>" name="<?= $name ?>" class="form-control"<?= $required ? ' required aria-required="true"' : '' ?><?= $placeholder !== '' ? ' placeholder="' . $placeholder . '"' : '' ?><?= $describedBy !== '' ? ' aria-describedby="' . h($describedBy) . '"' : '' ?><?= $hasFieldError ? ' aria-invalid="true"' : '' ?>><?= $value ?></textarea>
                <?php if ($fieldHelpId !== ''): ?>
                  <small id="<?= h($fieldHelpId) ?>" class="field-help"><?= h($helpText) ?></small>
                <?php endif; ?>
                <?php if ($hasFieldError): ?>
                  <small id="<?= h($fieldErrorId) ?>" class="field-error"><?= h($fieldErrorMessages[0]) ?></small>
                <?php endif; ?>
              </div>

            <?php elseif ($fieldType === 'file'): ?>
              <div class="<?= h($fieldClass) ?>"<?= $conditionalAttributes ?>>
                <label for="<?= $fieldId ?>"><?= $label ?><?= $required ? ' <span aria-hidden="true">*</span>' : '' ?></label>
                <input type="file" id="<?= $fieldId ?>" name="<?= $name ?><?= formFieldAllowsMultipleFiles($field) ? '[]' : '' ?>" class="form-control"
                       <?= $required ? ' required aria-required="true"' : '' ?>
                       <?= trim((string)($field['accept_types'] ?? '')) !== '' ? ' accept="' . h((string)$field['accept_types']) . '"' : '' ?>
                       <?= formFieldAllowsMultipleFiles($field) ? ' multiple' : '' ?>
                       <?= $describedBy !== '' ? ' aria-describedby="' . h($describedBy) . '"' : '' ?>
                       <?= $hasFieldError ? ' aria-invalid="true"' : '' ?>>
                <?php if ($fieldHelpId !== ''): ?>
                  <small id="<?= h($fieldHelpId) ?>" class="field-help"><?= h($helpText) ?></small>
                <?php endif; ?>
                <?php if ($hasFieldError): ?>
                  <small id="<?= h($fieldErrorId) ?>" class="field-error"><?= h($fieldErrorMessages[0]) ?></small>
                <?php endif; ?>
              </div>

            <?php else: ?>
              <?php
                $inputType = match ($fieldType) {
                    'email' => 'email',
                    'tel' => 'tel',
                    'number' => 'number',
                    'date' => 'date',
                    'url' => 'url',
                    default => 'text',
                };
                $autocompletePurpose = formFieldAutocompletePurpose(
                    $fieldType,
                    (string)($field['name'] ?? ''),
                    (string)($field['label'] ?? '')
                );
                $autocomplete = $autocompletePurpose !== ''
                    ? ' autocomplete="' . h($autocompletePurpose) . '"'
                    : '';
                ?>
              <div class="<?= h($fieldClass) ?>"<?= $conditionalAttributes ?>>
                <label for="<?= $fieldId ?>"><?= $label ?><?= $required ? ' <span aria-hidden="true">*</span>' : '' ?></label>
                <input type="<?= $inputType ?>" id="<?= $fieldId ?>" name="<?= $name ?>" class="form-control"
                       value="<?= $value ?>"<?= $required ? ' required aria-required="true"' : '' ?><?= $inputType === 'number' ? ' step="any"' : '' ?><?= $autocomplete ?><?= $placeholder !== '' ? ' placeholder="' . $placeholder . '"' : '' ?><?= $describedBy !== '' ? ' aria-describedby="' . h($describedBy) . '"' : '' ?><?= $hasFieldError ? ' aria-invalid="true"' : '' ?>>
                <?php if ($fieldHelpId !== ''): ?>
                  <small id="<?= h($fieldHelpId) ?>" class="field-help"><?= h($helpText) ?></small>
                <?php endif; ?>
                <?php if ($hasFieldError): ?>
                  <small id="<?= h($fieldErrorId) ?>" class="field-error"><?= h($fieldErrorMessages[0]) ?></small>
                <?php endif; ?>
              </div>
            <?php endif; ?>
          <?php endforeach; ?>

          <?php if ($currentFieldsContainer === 'root'): ?>
            </div>
          <?php elseif ($currentFieldsContainer === 'section'): ?>
            </div></fieldset>
          <?php endif; ?>

          <div class="form-fields-grid form-fields-grid--single">
            <?php
                $captchaErrors = array_values(array_filter((array)($fieldErrors['captcha'] ?? []), static fn ($message): bool => trim((string)$message) !== ''));
$captchaHasError = $captchaErrors !== [];
$captchaDescribedByIds = ['captcha-help'];
if ($captchaHasError) {
    $captchaDescribedByIds[] = 'captcha-error';
}
$captchaDescribedBy = implode(' ', $captchaDescribedByIds);
?>
            <div class="field form-field form-field--full">
              <input type="hidden" name="captcha_id" value="<?= h((string)($captchaId ?? '')) ?>">
              <label for="captcha">Ověření: kolik je <?= h($captchaExpr) ?>? <span aria-hidden="true">*</span></label>
              <input type="text" id="captcha" name="captcha" class="form-control form-control--compact" required
                     aria-required="true" inputmode="numeric" autocomplete="off" aria-describedby="<?= h($captchaDescribedBy) ?>"<?= $captchaHasError ? ' aria-invalid="true"' : '' ?>>
              <small id="captcha-help" class="field-help">Krátké ověření proti spamu. Zadejte jen výsledek příkladu.</small>
              <?php if ($captchaHasError): ?>
                <small id="captcha-error" class="field-error"><?= h($captchaErrors[0]) ?></small>
              <?php endif; ?>
            </div>
          </div>

          <div class="button-row button-row--start">
            <button type="submit" class="button-primary"><?= h(trim((string)($form['submit_label'] ?? '')) !== '' ? (string)$form['submit_label'] : 'Odeslat formulář') ?></button>
          </div>
        </div>
      </form>

      <script nonce="<?= h(cspNonce()) ?>">
      (function () {
        document.querySelectorAll('[data-conditional-form]').forEach((form) => {
          const fields = new Map();
          form.querySelectorAll('[data-field-name]').forEach((wrapper) => {
            const controls = wrapper.matches('input') ? [wrapper] : Array.from(wrapper.querySelectorAll('input, select, textarea'));
            fields.set(wrapper.dataset.fieldName, { wrapper, controls });
          });

          const summary = document.getElementById(form.getAttribute('aria-describedby'));
          const links = summary ? Array.from(summary.querySelectorAll('li a[href^="#"]')) : [];
          const trim = (value) => value.replace(/^[ \t\n\r\0\v]+|[ \t\n\r\0\v]+$/g, '');
          const matches = (rule, controls) => {
            const values = controls.flatMap((control) => {
              if (control.type === 'file') {
                return control.files.length ? ['__uploaded__'] : [];
              }
              if ((control.type === 'checkbox' || control.type === 'radio') && !control.checked) {
                return [];
              }
              const value = trim(control.value);
              return value === '' ? [] : [value];
            });
            const expected = rule.showIfValue;
            const group = controls.length && controls[0].type === 'checkbox' && controls[0].name.endsWith('[]');
            const equal = group ? values.includes(expected) : (values[0] || '') === expected;
            const contains = () => expected.split(/[|,]/).map(trim).some((item) => values.includes(item));
            switch (rule.showIfOperator) {
              case 'empty': return values.length === 0;
              case 'equals': return equal;
              case 'not_equals': return !equal;
              case 'contains': return contains();
              case 'not_contains': return !contains();
              default: return values.length > 0;
            }
          };

          const updateVisibility = () => {
            // Resolve parents first, even when a dependent precedes them in the form.
            const active = new Map();
            const isActive = (name) => {
              if (active.has(name)) return active.get(name);
              if (!fields.has(name)) return false;
              active.set(name, false); // Cycles stay inactive, as on the server.
              const rule = fields.get(name).wrapper.dataset;
              const parent = rule.showIfField;
              const visible = !parent || (isActive(parent) && matches(rule, fields.get(parent).controls));
              active.set(name, visible);
              return visible;
            };
            fields.forEach(({ wrapper, controls }, name) => {
              if (!wrapper.dataset.showIfField) return;
              const hidden = !isActive(name);
              wrapper.hidden = hidden;
              const rowBreak = wrapper.previousElementSibling;
              if (rowBreak && rowBreak.classList.contains('form-row-break')) rowBreak.hidden = hidden;
              controls.forEach((control) => {
                control.disabled = hidden;
                if (hidden && control.hasAttribute('data-autosave-confirmation')) control.checked = false;
              });
            });
            links.forEach((link) => {
              const target = document.getElementById(link.hash.slice(1));
              link.parentElement.hidden = !!target && target.disabled;
            });
          };

          form.addEventListener('change', updateVisibility);
          form.addEventListener('input', updateVisibility);
          window.addEventListener('pageshow', (event) => {
            if (event.persisted) {
              form.querySelectorAll('[data-autosave-confirmation]').forEach((control) => { control.checked = false; });
            }
            updateVisibility();
          });
          updateVisibility();
        });
      }());
      </script>
    <?php endif; ?>
  </section>
</div>
