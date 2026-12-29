<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

final class IntegrityTestState
{
    /** @var list<array{string, string}> */
    public array $actions = [];
    public int $csrfChecks = 0;
    public string $role = 'admin';
}

function integrityAssert(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function integrityRemoveFixture(string $directory): void
{
    foreach (new FilesystemIterator($directory) as $entry) {
        if ($entry->isDir() && !$entry->isLink()) {
            integrityRemoveFixture($entry->getPathname());
        } else {
            unlink($entry->getPathname());
        }
    }
    rmdir($directory);
}

/**
 * @param array<string, mixed>|null $post
 */
function integrityPage(string $root, string $action = '', ?array $post = null): string
{
    $_SERVER['REQUEST_METHOD'] = $post === null ? 'GET' : 'POST';
    $_GET = ['action' => $action];
    $_POST = $post ?? [];
    ob_start();
    try {
        require $root . '/admin/integrity.php';
        $html = (string)ob_get_contents();
    } finally {
        ob_end_clean();
    }
    integrityAssert(!str_contains(str_replace('\\', '/', $html), str_replace('\\', '/', $root)), 'Absolutní cesta v HTML');
    $document = new DOMDocument();
    $document->loadHTML('<!doctype html><meta charset="utf-8">' . $html, LIBXML_NOERROR | LIBXML_NOWARNING);
    $xpath = new DOMXPath($document);
    foreach ($xpath->query('//@aria-describedby | //@aria-labelledby | //label/@for') ?: [] as $attribute) {
        foreach (explode(' ', $attribute->nodeValue) as $id) {
            integrityAssert($id !== '' && $xpath->evaluate('count(//*[@id="' . $id . '"])') === 1.0, 'Chybná vazba: ' . $id);
        }
    }
    integrityAssert($xpath->evaluate('count(//input[@name="confirm_integrity_snapshot" and @checked])') === 0.0, 'Převzaté potvrzení');
    return $html;
}

function integrityReviewValue(string $html): string
{
    integrityAssert(preg_match('/name="integrity_review" value="([a-f0-9]{64})"/', $html, $matches) === 1, 'Chybí revize kontroly');
    return $matches[1];
}

set_error_handler(static function (int $severity, string $message): bool {
    if ((error_reporting() & $severity) === 0) {
        return true;
    }
    throw new RuntimeException($message);
});

$fixture = sys_get_temp_dir() . '/kora-integrity-' . bin2hex(random_bytes(10));
integrityAssert(mkdir($fixture, 0700), 'Nelze vytvořit izolované prostředí');
try {
    $root = $fixture . '/web';
    $storage = $fixture . '/storage';
    $file = $storage . '/integrity/snapshot.json';
    $legacy = $root . '/.integrity_snapshot.json';
    $state = new IntegrityTestState();
    foreach (['admin', 'lib', 'themes/x', 'uploads/cache', 'vendor', '.git', '.claude', 'node_modules'] as $directory) {
        mkdir($root . '/' . $directory, 0700, true);
    }

    // Stránka používá skutečné formulářové helpery, ale nikdy nenačte bootstrap CMS.
    $layout = (string)file_get_contents(dirname(__DIR__) . '/admin/layout.php');
    $stub = <<<'PHP'
<?php
function adminHeader($title) {}
function adminFooter() {}
function h($value) { return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function requireCapability($capability, $message) {
    integrityAssert($capability === 'settings_manage', 'Chybné oprávnění');
    if ($GLOBALS['state']->role === 'public') { adminForbidden($message); }
}
function adminForbidden($message) { throw new DomainException($message); }
function currentUserRoleIs($role) { return $role === $GLOBALS['state']->role; }
function isSuperAdmin() { return $GLOBALS['state']->role === 'super'; }
function csrfToken() { return 'fixture'; }
function verifyCsrf() {
    ++$GLOBALS['state']->csrfChecks;
    integrityAssert(($_POST['csrf_token'] ?? null) === csrfToken(), 'Chybí CSRF');
}
function koraLog($level, $message, $context = []) {}
function logAction($name, $details) { $GLOBALS['state']->actions[] = [$name, $details]; }
function koraStoragePath($path) { return $GLOBALS['storage'] . '/' . $path; }
function koraDirectoryOutsideWebRoot($path) { return str_starts_with($path, $GLOBALS['storage'] . '/'); }
function getSetting($key, $default) { return $GLOBALS['integritySettings'][$key] ?? $default; }
function saveSetting($key, $value) { $GLOBALS['integritySettings'][$key] = $value; }
function koraEnsureDirectory($path, $mode) { return is_dir($path) || mkdir($path, $mode, true); }
PHP;
    foreach (['adminFieldHasError', 'adminFieldErrorId', 'adminFieldAttributes', 'adminRenderFieldError'] as $helper) {
        integrityAssert(preg_match('/^function ' . $helper . '\b.*?^\}/ms', $layout, $match) === 1, 'Chybí ' . $helper);
        $stub .= "\n" . $match[0];
    }
    file_put_contents($root . '/admin/layout.php', $stub);
    copy(dirname(__DIR__) . '/admin/integrity.php', $root . '/admin/integrity.php');
    copy(dirname(__DIR__) . '/lib/integrity.php', $root . '/lib/integrity.php');
    require_once $root . '/lib/integrity.php';

    foreach (['themes/x/view.PHP', 'uploads/cache/new.php', 'uploads/.htaccess', '.htaccess', 'notes.txt',
        'vendor/skip.php', 'node_modules/skip.php', '.git/skip.php', '.claude/skip.php'] as $path) {
        file_put_contents($root . '/' . $path, 'old');
    }
    $hashes = scanPhpFiles($root);
    integrityAssert(array_keys($hashes) === [
        '.htaccess', 'admin/integrity.php', 'admin/layout.php', 'lib/integrity.php',
        'themes/x/view.PHP', 'uploads/.htaccess', 'uploads/cache/new.php',
    ] && $hashes['.htaccess'] === hash('sha256', 'old'), 'Rozsah a řazení');
    file_put_contents($legacy, 'legacy');
    $landing = integrityPage($root);
    integrityAssert(str_contains($landing, 'Snapshot zatím neexistuje') && !str_contains($landing, 'integrity-baseline-form'), 'První návštěva');
    $first = integrityPage($root, 'check');
    integrityAssert(str_contains($first, 'bez porovnání') && str_contains($first, '<fieldset') && str_contains($first, '<legend'), 'První kontrola');
    $post = ['action' => 'generate', 'csrf_token' => 'fixture', 'integrity_review' => integrityReviewValue($first)];
    $error = integrityPage($root, '', $post);
    integrityAssert(str_contains($error, 'aria-invalid="true"')
        && str_contains($error, 'aria-describedby="integrity-baseline-review integrity-baseline-help confirm-integrity-snapshot-error"')
        && str_contains($error, 'href="#confirm_integrity_snapshot"') && str_contains($error, 'role="alert"')
        && !file_exists($file) && is_file($legacy) && !$state->actions && $state->csrfChecks === 1, 'Potvrzení a oprava chyby');
    $post['confirm_integrity_snapshot'] = '1';
    integrityPage($root, 'generate', array_diff_key($post, ['action' => true]));
    integrityAssert(!file_exists($file), 'POST převzal akci z URL');
    $saved = integrityPage($root, '', $post);
    integrityAssert(str_contains($saved, 'Snapshot byl uložen') && !file_exists($legacy)
        && $state->actions === [['integrity_snapshot', 'files=7']] && $state->csrfChecks === 2, 'První zápis a úklid');
    $baseline = integrityReadSnapshot($file);
    $valid = $baseline['snapshot'];
    integrityAssert($valid !== null && $valid['files'] === $hashes, 'Načtení uloženého snapshotu');
    $now = time();
    integrityAssert(integrityMonitoringState($root, $file, $now)['status'] === 'pending'
        && !isset($GLOBALS['integritySettings']), 'Dashboard nesmí spouštět porovnání');
    integrityAssert(integrityMonitoringState($root, $file, $now, true) === [
        'status' => 'ok', 'checked_at' => $now, 'changes' => 0,
    ], 'První kontrola cronu');
    $original = (string)file_get_contents($file);
    $same = integrityPage($root, 'check');
    integrityAssert(str_contains($same, 'odpovídají snapshotu') && str_contains($same, 'role="status"'), 'Shoda');
    $post['integrity_review'] = integrityReviewValue($same);
    file_put_contents($root . '/themes/x/view.PHP', 'changed');
    file_put_contents($root . '/uploads/a&b.php', 'new');
    unlink($root . '/uploads/cache/new.php');
    integrityAssert(integrityMonitoringState($root, $file, $now + 3599, true)['checked_at'] === $now
        && integrityMonitoringState($root, $file, $now + 3600, true) === [
            'status' => 'changed', 'checked_at' => $now + 3600, 'changes' => 3,
        ], 'Interval cronu nebo počet všech změn včetně podadresářů');
    integrityAssert(integrityMonitoringState($root, $file, $now + 90001)['status'] === 'stale'
        && integrityMonitoringState($root, $file, $now)['status'] === 'pending'
        && !str_contains(getSetting('integrity_last_check', ''), 'themes/'), 'Stará nebo budoucí kontrola, únik cesty');
    integrityAssert(integrityMonitoringState($root . '/missing', $file, $now + 7200, true)['status'] === 'failed'
        && integrityMonitoringState($root, $file, $now + 7500, true)['changes'] === 3, 'Neúplný sken nesmí hlásit shodu');
    $changed = integrityPage($root, '', $post);
    integrityAssert(str_contains($changed, 'Potvrzení neodpovídá') && str_contains($changed, 'Nové: 1. Změněné: 1. Smazané: 1.')
        && str_contains($changed, 'uploads/a&amp;b.php') && file_get_contents($file) === $original, 'Soubory změněné po kontrole');
    $post['integrity_review'] = integrityReviewValue($changed);
    $state->role = 'collaborator';
    $readOnly = integrityPage($root, 'check');
    integrityAssert(str_contains($readOnly, 'Zjištěny změny') && !str_contains($readOnly, 'integrity-baseline-form'), 'Režim pro čtení');
    try {
        integrityPage($root, '', $post);
        throw new RuntimeException('Nepovolený zápis');
    } catch (DomainException $denied) {
        integrityAssert(file_get_contents($file) === $original, 'Změna bez oprávnění');
    }
    $state->role = 'super';
    $lock = fopen($file . '.lock', 'c');
    integrityAssert($lock !== false && flock($lock, LOCK_EX), 'Příprava souběhu');
    $locked = integrityPage($root, '', $post);
    fclose($lock);
    integrityAssert(str_contains($locked, 'Zápis se nezdařil') && file_get_contents($file) === $original
        && count($state->actions) === 1, 'Kolize zápisu');
    $renewed = integrityPage($root, '', $post);
    integrityAssert(str_contains($renewed, 'Snapshot byl uložen') && count($state->actions) === 2, 'Obnova snapshotu');
    integrityAssert(integrityMonitoringState($root, $file, $now + 7501)['status'] === 'pending', 'Výsledek starého snímku');
    integrityAssert(!writeIntegritySnapshotFile($root . '/snapshot.json', $valid), 'Veřejný adresář není privátní');
    $new = file_get_contents($file);
    integrityAssert(!writeIntegritySnapshotFile($file, $valid, (string)$baseline['version'])
        && file_get_contents($file) === $new, 'Stará revize pod zámkem');
    integrityAssert(str_contains(integrityPage($root, '', $post), 'Potvrzení neodpovídá') && count($state->actions) === 2, 'Opakování starého POST');

    foreach ([
        ['generated_at' => "2026-01-01\0"], ['generated_at' => '2025-02-29 12:00:00'],
        ['file_count' => '7'], ['file_count' => 6], ['file_count' => 0, 'files' => []],
        ['files' => ['index.php' => false]], ['files' => ['index.php' => 'ab']],
        ['files' => ['../test.php' => str_repeat('a', 64)]], ['files' => ['C:/web/test.php' => str_repeat('a', 64)]],
        ['files' => ['/web/test.php' => str_repeat('a', 64)]], ['files' => ['vendor/test.php' => str_repeat('a', 64)]],
    ] as $invalid) {
        $candidate = $invalid + $valid;
        if (isset($invalid['files'])) {
            $candidate['file_count'] = count($invalid['files']);
        }
        integrityAssert(integrityValidateSnapshot($candidate) === null, 'Vadná data snapshotu');
    }
    file_put_contents($file, '{"files":{}}');
    $broken = integrityPage($root, 'check');
    integrityAssert(str_contains($broken, 'poškozený nebo neúplný') && str_contains($broken, 'Nahradit poškozený')
        && !str_contains($broken, 'zatím neexistuje') && !str_contains($broken, 'odpovídají snapshotu'), 'Neúplný snapshot');
    $post['integrity_review'] = integrityReviewValue($broken);
    file_put_contents($file, '{');
    integrityAssert(str_contains(integrityPage($root, '', $post), 'Potvrzení neodpovídá')
        && file_get_contents($file) === '{', 'Zastaralý formulář opravy');
    $post['integrity_review'] = integrityReviewValue(integrityPage($root, 'check'));
    integrityPage($root, '', $post);
    integrityAssert(integrityReadSnapshot($file)['state'] === 'ready', 'Potvrzená náhrada vadného snapshotu');
    unlink($file);
    mkdir($file);
    $unreadable = integrityPage($root, '', $post);
    integrityAssert(str_contains($unreadable, 'nelze přečíst') && !str_contains($unreadable, 'integrity-baseline-form')
        && is_dir($file) && count($state->actions) === 3, 'Nečitelné úložiště');
    try {
        scanPhpFiles($fixture . '/missing');
        throw new LogicException('Neúplný sken byl přijat');
    } catch (RuntimeException $error) {
        integrityAssert(!str_contains($error->getMessage(), $fixture), 'Cesta v chybě skenu');
    }
    echo "OK: integrita souborů, práce se snapshotem, oprávnění a přístupnost.\n";
} finally {
    restore_error_handler();
    integrityRemoveFixture($fixture);
}
