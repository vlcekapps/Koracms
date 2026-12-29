<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}

function packageCheck(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function getSetting(string $key, string $default = ''): string
{
    return $key === 'theme_settings_sample' ? '{"accent":"#123456"}' : $default;
}

/**
 * CLI nemá HTTP upload. Nahrazujeme jen společnou inspekci, nikoli čtečku ZIPu.
 * @param array<string,mixed> $file
 * @param array<string,mixed> $options
 * @return array{ok:true,tmp_path:string}|array{ok:false,error:string}
 */
function koraInspectUploadedFile(array $file, array $options = []): array
{
    packageCheck(($options['max_bytes'] ?? 0) === 6 * 1024 * 1024, 'Chybí limit pro inspekci uploadu.');
    packageCheck(!isset($options['require_uploaded_file']), 'Import má ponechat kontrolu HTTP uploadu.');
    if (trim($file['name']) === '') {
        return ['ok' => false, 'error' => $options['no_file_error']];
    }
    return ['ok' => true, 'tmp_path' => $file['tmp_name']];
}

/** @return array{name:string,error:int,tmp_name:string,size:int} */
function packageUpload(string $path): array
{
    clearstatcache(true, $path);
    return ['name' => 'sample.zip', 'error' => UPLOAD_ERR_OK, 'tmp_name' => $path, 'size' => (int)filesize($path)];
}

/**
 * Nezávislá předloha ZIPu s deflate a datovým popisem za souborem.
 * @param list<array{string,string}> $entries
 */
function packageFixture(array $entries): string
{
    $local = $central = '';
    foreach ($entries as [$name, $content]) {
        $compressed = gzdeflate($content);
        if ($compressed === false) {
            throw new RuntimeException('Nepodařilo se vytvořit předlohu ZIPu.');
        }
        $header = pack('vvvvv', 20, 8, 8, 0, 0);
        $sizes = pack('VVV', crc32($content), strlen($compressed), strlen($content));
        $central .= "PK\x01\x02" . pack('v', 20) . $header . $sizes
            . pack('vvvvvVV', strlen($name), 0, 0, 0, 0, 0, strlen($local)) . $name;
        $local .= "PK\x03\x04" . $header . str_repeat("\0", 12) . pack('vv', strlen($name), 0)
            . $name . $compressed . "PK\x07\x08" . $sizes;
    }
    return $local . $central . "PK\x05\x06" . pack('vvvvVVv', 0, 0, count($entries), count($entries), strlen($central), strlen($local), 0);
}

function packageReject(string $path, string $bytes, string $label): void
{
    packageCheck(file_put_contents($path, $bytes) === strlen($bytes), 'Zápis předlohy: ' . $label);
    $read = themeReadZipArchive($path);
    packageCheck(!$read['ok'] && $read['errors'] !== [] && $read['files'] === [], $label);
}

set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
    if (($severity & error_reporting()) === 0) {
        return false;
    }
    throw new ErrorException($message, 0, $severity, $file, $line);
});

