'use strict';

// Run only the local form helpers and validation, never db.php or persistence.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const { spawnSync } = require('node:child_process');
const root = path.join(__dirname, '..');
const source = fs.readFileSync(path.join(root, 'forms/index.php'), 'utf8');
function between(start, end) {
  const first = source.indexOf(start);
  const last = source.indexOf(end, first);
  assert(first >= 0 && last > first, 'Missing form validation boundary: ' + start);
  return source.slice(first, last);
}

const fixture = `<?php
error_reporting(E_ALL);
set_error_handler(static function ($level, $message) { throw new RuntimeException($message); });
define('BASE_URL', '');
require 'lib/presentation.php';
function h($value) { return htmlspecialchars($value, ENT_QUOTES, 'UTF-8'); }
function csrfToken() { return 'token'; }
function cspNonce() { return 'nonce'; }
function rateLimit() {}
function verifyCsrf() {}
function captchaVerify() { return false; }
function publicCaptchaErrorMessage() { return 'Opravte výsledek.'; }
${between('function publicFormUploadEntries(', "if (!isModuleEnabled('forms'))")}
$twoFiles = ['error' => [0, 0], 'name' => ['a', 'b'], 'tmp_name' => ['a', 'b']];
if ((storePublicFormUploads(['field_type' => 'file'], $twoFiles)['error'] ?? '') !== 'Zvolte pouze jeden soubor.') {
    throw new RuntimeException('Unexpected single upload handling');
}
$_FILES['files'] = $twoFiles;
$form = ['id' => 33, 'title' => 'Dotaz', 'use_honeypot' => 0];
$captchaExpr = '2 + 3';
$fields = [
    ['name' => 'detail', 'field_type' => 'textarea', 'show_if_field' => 'choice', 'show_if_operator' => 'filled'],
    ['name' => 'choice', 'field_type' => 'checkbox_group', 'options' => 'A|B', 'show_if_field' => 'mode',
        'show_if_operator' => 'contains', 'show_if_value' => 'yes, other|0', 'help_text' => 'Rada'],
    ['name' => 'mode', 'field_type' => 'select', 'options' => 'yes|no|other|0', 'default_value' => 'no'],
    ['name' => 'captcha', 'field_type' => 'radio', 'options' => 'A|B'],
    ['name' => 'ordinary', 'field_type' => 'checkbox', 'is_required' => 0],
    ['name' => 'agree', 'field_type' => 'consent', 'default_value' => '1'],
    ['name' => 'files', 'field_type' => 'file', 'allow_multiple' => 1, 'max_file_size_mb' => 4, 'accept_types' => '.pdf'],
    ['name' => 'note', 'field_type' => 'textarea'],
    ['name' => 'when', 'field_type' => 'date'],
    ['name' => 'amount', 'field_type' => 'number'],
    ['name' => 'choice-help', 'field_type' => 'textarea'],
    ['name' => 'choice-0', 'field_type' => 'textarea'],
];
foreach ($fields as $i => $item) {
    $fields[$i] += ['label' => $item['name'], 'is_required' => 1];
}
function renderFixture($fields, $form, $captchaExpr, $post, $sent = false) {
    $_SERVER['REQUEST_METHOD'] = $post === null ? 'GET' : 'POST';
    $_POST = $post ?? [];
    ${between('$fieldsByName = [];', '        if (empty($errors)) {')}
        }
    }
    $success = $sent;
    ob_start();
    require 'themes/default/views/modules/forms-show.php';
    return [ob_get_clean(), $submissionData ?? []];
}
$answers = ['when' => '2025-02-29', 'amount' => '1e9999', 'mode' => 'yes', 'ordinary' => '1', 'agree' => '1', 'note' => '<text>'];
echo json_encode([
    renderFixture($fields, $form, $captchaExpr, null),
    renderFixture($fields, $form, $captchaExpr, $answers),
    renderFixture($fields, $form, $captchaExpr, ['mode' => 'no', 'choice' => ['A'], 'detail' => 'stale', 'agree' => '0']),
    renderFixture($fields, $form, $captchaExpr, null, true),
], JSON_THROW_ON_ERROR);
`;
const result = spawnSync('php', [], { cwd: root, input: fixture, encoding: 'utf8' });
assert.equal(result.status, 0, result.stderr || result.stdout);
const [[initial], [retry, answers], [inactive, stale], [sent]] = JSON.parse(result.stdout);
assert.match(initial, /value="no" selected/);
assert.match(initial, /<noscript>[\s\S]*choice/);
assert.doesNotMatch(initial, / autofocus| disabled/);
assert.match(initial, /name="files\[\]"[^>]* multiple/);
assert.match(initial, /id="field-files-help"[^>]*>[^<]*4 MB[^<]*\.pdf/);
assert.match(initial, /hvězdičkou/);
assert.match(initial, /<legend>choice[^\n]*alespoň jednu možnost/);
assert.doesNotMatch(initial, /name="choice\[\]"[^>]*required/);
assert.match(retry, /role="alert"[^>]*tabindex="-1" autofocus/);
assert.match(sent, /role="status"[^>]*tabindex="-1" autofocus/);
assert.match(retry, /href="#form-part-choice-0"/);
assert.match(retry, /href="#field-__kora_field_captcha-0"/);
assert.match(retry, /href="#captcha"/);
assert.match(retry, /aria-describedby="form-part-choice-help field-choice-error" aria-invalid="true"/);
assert.match(retry, /value="yes" selected/);
assert.match(retry, /name="ordinary"[^>]* checked/);
assert.match(retry, /&lt;text&gt;/);
assert.match(retry, /platné datum/);
assert.match(retry, /platné číslo/);
assert.match(retry, /Soubory je třeba vybrat znovu/);
assert.match(retry, /Souhlas je třeba potvrdit znovu/);
assert.equal(answers.agree, '1');
assert.equal(stale.agree, '');
assert.deepEqual(stale.choice, []);
assert.equal(stale.detail, '');
assert.doesNotMatch(inactive, /stale|field-detail-error|field-choice-error/);
for (const html of [initial, retry, inactive, sent]) {
  assert.doesNotMatch(html, /name="agree"[^>]* checked/);
  const ids = [...html.matchAll(/\bid="([^"]+)"/g)].map((m) => m[1]);
  assert.equal(new Set(ids).size, ids.length);
  for (const [, refs] of html.matchAll(/(?:aria-describedby="|aria-labelledby="|for="|href="#)([^"]+)"/g)) {
    for (const id of refs.split(' ')) assert(ids.includes(id), 'Missing target ' + id);
  }
}

// Exercise the actual nonce script with lightweight control doubles, not a second predicate.
const events = {};
const listen = (type, callback) => { events[type] = callback; };
const field = (name, control) => {
  const attrs = initial.match(new RegExp('data-field-name="' + name + '"[^>]*'))[0];
  const dataset = { fieldName: name };
  for (const [, key, value] of attrs.matchAll(/data-show-if-(field|value|operator)="([^"]*)"/g)) {
    dataset['showIf' + key[0].toUpperCase() + key.slice(1)] = value;
  }
  control.hasAttribute = () => name === 'agree';
  return { dataset, style: {}, matches: () => false, querySelectorAll: () => [control] };
};
const mode = { value: 'no' };
const choice = { type: 'checkbox', name: 'choice[]', value: 'A', checked: true };
const detail = { value: 'keep' };
const consent = { checked: true };
const wrappers = [field('detail', detail), field('choice', choice), field('mode', mode), field('agree', consent)];
const form = {
  getAttribute: () => null, addEventListener: listen,
  querySelectorAll: (selector) => selector === '[data-field-name]' ? wrappers : [consent],
};
vm.runInNewContext(initial.match(/<script nonce="nonce">([\s\S]+?)<\/script>/)[1], {
  document: { querySelectorAll: () => [form], getElementById: () => null },
  window: { addEventListener: listen },
});
assert(choice.disabled && detail.disabled && wrappers[0].hidden);
assert.match(fs.readFileSync(path.join(root, 'themes/default/assets/public.css'), 'utf8'), /\.js-conditional-field\[hidden\]\s*\{\s*display:\s*none;/);
mode.value = ' yes ';
events.input();
assert(!choice.disabled && !detail.disabled && !wrappers[0].hidden);
choice.checked = false;
events.change();
assert(detail.disabled);
choice.checked = true;
mode.value = '0';
events.pageshow({ persisted: true });
assert(!detail.disabled && !consent.checked && choice.checked);
assert.equal(detail.value, 'keep');
console.log('OK: visitor form validation, retry, markup and live conditions');
