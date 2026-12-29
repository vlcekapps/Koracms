<?php

declare(strict_types=1);

function formOverviewReturn(string $target): string
{
    $listPath = BASE_URL . '/admin/forms.php';
    $filters = [];
    if (parse_url($target, PHP_URL_PATH) === $listPath) {
        parse_str((string)parse_url($target, PHP_URL_QUERY), $filters);
    }
    $page = filter_var($filters['strana'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 2]]);
    return appendUrlQuery($listPath, [
        'q' => is_string($filters['q'] ?? null) ? trim($filters['q']) : null,
        'status' => in_array($filters['status'] ?? null, ['active', 'inactive'], true) ? $filters['status'] : null,
        'strana' => $page !== false ? $page : null,
    ]);
}

function formChoiceOptionsMissing(string $type, string $options): bool
{
    return in_array($type, ['radio', 'select', 'checkbox_group'], true) && formFieldOptionsList($options) === [];
}

/** @param array<string,mixed> $draft */
function formEditorDraftText(array $draft): string
{
    $titles = [
        'title' => 'Název', 'slug' => 'Slug', 'description' => 'Popis', 'success_message' => 'Zpráva po odeslání',
        'submit_label' => 'Odesílací tlačítko', 'notification_email' => 'E-mail pro notifikaci',
        'notification_subject' => 'Předmět notifikace', 'redirect_url' => 'Přesměrování',
        'success_primary_label' => 'Primární tlačítko', 'success_primary_url' => 'Primární odkaz',
        'success_secondary_label' => 'Další tlačítko', 'success_secondary_url' => 'Další odkaz',
        'submitter_confirmation_subject' => 'Předmět potvrzení', 'submitter_confirmation_message' => 'Text potvrzení',
        'label' => 'Popisek', 'options' => 'Možnosti', 'placeholder' => 'Zástupný text', 'default_value' => 'Výchozí hodnota',
        'help_text' => 'Nápověda', 'accept_types' => 'Typy souborů', 'show_if_value' => 'Požadovaná hodnota',
    ];
    $groups = ['Formulář' => $draft['values']];
    foreach ($draft['fields'] as $id => $row) {
        $groups['Pole č. ' . $id] = $row;
    }
    $groups['Nové pole'] = $draft['new'];
    $blocks = [];
    foreach ($groups as $heading => $group) {
        $lines = [];
        foreach ($titles as $key => $title) {
            if (trim($group[$key] ?? '') !== '') {
                $lines[] = $title . ': ' . $group[$key];
            }
        }
        if ($lines) {
            $blocks[] = $heading . "\n" . implode("\n", $lines);
        }
    }
    return implode("\n\n", $blocks);
}

/**
 * @param array<string,mixed> $form
 * @param list<array<string,mixed>> $fields
 */
function formDefinitionRevision(array $form, array $fields): string
{
    // Cover field-only changes even within the same second. Never expose a digest
    // of a potentially low-entropy webhook key without a session-specific key.
    $_SESSION['form_editor_key'] ??= bin2hex(random_bytes(32));
    return hash_hmac('sha256', serialize([$form, $fields]), $_SESSION['form_editor_key']);
}

/** @param array<string,mixed> $input */
function formEditorInputValid(array $input): bool
{
    foreach ($input as $key => $value) {
        if ($key === 'fields' || $key === 'webhook_events') {
            if (!is_array($value)) {
                return false;
            }
            foreach ($value as $item) {
                if ($key === 'fields') {
                    if (!is_array($item) || count(array_filter($item, 'is_string')) !== count($item)) {
                        return false;
                    }
                } elseif (!is_string($item)) {
                    return false;
                }
            }
        } elseif (!is_string($value)) {
            return false;
        }
    }
    return true;
}

/**
 * Restore only editable data, never identities, credentials or deletion decisions.
 * @param array<string,mixed> $input
 * @return array<string,mixed>
 */
