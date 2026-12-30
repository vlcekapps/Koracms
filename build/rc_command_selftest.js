'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const { spawnSync } = require('node:child_process');

// Drive the production palette and emitted lock refresh against delayed responses.
const nodes = {};
const requests = [];
const timers = new Map();
let refresh;
let nextTimer = 0;
function element() {
  return {
    children: [], events: {}, dataset: {}, attributes: {}, classList: new Set(),
    value: '', textContent: '', offsetParent: {},
    set innerHTML(value) { assert.equal(value, ''); this.children = []; },
    appendChild(child) { this.children.push(child); },
    contains(child) { return child === this || this.children.some(node => node.contains(child)); },
    addEventListener(name, fn) { this.events[name] = fn; },
    setAttribute(name, value) { this.attributes[name] = value; },
    removeAttribute(name) { delete this.attributes[name]; },
    focus() { document.activeElement = this; },
    select() {},
    closest() { return this; },
    matches() { return false; }
  };
}
const id = key => (nodes[key] ??= element());
const dialog = id('admin-command-dialog');
const input = id('admin-command-dialog-q');
const open = id('admin-command-open');
const results = id('admin-command-results');
const status = id('admin-command-status');
const form = element();
const editor = element();
editor.value = 'Rozpracovaný článek';
const tokens = [{value: 'original'}, {value: 'original'}, {value: 'unrelated'}];
const document = Object.assign(element(), {
  body: element(), createElement: element, getElementById: id,
  querySelectorAll(selector) {
    assert.equal(selector, 'input[type="hidden"][name="csrf_token"]');
    return tokens;
  }
});
const window = {
  location: {origin: 'https://example.test'},
  addEventListener() {},
  setTimeout(fn) { timers.set(++nextTimer, fn); return nextTimer; },
  clearTimeout(timer) { timers.delete(timer); }
};
dialog.hidden = true;
dialog.dataset = {csrfToken: 'original', searchUrl: '/admin/command_search.php', shortcutUrl: '/admin/shortcut.php'};
dialog.querySelector = () => form;
dialog.querySelectorAll = () => [id('admin-command-close'), input];
results.querySelectorAll = () => results.children.map(row => row.children[1]).filter(Boolean);
for (const node of [document.body, status]) {
  node.classList.remove = node.classList.delete;
}
const context = vm.createContext({
  document, window, AbortController, URL, FormData,
  setInterval(fn) { refresh = fn; return 1; },
  clearInterval(timer) { assert.equal(timer, 1); refresh = null; },
  fetch(url, options) {
    return new Promise(resolve => requests.push({url, options, resolve}));
  }
});
const bootstrap = spawnSync(process.env.PHP_BINARY || 'php', ['-r', [
  'const BASE_URL = ""; function csrfToken(){return "original";} function h($s){return $s;} function cspNonce(){return "test";}',
  '$src = file_get_contents("admin/layout.php");',
  '$fn = strstr($src, "function adminRenderContentLockRefreshScript(");',
  'eval(substr($fn, 0, strpos($fn, "\n}") + 2));',
  'adminRenderContentLockRefreshScript("article", 1);'
].join('\n')], {cwd: path.join(__dirname, '..'), encoding: 'utf8'});
assert.equal(bootstrap.status, 0, bootstrap.stderr);
const lockStatus = id('content-lock-status');
assert.match(bootstrap.stdout, /id="content-lock-status" role="status" aria-live="polite" aria-atomic="true"/);
document.currentScript = {dataset:{}};
for (const [,name,value] of bootstrap.stdout.matchAll(/data-([\w-]+)="([^"]+)"/g)) {
  document.currentScript.dataset[name.replace(/-(.)/g, (_, c) => c.toUpperCase())] = value;
}
const lockScript = bootstrap.stdout.match(/<script[^>]*>([\s\S]+)<\/script>/)[1];
vm.runInContext(lockScript, context);
vm.runInContext(fs.readFileSync(path.join(__dirname, '../admin/assets/command.js'), 'utf8'), context);

function key(key, target = input, ctrlKey = false) {
  document.events.keydown({key, target, ctrlKey, preventDefault() {}});
}
function type(query) {
  input.value = query;
  input.events.input();
}
async function respond(request, payload, ok = true, status = ok ? 200 : 500) {
  request.resolve({ok, status, json: async () => payload});
  await new Promise(resolve => setImmediate(resolve));
}

