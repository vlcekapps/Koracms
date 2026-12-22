'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

function control() {
  return {
    checked: false,
    addEventListener(event, listener) { this[event] = listener; }
  };
}

// Exercise each production script, not a copy of the selection logic.
function checkSelection(page, formId, masterId, confirmId, wrapperId) {
  const view = fs.readFileSync(path.join(__dirname, '../admin/', page + '.php'), 'utf8');
  const script = Array.from(view.matchAll(/<script nonce=[^\n]+>\r?\n([\s\S]*?)<\/script>/g))
    .find(match => match[1].includes(wrapperId));
  assert.ok(script, 'Expected a selection script for ' + page);
  for (const id of [formId, masterId, confirmId, wrapperId]) {
    assert.ok(view.includes('id="' + id + '"'), 'Missing control ' + id);
  }
  const master = control();
  const confirmation = control();
  const wrapper = { hidden: true };
  const boxes = [control(), control()];
  const button = {};
  const status = {};
  const window = control();
  const elements = {
    [masterId]: master,
    [confirmId]: confirmation,
    [wrapperId]: wrapper
  };
  const document = {
    getElementById(id) { return elements[id]; },
    querySelectorAll(selector) {
      if (selector === `input[form="${formId}"][name="ids[]"]`) return boxes;
      assert.equal(selector, `#${formId} .bulk-action-btn`);
      return [button];
    },
    querySelector(selector) {
      assert.equal(selector, `[data-selection-status="${page === 'newsletter' ? 'newsletter-subscribers' : page.replace('_', '-')}"]`);
      return status;
    }
  };
  vm.runInNewContext(script[1], { document, window });
  assert.equal(wrapper.hidden, false);
  assert.equal(button.disabled, true);
  master.checked = true;
  master.change();
  assert.ok(boxes.every(box => box.checked));
  assert.equal(button.disabled, false);
  confirmation.checked = true;
  boxes[0].checked = false;
  boxes[0].change();
  assert.equal(confirmation.checked, false);
  assert.equal(master.indeterminate, true);
  assert.match(status.textContent, /1\./);
  confirmation.checked = true;
  window.pageshow();
  assert.equal(confirmation.checked, false);
  assert.equal(boxes[1].checked, true);
  boxes[1].checked = false;
  boxes[1].change();
  assert.equal(master.indeterminate, false);
  assert.equal(button.disabled, true);
}

checkSelection('comments', 'bulk-form', 'check-all', 'confirm-comment-bulk-delete', 'comment-check-all-control');
checkSelection('contact', 'contact-bulk-form', 'contact-check-all', 'confirm-contact-bulk-delete', 'contact-check-control');
checkSelection('chat', 'chat-bulk-form', 'chat-check-all', 'confirm-chat-bulk-delete', 'chat-check-control');
checkSelection('form_submissions', 'form-submission-bulk-form', 'form-submissions-check-all', 'confirm_form_submissions_bulk_action', 'form-check-control');
checkSelection('newsletter', 'newsletter-bulk-form', 'newsletter-check-all', 'confirm_newsletter_bulk_action', 'newsletter-check-control');
console.log('Comments, contact, chat, forms and newsletter: selection, mixed state and confirmation reset OK.');
