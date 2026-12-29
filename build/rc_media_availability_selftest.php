<?php

declare(strict_types=1);

namespace KoraMediaAvailability;

use RuntimeException;

if (PHP_SAPI !== 'cli') {
    exit(1);
}

function check(bool $ok, string $label): void
{
    if (!$ok) {
        throw new RuntimeException($label);
    }
}

function koraStoragePath(string $relative): string
{
    return $GLOBALS['fixture'] . '/private/' . str_replace('\\', '/', $relative);
}

function koraDirectoryOutsideWebRoot(string $path): bool
{
    return str_starts_with((string)realpath($path), $GLOBALS['fixture'] . DIRECTORY_SEPARATOR . 'private' . DIRECTORY_SEPARATOR);
}

function koraEnsureDirectory(string $path, int $mode = 0755): bool
{
    $normalized = str_replace('\\', '/', $path);
    check(str_starts_with($normalized, str_replace('\\', '/', $GLOBALS['fixture']) . '/')
        && !str_contains($normalized, '/../'), 'Unexpected fixture directory');
    return is_dir($path) || mkdir($path, $mode, true);
}

function put(string $path, string $bytes): void
{
    koraEnsureDirectory(dirname($path));
    check(file_put_contents($path, $bytes) === strlen($bytes), 'Fixture write failed');
}

/** @param array<string,mixed> $context */
function koraLog(string $level, string $message, array $context = []): void
{
    throw new RuntimeException($message);
}

// Only the ID lookup used by mediaGetById() is available. No database or server.
function db_connect(): object
{
    return new class {
        public function prepare(string $sql): self
        {
            check(str_contains($sql, 'FROM cms_media'), 'Unexpected query');
            return $this;
        }

        /** @param list<int> $params */
        public function execute(array $params): void
        {
            check($params === [17], 'Wrong ID');
        }

        /** @return array<string,mixed> */
        public function fetch(): array
        {
            return $GLOBALS['row'];
        }
    };
}

function inputInt(string $source, string $key): int { return 17; }
function checkMaintenanceMode(): void {}
function requireReadOnlyHttpMethod(): bool { return $GLOBALS['head']; }
function currentUserHasCapability(string $name): bool { return $name === 'content_manage_shared' && $GLOBALS['staff']; }
function sendFramePolicyHeaders(string $policy, bool $frame): void {}
function h(string $text): string { return htmlspecialchars($text, ENT_QUOTES, 'UTF-8'); }
function newWindowLinkSrOnlySuffix(): string { return ''; }
/** @param array<string,mixed> $state */
function mediaAdminPath(array $state): string { return '/admin/media.php?edit=17'; }

final class Response extends RuntimeException
{
    public function __construct(public int $status, public string $body, public bool $public = false)
    {
        parent::__construct('Fixture response');
    }
}

function sendFileDownloadNotFound(string $message = '', bool $head = false): void
{
    throw new Response(404, $head ? '' : $message);
}

function sendInlineStoredFileResponse(string $path, string $name, bool $public, bool $head): void
{
    throw new Response(200, $head ? '' : (string)file_get_contents($path), $public);
}

function sendStoredFileDownload(string $path, string $name): void
{
    sendInlineStoredFileResponse($path, $name, false, requireReadOnlyHttpMethod());
}

function sendStoredFileInline(string $path, string $name, string $mime): void
{
    check($mime === 'application/pdf', 'Wrong PDF type');
    sendStoredFileDownload($path, $name);
}

/** @param array<string,mixed> $record */
function endpoint(string $script, array $record, bool $staff, ?string $expected): void
{
    $GLOBALS['row'] = $record;
    $GLOBALS['staff'] = $staff;
    foreach ([false, true] as $head) {
        $GLOBALS['head'] = $head;
        try {
            require $GLOBALS['fixture'] . '/site/media/' . $script . '.php';
            throw new RuntimeException('No response');
        } catch (Response $response) {
            check($response->status === ($expected === null ? 404 : 200), $script . ' status');
            check($response->body === ($head ? '' : ($expected ?? 'Soubor nebyl nalezen.')), $script . ' body');
            if ($script === 'thumb' && $expected !== null) {
                check($response->public === ($record['visibility'] === 'public'), 'Thumbnail cache visibility');
            }
        }
    }
}

