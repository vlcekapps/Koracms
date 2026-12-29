<?php

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/lib/theme.php';

define('KORA_VERSION', trim((string)(file_get_contents(__DIR__ . '/VERSION') ?: '0.0.0')));

// Globální exception handler – zachytí neošetřené výjimky a zobrazí
// uživatelsky přívětivou chybovou stránku místo bílé obrazovky.
set_exception_handler(function (\Throwable $e): void {
    $exceptionFile = $e->getFile();
    $requestId = koraRequestId();
    koraLog('error', 'Uncaught exception', [
        'exception' => get_class($e),
        'message' => $e->getMessage(),
        'file' => basename($exceptionFile),
        'file_hash' => hash('sha256', $exceptionFile),
        'line' => $e->getLine(),
    ]);
    if (!headers_sent()) {
        http_response_code(500);
        header('Content-Type: text/html; charset=UTF-8');
        header('Cache-Control: no-store, max-age=0');
        header('Pragma: no-cache');
    }
    $debug = (ini_get('display_errors') === '1');
    echo '<!DOCTYPE html><html lang="cs"><head><meta charset="utf-8"><title>Chyba serveru</title>'
       . '<link rel="stylesheet" href="' . h(BASE_URL . '/assets/error.css') . '"></head><body class="error-page">'
       . '<h1>Omlouváme se, došlo k chybě</h1>'
       . '<p>Stránku se nepodařilo načíst. Zkuste to prosím později.</p>'
       . '<p class="error-page__request">Kód požadavku pro podporu: <code>' . h($requestId) . '</code></p>';
    if ($debug) {
        echo '<pre>' . htmlspecialchars($e->getMessage() . "\n" . $e->getTraceAsString(), ENT_QUOTES, 'UTF-8') . '</pre>';
    }
    echo '</body></html>';
    exit(1);
});

function db_connect(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        global $server, $user, $pass, $database;
        $dsn = "mysql:host={$server};dbname={$database};charset=utf8mb4";
        $pdo = new PDO($dsn, $user, $pass, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
    }
    return $pdo;
}

