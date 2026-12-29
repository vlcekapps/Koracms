<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once dirname(__DIR__) . '/lib/presentation.php';
require_once dirname(__DIR__) . '/lib/gallery.php';

function koraStorageDirectory(): string
{
    return TEST_RESTORE_ROOT . '/private';
}

function koraDirectoryOutsideWebRoot(string $path): bool
{
    return $path === koraStorageDirectory() && is_dir($path);
}

define('TEST_RESTORE_ROOT', sys_get_temp_dir() . '/kora-check-' . bin2hex(random_bytes(12)));
if (!mkdir(TEST_RESTORE_ROOT, 0700)) {
    throw new RuntimeException('Cannot create isolated test directory');
}
$web = TEST_RESTORE_ROOT . '/web';
$private = koraStorageDirectory();
$checks = 0;
$check = static function (bool $ok, string $label) use (&$checks): void {
    if (!$ok) {
        throw new RuntimeException($label);
    }
    ++$checks;
};

try {
    // Use real filename helpers, but keep both roots away from the installed site.
    mkdir($web . '/lib', 0700, true);
    copy(dirname(__DIR__) . '/lib/backup_files.php', $web . '/lib/backup_files.php');
    require $web . '/lib/backup_files.php';
    $db = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $db->exec('CREATE TABLE cms_media (id INTEGER PRIMARY KEY, filename TEXT, visibility TEXT, file_size INTEGER)');
    $db->exec('CREATE TABLE cms_form_submissions (id INTEGER PRIMARY KEY, data TEXT)');
    $db->exec('CREATE TABLE cms_shop_order_items (id INTEGER PRIMARY KEY, file_storage_name TEXT, file_sha256 TEXT, file_size INTEGER)');
    $db->exec('CREATE TABLE cms_downloads (id INTEGER PRIMARY KEY, filename TEXT, image_file TEXT, file_size INTEGER, checksum_sha256 TEXT)');
    $db->exec("INSERT INTO cms_downloads VALUES (1, '', '', 0, '')");
    $external = backupFileCheck($db, 'downloads', 0);
    $check($external['files'] === 0 && $external['issues'] === [] && !$external['more'], 'External-only download');
    $check(backupFileCheck($db, 'media', 0)['records'] === 0, 'Empty inventory');
    foreach ([['wrong', 0], ['media', -1]] as [$group, $cursor]) {
        try {
            backupFileCheck($db, $group, $cursor);
            throw new RuntimeException('Invalid filter accepted');
        } catch (InvalidArgumentException) {
            ++$checks;
        }
    }

    mkdir($web . '/uploads/forms', 0700, true);
    file_put_contents($web . '/uploads/forms/personal.pdf', 'abc');
    $insert = $db->prepare('INSERT INTO cms_form_submissions (data) VALUES (?)');
    $attachment = ['url' => '/uploads/forms/personal.pdf', 'original_name' => 'private-title', 'file_size' => 3];
    $insert->execute([json_encode(['name' => 'Private sender', 'files' => [$attachment]])]);
    $legacy = backupFileCheck($db, 'forms', 0);
    $check(str_contains($legacy['issues'][0], 'starém veřejném') && !is_dir($private), 'Legacy file, no storage writes');
    $check(!str_contains(strtolower(serialize($legacy)), 'private') && !str_contains(serialize($legacy), 'personal.pdf'), 'No submission details');
    mkdir($private . '/forms', 0700, true);
    file_put_contents($private . '/forms/personal.pdf', 'abc');
    $check(str_contains(backupFileCheck($db, 'forms', 0)['issues'][0], 'Kopie'), 'Leftover public copy');
    unlink($web . '/uploads/forms/personal.pdf');
    $check(backupFileCheck($db, 'forms', 0)['issues'] === [], 'Migrated attachment');
    $insert->execute(['{']);
    $insert->execute([json_encode(['large' => str_repeat('x', 262145)])]);
    $insert->execute([json_encode(['files' => array_fill(0, 51, $attachment)])]);
    $check(count(backupFileCheck($db, 'forms', 1)['issues']) === 3, 'Malformed and oversized submissions');
    $insert->execute([json_encode(['files' => [['stored_name' => 'personal.pdf', 'file_size' => -1]]])]);
    $check(count(backupFileCheck($db, 'forms', 4)['issues']) === 1, 'Invalid attachment size is not a legacy zero');

    mkdir($web . '/uploads/media', 0700);
    mkdir($private . '/media/files', 0700, true);
    file_put_contents($web . '/uploads/media/test.pdf', 'abc');
    file_put_contents($private . '/media/files/only-private.pdf', 'abc');
    $insert = $db->prepare('INSERT INTO cms_media VALUES (?, ?, ?, ?)');
    for ($i = 1; $i <= 50; ++$i) {
        $insert->execute([$i * 3, 'test.pdf', 'public', 3]);
    }
    $first = backupFileCheck($db, 'media', 0);
    $check($first['records'] === 50 && !$first['more'] && !$first['issues'], 'Exact batch boundary');
    $insert->execute([151, 'only-private.pdf', 'private', 3]);
    $insert->execute([154, 'missing.pdf', 'public', 3]);
    $insert->execute([155, 'test.pdf', 'public', 4]);
    $insert->execute([157, '../forms/personal.pdf', 'public', 3]);
    $first = backupFileCheck($db, 'media', 0);
    $second = backupFileCheck($db, 'media', $first['last']);
    $check($first['more'] && $first['last'] === 150 && $second['files'] === 4 && !$second['more'], 'Cursor across ID gaps');
    $check(count($second['issues']) === 3 && str_contains($second['issues'][0], '154') && str_contains($second['issues'][2], '157'), 'Missing, size mismatch and invalid name');
    $check(!str_contains(serialize($second), 'pdf'), 'No filenames');
    if (function_exists('symlink') && @symlink($private . '/media/files/only-private.pdf', $web . '/uploads/media/link.pdf')) {
        $insert->execute([160, 'link.pdf', 'public', 3]);
        $check(count(backupFileCheck($db, 'media', 157)['issues']) === 1, 'File symlink');
    }

    $db->exec('CREATE TABLE cms_shop_products (id INTEGER PRIMARY KEY, is_active INTEGER, file_storage_name TEXT, file_sha256 TEXT, file_size INTEGER)');
    $db->exec("INSERT INTO cms_shop_products VALUES (1, 0, '', '', 0), (2, 1, '', '', 0)");
    $products = backupFileCheck($db, 'products', 0);
    $check($products['records'] === 2 && $products['files'] === 1 && count($products['issues']) === 1
        && str_contains($products['issues'][0], 'č. 2.'), 'Only a draft product can omit an upload');

    mkdir($private . '/shop/files', 0700, true);
    $hash = hash('sha256', 'abc');
    $name = $hash . '.bin';
    $snapshot = $private . '/shop/files/' . $name;
    $db->prepare('INSERT INTO cms_shop_order_items VALUES (1, ?, ?, 3)')->execute([$name, $hash]);
    file_put_contents($snapshot, 'abc');
    $check(backupFileCheck($db, 'orders', 0)['verified'] === 1, 'Order snapshot independent of current product');
    $hashes = ['budget' => 2, 'verified' => 0];
    $check(str_contains(backupCheckFile(['', 'private/shop/files', $name, 3, $hash], $hashes), 'limit') && !$hashes['verified'], 'Batch hash budget');
    file_put_contents($snapshot, 'xyz');
    $changed = backupFileCheck($db, 'orders', 0);
    $check(!$changed['verified'] && str_contains($changed['issues'][0], 'SHA-256') && !str_contains(serialize($changed), $hash), 'Same size, different bytes');
    $check(file_get_contents($snapshot) === 'xyz' && $db->query('SELECT file_sha256 FROM cms_shop_order_items')->fetchColumn() === $hash, 'Read-only check');
    $photo = ['image_file' => 'photo.jpg'];
    $manual = ['metadata_source' => 'manual', 'file_storage_name' => $name, 'file_size' => 3, 'file_sha256' => $hash];
    $apk = ['metadata_source' => 'publisher_attestation', 'apk_storage_name' => $hash . '.apk', 'apk_size' => 3, 'apk_sha256' => $hash];
    foreach ([
        ['gallery', ['filename' => 'photo.jpg'], ['gallery/photo.jpg']],
        ['articles', $photo, ['articles/photo.jpg']],
        ['blogs', ['logo_file' => 'photo.jpg'], ['blogs/photo.jpg']],
        ['events', $photo, ['events/images/photo.jpg']],
        ['places', $photo, ['places/photo.jpg']],
        ['shows', ['cover_image' => 'photo.jpg'], ['podcasts/covers/photo.jpg']],
        ['episodes', $photo + ['audio_file' => 'episode.mp3', 'audio_file_size' => 3], ['podcasts/episode.mp3', 'podcasts/images/photo.jpg']],
        ['board', $photo + ['filename' => 'notice.pdf'], ['board/notice.pdf', 'board/images/photo.jpg']],
        ['downloads', $photo + ['filename' => 'software.zip', 'checksum_sha256' => $hash], ['downloads/software.zip', 'downloads/images/photo.jpg']],
        ['appmarket', $manual, ['private/appmarket/software/' . $name]],
        ['appmarket', $apk, ['private/appmarket/apks/' . $hash . '.apk']],
        ['products', ['is_active' => 1] + $manual, ['private/shop/files/' . $name]],
    ] as [$group, $row, $paths]) {
        $resolved = [];
        foreach (backupFileReferences($group, $row) as [, $folder, $filename]) {
            $resolved[] = $folder . '/' . $filename;
        }
        $check($resolved === $paths, 'Incorrect original location: ' . $group);
    }
    echo "Backup file checks: $checks OK\n";
} finally {
    $paths = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(TEST_RESTORE_ROOT, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($paths as $path) {
        if ($path->isLink() || !$path->isDir()) {
            unlink($path->getPathname());
        } else {
            rmdir($path->getPathname());
        }
    }
    rmdir(TEST_RESTORE_ROOT);
}