/** @param array<string,mixed> $record */
function card(array $record, bool $open, bool $preview, string $warning): void
{
    $editItem = $record + ['media_revision' => 1, 'original_name' => 'Fotografie & test', 'uploader_name' => 'Redakce'];
    $items = [$editItem];
    $usageFlags = [17 => true];
    $mediaDeleteDisabledReason = 'Použité médium';
    $state = [];
    ob_start();
    try {
        require $GLOBALS['fixture'] . '/site/card.php';
        $html = (string)ob_get_contents();
    } finally {
        ob_end_clean();
    }
    $dom = new \DOMDocument();
    $dom->loadHTML('<meta charset="utf-8">' . $html, LIBXML_NOERROR | LIBXML_NONET);
    $xpath = new \DOMXPath($dom);
    check($xpath->evaluate('count(//img[@src!=""])') === ($preview ? 1.0 : 0.0), 'Card thumbnail');
    check($xpath->evaluate('count(//a[contains(.,"Otevřít")])') === ($open ? 1.0 : 0.0), 'Card open action');
    check($xpath->evaluate('count(//button[@data-copy])') === ($open && $record['visibility'] === 'public' ? 1.0 : 0.0), 'Card copy action');
    check(str_contains($html, 'Upravit') && !str_contains($html, $GLOBALS['fixture']), 'Repair action and no disk path');
    $notice = $xpath->evaluate('string(//*[@id="media-availability-17"])');
    check($warning === '' ? $notice === '' : str_contains($notice, $warning), 'Card warning: ' . $warning);
    check($xpath->evaluate('string(//*[@id="media-edit-availability"])') === $notice, 'Detail warning differs');
    check($xpath->evaluate('count(//dd/a[@href!=""])') === ($open ? 1.0 : 0.0), 'Detail URL');
    check($xpath->evaluate('string(//input[@name="media_ids[]"]/@aria-describedby)') === ($warning === '' ? '' : 'media-availability-17'), 'Checkbox description');
    if ($record['visibility'] === 'private') {
        check(!str_contains($html, '/uploads/media/'), 'Private card exposes public copy');
    }
}

