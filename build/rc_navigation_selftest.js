'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const source = fs.readFileSync(path.join(__dirname, '../admin/assets/navigation.js'), 'utf8');
const css = fs.readFileSync(path.join(__dirname, '../admin/assets/layout.css'), 'utf8');
assert.doesNotMatch(css, /\.admin-sort-item--(?:muted|dragging)[^{]*\{[^}]*opacity:/);
assert.match(css, /\.admin-sort-item__body\s*\{[^}]*overflow-wrap:\s*anywhere/);
const order = { value: 'page:2,link:4,link:8' };
const status = { textContent: '' };
const callbacks = new Map();
const children = [];
let focused = null;
const list = {
  children,
  addEventListener(event, callback) { this[event] = callback; },
  insertBefore(row, next) {
    if (row === next) return;
    children.splice(children.indexOf(row), 1);
    children.splice(next ? children.indexOf(next) : children.length, 0, row);
  },
  appendChild(row) { this.insertBefore(row, null); }
};
for (const sortId of order.value.split(',')) {
  const row = {
    dataset: { sortId },
    classList: { add() {}, remove() {} },
    closest(sel) { return sel === '[data-sort-id]' ? row : null; },
    focus() { focused = this; },
    get previousElementSibling() { return children[children.indexOf(row) - 1] || null; },
    get nextElementSibling() { return children[children.indexOf(row) + 1] || null; },
    getBoundingClientRect() { return { top: 0, height: 20 }; },
    querySelectorAll() { return this.buttons; },
    querySelector(sel) {
      return sel === 'strong' ? { textContent: sortId } : this.buttons.find(button => !button.disabled);
    }
  };
  row.buttons = ['up', 'down'].map(move => ({
    dataset: { move },
    setAttribute(attr, value) { this[attr] = value; },
    closest(sel) { return sel === '[data-move]' ? this : row; },
    focus() { focused = this; }
  }));
  children.push(row);
}

const form = { dataset: {}, querySelector(sel) { return sel === 'ol' ? list : sel.includes('input') ? order : status; } };
const widgetOrder = { value: '55,48' };
const zone = { ...list, children: children.slice(0, 2).map((row, i) => ({
  ...row, dataset: { sortId: ['55','48'][i] }, buttons: row.buttons.map(b => ({ ...b }))
})) };
const zoneForm = { dataset: { list: 'order-footer-list' }, querySelector(sel) { return sel.includes('input') ? widgetOrder : status; } };
vm.runInNewContext(source, {
  document: { querySelectorAll: () => [form, zoneForm], getElementById: id => id === 'order-footer-list' ? zone : null },
  setTimeout(fn) { callbacks.set(fn, fn); return fn; },
  clearTimeout(fn) { callbacks.delete(fn); }
});
const [a, b, c] = children;
const [up, down] = b.buttons;
let prevented = 0;
const event = { target: up, preventDefault() { prevented++; } };
list.click(event);
assert.equal(order.value, 'link:4,page:2,link:8');
assert.equal(up['aria-disabled'], 'true');
assert.equal(focused, down);
list.keydown({ ...event, target: down, key: 'ArrowDown', ctrlKey: false });
assert.equal(prevented, 1, 'Plain arrows remain available to assistive technology');
for (let i = 0; i < 3; i++) list.keydown({ ...event, target: down, key: 'ArrowDown', ctrlKey: true });
assert.equal(focused, up);
assert.equal(order.value, 'page:2,link:8,link:4');
assert.equal(callbacks.size, 1, 'One pending announcement after repeated moves');
callbacks.forEach(fn => fn());
assert.match(status.textContent, /link:4: pozice 3 z 3.*Uložit pořadí/);

const drag = { target: a, dataTransfer: { setData() {} }, preventDefault() {} };
list.dragover(drag);
list.dragstart(drag);
list.dragover({ ...drag, target: b, clientY: 19 });
list.dragend();
assert.deepEqual(children, [a, c, b], 'Cancelled drag restores the previous order');
list.dragstart(drag);
list.dragover({ ...drag, target: b, clientY: 19 });
list.drop(drag);
list.dragend();
assert.equal(order.value, 'link:8,link:4,page:2');
assert.equal(focused, a);
assert.equal(widgetOrder.value, '55,48', 'Independent list is untouched');
assert.equal(zone.children[0].buttons[0].disabled, true, 'External list buttons initialized');
assert.match(css, /\.widget-sort-item--inactive\s*\{[^}]*border-inline-start/);
assert.doesNotMatch(css, /\.widget-sort-item--inactive\s*\{[^}]*opacity/);
console.log('Navigation editor: keyboard, focus, live feedback and drag checks OK');
