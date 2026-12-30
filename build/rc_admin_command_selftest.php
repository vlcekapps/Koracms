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

function koraLog(string $level, string $message, array $context = []): void
{
    $GLOBALS['warnings'][] = [$level, $message, $context];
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
$accountId = 7;
$caps = ['news_manage_own', 'content_manage_shared', 'blog_manage_own'];
$modules = ['news', 'blog', 'events', 'forms', 'recipes'];
$warnings = [];
$db = new class('sqlite::memory:', null, null, [PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]) extends PDO {
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        // Only translate the MySQL upsert clause; exercise the real bound values.
        return parent::prepare(str_replace(
            'ON DUPLICATE KEY UPDATE label = VALUES(label), url = VALUES(url)',
            'ON CONFLICT(user_id, item_type, item_key) DO UPDATE SET label = excluded.label, url = excluded.url',
            $query
        ), $options);
    }
};
$db->sqliteCreateFunction('NOW', static fn (): string => '2026-03-01 10:00:00');
$db->exec(<<<'SQL'
    CREATE TABLE cms_admin_shortcuts (id INTEGER PRIMARY KEY, user_id INTEGER, item_type, item_key, sort_order, label, url,
        UNIQUE(user_id, item_type, item_key));
    INSERT INTO cms_admin_shortcuts VALUES
        (1, 7, 'content', 'news:1', 1, 'Starý název', 'https://example.test/'),
        (2, 7, 'content', 'blog:2', 2, '', ''),
        (3, 7, 'content', 'media:3', 3, 'Původní soukromý název', ''),
        (4, 8, 'screen', 'profile', 1, '', '');
    CREATE TABLE cms_news (id INTEGER PRIMARY KEY, title, slug, content, status, author_id INTEGER, publish_at, unpublish_at, deleted_at, created_at, updated_at);
    INSERT INTO cms_news (id, title, author_id, status, publish_at) VALUES
        (1, 'Test novinky', 7, 'published', '2026-03-02'), (2, 'Test cizí', 8, 'draft', NULL);
    CREATE TABLE cms_articles AS SELECT *, 3 AS blog_id, '' AS perex FROM cms_news WHERE id = 1;
    UPDATE cms_articles SET id = 2, title = 'Test blogu', unpublish_at = NOW(), publish_at = NULL;
    CREATE TABLE cms_blogs (id INTEGER, team_restricted INTEGER);
    INSERT INTO cms_blogs VALUES (3, 1);
    CREATE TABLE cms_blog_members (blog_id INTEGER, user_id INTEGER);
    INSERT INTO cms_blog_members VALUES (3, 7);
    CREATE TABLE cms_pages (id INTEGER, title, slug, content, status, blog_id, is_published, publish_at, unpublish_at, deleted_at, created_at, updated_at);
    INSERT INTO cms_pages (id, title, status, blog_id, is_published) VALUES (9, 'Test stránky', 'published', 3, 1);
    CREATE TABLE cms_media (id INTEGER, original_name, filename, alt_text, caption, credit, visibility, created_at);
    INSERT INTO cms_media (id, original_name, visibility) VALUES (3, 'Test souboru', 'private');
    CREATE TABLE cms_events (id INTEGER, title, slug, description, location, status, is_published, publish_at, unpublish_at, deleted_at, created_at, updated_at);
    INSERT INTO cms_events (id, title, status, is_published) VALUES (4, 'Test akce', 'published', 0);
    CREATE TABLE cms_forms (id INTEGER, title, slug, description, is_active, created_at, updated_at);
    INSERT INTO cms_forms (id, title, is_active) VALUES (5, 'Test formuláře', 0);
    CREATE TABLE cms_recipes (id INTEGER, title, slug, summary, notes, status, category_id, publish_at, deleted_at, created_at, updated_at);
    CREATE TABLE cms_recipe_categories (id INTEGER, is_active);
    INSERT INTO cms_recipes (id, title, status, category_id) VALUES (6, 'Test receptu', 'published', 10);
    INSERT INTO cms_recipe_categories VALUES (10, 0);
SQL);
$partial = $incomplete = $available = false;
$matches = array_column(adminCommandSearch($db, 'Test', 40, $partial), null, 'key');
checkCommand(!$partial && !$warnings && !isset($matches['news:2']), 'Neúplné hledání nebo cizí novinka.');
foreach ([
    'news:1' => 'Naplánováno', 'blog:2' => 'Publikace skončila', 'event:4' => 'Skryto',
    'recipe:6' => 'Skryto', 'form:5' => 'Neaktivní', 'media:3' => 'Soukromé', 'page:9' => 'Publikováno',
] as $key => $state) {
    $resolved = adminCommandResolveItem($db, 'content', $key);
    checkCommand(isset($matches[$key]) && str_contains($matches[$key]['description'], $state)
        && $matches[$key]['description'] === $resolved['description'] && $matches[$key]['url'] === $resolved['url'], $key . ': ' . $state);
}
checkCommand($matches['media:3']['url'] === '/kora/admin/media.php?edit=3#media-edit-title', 'Odkaz na editor média.');
checkCommand(adminCommandResolveItem($db, 'action', 'upload.media')['url'] === '/kora/admin/media.php#media_files', 'Odkaz na nahrávání.');
$saved = adminCommandPinnedItems($db, 7);
checkCommand(array_column($saved, 'key') === ['news:1', 'blog:2', 'media:3']
    && $saved[0]['label'] === 'Test novinky' && $saved[0]['url'] === '/kora/admin/news_form.php?id=1', 'Zastaralý cíl zkratky.');
