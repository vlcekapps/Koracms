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

const readTheme = file => fs.readFileSync(path.join(__dirname, '../themes/default', file), 'utf8');
const publicCss = readTheme('assets/public.css');
const coreCss = readTheme('assets/public-core.css');
const skip = '<a href="#obsah" class="skip-link">Přeskočit na obsah</a>';
for (const layout of ['base', 'not-found']) {
  const html = readTheme('layouts/' + layout + '.php');
  const bodyStart = html.indexOf('<body');
  const headerStart = html.indexOf("renderThemePartial('header'");
  assert.ok(bodyStart >= 0 && headerStart > bodyStart && html.slice(bodyStart, headerStart).includes(skip), layout);
  assert.equal(html.match(/id="obsah"/g)?.length, 1, layout);
  assert.match(html, /<main id="obsah"[^\n]*tabindex="-1">/);
}
assert.match(readTheme('partials/header.php'), /siteNav\(\$currentNav\)/);
assert.match(coreCss, /\.skip-link:focus\s*\{[^}]*position:\s*fixed/);
assert.match(coreCss, /:focus-visible\s*\{[^}]*outline:\s*3px solid/);
assert.match(publicCss, /\.skip-link:focus\s*\{[^}]*max-width:\s*calc\(100% - 2rem\)/);
assert.match(publicCss, /main#obsah:focus-visible\s*\{[^}]*outline-offset:\s*-3px/);
assert.match(publicCss, /\.site-header__panel\s*\{[^}]*overflow-wrap:\s*anywhere/);
assert.match(publicCss, /\.site-header--split \.site-header__panel\s*\{[^}]*fit-content\(60%\)/);
assert.match(publicCss, /\.site-header nav a\[aria-current="page"\]\s*\{[^}]*text-decoration-line:\s*underline/);
assert.match(publicCss, /\.site-shell > footer > p\s*\{[^}]*overflow-wrap:\s*anywhere/);
assert.match(publicCss, /\.site-shell > footer :focus-visible\s*\{[^}]*outline:\s*3px solid #ffffff/);
console.log('Veřejná navigace: vazby skip linků a styly menu a fokusu OK');

// Volitelná zkouška geometrie a kláves nad lokální ukázkou, bez serveru a databáze.
async function checkBrowserNavigation() {
  const { chromium } = require('playwright');
  const browser = await chromium.launch({ channel: 'chrome' });
  try {
    const page = await browser.newPage({ offline: true, viewport: { width: 320, height: 540 } });
    const title = 'NázevWebu'.repeat(5);
    const links = ['Domů', 'Články', 'Rezervace', 'DlouhýOdkaz'.repeat(8), 'Kontakt'];
    await page.setContent(`<!doctype html><html lang="cs">
      <style>${coreCss}\n${publicCss}\nhtml { scroll-behavior: auto; font-size: 200%; }</style>
      <body class="theme-public">${skip}
        <div class="site-shell">
          <header class="site-header site-header--balanced"><div class="container"><div class="site-header__panel">
            <div class="brand"><a class="brand__mark" href="#home"><span class="sr-only">${title}</span></a>
              <div class="brand__copy"><h1 class="brand__title"><a href="#home">${title}</a></h1></div>
            </div>
            <nav aria-labelledby="site-nav-heading"><h2 class="sr-only" id="site-nav-heading">Hlavní navigace</h2>
              <ul>${links.map((name, i) => `<li><a href="#p${i}" ${i ? '' : 'aria-current="page"'}>${name}</a></li>`).join('')}</ul>
            </nav>
          </div></div></header>
          <main class="site-main" id="obsah" tabindex="-1" style="min-height: 200vh">
            <div class="container"><a href="#article">Číst</a></div>
          </main>
          <footer><p>${title}</p><p><a href="#rss">RSS</a></p></footer>
        </div>
      </body></html>`);

    async function press(key, selector) {
      await page.keyboard.press(key);
      assert.equal(await page.evaluate(s => document.activeElement.matches(s + ':focus-visible'), selector),
        true, key + ': očekáván viditelný fokus na ' + selector);
    }
    await press('Tab', '.skip-link');
    assert.ok(await page.evaluate(() => {
      const el = document.activeElement;
      const rect = el.getBoundingClientRect();
      const style = getComputedStyle(el);
      const ring = parseFloat(style.outlineOffset) + parseFloat(style.outlineWidth);
      return rect.left >= ring && rect.top >= ring && rect.right + ring <= innerWidth && rect.bottom + ring <= innerHeight;
    }), 'Celý skip link včetně obrysu se vejde do výřezu');
    await press('Enter', 'main#obsah');
    assert.ok(await page.evaluate(() => {
      const el = document.activeElement;
      const style = getComputedStyle(el);
      return Math.abs(el.getBoundingClientRect().top) < 1 && parseFloat(style.outlineWidth) > 0
        && parseFloat(style.outlineOffset) <= -parseFloat(style.outlineWidth);
    }), 'Obrys dlouhého cíle zůstává uvnitř výřezu');
    await press('Tab', 'main a');
    await press('Tab', 'footer a');
    await press('Shift+Tab', 'main a');
    for (let i = links.length; i > 0; i--) await press('Shift+Tab', 'nav li:nth-child(' + i + ') a');
    await press('Shift+Tab', '.brand__title a');
    await press('Shift+Tab', '.brand__mark');
    await press('Shift+Tab', '.skip-link');

    assert.equal(await page.locator('nav [aria-current="page"]').evaluate(el => getComputedStyle(el).textDecorationLine),
      'underline', 'Aktuální položku neodlišuje pouze barva');
    for (const [width, layout, font] of [
      [320, 'balanced', 100], [320, 'centered', 200], [640, 'split', 200],
      [641, 'split', 200], [960, 'split', 100], [1280, 'split', 100]
    ]) {
      await page.setViewportSize({ width, height: 540 });
      assert.ok(await page.evaluate(([mode, size]) => {
        document.documentElement.style.fontSize = size + '%';
        document.querySelector('header').className = 'site-header site-header--' + mode;
        const nav = document.querySelector('nav').getBoundingClientRect();
        return document.documentElement.scrollWidth <= innerWidth
          && [...document.querySelectorAll('.brand a')].every(link => {
            const rect = link.getBoundingClientRect();
            return rect.right <= nav.left || rect.bottom <= nav.top;
          });
      }, [layout, font]), layout + ' / ' + width + ' px / ' + font + ' %: bez přetečení a překrytí odkazů');
    }
    console.log('Veřejná navigace: klávesnice, fokus a rozložení v Chromu OK');
  } finally {
    await browser.close();
  }
}

if (process.argv.includes('--browser')) {
  checkBrowserNavigation().catch(error => {
    console.error(error);
    process.exitCode = 1;
  });
}
