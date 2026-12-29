<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/test_sqlite.php';
require_once __DIR__ . '/../lib/presentation.php';
require_once __DIR__ . '/../lib/webhooks.php';
require_once __DIR__ . '/../lib/form_transfer.php';

$check = static function (bool $ok, string $reason): void {
    if (!$ok) {
        throw new RuntimeException($reason);
    }
};
$first = ['id' => 3, 'name' => 'zdroj', 'field_type' => 'text', 'label' => 'Zdroj', 'form_id' => 1];
$second = ['id' => 4, 'name' => 'detail', 'field_type' => 'text', 'label' => 'Detail', 'form_id' => 1,
    'show_if_field' => 'zdroj', 'show_if_operator' => 'filled'];
$form = ['id' => 1, 'slug' => 'dotaz', 'title' => 'Dotaz', 'field_count' => 2];
$fields = [$first, $second];
$changed = [$first + ['help_text' => 'Nově'], $second];
$check(formDefinitionRevision($form, $fields) !== formDefinitionRevision($form, $changed), 'Field-only revision');
$check(formEditorFieldError($fields, ['fields' => $fields]) === '', 'Valid chain');
$check(formEditorFieldError($fields, ['fields' => [$first, $first]]) === 'incomplete', 'Duplicate field');
$check(formEditorFieldError($fields, ['fields' => [$second]]) === 'incomplete', 'Missing field');
$check(formEditorFieldError($fields, ['fields' => [$first + ['delete' => '1'], $second]]) === 'condition', 'Deleted controller');
$check(formEditorFieldError($fields, ['fields' => [$first + ['show_if_field' => 'detail'], $second]]) === 'condition', 'Circular chain');
$check(!formEditorInputValid(['fields' => [['label' => ['a']]]]) && !formEditorInputValid(['id' => ['1']]), 'Array-shaped values');
$draft = formEditorDraft(['title' => 'Text', 'show_in_nav' => '1', 'webhook_secret' => 'secret',
    'confirm_clear_webhook_secret' => '1', 'fields' => [$first + ['delete' => '1', 'is_required' => '1']]], true);
$check(!str_contains(serialize($draft), 'secret') && !str_contains(serialize($draft), 'delete')
    && $draft['values']['show_in_nav'] === 1 && $draft['fields'][3]['is_required'] === 1, 'Recovery scope');

$pdo = new class ('sqlite::memory:') extends KoraTestSqlite {
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        return parent::prepare(str_replace(' FOR UPDATE', '', $query), $options);
    }
};
$pdo->exec("CREATE TABLE cms_forms (id INTEGER PRIMARY KEY, title, slug UNIQUE, description, success_message, submit_label,
    success_behavior, is_active, show_in_nav, use_honeypot, webhook_enabled, submitter_confirmation_enabled);
    CREATE TABLE cms_form_fields (id INTEGER PRIMARY KEY, form_id INTEGER, field_type, label, name, placeholder,
    default_value, help_text, options, accept_types, max_file_size_mb, allow_multiple, layout_width,
    start_new_row, show_if_field, show_if_operator, show_if_value, is_required, sort_order);
    CREATE TABLE cms_form_submissions (form_id INTEGER);
    INSERT INTO cms_form_submissions VALUES (7);
    INSERT INTO cms_form_fields (form_id, name) VALUES (8, 'local');");
$pdo->beginTransaction();
$check(importFormDefinitions($pdo, []) === [], 'Earlier JSON format');
foreach ([
    [$first], [$first, $first], [$first, array_replace($second, ['name' => 'zdroj'])],
    [$first, array_replace($second, ['show_if_field' => 'unknown'])],
    [$first, array_replace($second, ['label' => []])],
    [$first, $second + ['sort_order' => -5]],
    [$first, array_replace($second, ['field_type' => 'unknown'])],
    [$first, array_replace($second, ['field_type' => 'radio', 'options' => ' | '])],
    [$first, array_replace($second, ['name' => 'x[]'])],
] as $invalid) {
    importFormDefinitions($pdo, ['forms' => [$form], 'form_fields' => $invalid]);
}
foreach ([7, 8] as $id) {
    importFormDefinitions($pdo, ['forms' => [array_replace($form, ['id' => $id, 'field_count' => 0])], 'form_fields' => []]);
}
$check(!(int)$pdo->query('SELECT COUNT(*) FROM cms_forms')->fetchColumn(), 'Orphan or invalid form must be skipped entirely');
foreach ([1, 1, 9] as $id) {
    importFormDefinitions($pdo, ['forms' => [array_replace($form, ['id' => $id])],
        'form_fields' => [array_replace($second, ['form_id' => $id]), array_replace($first, ['form_id' => $id])]]);
}
$check((int)$pdo->query('SELECT COUNT(*) FROM cms_forms')->fetchColumn() === 1
    && $pdo->query('SELECT name FROM cms_form_fields ORDER BY id')->fetchAll(PDO::FETCH_COLUMN) === ['local', 'zdroj', 'detail'],
    'Stable ordering, ID and slug conflicts');
$pdo->rollBack();
echo "OK: form definition editing and transfer\n";
