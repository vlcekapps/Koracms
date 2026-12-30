'use strict';

const assert = require('node:assert/strict');
const { execFileSync } = require('node:child_process');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const root = path.join(__dirname, '..');
const [php = 'php', ...phpOptions] = process.argv.slice(2);
const html = execFileSync(php, [...phpOptions, '-r', `
    function cspNonce(): string { return "bulk-test"; }
    require "lib/ui.php";
    echo bulkCheckboxJs();
`], { cwd: root, encoding: 'utf8' });
const script = html.trim().match(/^<script nonce="bulk-test">([\s\S]+)<\/script>$/);
assert.ok(script, 'Expected the nonce-protected script emitted by bulkCheckboxJs()');
const source = new vm.Script(script[1], { filename: 'bulkCheckboxJs' });

function target(properties = {}) {
  const listeners = {};
  return {
    ...properties,
    addEventListener(type, fn) { (listeners[type] ??= []).push(fn); },
    emit(type, event = {}) { listeners[type]?.forEach(fn => fn(event)); }
  };
}

function fixture(page, kind, confirmationName = 'confirm_bulk_delete') {
  const view = fs.readFileSync(path.join(root, 'admin', page + '.php'), 'utf8');
  assert.match(view, /bulkCheckboxJs\(\)/);
  assert.match(view, /name="ids\[\]"[^\n]*form="bulk-form"/);
  const selectors = {
    food: ['data-check-all="bulk-form"', 'input[data-check-all="bulk-form"]'],
    legacy: ['id="check-all"', 'input#check-all'],
    gallery: ['class="bulk-select-all"', 'input.bulk-select-all']
  };
  const [attribute, selector] = selectors[kind];
  assert.ok(view.includes(attribute), page + ': unexpected select-all markup');
  const window = target();
  const empty = 'Zatím není vybrané žádné místo.';
  const status = { textContent: empty };
  const form = target({
    querySelector(sel) {
      assert.ok(sel.includes('[data-selection-status]'));
      return status;
    }
  });
  const other = {};
  const inputs = [];
  function input(name, table, options = {}) {
    const row = {
      fields: [],
      querySelectorAll(sel) {
        assert.equal(sel, 'input[type="checkbox"][name^="confirm_"]');
        return this.fields.filter(el => el.type === 'checkbox' && el.name.startsWith('confirm_'));
      }
    };
    const el = target({
      type: 'checkbox', name, table, row, form, value: String(100 + inputs.length),
      checked: false, disabled: false, indeterminate: false, dataset: {},
      closest(sel) { return sel === 'table' ? this.table : sel === 'tr' ? this.row : this.parentForm; },
      hasAttribute(attr) { return attr === 'form' && this.form !== null; },
      matches(sel) {
        if (sel === ':disabled') return this.disabled || !!this.disabledFieldset;
        assert.equal(sel, '.bulk-action-btn');
        return this.action === true;
      },
      ...options
    });
    inputs.push(el);
    return el;
  }
  const headers = [];
  function header(table, owner = null) {
    const el = input('', table, { form: owner });
    headers.push(el);
    return el;
  }
  const consent = input(confirmationName, null);
  const data = input('include_archived', null, { checked: true });
  const remove = input('action', null, { type: 'submit', action: true, disabled: true });
  const publish = input('action', null, { type: 'submit', action: true, disabled: true });
  const document = {
    getElementById(id) { return id === 'bulk-form' ? form : null; },
    querySelectorAll(sel) {
      assert.ok(sel.includes(selector), page + ': missing select-all selector');
      return headers;
    }
  };
  function start(confirm = assert.fail) {
    // Like HTMLFormElement.elements, include external controls and exclude foreign owners.
    form.elements = inputs.filter(el => el.form === form);
    source.runInNewContext({ document, window, confirm });
  }
  return { window, form, other, input, header, consent, data, remove, publish, empty, status, start };
}

