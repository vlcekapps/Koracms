'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const { execFileSync } = require('node:child_process');

const root = path.join(__dirname, '..');
const read = file => fs.readFileSync(path.join(root, file), 'utf8');
const script = read('assets/table-scroll.js');
const adminCss = read('admin/assets/layout.css');
const publicCss = read('themes/default/assets/public-core.css') + '\n' + read('themes/default/assets/public.css');

function checkTables(file, wrapper, role) {
  // Preserve PHP expressions inside dynamic IDs, including those repeated per section.
  const source = read(file).replace(/<\?=[^?]*\?>/g, expression => expression.replace('?>', '?]'));
  let count = 0;
  for (const match of source.matchAll(/<table(?:\s|>)/gi)) {
    const prefix = source.slice(0, match.index).trimEnd();
    const box = prefix.slice(prefix.lastIndexOf('<div '));
    if (file === 'admin/statistics.php' && box === '<div class="sr-only">') continue;
    const context = file + ':' + prefix.split('\n').length;
    assert.match(box, /^<div [^>]+>$/, context);
    assert.ok(box.includes('class="' + wrapper + '"') && box.includes('role="' + role + '"'), context);
    assert.ok(box.includes('tabindex="0"'), context);
    const label = box.match(/aria-labelledby="([^"]+)"/);
    assert.ok(label, context);
    const ids = label[1].includes('<?=') ? [label[1]] : label[1].split(' ');
    for (const id of ids) {
      assert.equal(source.split('id="' + id + '"').length, 2, context + ': ' + id);
    }
    count++;
  }
  return count;
}

let count = 0;
for (const name of fs.readdirSync(path.join(root, 'admin')).filter(name => name.endsWith('.php'))) {
  count += checkTables('admin/' + name, 'table-responsive', 'region');
}
for (const view of ['account/reservations', 'modules/reservations-resource', 'modules/reservations-cancel-booking']) {
  assert.ok(checkTables('themes/default/views/' + view + '.php', 'table-shell', 'group'), view);
}
assert.match(read('themes/default/views/account/reservations.php'), /<th scope="row">/);
for (const layout of ['admin/layout.php', 'themes/default/layouts/base.php']) {
  assert.ok(read(layout).includes('/assets/table-scroll.js'), layout);
}
assert.match(adminCss, /\.table-responsive\s*\{[^}]*overflow-x:\s*auto/);
assert.match(publicCss, /\.calendar-table\s*\{[^}]*min-width:\s*\d+rem/);

const observed = [];
const table = {};
const box = {
  tabIndex: 0, clientWidth: 0, scrollWidth: 0,
  querySelector: () => table,
  removeAttribute: key => { assert.equal(key, 'tabindex'); delete box.tabIndex; },
};
let resize;
class ResizeObserver {
  constructor(callback) { resize = callback; }
  observe(element) { observed.push(element); }
}
vm.runInNewContext(script, { window: {} });
vm.runInNewContext(script, { window: { ResizeObserver }, ResizeObserver, document: { querySelectorAll: () => [box] } });
assert.deepEqual(observed, [box, table]);
assert.equal(box.tabIndex, 0);
box.scrollWidth = box.clientWidth = 480;
resize();
assert.equal(box.tabIndex, undefined);
box.scrollWidth = 640;
resize();
assert.equal(box.tabIndex, 0);
box.clientWidth = 800;
resize();
assert.equal(box.tabIndex, undefined);
console.log('Tabulky: administrace (' + count + '), rezervace a přepočet při změně šířky OK');