$root = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'kora-theme-test-' . bin2hex(random_bytes(8));
packageCheck(mkdir($root, 0700), 'Nelze vytvořit dočasný adresář.');
$exportPath = null;
try {
    // themeBasePath() vychází z __DIR__, proto se test nikdy nedotkne instalovaných šablon.
    mkdir($root . '/lib');
    copy(dirname(__DIR__) . '/lib/theme.php', $root . '/lib/theme.php');
    require $root . '/lib/theme.php';
    mkdir($root . '/themes/default', 0700, true);
    $base = ['settings' => ['accent' => ['type' => 'color', 'css_var' => 'accent', 'default' => '#000000']]];
    file_put_contents($root . '/themes/default/theme.json', json_encode($base, JSON_THROW_ON_ERROR));

    $zip = $root . '/sample.zip';
    $manifest = [
        'key' => 'sample',
        'name' => 'Ukázka',
        'version' => '1.2.0',
        'author' => 'Kora',
        'package' => ['type' => 'kora-theme', 'mode' => 'portable-static', 'schema' => 1, 'base_theme' => 'default'],
        'settings_defaults' => ['accent' => '#225577'],
    ];
    $json = json_encode($manifest, JSON_THROW_ON_ERROR);
    $css = 'body { color: #225577; }';
    $entries = [['sample/', ''], ['sample/assets/', ''], ['sample/theme.json', $json], ['sample/assets/public.css', $css]];
    $fixture = packageFixture($entries);
    file_put_contents($zip, 'old');
    packageCheck(themePortableReadFile($zip, 3) === 'old', 'Čtení původního souboru.');
    file_put_contents($zip, $fixture);
    packageCheck(themePortableReadFile($zip, 3) === null, 'Přepsaný soubor nad limitem.');
    packageCheck(themePortableReadFile($zip, strlen($fixture)) === $fixture, 'Čtení nové velikosti na stejné cestě.');
    $upload = packageUpload($zip);
    $missing = themeImportPortablePackageUpload(['name' => ''] + $upload);
    packageCheck(!$missing['ok'] && $missing['errors'] === [themeUploadErrorMessage(UPLOAD_ERR_NO_FILE)], 'Chyba inspekce uploadu.');
    foreach (['name', 'tmp_name', 'size', 'error', 'type', 'full_path'] as $field) {
        packageCheck(!themeImportPortablePackageUpload([$field => []] + $upload)['ok'], 'Neplatný upload: ' . $field);
    }
    foreach ([null, 'sample', [], ['size' => 12] + $upload, ['error' => UPLOAD_ERR_PARTIAL] + $upload] as $invalid) {
        packageCheck(!themeImportPortablePackageUpload($invalid)['ok'], 'Chybné údaje uploadu.');
    }
    foreach (['name', 'author', 'version', 'description', 'key', 'package'] as $field) {
        packageCheck(!themeValidatePortablePackageManifest([$field => []] + $manifest, 'sample')['valid'], 'Chybné pole: ' . $field);
    }
    foreach ([
        ['preview' => 'text'], ['preview' => ['summary' => []]], ['preview' => ['colors' => 'red']],
        ['settings_defaults' => ['accent' => []]], ['settings_defaults' => 'text'],
        ['package' => ['schema' => [1]] + $manifest['package']],
        ['package' => ['base_theme' => 'other'] + $manifest['package']],
    ] as $invalid) {
        packageCheck(!themeValidatePortablePackageManifest($invalid + $manifest, 'sample')['valid'], 'Chybná struktura manifestu.');
    }

    $import = themeImportPortablePackageUpload($upload);
    packageCheck($import['ok'] && $import['theme_key'] === 'sample', 'Import: ' . implode(' ', $import['errors']));
    $sample = themeDirectoryPath('sample');
    packageCheck(file_get_contents($sample . '/assets/public.css') === $css, 'Obsah po importu.');
    packageCheck(!themeImportPortablePackageUpload($upload)['ok'], 'Opakovaný import nesmí přepsat šablonu.');
    packageCheck(glob($root . '/themes/__import_*') === [], 'Po importu zůstala pracovní složka.');
    $export = themeBuildPortablePackage('sample');
    $exportPath = $export['path'] ?? null;
    if (!$export['ok'] || $exportPath === null) {
        throw new RuntimeException('Export: ' . implode(' ', $export['errors']));
    }
    $read = themeReadZipArchive($exportPath);
    packageCheck($read['ok'] && count($read['files']) === 2 && $read['files']['sample/assets/public.css'] === $css, 'ZIP po exportu.');
    $saved = json_decode($read['files']['sample/theme.json'], true, 512, JSON_THROW_ON_ERROR);
    packageCheck($saved['settings_defaults']['accent'] === '#123456' && $saved['name'] === 'Ukázka', 'Uložené nastavení a UTF-8.');

    $central = (int)strpos($fixture, "PK\x01\x02");
    packageReject($zip, substr($fixture, 0, -3), 'Neúplný konec.');
    packageReject($zip, substr_replace($fixture, pack('V', $central - 10), -6, 4), 'Neshoda délky adresáře.');
    packageReject($zip, substr_replace($fixture, pack('V', $central - 4), $central + 42, 4), 'Neúplná lokální hlavička.');
    packageReject($zip, substr_replace($fixture, 'X', 30, 1), 'Neshoda názvu.');
    packageReject($zip, substr_replace($fixture, "\0", 8, 1), 'Neshoda metody.');
    packageReject($zip, substr_replace($fixture, pack('V', 123), 14, 4), 'Neshoda CRC.');
    packageReject($zip, packageFixture([...$entries, $entries[2]]), 'Duplicitní název.');
    packageReject($zip, packageFixture([...$entries, ['sample\assets\PUBLIC.css', '']]), 'Kolize cest.');
    packageReject($zip, packageFixture([['sample/', 'obsah']]), 'Neprázdný záznam složky.');

    $mib = 1024 * 1024;
    $two = str_repeat('a', 2 * $mib);
    $one = str_repeat('b', $mib);
    $boundary = [['a', $two], ['b', $two], ['c', $one]];
    file_put_contents($zip, packageFixture($boundary));
    $boundaryRead = themeReadZipArchive($zip);
    packageCheck($boundaryRead['ok'], 'Přesně 2 MiB na soubor a celkem 5 MiB: ' . implode(' ', $boundaryRead['errors']));
    packageReject($zip, packageFixture([...$boundary, ['d', 'x']]), 'Celkem více než 5 MiB.');
    packageReject($zip, packageFixture([['a', $two . 'x']]), 'Soubor větší než 2 MiB.');
    packageReject($zip, str_repeat('0', 6 * $mib + 1), 'ZIP větší než 6 MiB.');
    $tooLarge = themeImportPortablePackageUpload(packageUpload($zip));
    packageCheck(!$tooLarge['ok'] && str_contains($tooLarge['errors'][0], '6 MiB'), 'Hláška o limitu ZIPu.');
    $many = [];
    for ($i = 0; $i < 48; $i++) {
        $many[] = ['sample/d' . $i . '/', ''];
        $many[] = ['sample/f' . $i . '.css', ''];
    }
    file_put_contents($zip, packageFixture($many));
    packageCheck(count(themeReadZipArchive($zip)['files']) === 48, 'Oddělené limity složek a souborů.');
    array_pop($many);
    array_pop($many);
    packageReject($zip, packageFixture([...$many, ['x/', ''], ['y/', '']]), '49 složek.');
    packageReject($zip, packageFixture([...$many, ['x', ''], ['y', '']]), '49 souborů.');

    file_put_contents($sample . '/assets/large.png', $two . 'x');
    packageCheck(!themeBuildPortablePackage('sample')['ok'], 'Export velkého souboru.');
    unlink($sample . '/assets/large.png');
    if (function_exists('symlink') && @symlink($zip, $sample . '/assets/link.png')) {
        packageCheck(!themeBuildPortablePackage('sample')['ok'], 'Odkaz místo assetu.');
        unlink($sample . '/assets/link.png');
    }
    for ($i = 0; $i < 47; $i++) {
        touch($sample . '/assets/f' . $i . '.css');
    }
    packageCheck(!themeBuildPortablePackage('sample')['ok'], 'Export více než 48 souborů.');
    packageCheck(!themeCreateZipArchive($zip, ['a' => $two . 'x']), 'Zápis nadlimitního souboru.');
    echo "OK: přenos ZIP šablon, validace, limity a izolovaný import i export.\n";
} finally {
    if ($exportPath !== null && is_file($exportPath)) {
        unlink($exportPath);
    }
    if (function_exists('themeDeleteDirectory')) {
        themeDeleteDirectory($root);
    }
    restore_error_handler();
}
