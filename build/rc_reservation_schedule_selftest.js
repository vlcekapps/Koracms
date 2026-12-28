'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

// Run the inline editor script with the two scalar values normally supplied by PHP.
const source = fs.readFileSync(path.join(__dirname, '../admin/res_resource_form.php'), 'utf8');
const script = source.match(/<script nonce=[^\n]+>\r?\n([\s\S]*?)<\/script>/)[1]
  .replace("<?= (int)ini_get('max_input_vars') ?>", '60')
  .replace('<?= count($blocked) ?>', '0');
let focused;
class Control {
  constructor(value = '') { this.value = value; }
  addEventListener(event, handler) { this[event] = handler; }
  focus() { focused = this; }
}
class Row {
  set innerHTML(markup) {
    this.times = Array.from(markup.matchAll(/<input type="time"[^>]+value="([^"]+)"/g), m => new Control(m[1]));
  }
  querySelectorAll(selector) {
    assert.equal(selector, 'input[type="time"]');
    return this.times;
  }
  querySelector() { return this.times[0]; }
  get previousElementSibling() {
    const rows = this.parentNode.rows;
    return rows[rows.indexOf(this) - 1];
  }
  remove() { this.parentNode.rows.splice(this.parentNode.rows.indexOf(this), 1); }
}
const days = Array.from({ length: 7 }, () => ({
  rows: [],
  add: new Control(),
  appendChild(row) { row.parentNode = this; this.rows.push(row); },
  querySelector() { return this.rows[0]?.times[0]; },
  closest() { return { querySelector: () => this.add }; }
}));
const form = new Control();
const elements = { name: Object.assign(new Control(), { form }), gen_from: new Control('09:00'), gen_until: new Control('11:00'),
  gen_length: new Control('60'), gen_gap: new Control('0') };
days.forEach((day, i) => { elements['day-slots-' + i] = day; });
const original = new Row();
original.times = [new Control('09:00'), new Control('10:00')];
days[0].appendChild(original);
const document = {
  getElementById(id) { return elements[id] ??= new Control(); },
  createElement() { return new Row(); },
  querySelectorAll(selector) {
    if (selector === '.slot-row') return [original];
    if (selector === '[data-add-slot]' || selector === 'input[name="slot_mode"]') return [];
    return days[selector.match(/^#day-slots-(\d) \.slot-row$/)[1]].rows;
  }
};
let fields = 22;
class FormData {
  constructor(target) { assert.equal(target, form); }
  forEach(fn) { for (let i = 0; i < fields; i++) fn(); }
}
vm.runInNewContext(script, { document, FormData, Element: Control });

const count = () => days.reduce((n, day) => n + day.rows.length, 0);
const generate = () => elements['btn-generate'].click();
generate(); // 22 existing + 13 x 3 new fields exceeds the limit by one.
assert.equal(count(), 1);
assert.equal(focused, elements.gen_length);
assert.equal(elements['res-resource-generator-error'].hidden, false);
fields = 21;
generate();
assert.equal(count(), 14);
assert.equal(days[0].rows[0], original);
assert.deepEqual(days[0].rows[1].times.map(t => t.value), ['10:00', '11:00']);
fields = 60;
generate();
assert.equal(count(), 14);
assert.match(elements['a11y-live'].textContent, /: 0$/);
let prevented = false;
const submit = () => form.submit({ preventDefault() { prevented = true; } });
submit();
assert.equal(prevented, false);
fields++;
submit();
assert.ok(prevented);
assert.equal(focused, elements['resource-limit-error']);

const slots = elements['slots-section'];
slots.contains = () => true;
function remove(row) {
  const button = new Control();
  button.closest = selector => selector === '[data-remove-slot]' ? button : row;
  slots.click({ target: button });
}
remove(days[0].rows[1]);
assert.equal(focused, original.times[0]);
remove(original);
assert.equal(focused, days[0].add);
console.log('Reservation schedule generator, input limit and focus checks OK');
