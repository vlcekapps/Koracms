<?php

declare(strict_types=1);

// Read only known references. Never accept table names, paths or filenames from the request.
const BACKUP_FILE_GROUPS = [
    'media' => ['Knihovna médií', 'SELECT id, filename, visibility, file_size FROM cms_media'],
    'gallery' => ['Galerie', 'SELECT id, filename FROM cms_gallery_photos'],
    'articles' => ['Články', 'SELECT id, image_file FROM cms_articles'],
    'blogs' => ['Loga blogů', 'SELECT id, logo_file FROM cms_blogs'],
    'events' => ['Události', 'SELECT id, image_file FROM cms_events'],
    'places' => ['Místa', 'SELECT id, image_file FROM cms_places'],
    'shows' => ['Obaly podcastů', 'SELECT id, cover_image FROM cms_podcast_shows'],
    'episodes' => ['Epizody podcastů', 'SELECT id, audio_file, audio_file_size, image_file FROM cms_podcasts'],
    'board' => ['Vývěska', 'SELECT id, filename, file_size, image_file FROM cms_board'],
    'downloads' => ['Ke stažení', 'SELECT id, filename, file_size, checksum_sha256, image_file FROM cms_downloads'],
    'appmarket' => ['Appmarket', 'SELECT id, metadata_source, file_storage_name, file_size, file_sha256, apk_storage_name, apk_size, apk_sha256 FROM cms_appmarket_releases'],
    'products' => ['Obchod: produkty', 'SELECT id, is_active, file_storage_name, file_size, file_sha256 FROM cms_shop_products'],
    'orders' => ['Obchod: položky objednávek', 'SELECT id, file_storage_name, file_size, file_sha256 FROM cms_shop_order_items'],
    'forms' => ['Přílohy formulářů', 'SELECT id, CASE WHEN LENGTH(data) <= 262144 THEN data END AS submission FROM cms_form_submissions'],
];

const BACKUP_FILE_BATCH = 50;
const BACKUP_HASH_BUDGET = 33554432;

/**
 * @param array<string,mixed> $record
 * @return Generator<int,array{string,string,string,int,string}>
 */
function backupFileReferences(string $group, array $record): Generator
{
    if ($group === 'forms') {
        $fields = json_decode((string)($record['submission'] ?? ''), true);
        if (!is_array($fields)) {
            throw new UnexpectedValueException();
        }
        $attachments = 0;
        foreach ($fields as $field) {
            foreach (formSubmissionFileItems($field) as $item) {
                if (!array_key_exists('stored_name', $item) && !isset($item['url']) && !isset($item['original_name'])) {
                    continue;
                }
                if (++$attachments > 50) {
                    throw new UnexpectedValueException();
                }
                $name = is_string($item['stored_name'] ?? '') && is_string($item['url'] ?? '')
                    ? formSubmissionStoredFileName($item) : '';
                yield ['Příloha', 'private/forms', $name, (int)($item['file_size'] ?? 0), ''];
            }
        }
        return;
    }
    if (in_array($group, ['appmarket', 'products', 'orders'], true)) {
        if ($group === 'products' && (int)$record['is_active'] === 0 && $record['file_storage_name'] === ''
            && $record['file_sha256'] === '' && (int)$record['file_size'] === 0) {
            return;
        }
        $market = $group === 'appmarket';
        $apk = $market && $record['metadata_source'] !== 'manual';
        $name = $record[$apk ? 'apk_storage_name' : 'file_storage_name'];
        $hash = $record[$apk ? 'apk_sha256' : 'file_sha256'];
        $bytes = (int)$record[$apk ? 'apk_size' : 'file_size'];
        $folder = $market ? ($apk ? 'appmarket/apks' : 'appmarket/software') : 'shop/files';
        $extension = $apk ? '.apk' : '.bin';
        if (!is_string($hash) || preg_match('/\A[a-f0-9]{64}\z/', $hash) !== 1 || $name !== $hash . $extension || $bytes <= 0) {
            $name = '';
        }
        yield [$market ? 'Vydání' : 'Produkt', 'private/' . $folder, $name, $bytes, (string)$hash];
        return;
    }
    $filename = (string)($record['filename'] ?? '');
    $size = (int)($record['file_size'] ?? 0);
    if ($group === 'media') {
        $private = $record['visibility'] === 'private';
        $name = $private || $record['visibility'] === 'public' ? $filename : '';
        yield [$private ? 'Soukromé médium' : 'Médium', $private ? 'private/media/files' : 'media', $name, $size, ''];
    } elseif ($group === 'gallery') {
        yield ['Fotografie', 'gallery', galleryStoredFilename($filename), 0, ''];
    } elseif ($group === 'episodes' && ($record['audio_file'] ?? '') !== '') {
        yield ['Nahrávka', 'podcasts', podcastStoredAudioFilename($record['audio_file']), (int)$record['audio_file_size'], ''];
    } elseif ($group === 'board' && $filename !== '') {
        yield ['Dokument', 'board', boardStoredFilename($filename), $size, ''];
    } elseif ($group === 'downloads' && $filename !== '') {
        yield ['Soubor', 'downloads', downloadStoredFilename($filename), $size, (string)$record['checksum_sha256']];
    }

    $image = $record['image_file'] ?? $record['cover_image'] ?? $record['logo_file'] ?? '';
    if ($image !== '') {
        $folder = match ($group) {
            'shows' => 'podcasts/covers',
            'episodes' => 'podcasts/images',
            'articles', 'blogs', 'places' => $group,
            'board', 'events', 'downloads' => $group . '/images',
            default => throw new LogicException('Neznámé umístění obrázku.'),
        };
        yield ['Obrázek', $folder, presentationStoredImageFilename($image), 0, ''];
    }
}

