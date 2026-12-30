'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { execFileSync } = require('node:child_process');

const root = path.join(__dirname, '..');
const theme = name => fs.readFileSync(path.join(root, 'themes/default', name), 'utf8');
const css = theme('assets/public-core.css') + '\n' + theme('assets/public.css');
assert.match(css, /\.page-shop \.listing-shell > \.surface,\s*\.page-shop \.form-fieldset\s*\{[^}]*min-inline-size:\s*0;/);
assert.match(css, /\.table-shell\s*\{[^}]*overflow-x:\s*auto;/);
for (const view of ['cart', 'summary', 'my', 'order']) {
  const html = theme('views/modules/shop-' + view + '.php');
  const id = 'shop-' + view + '-caption';
  assert.ok(html.includes('class="table-shell" role="region" aria-labelledby="' + id + '" tabindex="0"'), view);
  assert.ok(html.includes('<caption id="' + id + '">'), view);
}

// Execute the actual template with synthetic data; no db.php, session, network or order.
const cart = execFileSync('php', [], { cwd: root, encoding: 'utf8', input: `<?php
define('BASE_URL', '/test');
function h(string $text): string {return htmlspecialchars($text, ENT_QUOTES, 'UTF-8');}
function renderThemeView(string $view): string {
    ob_start();
    require 'themes/default/views/modules/shop-navigation.php';
    return ob_get_clean();
}
function csrfToken(): string {return 'offline';}
require 'lib/shop.php';
require 'lib/shop_public.php';
$revision = 'revision';
$ready = $available = true;
$items = [];
foreach ([1, 2] as $i) {
    $items[] = ['id'=>$i, 'slug'=>'book'.$i, 'title'=>'Kniha '.$i, 'price_cents'=>19900,
        'subtotal'=>19900, 'quantity'=>1, 'available'=>true];
}
$total = 39800;
require 'themes/default/views/modules/shop-cart.php';
` });
assert.equal((cart.match(/form="shop-cart-remove" name="remove"/g) || []).length, 2);
assert.ok(cart.includes('id="shop-quantity-2"'));
console.log('Obchod: tabulky, ovládání a formuláře košíku OK');

async function browserChecks() {
  const { chromium } = require('playwright');
  const browser = await chromium.launch({ channel: 'chrome' });
  try {
    const page = await browser.newPage({ offline: true });
    page.setDefaultTimeout(5000);
    await page.setContent('<!doctype html><html lang="cs"><style>' + css +
      '</style><body class="theme-public page-shop"><div class="site-shell"><main class="site-main"><div class="container">' +
      cart + '</div></main></div></body></html>');
    for (const width of [1280, 720, 375, 320]) {
      await page.setViewportSize({ width, height: 580 });
      assert.equal(await page.evaluate(() => document.documentElement.scrollWidth), width, 'Šířka ' + width);
    }
    const region = page.locator('.table-shell');
    await region.focus();
    await page.keyboard.press('ArrowRight');
    await page.waitForFunction(() => document.querySelector('.table-shell').scrollLeft > 0);
    await page.evaluate(() => {
      window.submits = [];
      document.addEventListener('submit', event => {
        event.preventDefault();
        window.submits.push(Object.fromEntries(new FormData(event.target, event.submitter)));
      });
    });
    await page.locator('#shop-quantity-2').fill('3');
    await page.keyboard.press('Enter');
    await page.getByRole('button', { name: /Kniha 1/ }).press('Enter');
    const [update, remove] = await page.evaluate(() => window.submits);
    assert.equal(update['quantity[2]'], '3');
    assert.equal(update['quantity[1]'], '1');
    assert.equal(update.remove, undefined);
    assert.equal(remove.remove, '1');
    assert.equal(remove['quantity[2]'], undefined);
    assert.equal(remove.cart_revision, update.cart_revision);
    console.log('Chrome: šířka stránky, posun tabulky a klávesa Enter v košíku OK');
  } finally {
    await browser.close();
  }
}

if (process.argv.includes('--browser')) {
  browserChecks().catch(error => {
    console.error(error);
    process.exitCode = 1;
  });
}