function formEditorDraft(array $input, bool $integrations): array
{
    $keys = ['title', 'slug', 'description', 'success_message', 'submit_label', 'notification_email',
        'notification_subject', 'redirect_url', 'success_behavior', 'success_primary_label', 'success_primary_url',
        'success_secondary_label', 'success_secondary_url', 'submitter_email_field', 'submitter_confirmation_subject',
        'submitter_confirmation_message'];
    $values = array_intersect_key($input, array_flip($keys));
    foreach (['is_active', 'show_in_nav', 'use_honeypot', 'submitter_confirmation_enabled'] as $name) {
        $values[$name] = (int)isset($input[$name]);
    }
    if ($integrations) {
        $values['webhook_enabled'] = (int)isset($input['webhook_enabled']);
        $values['webhook_url'] = $input['webhook_url'] ?? '';
        $values['webhook_events'] = formWebhookEventStorage($input['webhook_events'] ?? []);
    }

    $fieldKeys = ['label', 'field_type', 'options', 'placeholder', 'default_value', 'help_text', 'accept_types',
        'max_file_size_mb', 'layout_width', 'show_if_field', 'show_if_operator', 'show_if_value', 'sort_order'];
    $flags = ['is_required', 'allow_multiple', 'start_new_row'];
    $fields = [];
    foreach ($input['fields'] ?? [] as $field) {
        $data = array_intersect_key($field, array_flip($fieldKeys));
        foreach ($flags as $flag) {
            $data[$flag] = (int)isset($field[$flag]);
        }
        $fields[(int)($field['id'] ?? 0)] = $data;
    }
    $new = [];
    foreach (array_merge($fieldKeys, $flags, ['type', 'sort', 'required']) as $key) {
        if (isset($input['new_field_' . $key])) {
            $new[$key] = $input['new_field_' . $key];
        }
    }
    return ['values' => $values, 'fields' => $fields, 'new' => $new, 'revision' => $input['form_revision'] ?? ''];
}

/**
 * Each field has at most one controller. Resolve chains once, without recursion.
 * @param array<int|string,string> $types
 * @param array<int|string,string> $controllers
 */
function formControllersValid(array $types, array $controllers): bool
{
    $done = [];
    foreach ($controllers as $start => $controller) {
        $path = [];
        $name = (string)$start;
        while ($name !== '' && !isset($done[$name])) {
            if (!isset($types[$name]) || isset($path[$name]) || $types[$name] === 'section') {
                return false;
            }
            $path[$name] = true;
            $name = $controllers[$name] ?? '';
        }
        $done += $path;
    }
    return true;
}

/**
 * @param list<array<string,mixed>> $stored
 * @param array<string,mixed> $input
 */
function formEditorFieldError(array $stored, array $input): string
{
    $byId = array_column($stored, null, 'id');
    $types = [];
    $controllers = [];
    $seen = [];
    foreach ($input['fields'] ?? [] as $row) {
        $id = filter_var($row['id'] ?? '', FILTER_VALIDATE_INT);
        if (!$id || !isset($byId[$id]) || isset($seen[$id])) {
            return 'incomplete';
        }
        $seen[$id] = true;
        if (!empty($row['delete'])) {
            continue;
        }
        $type = $row['field_type'] ?? '';
        if (!isset(formFieldTypeDefinitions()[$type]) || trim($row['label'] ?? '') === '' || mb_strlen(trim($row['label'])) > 255) {
            return 'fields';
        }
        if (formChoiceOptionsMissing($type, $row['options'] ?? '')) {
            return 'options';
        }
        $name = $byId[$id]['name'];
        $types[$name] = $type;
        if ($type !== 'section' && trim($row['show_if_field'] ?? '') !== '') {
            $controllers[$name] = trim($row['show_if_field']);
        }
    }
    if (count($seen) !== count($stored)) {
        return 'incomplete';
    }
    if (trim($input['new_field_label'] ?? '') !== '') {
        $newType = $input['new_field_type'] ?? 'text';
        if (!isset(formFieldTypeDefinitions()[$newType]) || mb_strlen(trim($input['new_field_label'])) > 255) {
            return 'fields';
        }
        if (formChoiceOptionsMissing($newType, $input['new_field_options'] ?? '')) {
            return 'options';
        }
        $source = trim($input['new_field_show_if_field'] ?? '');
        if ($newType !== 'section' && $source !== '' && ($types[$source] ?? 'section') === 'section') {
            return 'condition';
        }
    }
    return formControllersValid($types, $controllers) ? '' : 'condition';
}