$base = realpath(sys_get_temp_dir());
check($base !== false, 'Temporary directory unavailable');
$root = $base . DIRECTORY_SEPARATOR . 'kora_media_availability_' . bin2hex(random_bytes(12));
check(mkdir($root, 0700), 'Cannot create private fixture');
$GLOBALS['fixture'] = $root;
try {
    define('BASE_URL', '/cms');
    $project = dirname(__DIR__);
    require $project . '/lib/filedownloads.php';
    require $project . '/lib/gallery.php';
    $prefix = '<?php namespace KoraMediaAvailability; use \RuntimeException; use \Throwable; ';
    put($root . '/site/db.php', '<?php');
    foreach (['lib/media_library.php', 'media/file.php', 'media/preview.php', 'media/thumb.php'] as $file) {
        put($root . '/site/' . $file, $prefix . substr((string)file_get_contents($project . '/' . $file), 5));
    }
    require $root . '/site/lib/media_library.php';
    $admin = (string)file_get_contents($project . '/admin/media.php');
    check(preg_match('/^function mediaAdminAvailability\b.*?^\}/ms', $admin, $helper) === 1, 'Missing availability helper');
    check(preg_match('/<div class="media-grid">.*?<\?php endforeach; \?>\s*<\/div>/s', $admin, $grid) === 1, 'Missing media cards');
    put($root . '/site/helper.php', $prefix . $helper[0]);
    require $root . '/site/helper.php';
    check(preg_match('/<\?php \$editAvailability = .*?endif; \?>/s', $admin, $detail) === 1, 'Missing media detail');
    check(preg_match('/<\?php if \(\$editAvailability\[.url.\].*?endif; \?>/s', $admin, $url) === 1, 'Missing detail URL');
    put($root . '/site/card.php', $prefix . ' ?>' . $grid[0] . $detail[0] . '<dl>' . $url[0] . '</dl></section>');

    $image = imagecreatetruecolor(400, 40);
    check($image !== false, 'GD unavailable');
    ob_start();
    imagepng($image);
    $png = (string)ob_get_clean();
    $public = ['id' => 17, 'visibility' => 'public', 'filename' => 'fixture.png', 'mime_type' => 'image/png', 'file_size' => (string)strlen($png)];
    $private = array_replace($public, ['visibility' => 'private']);
    $original = mediaOriginalPath($public);
    $thumb = mediaThumbPath($public);
    $secret = mediaOriginalPath($private);
    put($thumb, $png);
    foreach ([null, '', substr($png, 0, -8), $png . 'x'] as $bad) {
        if ($bad !== null) {
            put($original, $bad);
        }
        card($public, false, false, 'Originál není dostupný');
        endpoint('file', $public, false, null);
        endpoint('thumb', $public, false, null);
        check(!mediaSwitchVisibility($public, 'private')['ok'] && !is_file($secret), 'Broken original moved');
        check(file_get_contents($thumb) === $png, 'Orphan thumbnail changed');
    }
    put($original, $png);
    foreach (['visibility' => 'unknown', 'filename' => 'folder/fixture.png', 'file_size' => -1] as $field => $bad) {
        endpoint('file', array_replace($public, [$field => $bad]), true, null);
    }
    endpoint('file', $public, false, $png);
    endpoint('file', array_replace($public, ['file_size' => 0]), false, $png);
    card($public, true, true, '');
    unlink($thumb);
    check(gallery_make_thumb($original, $root . '/site/expected.png'), 'Reference thumbnail');
    $expectedThumb = (string)file_get_contents($root . '/site/expected.png');
    foreach ([null, '', substr($png, 0, -5), 'not an image'] as $bad) {
        if ($bad !== null) {
            put($thumb, $bad);
        }
        card($public, true, false, 'Náhled není dostupný');
        check($bad === null ? !file_exists($thumb) : file_get_contents($thumb) === $bad, 'Listing mutated thumbnail');
        endpoint('thumb', $public, false, $expectedThumb);
        check(getimagesize($thumb)[0] === 300 && file_get_contents($original) === $png, 'Rebuild changed original');
    }
    card($private, false, false, 've veřejném úložišti');
    endpoint('file', $private, true, null);
    endpoint('thumb', $private, true, null);
    $privateBytes = (string)file_get_contents($thumb);
    $private['file_size'] = strlen($privateBytes);
    put($secret, $privateBytes);
    card($private, true, false, 've veřejném úložišti');
    endpoint('file', $private, false, null);
    endpoint('thumb', $private, false, null);
    check(!file_exists(mediaThumbPath($private)), 'Unauthorized request rebuilt private thumb');
    endpoint('file', $private, true, $privateBytes);
    endpoint('thumb', $private, true, $privateBytes);
    card($private, true, true, 've veřejném úložišti');
    unlink($original);
    endpoint('file', $public, false, null);
    check(mediaHasPublicCopy($private), 'Public derivative not detected');
    foreach (mediaPhysicalPaths($public) as $path) {
        if (is_file($path)) {
            unlink($path);
        }
    }
    card($private, true, true, '');

    $pdf = ['id' => 17, 'filename' => 'fixture.pdf', 'mime_type' => 'application/pdf', 'visibility' => 'public', 'file_size' => 9];
    put(mediaOriginalPath($pdf), '%PDF');
    endpoint('preview', $pdf, false, null);
    put(mediaOriginalPath($pdf), "%PDF-1.4\n");
    endpoint('preview', $pdf, false, "%PDF-1.4\n");
    endpoint('preview', array_replace($pdf, ['visibility' => 'private']), true, null);
    card($pdf, true, false, '');
} finally {
    check(realpath($root) === $root && dirname($root) === $base, 'Unexpected fixture location');
    $tree = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($tree as $entry) {
        if ($entry->isDir() && !$entry->isLink()) {
            rmdir($entry->getPathname());
        } else {
            unlink($entry->getPathname());
        }
    }
    rmdir($root);
}
echo "PASS rc_media_availability_selftest (offline)\n";
