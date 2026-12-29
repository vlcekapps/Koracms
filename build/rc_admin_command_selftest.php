<?php

declare(strict_types=1);

// Standalone CLI test. Do not bootstrap the CMS, a session or a database.
if (PHP_SAPI !== 'cli') {
    exit;
}

const BASE_URL = '/kora';
require_once __DIR__ . '/../lib/definitions.php';
require_once __DIR__ . '/../lib/presentation.php';
require_once __DIR__ . '/../lib/admin_command.php';

function checkCommand(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function currentUserId(): int
{
    return $GLOBALS['accountId'];
}

function currentUserHasCapability(string $capability): bool
{
    return $capability === 'admin_access' || in_array($capability, $GLOBALS['caps'], true);
}

function isModuleEnabled(string $module): bool
{
    return in_array($module, $GLOBALS['modules'], true);
}

function canManageOwnBlogOnly(): bool
{
    return currentUserHasCapability('blog_manage_own') && !currentUserHasCapability('blog_manage_all');
}

function canAccessReviewQueue(): bool
{
    return currentUserHasCapability('comments_manage') || currentUserHasCapability('bookings_manage');
}

function pendingReviewSources(): array
{
    return array_filter([
        'comments' => isModuleEnabled('blog') && currentUserHasCapability('comments_manage'),
        'reservations' => isModuleEnabled('reservations') && currentUserHasCapability('bookings_manage'),
    ]);
}

final class CommandFixtureStatement extends PDOStatement
{
    public function __construct(private array $rows = []) {}

    public function execute(?array $params = null): bool
    {
        checkCommand($params === [7], 'Zkratky nejsou omezené na přihlášený účet.');
        return true;
    }

    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        return $this->rows;
    }
}

$pdo = new class extends PDO {
    public function __construct() {}

    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement
    {
        checkCommand($query === 'SELECT 1 FROM cms_admin_shortcuts LIMIT 1', $query);
        return new CommandFixtureStatement();
    }

    public function prepare(string $query, array $options = []): PDOStatement
    {
        checkCommand(str_starts_with($query, 'SELECT item_type, item_key') && str_contains($query, 'WHERE user_id = ?'), $query);
        return new CommandFixtureStatement([
            ['item_type' => 'screen', 'item_key' => 'blog.comments'],
            ['item_type' => 'action', 'item_key' => 'new.article'],
            ['item_type' => 'screen', 'item_key' => 'review_queue'],
            ['item_type' => 'screen', 'item_key' => 'reservations.resources'],
        ]);
    }
};

$accountId = 7;
$caps = ['comments_manage'];
$modules = ['blog', 'reservations'];
$comments = adminCommandSearch($pdo, 'komentare');
checkCommand(array_column($comments, 'key') === ['blog.comments'] && $comments[0]['pinned'], 'Moderátor nevidí své komentáře.');
checkCommand(adminCommandPinnedItems($pdo, 8) === [] && !adminCommandUnpinItem($pdo, 8, 'screen', 'profile'), 'Cizí zkratky.');
checkCommand(adminCommandPinItem($pdo, 7, 'screen', 'reservations.resources') === null, 'Moderátor připíná rezervace.');
$modules = ['reservations'];
checkCommand(adminCommandPinnedItems($pdo, 7) === [], 'Po vypnutí blogu zůstaly komentáře nebo prázdná fronta.');
checkCommand(adminCommandSearch($pdo, 'komentare') === [], 'Hledání vrátilo vypnuté komentáře.');

$caps = ['bookings_manage'];
checkCommand(array_column(adminCommandPinnedItems($pdo, 7), 'key') === ['review_queue', 'reservations.resources'], 'Správce rezervací.');
checkCommand(count(adminCommandSearch($pdo, 'rezervací')) >= 3, 'Chybí obrazovky rezervací.');
$modules = [];
checkCommand(adminCommandPinnedItems($pdo, 7) === [], 'Vypnuté rezervace zůstaly připnuté.');
checkCommand(adminCommandResolveItem($pdo, 'action', 'new.booking') === null, 'Založení při vypnutých rezervacích.');

$modules = ['blog'];
$caps = ['blog_manage_own'];
$_CMS_BLOGS_CACHE = [];
$_CMS_BLOG_MEMBERSHIP_BLOG_MAP_CACHE = [];
checkCommand(adminCommandResolveItem($pdo, 'action', 'new.article') === null, 'Autor nemá kam psát.');
$_CMS_BLOGS_CACHE = [['id' => 3]];
checkCommand(array_column(adminCommandPinnedItems($pdo, 7), 'key') === ['new.article'], 'Autor má dostupný blog.');
checkCommand(adminCommandResolveItem($pdo, 'content', 'blog:1' . str_repeat('0', 25)) === null, 'Přetečení ID.');
checkCommand(adminCommandResolveItem($pdo, 'content', 'news:1') === null, 'Vypnuté novinky.');
$accountId = 0;
$items = adminCommandSearch($pdo, '');
checkCommand($items !== [] && !array_filter(array_column($items, 'pin_available')), 'Účet bez ID nemůže připínat.');
$page = adminCommandContentItem('page', ['id' => 42, 'title' => 'Info', 'blog_id' => 3, 'status' => 'disabled']);
checkCommand($page['context'] === 'Stránka č. 42' && str_contains($page['description'], 'Blog je vypnutý'), 'Rozlišení stránky.');
checkCommand(adminCommandDisplayLabel($page) === 'Info, Stránka č. 42', 'Rozlišení odkazu a odepnutí v přehledu.');
echo "Command PHP OK: roles, modules, personal shortcuts, content labels\n";

