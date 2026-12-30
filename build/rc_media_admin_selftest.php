<?php

declare(strict_types=1);

namespace KoraMediaAdminTest;

use DOMDocument;
use DOMXPath;
use RuntimeException;

if (PHP_SAPI !== 'cli') {
    exit(1);
}

function check(bool $ok, string $message): void
{
    if (!$ok) {
        throw new RuntimeException($message);
    }
}

// No bootstrap, connection, storage or HTTP. Only the two listing queries are allowed.
final class PDO
{
    public array $rows = [];
    public array $params = [];
    public string $sql = '';
    public function prepare(string $sql): self
    {
        check(str_contains($sql, 'FROM cms_media m'), 'Unexpected statement');
        $this->sql = $sql;
        return $this;
    }
    public function execute(array $params): void { $this->params = $params; }
    public function fetchAll(): array { return $this->rows; }
    public function query(string $sql): object
    {
        check(str_contains($sql, 'FROM cms_users u'), 'Unexpected query');
        return new class {
            public function fetchAll(): array { return [['id' => 3, 'label' => 'Redakce']]; }
        };
    }
}

final class Redirect extends RuntimeException {}
function mediaAdminRedirectWithFlash(string $target): void { throw new Redirect($target); }
function internalRedirectTarget(string $target, string $fallback): string { return $fallback; }
function verifyCsrf(): void {}
function csrfToken(): string { return 'fixture'; }
function adminHeader(string $title): void {}
function logAction(string $action, string $detail): void {}
function koraUploadMaxSizeLabel(): string { return '1 MB'; }
function h(string $text): string { return htmlspecialchars($text, ENT_QUOTES, 'UTF-8'); }
function mediaAvailableOriginalPath(array $item): string { return ''; }
function mediaHasPublicCopy(array $item): bool { return false; }
function inputInt(string $source, string $key): int { return (int)$_POST[$key]; }
function mediaCollectionById(PDO $pdo, int $id): ?array { return $id === $GLOBALS['collection']['id'] ? $GLOBALS['collection'] : null; }
function mediaCollectionOptions(PDO $pdo): array { return [$GLOBALS['collection']]; }
function mediaReviewedCollection(PDO $pdo, mixed $choice): ?array
{
    return $choice === mediaCollectionChoice($GLOBALS['collection']) ? $GLOBALS['collection'] : null;
}
function mediaStoreUploadedFile(array $file, string $visibility): array
{
    return $file['name'] === 'ok.pdf' ? ['ok' => true, 'mime_type' => 'application/pdf'] : ['ok' => false, 'error' => 'Chybný formát.'];
}
function mediaGetById(int $id): ?array { return $GLOBALS['fixtureDb']->rows[$id - 1] ?? null; }
function mediaFindUsages(array $item, int $limit): array
{
    // The library caches the first scan per item, including its per-source limit.
    $rows = $GLOBALS['usageCache'][$item['id']] ??= array_fill(0, min($limit, $GLOBALS['uses']), [
        'label' => 'Článek', 'title' => 'Zpráva', 'admin_url' => '',
    ]);
    return array_slice($rows, 0, $limit);
}
function mediaHasUsage(array $item): bool { return mediaFindUsages($item, 1) !== []; }

function section(string $source, string $from, string $to): string
{
    $start = strpos($source, $from);
    $end = strpos($source, $to, (int)$start);
    check($start !== false && $end !== false, 'Missing section: ' . $from);
    return substr($source, $start, $end - $start);
}

define('BASE_URL', '/cms');
$root = dirname(__DIR__);
require $root . '/lib/media_library.php';
$prefix = 'namespace ' . __NAMESPACE__ . '; ';
$admin = (string)file_get_contents($root . '/admin/media.php');
$layout = (string)file_get_contents($root . '/admin/layout.php');
eval($prefix . substr((string)file_get_contents($root . '/lib/pagination.php'), 5));
eval($prefix . section($layout, 'function adminFieldHasError(', 'function adminRenderTrashForm('));
eval($prefix . section($admin, 'function mediaAdminAvailability(', 'function mediaAdminRedirectWithFlash('));
eval($prefix . section($admin, 'function mediaAdminUploaderOptions(', '$state = mediaAdminStateFromRequest();'));
$controller = $prefix . section($admin, '$perPage = ', 'function mediaAdminAvailability(')
    . section($admin, '$state = mediaAdminStateFromRequest();', '<script nonce=');

