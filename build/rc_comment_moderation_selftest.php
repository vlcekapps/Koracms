<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

const BASE_URL = '/kora';

function check(bool $valid, string $message): void
{
    if (!$valid) {
        throw new RuntimeException($message);
    }
}

require_once __DIR__ . '/test_sqlite.php';
require_once dirname(__DIR__) . '/lib/comments.php';
require_once dirname(__DIR__) . '/lib/presentation.php';
require_once dirname(__DIR__) . '/lib/pagination.php';
require_once dirname(__DIR__) . '/lib/wp_import.php';

final class CommentFixture extends KoraTestSqlite
{
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        // SQLite ověří dotazy a transakci, nikoli souběžné zámky MySQL.
        return parent::prepare(str_replace(' FOR UPDATE', '', $query), $options);
    }
}

// Z produkčního bootstrapu načteme jen čisté helpery, bez instalace a relace CMS.
foreach ([
    'db.php' => ['h', 'inputInt'],
    'auth.php' => ['internalRedirectTarget'],
    'lib/mail.php' => ['mailEmailDomain', 'mailLogFailure'],
    'admin/layout.php' => ['adminFieldHasError', 'adminFieldErrorId', 'adminFieldAttributes', 'adminRenderFieldError'],
] as $file => $helpers) {
    $source = (string)file_get_contents(dirname(__DIR__) . '/' . $file);
    foreach ($helpers as $helper) {
        check(preg_match('/^function ' . $helper . '\b.*?^\}/ms', $source, $match) === 1, 'Chybí funkce ' . $helper);
        eval($match[0]);
    }
}

function db_connect(): PDO { return $GLOBALS['fixture']; }
function csrfToken(): string { return 'test'; }
function cspNonce(): string { return 'test'; }
function adminHeader(string $title): void {}
function adminFooter(): void {}
function requireLogin(string $url): void {}
function requireCapability(string $capability, string $message): void {}
function requireModuleEnabled(string $module): void {}
function requireHttpMethods(array $methods): void {}
function verifyCsrf(): void {}
function logAction(string $action, string $text): void { $GLOBALS['audit'][] = $action; }
function getSetting(string $key, string $default = ''): string { return $GLOBALS['settings'][$key] ?? $default; }
function isLoggedIn(): bool { return isset($_SESSION['cms_user_email']); }
function currentUserId(): int { return 1; }
function siteUrl(string $path): string { return 'https://example.test' . $path; }
function sendMail(string $to, string $subject, string $body): bool { throw new RuntimeException('Nedostupná pošta'); }
function koraLog(string $level, string $message, array $context): void { $GLOBALS['warnings'][] = $context; }

function runAdmin(string $file): string
{
    $source = (string)file_get_contents(dirname(__DIR__) . '/admin/' . $file . '.php');
    $source = str_replace([
        "require_once __DIR__ . '/layout.php';",
        "require_once __DIR__ . '/../lib/wp_import.php';",
        "require_once __DIR__ . '/../db.php';",
        "require __DIR__ . '/comment_action.php';",
        'exit;',
    ], ['', '', '', "runAdmin('comment_action');", 'return;'], $source);
    check(!preg_match('/\b(?:require|include)(?:_once)?\b/', $source), 'Neočekávaný bootstrap');
    ob_start();
    try {
        eval('?>' . $source);
        return (string)ob_get_contents();
    } finally {
        ob_end_clean();
    }
}

