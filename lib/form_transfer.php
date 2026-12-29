<?php

declare(strict_types=1);

require_once __DIR__ . '/json_transfer.php';
require_once __DIR__ . '/form_definition.php';

/**
 * @param list<array<string,mixed>> $fields
 * @return list<array<string,mixed>>|null
 */
function portableFormFields(array $fields): ?array
{
    $types = [];
    $controllers = [];
    $limits = ['label' => 255, 'name' => 100, 'placeholder' => 255, 'default_value' => 500,
        'accept_types' => 255, 'show_if_field' => 100, 'show_if_value' => 255];
    foreach ($fields as $field) {
        if (!jsonTransferRowValid($field, $limits)) {
            return null;
        }
        $name = (string)($field['name'] ?? '');
        $type = (string)($field['field_type'] ?? '');
        $source = (string)($field['show_if_field'] ?? '');
        if (!preg_match('/^[a-zA-Z0-9_-]+$/D', $name) || isset($types[$name])
            || !isset(formFieldTypeDefinitions()[$type]) || trim((string)($field['label'] ?? '')) === ''
            || formChoiceOptionsMissing($type, (string)($field['options'] ?? ''))
            || !isset(formFieldLayoutWidthDefinitions()[$field['layout_width'] ?? 'full'])
            || !filter_var($field['max_file_size_mb'] ?? 10, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 500]])) {
            return null;
        }
        foreach (['allow_multiple', 'is_required', 'start_new_row'] as $flag) {
            if (!in_array($field[$flag] ?? 0, [0, 1, '0', '1'], true)) {
                return null;
            }
        }
        $types[$name] = $type;
        if ($source !== '') {
            if (!isset(formConditionOperatorDefinitions()[$field['show_if_operator'] ?? ''])) {
                return null;
            }
            $controllers[$name] = $source;
        }
    }
    if (!formControllersValid($types, $controllers)) {
        return null;
    }
    usort($fields, static fn (array $a, array $b): int => [(int)($a['sort_order'] ?? 0), (int)$a['id']]
        <=> [(int)($b['sort_order'] ?? 0), (int)$b['id']]);
    return $fields;
}

/**
 * Preserve IDs referenced in shortcodes, but never merge with an existing
 * definition or reattach an orphaned submission. Field IDs are local.
 * @param array<string,mixed> $data
 * @return list<string>
 */
function importFormDefinitions(PDO $pdo, array $data): array
{
    if (!isset($data['forms']) && !isset($data['form_fields'])) {
        return [];
    }
    if (!$pdo->inTransaction() || !is_array($data['forms'] ?? null) || !is_array($data['form_fields'] ?? null)) {
        throw new InvalidArgumentException('Neúplný přenos formulářů.');
    }
    $forms = jsonTransferRows($data, 'forms');
    $fields = jsonTransferRows($data, 'form_fields');
    $groups = [];
    $invalid = [];
    foreach ($data['form_fields'] as $row) {
        if (!is_array($row) || !($parent = jsonTransferId($row['form_id'] ?? null))) {
            throw new InvalidArgumentException('Pole bez formuláře.');
        }
        if (!isset($fields[jsonTransferId($row['id'] ?? null)])) {
            $invalid[$parent] = true;
        } else {
            $groups[$parent][] = $row;
        }
    }
    $occupied = $pdo->prepare('SELECT 1 FROM cms_forms WHERE id = ? OR slug = ? FOR UPDATE');
    $children = $pdo->prepare('SELECT 1 FROM cms_form_fields WHERE form_id = ? LIMIT 1 FOR UPDATE');
    $answers = $pdo->prepare('SELECT 1 FROM cms_form_submissions WHERE form_id = ? LIMIT 1 FOR UPDATE');
    $insert = $pdo->prepare("INSERT INTO cms_forms
        (id, title, slug, description, success_message, submit_label, success_behavior, is_active, show_in_nav, use_honeypot,
         webhook_enabled, submitter_confirmation_enabled)
        VALUES (?, ?, ?, ?, ?, ?, 'message', 0, 0, 1, 0, 0)");
    $add = $pdo->prepare('INSERT INTO cms_form_fields
        (form_id, field_type, label, name, placeholder, default_value, help_text, options, accept_types, max_file_size_mb,
         allow_multiple, layout_width, start_new_row, show_if_field, show_if_operator, show_if_value, is_required, sort_order)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
    $count = 0;
    foreach ($forms as $id => $form) {
        if (isset($invalid[$id]) || !jsonTransferRowValid($form, ['title' => 255, 'slug' => 255, 'submit_label' => 100])
            || trim((string)($form['title'] ?? '')) === '' || ($form['slug'] ?? '') === ''
            || formSlug((string)$form['slug']) !== $form['slug']
            || (string)($form['field_count'] ?? '') !== (string)count($groups[$id] ?? [])) {
            continue;
        }
        $rows = portableFormFields($groups[$id] ?? []);
        if ($rows === null) {
            continue;
        }
        $occupied->execute([$id, $form['slug']]);
        $children->execute([$id]);
        $answers->execute([$id]);
        if ($occupied->fetchColumn() || $children->fetchColumn() || $answers->fetchColumn()) {
            continue;
        }
        $label = trim((string)($form['submit_label'] ?? ''));
        $insert->execute([$id, $form['title'], $form['slug'], $form['description'] ?? '', $form['success_message'] ?? '',
            $label !== '' ? $label : 'Odeslat formulář']);
        foreach ($rows as $field) {
            $source = (string)($field['show_if_field'] ?? '');
            $add->execute([$id, $field['field_type'], $field['label'], $field['name'], $field['placeholder'] ?? '',
                $field['default_value'] ?? '', $field['help_text'] ?? '', $field['options'] ?? '', $field['accept_types'] ?? '',
                (int)($field['max_file_size_mb'] ?? 10), (int)($field['allow_multiple'] ?? 0), $field['layout_width'] ?? 'full',
                (int)($field['start_new_row'] ?? 0), $source, $source !== '' ? $field['show_if_operator'] : '',
                $field['show_if_value'] ?? '', (int)($field['is_required'] ?? 0), (int)($field['sort_order'] ?? 0)]);
        }
        ++$count;
    }
    return ['Formuláře: přidáno jako neaktivní ' . $count . ', přeskočeno ' . (count($data['forms']) - $count) . '.'];
}