function request(array $query, array $post = [], array $files = []): ?DOMXPath
{
    $pdo = $GLOBALS['fixtureDb'];
    $GLOBALS['usageCache'] = [];
    $_GET = $query;
    $_POST = $post;
    $_FILES = $files;
    $_SERVER['REQUEST_METHOD'] = $post ? 'POST' : 'GET';
    ob_start();
    try {
        eval($GLOBALS['controller']);
        check(!$post, 'Missing redirect');
        $html = (string)ob_get_contents();
    } catch (Redirect $response) {
        check($post && $response->getMessage() === mediaAdminPath(mediaAdminStateFromRequest()), 'Unexpected redirect');
        return null;
    } finally {
        ob_end_clean();
    }
    $dom = new DOMDocument();
    $dom->loadHTML('<meta charset="utf-8">' . $html, LIBXML_NONET | LIBXML_NOERROR);
    $xp = new DOMXPath($dom);
    check($xp->evaluate('count(//form[@method="post" and (not(@action) or contains(@action,"#"))])') === 0.0, 'POST inherited fragment');
    foreach ($xp->query('//@aria-describedby | //@aria-labelledby | //label/@for') as $attribute) {
        foreach (explode(' ', $attribute->nodeValue) as $id) {
            check($xp->evaluate('count(//*[@id="' . $id . '"])') === 1.0, 'Missing or duplicate reference: ' . $id);
        }
    }
    return $xp;
}

$_SESSION = [];
$fixtureDb = new PDO();
$collection = [
    'id' => 2, 'name' => 'Červen', 'slug' => 'cerven', 'default_visibility' => 'private',
    'default_credit' => '', 'default_license_label' => '', 'default_license_url' => '', 'sort_order' => 0, 'updated_at' => '1',
];
$uses = 3;
$empty = request([]);
check($empty->evaluate('count(//a[@href="#media_files"])') === 1.0, 'Empty library upload link');
$missing = request(['collection' => '7', 'uploader' => '9']);
check($missing->evaluate('count(//option[@selected and contains(.,"Nedostupn")])') === 2.0
    && $missing->evaluate('count(//a[.="Zrušit filtry"])') > 0, 'Invisible stale filters');
foreach (range(1, 25) as $id) {
    $fixtureDb->rows[] = [
        'id' => $id, 'original_name' => 'Foto_20%! č. ' . $id, 'media_revision' => 1, 'file_size' => 100,
        'visibility' => 'private', 'mime_type' => 'image/png', 'uploader_name' => 'Redakce',
    ];
}
$filters = ['q' => 'Foto_20%!', 'type' => 'image', 'visibility' => 'private', 'collection' => '2',
    'metadata' => 'missing_alt', 'uploader' => '3', 'usage' => 'used'];
$first = request($filters + ['edit' => '1']);
check(substr_count($fixtureDb->sql, "LIKE ? ESCAPE '!'") === 7
    && array_slice($fixtureDb->params, 0, 7) === array_fill(0, 7, '%Foto!_20!%!!%'), 'Literal filename search');
$next = $first->evaluate('string(//a[@rel="next"]/@href)');
parse_str((string)parse_url($next, PHP_URL_QUERY), $query);
check(str_ends_with($next, '#media-results') && $query == $filters + ['strana' => '2'], 'Pager lost filters or retained editor');
$second = request($query);
check($second->evaluate('string(//input[@name="media_ids[]"]/@value)') === '25'
    && $second->evaluate('count(//article)') === 1.0
    && $second->evaluate('count(//*[@id="media-results" and @tabindex="-1"])') === 1.0
    && $second->evaluate('count(//*[@role="status" and contains(.,"25 až 25") and contains(.,"2 z 2")])') === 1.0, 'Wrong second page');
