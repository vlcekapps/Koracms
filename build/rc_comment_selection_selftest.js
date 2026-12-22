'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

// Exercise the script from the moderation page, not a copy of the selection logic.
const view = fs.readFileSync(path.join(__dirname, '../admin/comments.php'), 'utf8');
const script = Array.from(view.matchAll(/<script nonce=[^\n]+>\r?\n([\s\S]*?)<\/script>/g))
  .find(match => match[1].includes('comment-check-all-control'));
assert.ok(script, 'Expected a moderation script');

function control() {
  return {
    checked: false,
    addEventListener(event, listener) { this[event] = listener; }
  };
}

const master = control();
const confirmation = control();
const wrapper = { hidden: true };
const boxes = [control(), control()];
const button = {};
const status = {};
const window = control();
const elements = {
  'check-all': master,
  'confirm-comment-bulk-delete': confirmation,
  'comment-check-all-control': wrapper
};
const document = {
  getElementById(id) { return elements[id]; },
  querySelectorAll(selector) {
    if (selector === 'input[form="bulk-form"][name="ids[]"]') return boxes;
    assert.equal(selector, '#bulk-form .bulk-action-btn');
    return [button];
  },
  querySelector(selector) {
    assert.equal(selector, '[data-selection-status="comments"]');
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
console.log('Comment moderation: selection, mixed state and deletion confirmation reset OK.');