function change(el, checked) {
  el.checked = checked;
  el.emit('change');
}

function state(header, checked, mixed, disabled = false) {
  assert.deepEqual([header.checked, header.indeterminate, header.disabled], [checked, mixed, disabled]);
}

{
  const { input, header, other, consent, data, remove, publish, empty, status, start, window } =
    fixture('food', 'food');
  const food = header({});
  const drinks = header({});
  const none = header({});
  const foreignHeader = header(food.table, other);
  const a = input('ids[]', food.table);
  const b = input('ids[]', food.table);
  const c = input('ids[]', drinks.table);
  const d = input('ids[]', drinks.table);
  const locked = input('ids[]', food.table, { disabled: true, checked: true });
  const inherited = input('ids[]', drinks.table, { disabledFieldset: true });
  input('ids[]', none.table, { disabled: true });
  const foreign = input('ids[]', food.table, { form: other, checked: true });
  const unowned = input('ids[]', food.table, { form: null });
  const hidden = input('ids[]', food.table, { type: 'hidden' });
  const foreignConsent = input('confirm_bulk_delete', null, { form: other, checked: true });
  const parentForm = {};
  const single = input('confirm_food_delete_' + a.value, food.table, { form: parentForm, parentForm, checked: true });
  const external = input(single.name, food.table, { form: other, parentForm, checked: true });
  a.row.fields.push(single, external, data);
  start();
  state(none, false, false, true);
  assert.equal(status.textContent, empty);
  assert.ok(remove.disabled && publish.disabled);
  change(food, true);
  assert.deepEqual([a.checked, b.checked, c.checked, d.checked], [true, true, false, false]);
  state(food, true, false);
  state(drinks, false, false);
  assert.equal(status.textContent, 'Vybráno celkem: 2.');
  assert.ok(!remove.disabled && !publish.disabled);
  consent.checked = true;
  change(foreign, false);
  change(foreignHeader, false);
  assert.ok(consent.checked && a.checked && b.checked);
  change(c, true);
  state(drinks, false, true);
  assert.ok(!consent.checked && single.checked);
  assert.match(status.textContent, /^Vybráno celkem: 3\. Potvrzení .* zrušeno\.$/);
  change(consent, true);
  assert.ok(consent.checked);
  assert.equal(status.textContent, 'Vybráno celkem: 3.');
  change(food, false);
  state(food, false, false);
  state(drinks, false, true);
  assert.ok(!consent.checked && c.checked && !remove.disabled);
  assert.match(status.textContent, /^Vybráno celkem: 1\./);
  change(drinks, true);
  state(drinks, true, false);
  assert.ok(!inherited.checked && locked.checked);
  assert.ok(!hidden.checked && !unowned.checked && !foreign.checked);
  change(drinks, false);
  assert.ok(remove.disabled && publish.disabled);
  assert.equal(status.textContent, empty);
  assert.ok(locked.checked);

  // History restoration changes checkedness without dispatching change events.
  consent.checked = a.checked = d.checked = true;
  b.disabled = true;
  window.emit('pageshow', { persisted: true });
  state(food, true, false);
  state(drinks, false, true);
  assert.match(status.textContent, /^Vybráno celkem: 2\./);
  assert.ok(a.checked && d.checked && !publish.disabled && !remove.disabled);
  assert.ok(!consent.checked && !single.checked);
  assert.ok(data.checked && foreignConsent.checked && external.checked && locked.checked);
}