/**
 * The storage root may be configured by the operator. Reject links below it,
 * including intermediate directories, before touching any referenced file.
 */
function backupFileCandidate(string $root, string $folder, string $name): ?string
{
    $directory = $root;
    foreach (explode('/', $folder) as $part) {
        $directory .= DIRECTORY_SEPARATOR . $part;
        if (@is_link($directory) || !@is_dir($directory)) {
            return null;
        }
    }
    $path = $directory . DIRECTORY_SEPARATOR . $name;
    $real = @realpath($path);
    return $real !== false && !@is_link($path) && dirname($real) === @realpath($directory)
        && @is_file($real) && @is_readable($real) ? $real : null;
}

/**
 * @param array{string,string,string,int,string} $file
 * @param array{budget:int,verified:int} $hashes
 */
function backupCheckFile(array $file, array &$hashes): string
{
    [, $folder, $name, $bytes, $hash] = $file;
    if ($name === '' || strlen($name) > 255 || trim($name, " .\t\r\n") !== $name
        || preg_match('/[\x00-\x1f\x7f<>:"\/\\\\|?*]/', $name)
        || preg_match('/\A(?:CON|PRN|AUX|NUL|COM[1-9]|LPT[1-9])(?:\.|\z)/i', $name)) {
        return 'Chybí platný údaj o souboru. Zkontrolujte záznam v modulu.';
    }
    $uploads = dirname(__DIR__) . '/uploads';
    $private = str_starts_with($folder, 'private/');
    $root = $private ? koraStorageDirectory() : $uploads;
    $ready = !$private || koraDirectoryOutsideWebRoot($root);
    $path = $ready && !@is_link($root) ? backupFileCandidate($root, $private ? substr($folder, 8) : $folder, $name) : null;
    $legacy = match ($folder) {
        'private/forms' => 'forms',
        'private/media/files' => 'media',
        default => null,
    };
    if ($legacy !== null && !@is_link($uploads) && backupFileCandidate($uploads, $legacy, $name) !== null) {
        return $path === null
            ? 'Soubor je jen ve starém veřejném umístění. Zkontrolujte migraci.'
            : 'Kopie je i ve veřejném umístění. Ověřte ochranu souboru.';
    }
    if (!$ready) {
        return 'Soukromé úložiště chybí nebo není mimo veřejný web.';
    }
    if ($path === null) {
        return 'Soubor chybí, není čitelný nebo odkazuje jinam.';
    }
    $size = @filesize($path);
    if (!$size || ($bytes > 0 && $bytes !== $size)) {
        return 'Soubor je prázdný, nelze přečíst jeho velikost nebo se velikost liší.';
    }
    if ($hash === '') {
        return '';
    }
    if ($size > $hashes['budget']) {
        return 'Soubor je dostupný, ale na SHA-256 nestačí limit dávky. Ověřte součet samostatně.';
    }
    $hashes['budget'] -= $size;
    $actual = @hash_file('sha256', $path);
    if ($actual === false || !hash_equals(strtolower($hash), $actual)) {
        return 'Kontrolní součet SHA-256 se neshoduje nebo jej nelze přečíst.';
    }
    $hashes['verified']++;
    return '';
}

/**
 * @return array{records:int,files:int,verified:int,issues:list<string>,last:int,more:bool}
 */
function backupFileCheck(PDO $pdo, string $group, int $after): array
{
    if (!isset(BACKUP_FILE_GROUPS[$group]) || $after < 0) {
        throw new InvalidArgumentException('Neplatná oblast nebo pozice.');
    }
    $query = $pdo->prepare(BACKUP_FILE_GROUPS[$group][1] . ' WHERE id > ? ORDER BY id LIMIT ' . (BACKUP_FILE_BATCH + 1));
    $query->execute([$after]);
    $hashes = ['budget' => BACKUP_HASH_BUDGET, 'verified' => 0];
    $files = 0;
    $records = 0;
    $last = $after;
    $issues = [];
    // The 51st row is a lookahead, not part of this batch.
    while (($row = $query->fetch(PDO::FETCH_ASSOC)) !== false && $records < BACKUP_FILE_BATCH) {
        $records++;
        $last = (int)$row['id'];
        $reasons = [];
        try {
            foreach (backupFileReferences($group, $row) as $reference) {
                $files++;
                $reason = backupCheckFile($reference, $hashes);
                if ($reason !== '') {
                    $reasons[$reference[0] . ': ' . $reason] = true;
                }
            }
        } catch (UnexpectedValueException) {
            $reasons['Odpověď je příliš velká nebo má neplatný formát. Ověřte přílohy ručně.'] = true;
        }
        foreach (array_keys($reasons) as $reason) {
            $issues[] = 'Záznam č. ' . $last . '. ' . $reason;
        }
    }
    return ['records' => $records, 'files' => $files, 'verified' => $hashes['verified'],
        'issues' => $issues, 'last' => $last, 'more' => $row !== false];
}