function h(?string $s): string
{
    return htmlspecialchars($s ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function inputInt(string $source, string $key): ?int
{
    $arr = ($source === 'get') ? $_GET : $_POST;
    $val = filter_var($arr[$key] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    return ($val !== false) ? (int)$val : null;
}

// ──────────────────────────────── Nastavení (cms_settings) ────────────────────

/**
 * @return array<string, string>
 */
function getSettings(): array
{
    global $_CMS_SETTINGS;
    if (!isset($_CMS_SETTINGS)) {
        try {
            $rows = db_connect()->query("SELECT `key`, value FROM cms_settings")->fetchAll();
            $_CMS_SETTINGS = array_column($rows, 'value', 'key');
        } catch (\PDOException $e) {
            $_CMS_SETTINGS = [];
        }
    }
    return $_CMS_SETTINGS;
}

function clearSettingsCache(): void
{
    unset($GLOBALS['_CMS_SETTINGS']);
}

function getSetting(string $key, string $default = ''): string
{
    return getSettings()[$key] ?? $default;
}

function saveSetting(string $key, string $value): void
{
    db_connect()
        ->prepare("INSERT INTO cms_settings (`key`, value) VALUES (?, ?)
                   ON DUPLICATE KEY UPDATE value = VALUES(value)")
        ->execute([$key, $value]);
    clearSettingsCache();
}

function moduleSettingKey(string $module): string
{
    return 'module_' . trim($module);
}

function isModuleEnabled(string $module): bool
{
    return getSetting(moduleSettingKey($module), '0') === '1';
}

function publicRegistrationEnabled(): bool
{
    return getSetting('public_registration_enabled', '1') === '1';
}

function koraStorageDirectory(): string
{
    $configuredPath = defined('KORA_STORAGE_DIR') ? trim((string)KORA_STORAGE_DIR) : '';
    if ($configuredPath !== '') {
        $resolvedPath = realpath($configuredPath);
        if (is_string($resolvedPath)) {
            return rtrim($resolvedPath, "\\/");
        }

        return rtrim($configuredPath, "\\/");
    }

    return dirname(__DIR__) . DIRECTORY_SEPARATOR . 'kora_storage';
}

function koraStoragePath(string $subpath = ''): string
{
    $storageRoot = koraStorageDirectory();
    $normalizedSubpath = trim(str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $subpath), DIRECTORY_SEPARATOR);
    if ($normalizedSubpath === '') {
        return $storageRoot;
    }

    return $storageRoot . DIRECTORY_SEPARATOR . $normalizedSubpath;
}

function koraEnsureDirectory(string $path, int $permissions = 0755): bool
{
    if (is_dir($path)) {
        return true;
    }

    return @mkdir($path, $permissions, true) || is_dir($path);
}

function koraDirectoryOutsideWebRoot(string $path): bool
{
    $resolved = realpath($path);
    if ($resolved === false || !is_dir($resolved)) {
        return false;
    }

    $normalize = static function (string $directory): string {
        $directory = rtrim(str_replace('\\', '/', $directory), '/') . '/';
        return PHP_OS_FAMILY === 'Windows' ? strtolower($directory) : $directory;
    };
    $target = $normalize($resolved);
    $documentRoot = (string)($_SERVER['DOCUMENT_ROOT'] ?? '');
    foreach ([__DIR__, $documentRoot] as $root) {
        if ($root !== '' && ($web = realpath($root)) !== false && str_starts_with($target, $normalize($web))) {
            return false;
        }
    }
    return true;
}

function resetAutoIncrementIfEmpty(PDO $pdo, string $tableName): void
{
    static $allowedTables = [
        'cms_articles',
        'cms_blogs',
        'cms_categories',
        'cms_comments',
        'cms_tags',
    ];

    if (!in_array($tableName, $allowedTables, true)) {
        return;
    }

    $rowCount = (int)$pdo->query("SELECT COUNT(*) FROM `{$tableName}`")->fetchColumn();
    if ($rowCount === 0) {
        $pdo->exec("ALTER TABLE `{$tableName}` AUTO_INCREMENT = 1");
    }
}

// ──────────────────────────── Moduly (lib/) ────────────────────────────────
// Funkce rozděleny do tematických souborů pro lepší přehlednost a údržbu.
require_once __DIR__ . '/lib/definitions.php';
require_once __DIR__ . '/lib/appmarket.php';
require_once __DIR__ . '/lib/uploads.php';
require_once __DIR__ . '/lib/comments.php';
require_once __DIR__ . '/lib/messages.php';
require_once __DIR__ . '/lib/presentation.php';
require_once __DIR__ . '/lib/poll_voting.php';
require_once __DIR__ . '/lib/admin_command.php';
require_once __DIR__ . '/lib/gallery.php';
require_once __DIR__ . '/lib/media_library.php';
require_once __DIR__ . '/lib/recipes.php';
require_once __DIR__ . '/lib/shop_invoice.php';
require_once __DIR__ . '/lib/shop.php';
require_once __DIR__ . '/lib/content.php';
require_once __DIR__ . '/lib/filedownloads.php';
require_once __DIR__ . '/lib/backup.php';
require_once __DIR__ . '/lib/ui.php';
require_once __DIR__ . '/lib/github.php';
require_once __DIR__ . '/lib/webhooks.php';
require_once __DIR__ . '/lib/mail.php';
require_once __DIR__ . '/lib/email_actions.php';
require_once __DIR__ . '/lib/stats.php';
require_once __DIR__ . '/lib/pagination.php';
require_once __DIR__ . '/lib/revisions.php';
require_once __DIR__ . '/lib/widgets.php';
require_once __DIR__ . '/lib/totp.php';

refreshAuthenticatedSession();
