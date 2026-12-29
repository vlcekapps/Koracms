'use strict';
const fs = require('node:fs');
const vm = require('node:vm');
const assert = require('node:assert/strict');
const path = require('node:path');
const source = fs.readFileSync(path.join(__dirname, '../admin/themes.php'), 'utf8');
const start = source.indexOf("document.querySelectorAll('[data-theme-picker]')");
assert.ok(start > 0);
const script = source.slice(start, source.indexOf('</script>', start));
assert.match(source, /<span hidden>\s*<label[^>]*.*-picker"[\s\S]*?<input type="color"/);
assert.doesNotMatch(source, /<input type="color"[^>]*\bname=/);

function field(type, value) {
  return {
    type, value, parentElement: {hidden: true}, dataset: {themePicker: 'accent'},
    addEventListener(name, fn) { this[name] = fn; },
    dispatchEvent(event) { this[event.type](); }
  };
}
const text = field('text', '#chyba');
const picker = field('color', '#123456');
const fallback = field('text', '');
const document = {
  querySelectorAll: () => [picker, fallback],
  getElementById: id => id === 'accent' ? text : null
};
vm.runInNewContext(script, {document, Event: class { constructor(type) { this.type = type; } }});
assert.equal(fallback.parentElement.hidden, true);
assert.equal(picker.parentElement.hidden, false);
assert.equal(text.value, '#chyba');
text.value = '#0a';
text.input();
assert.equal(picker.value, '#123456');
text.value = '#0ab';
text.input();
assert.equal(picker.value, '#00aabb');
text.value = '#010203';
text.input();
assert.equal(picker.value, '#010203');
picker.value = '#224466';
picker.input();
assert.equal(text.value, '#224466');
console.log('OK: text barvy, grafický výběr a nepodporovaný prohlížeč.');