// Exercise the actual browser script without a web server or persistent files.
$script = <<<'JS'
const assert = require('node:assert/strict');
const nodes = new Map(), pending = [];
function element() {
  return {
    children: [], events: {}, dataset: {}, value: '', offsetParent: {}, classList: {add() {}, remove() {}},
    set innerHTML(value) { this.children = []; },
    appendChild(child) { this.children.push(child); },
    contains(child) { return this === child || this.children.some(n => n.contains(child)); },
    addEventListener(name, fn) { this.events[name] = fn; },
    focus() { document.activeElement = this; },
    querySelector() { return element(); }, querySelectorAll() { return []; },
    matches() { return false; }, closest() { return null; },
    select() {}, setAttribute() {}, removeAttribute() {}
  };
}
function id(name) {
  if (!nodes.has(name)) nodes.set(name, element());
  return nodes.get(name);
}
global.document = Object.assign(element(), {body: element(), createElement: element, getElementById: id});
global.window = {location: {origin: 'https://example.test'}, clearTimeout() {}, setTimeout() {}};
global.fetch = () => new Promise(resolve => pending.push(resolve));
const dialog = id('admin-command-dialog'), input = id('admin-command-dialog-q');
const status = id('admin-command-status'), results = id('admin-command-results');
const open = id('admin-command-open'), close = id('admin-command-close');
dialog.hidden = true;
dialog.querySelectorAll = () => [close, input];
require('./admin/assets/command.js');
function key(key, options = {}) {
  document.events.keydown({key, target: document.body, preventDefault() {}, ...options});
}
async function reply(payload, ok = true, status = 200) {
  pending.shift()({ok, status, json: async () => payload});
  await new Promise(resolve => setImmediate(resolve));
}
(async () => {
  for (const extra of [{altKey:true}, {shiftKey:true}, {isComposing:true}, {defaultPrevented:true},
                       {target: Object.assign(element(), {closest: () => dialog})}]) {
    key('k', {ctrlKey:true, ...extra});
    assert.ok(dialog.hidden);
  }
  document.body.focus();
  key('k', {ctrlKey:true});
  key('Tab');
  assert.equal(document.activeElement, close);
  key('Tab', {shiftKey:true});
  assert.equal(document.activeElement, input);
  const item = {label:'Info', context:'Stránka č. 42', pin_available:true, pinned:true};
  await reply({partial:true, results:[item]});
  assert.equal(results.children.length, 1);
  assert.match(status.textContent, /1.*nepodařilo prohledat/);
  assert.equal(results.children[0].children[0].children[0].textContent, 'Info, Stránka č. 42');
  const button = results.children[0].children[1];
  button.closest = () => button;
  results.events.click({target:button});
  await reply({success:false, item:{pinned:false}, message:'Už odepnuto.'}, false);
  assert.equal(button.dataset.commandShortcutAction, 'pin');
  assert.match(status.textContent, /Už odepnuto.*nepodařilo prohledat/);
  results.events.click({target:button});
  input.value = 'jiný dotaz';
  input.events.input();
  await reply({success:true, message:'Připnuto.'});
  await reply({results:[]});
  assert.match(status.textContent, /Info, Stránka č. 42: Připnuto.*Žádné výsledky/);
  key('Escape');
  assert.equal(document.activeElement, open);
  for (const [code, message] of [[401, /Přihlášení vypršelo.*Escape.*jiné kartě/], [403, /nemáte oprávnění/], [500, /Klávesou Enter/]]) {
    key('k', {ctrlKey:true});
    await reply({}, false, code);
    assert.match(status.textContent, message);
    assert.equal(document.activeElement, input);
    key('Escape');
    assert.equal(document.activeElement, open);
  }
  console.log('Command JS OK: keyboard, partial results, stale unpin, search during POST, session and permission errors');
})().catch(error => { console.error(error); process.exitCode = 1; });
JS;
$process = proc_open(['node', '-'], [['pipe', 'r'], STDOUT, STDERR], $pipes, dirname(__DIR__));
checkCommand(is_resource($process), 'Nelze spustit Node.js.');
fwrite($pipes[0], $script);
fclose($pipes[0]);
exit(proc_close($process));