checkCommand(adminCommandPinItem($db, 7, 'content', 'media:3')['label'] === 'Test souboru'
    && $db->query("SELECT label FROM cms_admin_shortcuts WHERE id = 3")->fetchColumn() === '', 'Název soukromého souboru v úložišti zkratek.');
$modules = ['forms', 'events', 'recipes'];
checkCommand(array_column(adminCommandPinnedItems($db, 7), 'key') === ['media:3']
    && adminCommandPinItem($db, 7, 'content', 'news:1') === null, 'Obsah vypnutých modulů.');
$modules = ['news', 'blog', 'events', 'forms', 'recipes'];
checkCommand(adminCommandPinnedItems($db, 7) === $saved, 'Vypnutí modulu nesmí smazat zkratky.');
$accountId = 0;
$db->exec('UPDATE cms_news SET author_id = 0 WHERE id = 2');
checkCommand(adminCommandResolveContentItem($db, 'news:2') === null, 'Účet bez ID nesmí získat osiřelou novinku.');
$accountId = 7;
$db->exec("UPDATE cms_news SET author_id = 8 WHERE id = 1; DELETE FROM cms_blog_members");
foreach (['news:1', 'blog:2'] as $key) {
    checkCommand(adminCommandPinItem($db, 7, 'content', $key) === null, 'Připnutí po ztrátě práv: ' . $key);
}
$keys = array_column(adminCommandSearch($db, 'Test'), 'key');
checkCommand(!array_intersect(['news:1', 'blog:2'], $keys) && array_column(adminCommandPinnedItems($db, 7), 'key') === ['media:3'], 'Ztráta práv.');
$modules = ['news'];
$caps[] = 'news_manage_all';
checkCommand(str_contains(adminCommandResolveContentItem($db, 'page:9')['description'], 'Blog je vypnutý'), 'Blogová stránka zůstává upravitelná.');
$db->exec("UPDATE cms_news SET deleted_at = NOW() WHERE id = 1");
checkCommand(adminCommandResolveContentItem($db, 'news:1') === null, 'Položka v koši.');
$db->exec('DROP TABLE cms_news');
checkCommand(array_column(adminCommandPinnedItems($db, 7, $incomplete), 'key') === ['media:3'] && $incomplete, 'Výpadek jednoho cíle zkratky.');
checkCommand(adminCommandSearch($db, 'Test', 20, $partial) !== [] && $partial, 'Zbývající výsledky při výpadku zdroje.');
$db->exec('DROP TABLE cms_admin_shortcuts');
$items = adminCommandSearch($db, 'profil', 20, $partial, $available);
checkCommand($items !== [] && !$available && !$items[0]['pin_available'], 'Výpadek zkratek nesmí zablokovat hledání.');
echo "Command PHP OK: roles, modules, personal shortcuts, current targets, publication states, partial outages\n";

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
dialog.dataset.searchUrl = '/kora/admin/command_search.php';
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
  const item = {type:'content', key:'page:42', url:'/kora/admin/page_form.php?id=42', label:'Info', context:'Stránka č. 42', pin_available:true, pinned:true};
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
  assert.equal(input.value, '');
  assert.equal(results.children.length, 0);
  key('k', {ctrlKey:true});
  await reply({results:[null, {...item, url:'https://example.org/admin/page_form.php'}, {...item, url:''}, item], shortcuts_available:false});
  assert.equal(results.children.length, 1);
  assert.equal(results.children[0].children.length, 1);
  assert.match(status.textContent, /1.*nepodařilo prohledat.*zkratky nejsou/);
  key('Escape');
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