(async () => {
  editor.focus();
  key('k', {isContentEditable: true}, true);
  assert.equal(dialog.hidden, true);
  id('admin-command-nav-q').value = 'novinky';
  open.events.click();
  assert.equal(input.value, 'novinky');
  const first = requests.shift();
  type('Články');
  assert.ok(first.options.signal.aborted);
  assert.equal(form.events.submit, undefined, 'Enter uses the current query, not an earlier result');
  timers.get(nextTimer)();
  const current = requests.shift();
  assert.equal(new URL(current.url).searchParams.get('q'), 'Články');
  const article = {type: 'screen', key: 'blog.articles', url: '/admin/blog.php', label: 'Články blogu', pin_available: true};
  await respond(current, {results: [article], csrf_token: 'original'});
  await respond(first, {results: [], csrf_token: 'late'});
  const button = results.children[0].children[1];
  assert.equal(button.attributes['aria-label'], 'Připnout zkratku Články blogu');
  button.focus();
  refresh();
  const slowRefresh = requests.shift();
  for (const [action, before, after] of [['pin', 'original', 'second'], ['unpin', 'second', 'third']]) {
    results.events.click({target: button});
    results.events.click({target: button});
    assert.equal(requests.length, 1, 'no parallel shortcut writes');
    const request = requests.shift();
    assert.equal(request.options.body.get('action'), action);
    assert.equal(request.options.body.get('csrf_token'), before);
    await respond(request, {success: true, csrf_token: after, message: 'Uloženo'});
    assert.deepEqual(tokens.map(token => token.value), [after, after, 'unrelated']);
    assert.equal(editor.value, 'Rozpracovaný článek');
    assert.equal(status.textContent, 'Uloženo');
    assert.ok(results.contains(button));
    assert.equal(document.activeElement, button);
    assert.equal(button.attributes['aria-disabled'], undefined);
  }
  await respond(slowRefresh, {ok:true, csrf_token: 'original'});
  refresh();
  const nextRefresh = requests.shift();
  assert.equal(nextRefresh.options.body.get('csrf_token'), 'third');
  await respond(nextRefresh, {ok:true, csrf_token: 'fourth'});
  assert.equal(dialog.dataset.csrfToken, 'fourth');
  results.events.click({target: button});
  await respond(requests.shift(), {success: false, message: 'Chyba', csrf_token: 'fifth'}, false);
  assert.equal(status.textContent, 'Chyba');
  assert.equal(status.classList.has('sr-only'), false);
  assert.equal(tokens[0].value, 'fifth');
  type('nový dotaz');
  assert.equal(results.children.length, 0);
  key('Escape');
  assert.equal(timers.size, 0);
  assert.equal(document.activeElement, editor);
  key('k', document.body, true);
  await respond(requests.shift(), {partial: true, results: []});
  assert.match(status.textContent, /nepodařilo prohledat/);
  type('chybný');
  timers.get(nextTimer)();
  await respond(requests.shift(), {message: 'Zkraťte hledaný výraz.'}, false, 422);
  assert.equal(input.attributes['aria-invalid'], 'true');
  assert.match(input.attributes['aria-describedby'], /admin-command-status/);
  assert.equal(status.textContent, 'Zkraťte hledaný výraz.');
  type('článek');
  assert.equal(input.attributes['aria-invalid'], undefined);
  assert.equal(input.attributes['aria-describedby'], 'admin-command-dialog-help');
  timers.get(nextTimer)();
  const draft = {type:'content', key:'blog:4', label:'Koncept', context:'Článek č. 4',
    url:'/admin/blog_form.php?id=4', pin_available:true};
  await respond(requests.shift(), {results: [draft]});
  const pin = results.children[0].children[1];
  pin.focus();
  results.events.click({target:pin});
  assert.equal(pin.attributes['aria-disabled'], 'true');
  assert.match(status.textContent, /Ukládám/);
  await respond(requests.shift(), {success:true, item:{...draft, label:'Nový název', description:'Naplánováno'}});
  assert.equal(document.activeElement, pin);
  assert.equal(pin.attributes['aria-label'], 'Odepnout zkratku Nový název, Článek č. 4');
  assert.equal(results.children[0].children[0].children[0].textContent, 'Nový název, Článek č. 4');
  assert.equal(results.children[0].children[0].children[1].textContent, 'Naplánováno');
  results.events.click({target:pin});
  await respond(requests.shift(), {success:false, message:'Položka není dostupná. Zopakujte hledání.', item:null}, false, 422);
  assert.equal(results.children.length, 0);
  assert.equal(document.activeElement, input);
  assert.match(status.textContent, /Zopakujte hledání/);
  type('soukromý dotaz');
  timers.get(nextTimer)();
  await respond(requests.shift(), {results: [draft]});
  results.events.click({target:results.children[0].children[1]});
  const slowPin = requests.shift();
  key('Escape');
  assert.equal(input.value, '');
  assert.equal(results.children.length, 0);
  key('k', document.body, true);
  await respond(slowPin, {success:true, message:'Připnuto.', csrf_token:'sixth'});
  await respond(requests.shift(), {results:[article]});
  assert.equal(dialog.dataset.csrfToken, 'sixth');
  assert.doesNotMatch(status.textContent, /Koncept|Připnuto/);
  assert.equal(results.children.length, 1);
  const denied = results.children[0].children[1];
  denied.focus();
  results.events.click({target:denied});
  await respond(requests.shift(), {success:false}, false, 401);
  assert.equal(results.children.length, 0);
  assert.equal(document.activeElement, input);
  assert.match(status.textContent, /Přihlášení vypršelo.*Escape/);
  key('Escape');
  assert.equal(requests.length, 0);
  editor.focus();
  refresh();
  refresh();
  assert.equal(requests.length, 1, 'overlapping ticks share one request');
  const failing = requests.shift();
  assert.equal(failing.url, '/admin/content_lock_refresh.php');
  assert.equal(failing.options.body.get('entity_type'), 'article');
  assert.equal(failing.options.body.get('entity_id'), '1');
  await respond(failing, null, false);
  assert.equal(lockStatus.textContent, '');
  refresh();
  await respond(requests.shift(), null, false);
  assert.match(lockStatus.textContent, /Spojení/);
  refresh();
  await respond(requests.shift(), {ok:true, csrf_token:'sixth'});
  assert.equal(lockStatus.textContent, '');
  refresh();
  await respond(requests.shift(), {ok:false, csrf_token:'sixth'});
  assert.match(lockStatus.textContent, /Zámek úprav/);
  assert.equal(refresh, null);
  for (const [code, message] of [[401, /Přihlášení vypršelo/], [403, /Ověření formuláře/]]) {
    vm.runInContext(lockScript, context);
    refresh();
    await respond(requests.shift(), {}, false, code);
    assert.match(lockStatus.textContent, message);
    assert.equal(refresh, null);
    assert.equal(document.activeElement, editor);
    assert.equal(editor.value, 'Rozpracovaný článek');
    assert.equal(timers.size, 0);
  }
  if (process.argv.includes('--browser')) {
    const { chromium } = require('playwright');
    const browser = await chromium.launch({channel:'chrome'});
    try {
      const page = await browser.newPage({offline:true, viewport:{width:320, height:640}});
      const styles = fs.readFileSync(path.join(__dirname, '../admin/assets/layout.css'), 'utf8');
      await page.setContent('<!doctype html><html lang="cs"><meta charset="utf-8"><style>' + styles
        + '</style><body><main id="obsah"><label for="draft">Název</label><input id="draft">'
        + '<input type="hidden" name="csrf_token" value="original">'
        + '<script>window.setInterval = fn => {window.tick = fn; return 1;};'
        + 'window.fetch = async () => ({ok:true, status:200, json:async () => ({ok:false, csrf_token:"fresh"})});</script>'
        + bootstrap.stdout + '</main></body></html>');
      const draftInput = page.getByLabel('Název');
      await draftInput.fill('Rozepsaný článek');
      await page.evaluate(async () => {
        window.dispatchEvent(new Event('beforeunload', {cancelable:true}));
        await window.tick();
      });
      const notice = page.getByRole('status');
      assert.ok(await notice.isVisible());
      assert.match(await notice.textContent(), /Zámek úprav/);
      assert.equal(await draftInput.evaluate(el => document.activeElement === el), true);
      assert.equal(await draftInput.inputValue(), 'Rozepsaný článek');
      assert.equal(await page.locator('[name=csrf_token]').inputValue(), 'fresh');
      assert.equal(await notice.evaluate(el => el.scrollWidth <= el.clientWidth), true);
      console.log('Offline Chrome OK: visible status at 320px, draft, focus and token sync');
    } finally {
      await browser.close();
    }
  }
  console.log('Command palette OK: focus, keyboard, stale search, pin/unpin, CSRF, heartbeat, incomplete results');
})().catch(error => { console.error(error); process.exitCode = 1; });