async function browserChecks() {
  const views = execFileSync('php', [], { cwd: root, encoding: 'utf8', input: `<?php
define('BASE_URL', '/test');
function h(string $value): string {return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');}
function formatCzechDate(string $date): string {return '7. září 2026';}
function csrfToken(): string {return 'offline';}
function reservationResourcePublicPath(array $row): string {return '#room';}
$resource = ['name' => 'Zasedací místnost', 'capacity' => 10, 'description' => '', 'requires_approval' => 0];
$successMessage = false;
$modeLabel = 'Termíny';
$openingHours = [['day'=>'Pondělí', 'closed'=>false, 'hours'=>'09:00 – 17:00']];
$bookingRules = ['Vyberte den.'];
$monthLabel = 'září';
$year = 2026;
$prevMonthLabel = 'srpen 2026';
$nextMonthLabel = 'říjen 2026';
$prevMonthUrl = '#prev';
$nextMonthUrl = '#next';
$dayLabels = ['Po','Út','St','Čt','Pá','So','Ne'];
$calendarWeeks = [[]];
foreach (range(1, 7) as $day) {
    $calendarWeeks[0][] = ['empty'=>false, 'day'=>$day, 'status'=>'available', 'url'=>'#den'.$day,
        'note'=>'Volné termíny', 'aria_label'=>$day.'. září, volné termíny'];
}
require 'themes/default/views/modules/reservations-resource.php';
echo '<!--next-->';
$booking = ['id'=>1, 'booking_date'=>'2026-09-07', 'start_time'=>'09:00', 'end_time'=>'09:30',
    'resource_active'=>true, 'resource_slug'=>'room', 'resource_name'=>'Zasedací místnost',
    'status'=>'confirmed', 'status_label'=>'Potvrzeno', 'can_cancel'=>true, 'calendar_url'=>'#calendar',
    'party_size'=>2, 'guest_name'=>'Host'];
$sections = [['title'=>'Nadcházející rezervace', 'heading_id'=>'reservations-upcoming',
    'items'=>[$booking], 'show_actions'=>true]];
$flashMessage = null;
require 'themes/default/views/account/reservations.php';
echo '<!--next-->';
$success = false;
$pageTitle = 'Storno rezervace';
$error = null;
$token = 'offline';
$booking['resource_name'] = str_repeat('DlouhýNázev', 5);
require 'themes/default/views/modules/reservations-cancel-booking.php';
` });
  assert.doesNotMatch(views, /Warning:|Notice:|Fatal error:/);
  const [resource, account, cancel] = views.split('<!--next-->');
  const publicPage = (view, body) => '<body class="theme-public page-reservations-' + view +
    '"><div class="site-shell"><main class="site-main"><div class="container">' +
    body + '</div></main></div>';
  const admin = '<div class="table-responsive" role="region" aria-labelledby="sample" tabindex="0">' +
    '<table><caption id="sample">Přehled</caption><tbody><tr>' + '<td>Rezervace</td>'.repeat(7) + '</tr></tbody></table></div>';
  const { chromium } = require('playwright');
  const browser = await chromium.launch({ channel: 'chrome' });
  try {
    for (const [html, css, selector] of [
      ['<body><main>' + admin + '</main>', adminCss, '.table-responsive'],
      [publicPage('resource', resource), publicCss, '[role="group"][aria-labelledby="reservation-calendar-caption"]'],
      [publicPage('my', account), publicCss, '.table-shell'],
      [publicPage('cancel-booking', cancel), publicCss, '.table-shell'],
    ]) {
      const page = await browser.newPage({ offline: true });
      page.setDefaultTimeout(5000);
      await page.setContent('<!doctype html><html lang="cs"><style>' + css + '</style>' + html + '</body></html>');
      for (const width of [1280, 720, 375, 320]) {
        await page.setViewportSize({ width, height: 640 });
        const overflow = await page.evaluate(() => Array.from(document.querySelectorAll('body *'))
          .filter(el => !el.closest('.table-shell, .table-responsive') && el.getBoundingClientRect().right > window.innerWidth + 1)
          .map(el => [el.tagName, el.className, el.clientWidth]).slice(0, 10));
        assert.equal(await page.evaluate(() => document.documentElement.scrollWidth), width, selector + ': ' + JSON.stringify(overflow));
      }
      const region = page.locator(selector);
      await region.evaluate(box => {
        const before = document.createElement('button');
        before.textContent = 'Před';
        before.id = 'before';
        box.before(before);
        const after = document.createElement('button');
        after.textContent = 'Za';
        after.id = 'after';
        box.after(after);
        before.focus();
      });
      await page.keyboard.press('Tab');
      assert.ok(await region.evaluate(box => document.activeElement === box && getComputedStyle(box).outlineStyle !== 'none'), selector);
      await page.keyboard.press('ArrowRight');
      await page.waitForFunction(sel => document.querySelector(sel).scrollLeft > 0, selector);
      await page.addScriptTag({ content: script });
      assert.equal(await region.getAttribute('tabindex'), '0');
      await page.keyboard.press('Shift+Tab');
      assert.equal(await page.evaluate(() => document.activeElement.id), 'before');
      for (const width of [1280, 320]) {
        await page.setViewportSize({ width, height: 640 });
        await page.waitForFunction(([sel, narrow]) => document.querySelector(sel).hasAttribute('tabindex') === narrow,
          [selector, width === 320]);
        await page.locator('#before').focus();
        await page.keyboard.press('Tab');
        assert.equal(await region.evaluate(box => document.activeElement === box), width === 320, selector);
      }
      await page.close();
    }
    console.log('Chrome: šířka dokumentu, šipky a Tab při změně šířky OK');
  } finally {
    await browser.close();
  }
}

if (process.argv.includes('--browser')) {
  browserChecks().catch(error => { console.error(error); process.exitCode = 1; });
}
