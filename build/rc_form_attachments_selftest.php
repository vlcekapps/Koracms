<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

const BASE_URL = '/kora';

function attachmentCheck(bool $ok, string $reason): void
{
    if (!$ok) {
        throw new RuntimeException($reason);
    }
}

function koraStoragePath(string $path): string
{
    return ATTACHMENT_ROOT . '/private/' . $path;
}

function koraDirectoryOutsideWebRoot(string $path): bool
{
    return realpath($path) === realpath(ATTACHMENT_ROOT . '/private/forms');
}

function h(?string $text): string
{
    return htmlspecialchars($text ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** @return array<string,mixed> */
function attachmentFixture(): array
{
    $item = ['original_name' => 'Zápis & příloha.txt', 'file_size' => 4];
    return [
        'files' => [
            ['stored_name' => 'missing.txt'] + $item,
            null,
            ['stored_name' => 'first.txt'] + $item,
            ['stored_name' => 'short.txt'] + $item,
            ['stored_name' => 'last.txt'] + $item,
        ],
        'old' => ['url' => '/kora/uploads/forms/old%20file.txt', 'original_name' => 'Původní.txt'],
        'single' => ['stored_name' => 'first.txt', 'original_name' => 'Jedna.txt'],
        'multi' => [['stored_name' => 'first.txt'] + $item, ['stored_name' => 'last.txt'] + $item],
        'empty' => ['stored_name' => 'empty.txt', 'original_name' => 'Prázdná.txt'],
        'text' => ['stored_name' => 'last.txt'] + $item,
        'sparse' => [3 => ['stored_name' => 'last.txt'] + $item],
    ];
}

// The endpoint runs unchanged, including exit and the shared download helpers.
final class AttachmentQuery
{
    private string $field;
    private int $id;

    public function prepare(string $sql): self
    {
        attachmentCheck(str_contains($sql, 'cms_form_submissions') && str_contains($sql, 'f.form_id = s.form_id'), 'Wrong lookup');
        return $this;
    }

    /** @param array{string,int} $params */
    public function execute(array $params): void
    {
        [$this->field, $this->id] = $params;
    }

    /** @return array{data:string,field_type:?string}|false */
    public function fetch(): array|false
    {
        return $this->id === 41 ? [
            'data' => json_encode(attachmentFixture(), JSON_THROW_ON_ERROR),
            'field_type' => match ($this->field) {
                'old' => null,
                'text' => 'text',
                default => 'file',
            },
        ] : false;
    }
}

function requireCapability(string $name, string $message): void { attachmentCheck($name === 'content_manage_shared', 'Capability'); }
function requireModuleEnabled(string $name): void { attachmentCheck($name === 'forms', 'Module'); }
/** @param list<string> $methods */
function requireHttpMethods(array $methods): string
{
    attachmentCheck($methods === ['GET', 'HEAD'], 'Read-only methods');
    return $_SERVER['REQUEST_METHOD'];
}
function sendNoStoreNoIndexHeaders(): void {}
function sendNoSniffHeader(): void {}
function sendAdminDownloadHeaders(): void {}

/** @param array<string,mixed> $params */
function attachmentResponse(array $params, int $status, string $body = '', string $method = 'GET'): void
{
    $code = 'function db_connect(): AttachmentQuery { return new AttachmentQuery(); }'
        . 'define("ATTACHMENT_ROOT", dirname(getcwd())); require ' . var_export(__FILE__, true) . ';'
        . '$_GET = ' . var_export($params + ['id' => 41], true) . ';'
        . '$_SERVER["REQUEST_METHOD"] = ' . var_export($method, true) . ';'
        . 'http_response_code(200); register_shutdown_function(static function (): void { fwrite(STDERR, (string)http_response_code()); });'
        . 'require "admin/form_submission_file.php";';
    $process = proc_open([PHP_BINARY, '-r', $code],
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, ATTACHMENT_ROOT . '/web');
    if (!is_resource($process)) {
        throw new RuntimeException('Cannot start download fixture');
    }
    fclose($pipes[0]);
    $output = stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    $result = stream_get_contents($pipes[2]);
    fclose($pipes[2]);
    $expected = $method === 'HEAD' ? '' : ($status === 404 ? 'Příloha nebyla nalezena.' : $body);
    attachmentCheck(proc_close($process) === 0 && $result === (string)$status && $output === $expected,
        $method . ' ' . json_encode($params) . ': expected ' . $status . ', got ' . $result);
}

set_error_handler(static function (int $level, string $message): bool {
    if ((error_reporting() & $level) !== 0) {
        throw new RuntimeException($message);
    }
    return true;
});
require_once dirname(__DIR__) . '/lib/filedownloads.php';
if (defined('ATTACHMENT_ROOT')) {
    $bootstrap = (string)file_get_contents(dirname(__DIR__) . '/db.php');
    attachmentCheck(preg_match('/^function inputInt\b.*?^\}/ms', $bootstrap, $match) === 1, 'Missing input parser');
    eval($match[0]);
    require ATTACHMENT_ROOT . '/web/lib/presentation.php';
    return;
}

define('ATTACHMENT_ROOT', sys_get_temp_dir() . '/kora-form-files-' . bin2hex(random_bytes(12)));
attachmentCheck(mkdir(ATTACHMENT_ROOT, 0700), 'Cannot create private workspace');
try {
    $web = ATTACHMENT_ROOT . '/web';
    $private = koraStoragePath('forms');
    $legacy = $web . '/uploads/forms';
    foreach ([$web . '/lib', $web . '/admin', $legacy, $private] as $directory) {
        mkdir($directory, 0700, true);
    }
    touch($web . '/db.php');
    foreach (['lib/presentation.php', 'admin/form_submission_file.php'] as $file) {
        copy(dirname(__DIR__) . '/' . $file, $web . '/' . $file);
    }
    require $web . '/lib/presentation.php';
    require_once dirname(__DIR__) . '/lib/github.php';
    $detail = (string)file_get_contents(dirname(__DIR__) . '/admin/form_submission.php');
    attachmentCheck(preg_match('/^function adminFormSubmissionFiles\b.*?^\}/ms', $detail, $match) === 1, 'Missing detail renderer');
    eval($match[0]);
    $renderFiles = Closure::fromCallable('adminFormSubmissionFiles');

    foreach (['first.txt' => 'AAAA', 'last.txt' => 'BBBB', 'short.txt' => 'A', 'empty.txt' => ''] as $name => $bytes) {
        file_put_contents($private . '/' . $name, $bytes);
    }
    file_put_contents($legacy . '/missing.txt', 'COPY');
    file_put_contents($legacy . '/short.txt', 'COPY');
    file_put_contents($legacy . '/old file.txt', 'OLD');
    $data = attachmentFixture();
    $field = ['name' => 'files', 'label' => 'Záznamy'];
    $render = $renderFiles($field, $data['files'], 41);
    $markdown = githubIssueMarkdownFileList(41, 'files', $render['available']);
    attachmentCheck(count($markdown) === 2 && str_contains($markdown[0], '/kora/admin/form_submission_file.php?id=41&field=files&index=2')
        && str_contains($markdown[1], '&index=4)'), 'Draft contains a broken or renumbered attachment');
    $doc = new DOMDocument();
    $doc->loadHTML('<meta charset="UTF-8">' . $render['html'], LIBXML_NONET);
    $links = $doc->getElementsByTagName('a');
    attachmentCheck($links->length === 2 && array_keys($render['available']) === [2, 4], 'Wrong detail or issue links');
    foreach ([2, 4] as $position => $index) {
        $link = $links->item($position);
        attachmentCheck($link !== null && $link->getAttribute('href') === '/kora/admin/form_submission_file.php?id=41&field=files&index=' . $index
            && str_contains($link->textContent, 'Zápis & příloha.txt') && str_contains($link->textContent, 'Záznamy, příloha č. ' . ($index + 1)),
            'Ambiguous name or shifted index');
    }
    attachmentCheck(substr_count($render['html'], 'Příloha není dostupná') === 2
        && !str_contains($render['html'], 'first.txt') && !str_contains($render['html'], 'missing.txt')
        && !str_contains($render['html'], 'short.txt') && !str_contains($render['html'], 'uploads/'), 'Private metadata or missing notice');
    attachmentCheck($renderFiles($field, [], 41)['html'] === '–', 'Optional empty field');
    $old = $renderFiles(['name' => 'old'], $data['old'], 41)['html'];
    attachmentCheck(str_contains($old, '/kora/admin/form_submission_file.php?id=41&amp;field=old&amp;index=0')
        && !str_contains($old, 'uploads/forms'), 'Legacy attachment must use the protected link');
    $anonymous = $renderFiles($field, ['stored_name' => 'first.txt'], 41)['html'];
    attachmentCheck(str_contains($anonymous, 'Soubor bez názvu') && !str_contains($anonymous, 'first.txt'), 'Storage name used as a label');
    attachmentCheck(formSubmissionDisplayValue(['stored_name' => 'hidden.txt']) === '', 'Private name in summary');

    $base = ['stored_name' => 'first.txt'];
    foreach ([['file_size' => 3], ['file_size' => -1], ['file_size' => []], ['stored_name' => ['first.txt']],
        ['stored_name' => 'wrong/name', 'url' => '/uploads/forms/old%20file.txt'],
        ['url' => 'https://other.example/uploads/forms/first.txt'], ['url' => '/uploads/forms/nested/first.txt']] as $invalid) {
        $item = isset($invalid['file_size']) ? $invalid + $base : $invalid;
        attachmentCheck(formSubmissionAvailableFile($item) === null, 'Invalid metadata accepted');
    }
    attachmentCheck(formSubmissionAvailableFile($base + ['file_size' => '4']) !== null, 'Numeric legacy size');
    attachmentCheck(formSubmissionAvailableFile(['url' => '/uploads/forms/old%20file.txt']) !== null, 'Legacy relative URL');
    attachmentResponse(['field' => 'files', 'index' => '2'], 200, 'AAAA');
    attachmentResponse(['field' => 'files', 'index' => '4'], 200, 'BBBB');
    attachmentResponse(['field' => 'files', 'index' => '4'], 200, '', 'HEAD');
    foreach (['0', '1', '3', '5', '-1', '+2', '02', ' 2', ['2']] as $index) {
        attachmentResponse(['field' => 'files', 'index' => $index], 404);
    }
    attachmentResponse(['field' => 'files'], 404);
    attachmentResponse(['field' => 'multi'], 404);
    attachmentResponse(['field' => 'multi', 'index' => '0'], 200, 'AAAA');
    attachmentResponse(['field' => 'multi', 'index' => '1'], 200, 'BBBB');
    attachmentResponse(['field' => 'sparse', 'index' => '0'], 404);
    attachmentResponse(['field' => 'sparse', 'index' => '3'], 200, 'BBBB');
    attachmentResponse(['field' => 'single'], 200, 'AAAA');
    attachmentResponse(['field' => 'single', 'id' => 42], 404);
    attachmentResponse(['field' => 'text'], 404);
    attachmentResponse(['field' => 'empty'], 404);
    attachmentResponse(['field' => 'old'], 200, 'OLD');
    file_put_contents($private . '/old file.txt', 'MOVED');
    attachmentResponse(['field' => 'old'], 200, 'MOVED');
    file_put_contents($private . '/old file.txt', '');
    attachmentResponse(['field' => 'old'], 404);
    file_put_contents($private . '/first.txt', 'A');
    attachmentResponse(['field' => 'files', 'index' => '2'], 404, '', 'HEAD');
    attachmentResponse(['field' => 'files', 'index' => '2'], 404);
    file_put_contents($private . '/short.txt', 'DONE');
    attachmentResponse(['field' => 'files', 'index' => '3'], 200, 'DONE');
    attachmentCheck(array_keys($renderFiles($field, $data['files'], 41)['available']) === [3, 4], 'Restored selection');

    $plain = ['url' => '/uploads/forms/old%20file.txt', 'stored_name' => 'last.txt', 'original_name' => 'Plain response'];
    attachmentCheck(formCollectUploadedFilesFromSubmissionData($plain) === [], 'Field name mistaken for an attachment');
    formDeleteUploadedFilesFromSubmissionData($plain);
    attachmentCheck(is_file($private . '/last.txt') && is_file($legacy . '/old file.txt'), 'Deleted a plain answer');
    formDeleteUploadedFilesFromSubmissionData(['files' => $data['files']]);
    attachmentCheck(!is_file($private . '/last.txt') && !is_file($private . '/short.txt')
        && is_file($legacy . '/short.txt') && is_file($legacy . '/missing.txt'), 'Wrong storage selected for removal');
    formDeleteUploadedFilesFromSubmissionData(['old' => $data['old']]);
    attachmentCheck(!is_file($private . '/old file.txt') && is_file($legacy . '/old file.txt'), 'Duplicate removal on migration');
    file_put_contents($legacy . '/legacy-only.txt', 'OLD');
    formDeleteUploadedFilesFromSubmissionData(['old' => ['url' => '/uploads/forms/legacy-only.txt']]);
    attachmentCheck(!is_file($legacy . '/legacy-only.txt'), 'Legacy-only attachment not removed');
} finally {
    $entries = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(ATTACHMENT_ROOT, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($entries as $entry) {
        if ($entry->isLink() || !$entry->isDir()) {
            unlink($entry->getPathname());
        } else {
            rmdir($entry->getPathname());
        }
    }
    rmdir(ATTACHMENT_ROOT);
}
echo "Form attachments OK (offline)\n";