function listing(string $query = '', array $extra = []): DOMXPath
{
    $_GET = $extra + ['q' => $query, 'filter' => 'all'];
    $doc = new DOMDocument();
    $doc->loadHTML('<meta charset="UTF-8">' . runAdmin('comments'), LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
    $dom = new DOMXPath($doc);
    foreach ($dom->query('//@for | //@aria-describedby | //@aria-labelledby | //@form | //a[starts-with(@href, "#")]/@href') as $attr) {
        foreach (explode(' ', ltrim((string)$attr->nodeValue, '#')) as $id) {
            check($dom->evaluate("count(//*[@id='{$id}'])") === 1.0, 'Chybí nebo se opakuje cíl ' . $id);
        }
    }
    return $dom;
}

$fixture = new CommentFixture('sqlite::memory:');
$fixture->setAttribute(PDO::ATTR_STRINGIFY_FETCHES, getenv('KORA_RC_STRINGIFY_FETCHES') === '1');
$fixture->createFunction('NOW', static fn (): string => '2026-03-01 10:00:00');
$fixture->exec("CREATE TABLE cms_blogs (id INTEGER PRIMARY KEY, name TEXT, slug TEXT UNIQUE, sort_order INTEGER, description TEXT, team_restricted INTEGER, created_by_user_id INTEGER);
    CREATE TABLE cms_blog_members (blog_id INTEGER, user_id INTEGER, member_role TEXT);
    CREATE TABLE cms_pages (id INTEGER PRIMARY KEY, blog_id INTEGER, title TEXT, slug TEXT, content TEXT, is_published INTEGER, status TEXT, show_in_nav INTEGER, nav_order INTEGER, created_at TEXT);
    CREATE TABLE cms_articles (id INTEGER PRIMARY KEY, blog_id INTEGER, title TEXT, slug TEXT, status TEXT, deleted_at TEXT,
        publish_at TEXT, unpublish_at TEXT, perex TEXT, content TEXT, comments_enabled INTEGER, created_at TEXT);
    CREATE TABLE cms_comments (id INTEGER PRIMARY KEY, article_id INTEGER, author_name TEXT, author_email TEXT,
        content TEXT, created_at TEXT DEFAULT CURRENT_TIMESTAMP, status TEXT NOT NULL DEFAULT 'pending', is_approved INTEGER);
    INSERT INTO cms_blogs (id,name,slug,sort_order) VALUES (1,'Blog','blog',1);
    INSERT INTO cms_articles (id,blog_id,title,slug,status) VALUES (1,1,'0','clanek','published'),(2,1,'Plán','plan','draft');
    INSERT INTO cms_comments (id,article_id,author_name,author_email,content,status,is_approved) VALUES
        (1,1,'Eva','a_b@example.test','100%!', 'pending',0),
        (2,2,'Eva','axb@example.test','100x!', 'pending',0),
        (3,1,'Eva','eva#tag@example.test','Jiný', 'approved',1)");

foreach (['%', '100%!', 'a_b@example.test'] as $query) {
    $dom = listing($query);
    check($dom->evaluate('count(//tbody/tr)') === 1.0 && $dom->evaluate('boolean(//*[@id="comment-select-1"])')
        && str_contains($dom->evaluate('string(//nav)'), 'Všechny (1)'), 'Nedoslovný filtr: ' . $query);
}
$dom = listing('', ['error' => 'delete_confirm_required', 'delete_id' => 1]);
check($dom->evaluate('boolean(//a[@href="/kora/blog/clanek" and normalize-space(.)="0"])'), 'Ztracený název článku');
check($dom->evaluate('boolean(//a[@href="mailto:eva%23tag@example.test"])'), 'Neúplný příjemce odkazu');
check($dom->evaluate('boolean(//*[@id="comment-select-2" and @data-approval="blocked" and @aria-describedby])')
    && $dom->evaluate('boolean(//*[@id="comment-select-1" and @data-approval="available"])')
    && $dom->evaluate('boolean(//*[@id="comment-select-3" and @data-approval="approved"])')
    && $dom->evaluate('boolean(//button[@value="approve" and not(@disabled)])'), 'Schvalování bez JS a dostupnost článků');
check($dom->evaluate('count(//input[starts-with(@name,"confirm_") and @autocomplete="off" and not(@checked)])') === 4.0
    && $dom->evaluate('boolean(//*[@id="confirm-comment-delete-1" and @aria-invalid="true"])'), 'Obnova souhlasu nebo chyby potvrzení');

$settings = ['comment_moderation_mode' => 'known', 'comment_notify_email' => 'mod@example.test'];
$_SESSION = [];
$decision = static fn (): string => determineCommentStatus($fixture, 'Eva', 'eva#tag@example.test', 'Text')['status'];
check($decision() === 'pending', 'Host si vypůjčil historii adresy');
$_SESSION['cms_user_email'] = 'eva#tag@example.test';
check($decision() === 'approved', 'Chybí historie přihlášeného autora');
$settings['comment_spam_words'] = 'text';
check($decision() === 'spam', 'Spam má přednost před historií');

$audit = $warnings = [];
$_POST = ['id' => '1', 'expected_status' => 'trash'];
runAdmin('comment_approve');
check($audit === [] && isset($_SESSION['admin_content_error']), 'Starý endpoint přepsal očekávaný stav');
$_SESSION = [];
$_POST = ['id' => '+1', 'expected_status' => 'pending', 'action' => 'trash'];
runAdmin('comment_action');
check($audit === [] && isset($_SESSION['admin_content_error']), 'Neplatný identifikátor nezastavil řádkovou akci');
$_SESSION = [];
$_POST = ['id' => '1', 'expected_status' => 'pending', 'action' => 'pending'];
runAdmin('comment_action');
check($audit === [] && isset($_SESSION['admin_content_status']), 'Shodný stav není konflikt');
check(applyCommentReview($fixture, [1 => 'pending', 2 => 'pending'], 'approve') === null
    && (int)$fixture->query('SELECT SUM(is_approved) FROM cms_comments')->fetchColumn() === 1, 'Částečná změna dávky');
$_POST = ['id' => '1'];
runAdmin('comment_approve');
check($audit === ['comment_status'] && (int)$fixture->query("SELECT is_approved FROM cms_comments WHERE id=1 AND status='approved'")->fetchColumn() === 1,
    'Schválení čekajícího komentáře');
notifyAdminAboutPendingComment(['id' => 1, 'title' => '0', 'slug' => 'clanek'], 'Eva', 'eva@example.test', 'Text');
check($warnings === [['reason' => 'notification_failed', 'notification' => 'comment_pending',
    'article_id' => 1, 'recipient_domain' => 'example.test']], 'Selhání oznámení po uložení nebo osobní data v logu');

// Starší nesoulad není pokyn k dodatečnému zveřejnění.
$fixture->exec("INSERT INTO cms_comments (article_id,content,status,is_approved) VALUES (1,'Starší import','pending',1)");
$existing = static fn (): array => $fixture->query('SELECT * FROM cms_comments WHERE article_id IN (1,2) ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
$before = $existing();
$wxr = <<<'XML'
<rss xmlns:wp="http://wordpress.org/export/1.2/"><channel><title>Blog</title><wp:wxr_version>1.2</wp:wxr_version><item>
  <title>WXR diskuse</title><wp:post_type>post</wp:post_type><wp:status>publish</wp:status>
  <wp:post_date>2026-01-03 10:00:00</wp:post_date>
  <wp:comment><wp:comment_approved>1</wp:comment_approved><wp:comment_content>Veřejný</wp:comment_content>
    <wp:comment_date>2026-01-04 10:00:00</wp:comment_date></wp:comment>
  <wp:comment><wp:comment_approved>0</wp:comment_approved><wp:comment_content>Čekající</wp:comment_content>
    <wp:comment_date>2026-01-04 11:00:00</wp:comment_date></wp:comment>
  <wp:comment><wp:comment_approved>spam</wp:comment_approved><wp:comment_content>Spam</wp:comment_content></wp:comment>
</item><item><title>Návrh</title><wp:post_type>page</wp:post_type><wp:status>draft</wp:status>
  <wp:post_date>2026-01-03 10:00:00</wp:post_date></item></channel></rss>
XML;
check(wpParseWxr('<rss><channel/></rss>') === null && wpParseWxr('<!DOCTYPE rss>' . $wxr) === null, 'Neplatný WXR');
$fixture->exec("INSERT INTO cms_articles (id,blog_id,title,created_at) VALUES (3,1,'WXR diskuse','2026-01-03 10:00:00');
    INSERT INTO cms_pages (id,blog_id,title) VALUES (1,1,'Návrh')");
$unchanged = static fn (): bool => !$fixture->inTransaction()
    && (int)$fixture->query('SELECT COUNT(*) FROM cms_blogs')->fetchColumn() === 1
    && (int)$fixture->query('SELECT COUNT(*) FROM cms_articles')->fetchColumn() === 3
    && (int)$fixture->query('SELECT COUNT(*) FROM cms_blog_members')->fetchColumn() === 0
    && (int)$fixture->query('SELECT COUNT(*) FROM cms_pages')->fetchColumn() === 1;
$dir = wpImportPreviewDirectory();
check(is_dir($dir) || mkdir($dir, 0700, true), 'Nelze připravit dočasný adresář');
$filename = 'kora_wp_import_' . bin2hex(random_bytes(16)) . '.xml';
$path = $dir . DIRECTORY_SEPARATOR . $filename;
$preparePreview = static function () use ($path, $filename, $wxr): string {
    check(file_put_contents($path, $wxr) === strlen($wxr), 'Nelze připravit dočasný WXR');
    check(wpImportCreatePreview($filename) !== null, 'Neplatný náhled WXR');
    return $_SESSION['wp_import_preview']['token'];
};
try {
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $_POST = ['do_import' => '1', 'confirm_wp_import' => '1', 'wxr_cached' => $path,
        'target_blog_id' => '0', 'import_uncategorized' => '1', 'import_pages' => '1'];
    $token = $preparePreview();
    runAdmin('wp_import');
    check($unchanged() && is_file($path), 'Server převzal cestu z formuláře');
    $_POST['wxr_preview'] = 'starý náhled';
    runAdmin('wp_import');
    check($unchanged() && wpImportReadPreview($token) !== null, 'Neplatný token poškodil nový náhled');
    $_POST['wxr_preview'] = $token;
    $_SESSION['wp_import_preview']['owner'] = 999;
    runAdmin('wp_import');
    check($unchanged() && is_file($path), 'Cizí náhled');
    $_SESSION['wp_import_preview']['owner'] = 1;
    $_SESSION['wp_import_preview']['expires'] = time();
    runAdmin('wp_import');
    check($unchanged() && !is_file($path), 'Prošlý náhled');
    $_POST['wxr_preview'] = $preparePreview();
    file_put_contents($path, $wxr . "\n");
    runAdmin('wp_import');
    check($unchanged() && !is_file($path), 'Změněná data po zobrazení náhledu');
    $_POST['wxr_preview'] = $preparePreview();
    unset($_POST['confirm_wp_import']);
    $html = runAdmin('wp_import');
    check($unchanged() && str_contains($html, 'id="wp-import-confirm-error"')
        && str_contains($html, 'aria-describedby="wp-target-help"') && str_contains($html, 'id="wp-target-help"')
        && str_contains($html, 'name="wxr_preview"') && !str_contains($html, $filename), 'Přístupná kontrola náhledu');
    $_POST['cancel_import'] = '1';
    runAdmin('wp_import');
    check($unchanged() && !is_file($path), 'Zrušení náhledu');
    unset($_POST['cancel_import']);
    $_POST['confirm_wp_import'] = '1';
    $_POST['wxr_preview'] = $preparePreview();
    foreach (['', '-1', '0x', ['1'], '999'] as $invalidTarget) {
        $_POST['target_blog_id'] = $invalidTarget;
        runAdmin('wp_import');
        check($unchanged() && str_contains(implode('', $_SESSION['import_log']), '✗'), 'Náhradní cíl importu');
    }

    $_POST['target_blog_id'] = '0';
    $fixture->exec("CREATE TRIGGER reject_comment BEFORE INSERT ON cms_comments BEGIN SELECT RAISE(ABORT, 'stop'); END");
    $_POST['wxr_preview'] = $preparePreview();
    runAdmin('wp_import');
    check($unchanged() && !is_file($path), 'Neúplný rollback včetně blogu a členství');
    $fixture->exec('DROP TRIGGER reject_comment');
    $_POST['wxr_preview'] = $preparePreview();
    runAdmin('wp_import');
    check((int)$fixture->query("SELECT COUNT(*) FROM cms_articles a JOIN cms_blogs b ON a.blog_id=b.id
        JOIN cms_blog_members m ON m.blog_id=b.id WHERE b.slug='blog-2' AND m.member_role='manager' AND a.title='WXR diskuse'")->fetchColumn() === 1,
        'Článek se stejným názvem v jiném blogu nebo vznik blogu bez přepisu názvu');
    check((int)$fixture->query("SELECT COUNT(*) FROM cms_pages WHERE blog_id IS NULL AND title='Návrh' AND status='draft' AND is_published=0")->fetchColumn() === 1,
        'Globální koncept stránky');
    runAdmin('wp_import');
    check(!is_file($path) && (int)$fixture->query('SELECT COUNT(*) FROM cms_blogs')->fetchColumn() === 2, 'Opakování importu');
    $_POST['target_blog_id'] = '2';
    $_POST['wxr_preview'] = $preparePreview();
    runAdmin('wp_import');
    check(!is_file($path) && str_contains(implode('', $_SESSION['import_log']), '1 přeskočeno'), 'Duplicitní import ve stejném blogu');
} finally {
    if (is_file($path)) {
        unlink($path);
    }
}
check($existing() === $before, 'Import změnil dříve uložené komentáře');
$imported = $fixture->query("SELECT c.content, c.status, CAST(c.is_approved AS TEXT) FROM cms_comments c
    JOIN cms_articles a ON a.id = c.article_id WHERE a.title = 'WXR diskuse' ORDER BY c.id")->fetchAll(PDO::FETCH_NUM);
check($imported === [['Veřejný', 'approved', '1'], ['Čekající', 'pending', '0']], 'Nesprávné stavy komentářů z WXR');
echo "RC2-484, RC2-489: moderace, filtry, vazby formulářů, veřejné komentáře a import WXR OK.\n";
