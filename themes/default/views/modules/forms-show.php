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
      <div class="status-message status-message--success" role="status" aria-atomic="true" aria-labelledby="<?= h($formSuccessMessageId) ?>">
        <p id="<?= h($formSuccessMessageId) ?>"><strong><?= h(trim((string)($form['success_message'] ?? '')) !== '' ? (string)$form['success_message'] : 'Formulář byl úspěšně odeslán. Děkujeme!') ?></strong></p>
        <?php if (!empty($successActions)): ?>
          <div class="status-actions">
            <?php foreach ($successActions as $action): ?>
              <a href="<?= h((string)$action['url']) ?>" class="<?= ($action['variant'] ?? '') === 'primary' ? 'button-primary' : 'btn' ?>"><?= h((string)$action['label']) ?></a>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>
    <?php else: ?>
      <?php if (!empty($errors)): ?>
        <div id="<?= h($formErrorsId) ?>" class="status-message status-message--error" role="alert" aria-atomic="true" aria-labelledby="<?= h($formErrorsHeadingId) ?>">
          <p id="<?= h($formErrorsHeadingId) ?>" class="sr-only">Formulář se nepodařilo odeslat</p>
          <ul>
            <?php foreach ($errors as $error): ?><li><?= h($error) ?></li><?php endforeach; ?>
          </ul>
        </div>
      <?php endif; ?>

      <?php
      $displayStateData = [];
      foreach ($fields as $visibilityField) {
          $visibilityType = normalizeFormFieldType((string)($visibilityField['field_type'] ?? 'text'));
          $visibilityName = (string)($visibilityField['name'] ?? '');
          $visibilityDefault = (string)($visibilityField['default_value'] ?? '');

          if ($visibilityType === 'hidden') {
              $displayStateData[$visibilityName] = $visibilityDefault;
              continue;
          }

          if ($visibilityType === 'checkbox_group') {
              $displayStateData[$visibilityName] = array_key_exists($visibilityName, $formData)
                  ? (array)$formData[$visibilityName]
                  : ($visibilityDefault !== '' ? formFieldOptionsList(str_replace(',', '|', $visibilityDefault)) : []);
              continue;
          }

          if (in_array($visibilityType, ['checkbox', 'consent'], true)) {
              $displayStateData[$visibilityName] = (string)($formData[$visibilityName] ?? $visibilityDefault);
              continue;
          }

          $displayStateData[$visibilityName] = (string)($formData[$visibilityName] ?? $visibilityDefault);
      }
      ?>

      <form method="post" action="<?= h(formPublicPath($form, $isEmbedded ? ['embed' => '1'] : [])) ?>" enctype="multipart/form-data" novalidate class="form-stack" data-conditional-form<?php if (!empty($errors)): ?> aria-describedby="<?= h($formErrorsId) ?>"<?php endif; ?>>
        <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
        <?php if ((int)($form['use_honeypot'] ?? 1) === 1): ?>
          <?= honeypotField() ?>
        <?php endif; ?>

        <div class="form-fieldset" aria-labelledby="form-title">
          <?php $currentFieldsContainer = null; ?>

          <?php foreach ($fields as $field): ?>
            <?php
              $fieldType = normalizeFormFieldType((string)($field['field_type'] ?? 'text'));
              $helpText = trim((string)($field['help_text'] ?? ''));

              if ($fieldType === 'hidden') {
                  $name = h(publicFormInputName((string)$field['name']));
                  $defaultValue = (string)($field['default_value'] ?? '');
                  ?>
                  <input type="hidden" name="<?= $name ?>" value="<?= h((string)$defaultValue) ?>">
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

              $name = h(publicFormInputName((string)$field['name']));
              $label = h((string)$field['label']);
              $required = (int)$field['is_required'];
              $defaultValue = (string)($field['default_value'] ?? '');
              $rawValue = $formData[$field['name']] ?? (
                $fieldType === 'checkbox_group'
                  ? ($defaultValue !== '' ? formFieldOptionsList(str_replace(',', '|', $defaultValue)) : [])
                  : $defaultValue
              );
              $value = is_array($rawValue) ? '' : h((string)$rawValue);
              $fieldId = 'field-' . $name;
              $placeholder = h((string)($field['placeholder'] ?? ''));
              $fieldErrorMessages = array_values(array_filter((array)($fieldErrors[publicFormInputName((string)$field['name'])] ?? []), static fn($message): bool => trim((string)$message) !== ''));
              $hasFieldError = $fieldErrorMessages !== [];
              $fieldHelpId = $helpText !== '' ? $fieldId . '-help' : '';
              $fieldErrorId = $fieldId . '-error';
              $describedByIds = [];
              if ($fieldHelpId !== '') {
                  $describedByIds[] = $fieldHelpId;
              }
              if ($hasFieldError) {
                  $describedByIds[] = $fieldErrorId;
              }
              $describedBy = implode(' ', $describedByIds);
              $optionList = formFieldOptionsList((string)($field['options'] ?? ''));
              $showIfField = trim((string)($field['show_if_field'] ?? ''));
              $showIfValue = trim((string)($field['show_if_value'] ?? ''));
              $showIfOperator = normalizeFormConditionOperator((string)($field['show_if_operator'] ?? ''), $showIfValue);
              $isConditionallyVisible = formFieldConditionMatches($field, $displayStateData);
              $fieldLayoutWidth = normalizeFormFieldLayoutWidth((string)($field['layout_width'] ?? 'full'));
              $fieldClass = 'field form-field form-field--' . $fieldLayoutWidth . ' js-conditional-field';
              $conditionalAttributes = $showIfField !== ''
                ? ' data-show-if-field="' . h(publicFormInputName($showIfField)) . '" data-show-if-operator="' . h($showIfOperator) . '" data-show-if-value="' . h($showIfValue) . '"'
                : '';
              $conditionalHidden = !$isConditionallyVisible ? ' hidden aria-hidden="true"' : '';
            ?>

            <?php if (formFieldStartsNewRow($field)): ?>
              <div class="form-row-break js-conditional-field"<?= $conditionalAttributes ?><?= !$isConditionallyVisible ? ' hidden' : '' ?> aria-hidden="true"></div>
            <?php endif; ?>

            <?php if ($fieldType === 'checkbox_group'): ?>
              <fieldset class="<?= h($fieldClass) ?> form-fieldset"<?= $conditionalAttributes ?><?= $conditionalHidden ?><?= $hasFieldError ? ' aria-invalid="true"' : '' ?>>
                <legend><?= $label ?><?= $required ? ' <span aria-hidden="true">*</span>' : '' ?></legend>
                <?php foreach ($optionList as $index => $opt): ?>
                  <?php
                    $checkboxId = $fieldId . '-' . $index;
                    $isChecked = is_array($rawValue) && in_array($opt, $rawValue, true);
                  ?>
                  <div>
                    <label for="<?= $checkboxId ?>">
                      <input type="checkbox" id="<?= $checkboxId ?>" name="<?= $name ?>[]" value="<?= h($opt) ?>"<?= $isChecked ? ' checked' : '' ?><?= $describedBy !== '' ? ' aria-describedby="' . h($describedBy) . '"' : '' ?><?= $hasFieldError ? ' aria-invalid="true"' : '' ?><?= $required && $index === 0 ? ' aria-required="true"' : '' ?><?= !$isConditionallyVisible ? ' disabled' : '' ?>>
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
              <div class="<?= h($fieldClass) ?>"<?= $conditionalAttributes ?><?= $conditionalHidden ?>>
                <label for="<?= $fieldId ?>">
                  <input type="checkbox" id="<?= $fieldId ?>" name="<?= $name ?>" value="1"<?= ((string)$rawValue) === '1' ? ' checked' : '' ?><?= $required ? ' required aria-required="true"' : '' ?><?= $describedBy !== '' ? ' aria-describedby="' . h($describedBy) . '"' : '' ?><?= $hasFieldError ? ' aria-invalid="true"' : '' ?><?= !$isConditionallyVisible ? ' disabled' : '' ?>>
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
              <div class="<?= h($fieldClass) ?>"<?= $conditionalAttributes ?><?= $conditionalHidden ?>>
                <label for="<?= $fieldId ?>"><?= $label ?><?= $required ? ' <span aria-hidden="true">*</span>' : '' ?></label>
                <select id="<?= $fieldId ?>" name="<?= $name ?>" class="form-control"<?= $required ? ' required aria-required="true"' : '' ?><?= $describedBy !== '' ? ' aria-describedby="' . h($describedBy) . '"' : '' ?><?= $hasFieldError ? ' aria-invalid="true"' : '' ?><?= !$isConditionallyVisible ? ' disabled' : '' ?>>
                  <option value="">Vyberte možnost</option>
                  <?php foreach ($optionList as $opt): ?>
                    <option value="<?= h($opt) ?>"<?= ($formData[$field['name']] ?? '') === $opt ? ' selected' : '' ?>><?= h($opt) ?></option>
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
              <fieldset class="<?= h($fieldClass) ?> form-fieldset"<?= $conditionalAttributes ?><?= $conditionalHidden ?><?= $hasFieldError ? ' aria-invalid="true"' : '' ?>>
                <legend><?= $label ?><?= $required ? ' <span aria-hidden="true">*</span>' : '' ?></legend>
                <?php foreach ($optionList as $index => $opt): ?>
                  <?php $radioId = $fieldId . '-' . $index; ?>
                  <div>
                    <label for="<?= $radioId ?>">
                      <input type="radio" id="<?= $radioId ?>" name="<?= $name ?>" value="<?= h($opt) ?>"<?= ($rawValue ?? '') === $opt ? ' checked' : '' ?><?= $required ? ' required aria-required="true"' : '' ?><?= $describedBy !== '' ? ' aria-describedby="' . h($describedBy) . '"' : '' ?><?= $hasFieldError ? ' aria-invalid="true"' : '' ?><?= !$isConditionallyVisible ? ' disabled' : '' ?>>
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
              <div class="<?= h($fieldClass) ?>"<?= $conditionalAttributes ?><?= $conditionalHidden ?>>
                <label for="<?= $fieldId ?>"><?= $label ?><?= $required ? ' <span aria-hidden="true">*</span>' : '' ?></label>
                <textarea id="<?= $fieldId ?>" name="<?= $name ?>" class="form-control"<?= $required ? ' required aria-required="true"' : '' ?><?= $placeholder !== '' ? ' placeholder="' . $placeholder . '"' : '' ?><?= $describedBy !== '' ? ' aria-describedby="' . h($describedBy) . '"' : '' ?><?= $hasFieldError ? ' aria-invalid="true"' : '' ?><?= !$isConditionallyVisible ? ' disabled' : '' ?>><?= $value ?></textarea>
                <?php if ($fieldHelpId !== ''): ?>
                  <small id="<?= h($fieldHelpId) ?>" class="field-help"><?= h($helpText) ?></small>
                <?php endif; ?>
                <?php if ($hasFieldError): ?>
                  <small id="<?= h($fieldErrorId) ?>" class="field-error"><?= h($fieldErrorMessages[0]) ?></small>
                <?php endif; ?>
              </div>

            <?php elseif ($fieldType === 'file'): ?>
              <div class="<?= h($fieldClass) ?>"<?= $conditionalAttributes ?><?= $conditionalHidden ?>>
                <label for="<?= $fieldId ?>"><?= $label ?><?= $required ? ' <span aria-hidden="true">*</span>' : '' ?></label>
                <input type="file" id="<?= $fieldId ?>" name="<?= $name ?>" class="form-control"
                       <?= $required ? ' required aria-required="true"' : '' ?>
                       <?= trim((string)($field['accept_types'] ?? '')) !== '' ? ' accept="' . h((string)$field['accept_types']) . '"' : '' ?>
                       <?= formFieldAllowsMultipleFiles($field) ? ' multiple' : '' ?>
                       <?= $describedBy !== '' ? ' aria-describedby="' . h($describedBy) . '"' : '' ?>
                       <?= $hasFieldError ? ' aria-invalid="true"' : '' ?>
                       <?= !$isConditionallyVisible ? ' disabled' : '' ?>>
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
              <div class="<?= h($fieldClass) ?>"<?= $conditionalAttributes ?><?= $conditionalHidden ?>>
                <label for="<?= $fieldId ?>"><?= $label ?><?= $required ? ' <span aria-hidden="true">*</span>' : '' ?></label>
                <input type="<?= $inputType ?>" id="<?= $fieldId ?>" name="<?= $name ?>" class="form-control"
                       value="<?= $value ?>"<?= $required ? ' required aria-required="true"' : '' ?><?= $autocomplete ?><?= $placeholder !== '' ? ' placeholder="' . $placeholder . '"' : '' ?><?= $describedBy !== '' ? ' aria-describedby="' . h($describedBy) . '"' : '' ?><?= $hasFieldError ? ' aria-invalid="true"' : '' ?><?= !$isConditionallyVisible ? ' disabled' : '' ?>>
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
              $captchaErrors = array_values(array_filter((array)($fieldErrors['captcha'] ?? []), static fn($message): bool => trim((string)$message) !== ''));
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
        const forms = document.querySelectorAll('[data-conditional-form]');
        forms.forEach((form) => {
          const conditionalFields = Array.from(form.querySelectorAll('.js-conditional-field[data-show-if-field]'));
          if (conditionalFields.length === 0) {
            return;
          }

          const controlsForName = (fieldName) => Array.from(form.elements).filter((element) => {
            return element instanceof HTMLElement && (element.name === fieldName || element.name === fieldName + '[]');
          });

          const currentValues = (fieldName) => {
            return controlsForName(fieldName).flatMap((element) => {
              if (!(element instanceof HTMLInputElement || element instanceof HTMLSelectElement || element instanceof HTMLTextAreaElement)) {
                return [];
              }

              if (element instanceof HTMLInputElement && (element.type === 'checkbox' || element.type === 'radio')) {
                return element.checked ? [element.value] : [];
              }

              if (element instanceof HTMLInputElement && element.type === 'file') {
                return element.files && element.files.length > 0 ? ['__uploaded__'] : [];
              }

              return element.value !== '' ? [element.value] : [];
            });
          };

          const updateVisibility = () => {
            conditionalFields.forEach((wrapper) => {
              const controller = wrapper.getAttribute('data-show-if-field') || '';
              const expected = wrapper.getAttribute('data-show-if-value') || '';
              const operator = wrapper.getAttribute('data-show-if-operator') || 'filled';
              const values = currentValues(controller);
              const expectedValues = expected === '' ? [] : expected.split('|').map((item) => item.trim()).filter(Boolean);
              const scalarValue = values.length > 0 ? values[0] : '';
              const isVisible = (() => {
                switch (operator) {
                  case 'filled':
                    return values.length > 0;
                  case 'empty':
                    return values.length === 0;
                  case 'equals':
                    return values.includes(expected);
                  case 'not_equals':
                    return !values.includes(expected);
                  case 'contains':
                    return expectedValues.some((item) => values.includes(item) || scalarValue === item);
                  case 'not_contains':
                    return !expectedValues.some((item) => values.includes(item) || scalarValue === item);
                  default:
                    return expected === '' ? values.length > 0 : values.includes(expected);
                }
              })();

              wrapper.hidden = !isVisible;
              wrapper.setAttribute('aria-hidden', isVisible ? 'false' : 'true');

              wrapper.querySelectorAll('input, select, textarea').forEach((control) => {
                if (!(control instanceof HTMLInputElement || control instanceof HTMLSelectElement || control instanceof HTMLTextAreaElement)) {
                  return;
                }

                if (!isVisible) {
                  if (!control.disabled) {
                    control.dataset.conditionalDisabled = '1';
                    control.disabled = true;
                  }
                  return;
                }

                if (control.dataset.conditionalDisabled === '1') {
                  control.disabled = false;
                  delete control.dataset.conditionalDisabled;
                }
              });
            });
          };

          form.addEventListener('change', updateVisibility);
          form.addEventListener('input', updateVisibility);
          updateVisibility();
        });
      }());
      </script>
    <?php endif; ?>
  </section>
</div>