parse_str((string)parse_url($second->evaluate('string(//article//a[contains(@href,"#media-edit-title")]/@href)'), PHP_URL_QUERY), $edit);
check($edit == $query + ['edit' => '25'], 'Edit lost page or filters');
$detail = request($edit);
check($detail->evaluate('count(//ul[@class="media-usage-list"]/li)') === 3.0, 'Card lookup truncated usages');
check($detail->evaluate('string(//a[.="Zavřít detail"]/@href)') === $next, 'Close lost results');
request($edit, [
    'action' => 'update_meta', 'media_id' => '25', 'media_revision' => '1', 'collection_id' => '37',
    'visibility' => 'public', 'confirm_media_publish' => '1', 'alt_text' => 'Červen & červenec',
    'caption' => '', 'description' => '', 'credit' => '', 'license_label' => '', 'license_url' => '',
]);
$draft = request($edit);
check($draft->evaluate('string(//*[@id="collection_id" and @aria-invalid="true"]/option[@selected]/@value)') === '37'
    && $draft->evaluate('string(//*[@id="alt_text"]/@value)') === 'Červen & červenec'
    && $draft->evaluate('count(//input[@name="confirm_media_publish" and not(@checked)])') === 1.0
    && $draft->evaluate('count(//a[@href="#media-edit-title"])') === 1.0, 'Draft lost collection, text or fresh consent');
$uses = 51;
$legacy = request(['page' => '99', 'edit' => '25']);
check($legacy->evaluate('count(//article)') === 1.0 && $legacy->evaluate('count(//ul[@class="media-usage-list"]/li)') === 50.0
    && $legacy->evaluate('count(//p[contains(.,"prvních 50")])') === 1.0, 'Legacy page clamp or usage limit');

$upload = ['action' => 'upload', 'upload_visibility' => 'private'];
request([], $upload);
$retry = request([]);
check($retry->evaluate('string(//*[@id="upload_visibility"]/option[@selected]/@value)') === 'private'
    && $retry->evaluate('count(//*[@id="media_files" and @aria-invalid="true" and not(@value)])') === 1.0, 'Lost private retry');
$choice = mediaCollectionChoice($collection);
$intoCollection = ['upload_collection_id' => $choice, 'upload_visibility' => 'public'] + $upload;
request([], $intoCollection, ['media_files' => ['name' => ['ok.pdf', 'chyba<1>.svg'], 'error' => [0, 0]]]);
$partial = request([]);
check($partial->evaluate('string(//*[@id="upload_collection_id"]/option[@selected]/@value)') === $choice
    && $partial->evaluate('count(//*[@role="status" and contains(.,"Soukromé") and not(contains(.,"alt text"))])') === 1.0
    && $partial->evaluate('count(//*[@id="media-upload-error" and contains(.,"chyba<1>.svg")])') === 1.0, 'Partial upload feedback');
request([], $intoCollection);
$collection['default_visibility'] = 'public';
$stale = request([]);
check($stale->evaluate('count(//*[@id="upload_collection_id" and @aria-invalid="true" and not(option[@selected])])') === 1.0
    && $stale->evaluate('string(//*[@id="upload_visibility"]/option[@selected]/@value)') === 'private'
    && !isset($_SESSION['media_upload_retry']), 'Stale collection reused');
request([], $upload, ['media_files' => ['name' => ['ok.pdf'], 'error' => [0]]]);
check(!isset($_SESSION['media_upload_retry']), 'Successful upload retained retry');
request([]);
request([], ['action' => 'bulk', 'media_ids' => ['1'], 'media_versions' => [1 => '1']]);
check(request([])->evaluate('count(//*[@id="bulk_action" and @aria-invalid="true"])') === 1.0, 'Missing bulk field error');
echo "PASS rc_media_admin_selftest (offline)\n";
