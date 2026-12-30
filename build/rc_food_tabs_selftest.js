'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const view = fs.readFileSync(path.join(__dirname, '../themes/default/views/modules/food-index.php'), 'utf8');
const script = view.match(/<script [^\n]+\n([\s\S]*?)<\/script>/)[1];
assert.match(view, /role="tablist"[^>]+ hidden/);
assert.match(view, /data-default-tab="<\?= !\$foodCard && \$beverageCard \? 'beverage' : 'food'/);
const types = ['food', 'beverage'];
const tabs = [];
const panels = {};
let focused;
for (const type of types) {
    const id = 'food-panel-' + type;
    const tag = view.match(new RegExp('<section id="' + id + '"[^>]+>'))[0];
    assert.ok(!tag.includes('hidden') && tag.includes('aria-labelledby="' + type + '"'));
    assert.ok(view.includes('<h2 id="' + type + '"'));
    const heading = {};
    const element = {
        setAttribute(name, value) { this[name] = value; },
        getAttribute(name) { return this[name]; },
        addEventListener(name, fn) { this[name] = fn; },
        focus() { focused = this; }
    };
    panels[id] = { ...element, 'data-panel': type, querySelector: () => heading };
    tabs.push({ ...element, 'aria-controls': id, 'data-tab': type, id: 'food-tab-' + type });
}
const list = { hidden: true, querySelectorAll: () => tabs, getAttribute: () => 'beverage' };
const clear = {};
const day = {};
const form = { action: '/kora/food/index.php', querySelector: () => clear };
const document = {
    addEventListener(name, fn) { this[name] = fn; },
    querySelector(selector) {
        if (selector === 'form.food-structured-filters') return form;
        return selector.includes('data-food-clear-day') ? day : list;
    },
    getElementById: id => panels[id]
};
const window = {
    location: { hash: '' },
    history: { replaceState(state, title, hash) { window.location.hash = hash; } },
    addEventListener(name, fn) { this[name] = fn; }
};
vm.runInNewContext(script, { document, window });
function check(active) {
    assert.equal(list.hidden, false);
    assert.equal(form.action, '/kora/food/index.php#' + active);
    assert.equal(clear.hash, active);
    assert.equal(day.hash, active);
    tabs.forEach(tab => {
        const panel = panels[tab['aria-controls']];
        const selected = tab['data-tab'] === active;
        assert.equal(tab.role, 'tab');
        assert.equal(tab['aria-selected'], String(selected));
        assert.equal(tab.tabindex, selected ? '0' : '-1');
        assert.equal(panel.role, 'tabpanel');
        assert.equal(panel['aria-labelledby'], tab.id);
        assert.equal(panel.tabindex, '0');
        assert.equal(panel.hidden, !selected);
    });
}
document.DOMContentLoaded();
check('beverage');
assert.equal(focused, undefined);
tabs[1].keydown({ key: 'ArrowRight', preventDefault() {} });
check('food');
assert.equal(focused, tabs[0]);
assert.equal(window.location.hash, '#food');
window.location.hash = '#napojovy';
window.hashchange({});
check('beverage');
window.location.hash = '#main';
window.hashchange({});
check('beverage');
tabs[1].keydown({ key: 'Home', preventDefault() {} });
check('food');
tabs[0].keydown({ key: 'End', preventDefault() {} });
check('beverage');
console.log('Food tabs OK: no-script headings, default, keyboard, filters and fragments');