{
  const name = 'confirm_place_bulk_delete';
  const { header, input, consent, remove, publish, form, status, start } = fixture('places', 'legacy', name);
  const all = header({});
  const first = input('ids[]', all.table, { checked: true });
  const second = input('ids[]', all.table);
  consent.checked = true;
  remove.dataset.confirm = 'Přesunout vybraná místa do Koše?';
  const dialogs = [];
  start(message => { dialogs.push(message); return false; });
  state(all, false, true);
  assert.ok(first.checked && !consent.checked && !publish.disabled);
  assert.match(status.textContent, /^Vybráno celkem: 1\./);
  consent.checked = true;
  change(all, true);
  assert.ok(first.checked && second.checked && !consent.checked);
  state(all, true, false);
  consent.checked = true;
  assert.equal(remove.dataset.confirm, undefined, 'No second click dialog in adminFooter');
  let cancelled = 0;
  for (const submitter of [publish, remove]) {
    form.emit('submit', { submitter, preventDefault() { cancelled++; } });
  }
  assert.equal(cancelled, 1);
  assert.deepEqual(dialogs, ['Přesunout vybraná místa do Koše?']);
}

{
  const { header, input, start } = fixture('gallery_photos', 'gallery');
  const all = header({});
  const photo = input('ids[]', all.table);
  start();
  change(all, true);
  assert.ok(photo.checked);
  change(photo, false);
  state(all, false, false);
}

function inboxScript(page, marker, document) {
  const view = fs.readFileSync(path.join(root, 'admin', page + '.php'), 'utf8');
  const scripts = [...view.matchAll(/<script nonce="[^"]+">([\s\S]*?)<\/script>/g)]
    .map(match => match[1]).filter(body => body.includes(marker));
  assert.equal(scripts.length, 1, 'Expected one script for ' + marker);
  const window = target();
  vm.runInNewContext(scripts[0], { window, document }, { filename: page + '.php' });
  return window;
}

{
  const csv = { checked: true };
  const preview = inboxScript('form_submissions', 'confirm_form_submissions_csv_export', {
    getElementById(id) { assert.equal(id, 'confirm_form_submissions_csv_export'); return csv; }
  });
  preview.emit('pageshow', { persisted: true });
  assert.equal(csv.checked, false);

  const consents = ['delete', 'issue_create', 'issue_link'].map(() => ({ checked: true }));
  const detail = inboxScript('form_submission', 'name^="confirm_form_submission_', {
    querySelectorAll(selector) {
      assert.equal(selector, 'input[type="checkbox"][name^="confirm_form_submission_"]');
      return consents;
    }
  });
  detail.emit('pageshow', { persisted: true });
  assert.ok(consents.every(input => !input.checked));
}

{
  const all = target({ checked: false });
  const confirmation = { checked: true };
  const row = target({ value: '81', checked: true });
  const other = target({ value: '82', checked: false });
  const review = target({ open: false });
  const deletion = { checked: true, closest: () => review };
  const action = { disabled: true };
  const status = {};
  const ids = {
    'form-submissions-check-all': all,
    confirm_form_submissions_bulk_action: confirmation,
    'form-check-control': { hidden: true },
    'confirm-form-submission-delete-81': deletion
  };
  const inbox = inboxScript('form_submissions', 'form-submissions-check-all', {
    getElementById(id) { return ids[id] ?? null; },
    querySelector(selector) { assert.equal(selector, '[data-selection-status="form-submissions"]'); return status; },
    querySelectorAll(selector) {
      if (selector === '#form-submission-bulk-form .bulk-action-btn') return [action];
      assert.equal(selector, 'input[form="form-submission-bulk-form"][name="ids[]"]');
      return [row, other];
    }
  });
  confirmation.checked = true;
  inbox.emit('pageshow', { persisted: true });
  assert.ok(row.checked && !other.checked && all.indeterminate && !action.disabled);
  assert.equal(status.textContent, 'Počet vybraných odpovědí: 1.');
  assert.ok(!confirmation.checked && !deletion.checked);
  deletion.checked = true;
  review.emit('toggle');
  assert.equal(deletion.checked, false);
  confirmation.checked = true;
  change(row, false);
  assert.ok(action.disabled && !confirmation.checked && !all.indeterminate);
}

console.log('Bulk selection: table scope, owners, mixed state, legacy controls and confirmation reset OK.');
