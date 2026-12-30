<?php

declare(strict_types=1);

/**
 * @param array{cookie:string,csrf:string} $adminSession
 * @return list<string>
 */
function rc2RecipeIntegrityHttpChecks(PDO $pdo, string $baseUrl, array $adminSession): array
{
    $prefix = 'rc2-recipe-' . bin2hex(random_bytes(8));
    $trigger = str_replace('-', '_', $prefix);
    $triggerCreated = false;
    $categoryId = $recipeId = $otherRecipeId = 0;
    $oldModule = getSetting('module_recipes', '0');
    $issues = [];
    $post = static function (string $endpoint, array $fields) use ($baseUrl, $adminSession): array {
        return postUrl($baseUrl . BASE_URL . '/admin/' . $endpoint, ['csrf_token' => $adminSession['csrf']] + $fields, $adminSession['cookie'], 0);
    };
    $snapshot = static function () use ($pdo, &$recipeId): array {
        $result = [];
        foreach (['cms_recipes' => 'id', 'cms_recipe_ingredient_groups' => 'recipe_id', 'cms_recipe_ingredients' => 'recipe_id',
            'cms_recipe_steps' => 'recipe_id', 'cms_recipe_structure_snapshots' => 'recipe_id'] as $table => $column) {
            $stmt = $pdo->prepare("SELECT * FROM {$table} WHERE {$column} = ? ORDER BY id");
            $stmt->execute([$recipeId]);
            $result[$table] = $stmt->fetchAll();
        }
        $stmt = $pdo->prepare("SELECT * FROM cms_revisions WHERE entity_type = 'recipe' AND entity_id = ? ORDER BY id");
        $stmt->execute([$recipeId]);
        $result['cms_revisions'] = $stmt->fetchAll();
        return $result;
    };
    $checkAria = static function (string $html) use (&$issues): void {
        $doc = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="UTF-8">' . $html);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $xpath = new DOMXPath($doc);
        foreach ($xpath->query('//*[@aria-describedby or @aria-labelledby]') as $element) {
            foreach (['aria-describedby', 'aria-labelledby'] as $attribute) {
                foreach (preg_split('/\s+/', trim($element->getAttribute($attribute))) as $id) {
                    if ($id !== '' && $xpath->query('//*[@id="' . $id . '"]')->length !== 1) {
                        $issues[] = 'Recipe error form has a missing or duplicate ARIA target ' . $id;
                    }
                }
            }
        }
    };
    try {
        saveSetting('module_recipes', '1');
        $pdo->prepare('INSERT INTO cms_recipe_categories (name,slug) VALUES (?,?)')->execute([$prefix, $prefix]);
        $categoryId = (int)$pdo->lastInsertId();
        $pdo->prepare("INSERT INTO cms_recipes (category_id,title,slug,summary,status) VALUES (?,?,?,?,'draft')")
            ->execute([$categoryId, $prefix, $prefix, 'Fixture summary']);
        $recipeId = (int)$pdo->lastInsertId();
        $pdo->prepare("INSERT INTO cms_recipes (category_id,title,slug,summary,status) VALUES (?,?,?,?,'draft')")
            ->execute([$categoryId, $prefix . ' other', $prefix . '-other', 'Other recipe summary']);
        $otherRecipeId = (int)$pdo->lastInsertId();
        $pdo->prepare('INSERT INTO cms_recipe_ingredient_groups (recipe_id,title) VALUES (?,?)')->execute([$recipeId, 'Fixture group']);
        $groupId = (int)$pdo->lastInsertId();
        $pdo->prepare('INSERT INTO cms_recipe_ingredients (recipe_id,group_id,name) VALUES (?,?,?)')->execute([$recipeId, $groupId, 'Fixture ingredient']);
        $pdo->prepare('INSERT INTO cms_recipe_steps (recipe_id,instruction) VALUES (?,?)')->execute([$recipeId, 'Fixture instruction']);
        $before = $snapshot();
        foreach ([['action' => 'purge', 'confirm_action' => '1'], ['action' => 'delete']] as $action) {
            $response = $post('recipe_action.php', ['id' => $recipeId] + $action);
            if (httpIntegrationStatusCode($response) !== 302 || $snapshot() !== $before) {
                $issues[] = 'Active purge or unconfirmed deletion changed recipe data';
            }
        }
        // Fail the actual update after the structural snapshot has been inserted.
        $pdo->exec("CREATE TRIGGER {$trigger} BEFORE UPDATE ON cms_recipe_ingredient_groups FOR EACH ROW
            BEGIN IF OLD.recipe_id = {$recipeId} THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='RC2 recipe fixture rollback'; END IF; END");
        $triggerCreated = true;
        $response = $post('recipe_content.php?id=' . $recipeId, ['recipe_id' => $recipeId, 'action' => 'save_group', 'group_id' => $groupId, 'group_title' => $prefix . ' changed']);
        if (httpIntegrationStatusCode($response) !== 200 || $snapshot() !== $before
            || !str_contains($response['body'], 'Změnu obsahu se nepodařilo uložit.')
            || !str_contains($response['body'], 'role="alert"')
            || !str_contains($response['body'], $prefix . ' changed')) {
            $issues[] = 'Structure failure did not roll back backup, explain error or retain group input';
        }
        $checkAria($response['body']);
        $pdo->exec("DROP TRIGGER {$trigger}");
        $triggerCreated = false;
        $pdo->exec("CREATE TRIGGER {$trigger} BEFORE INSERT ON cms_revisions FOR EACH ROW
            BEGIN IF NEW.entity_type = 'recipe' AND NEW.entity_id = {$recipeId} AND NEW.field_name = 'summary' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='RC2 recipe revision rollback'; END IF; END");
        $triggerCreated = true;
        $fields = ['id' => $recipeId, 'category_id' => $categoryId, 'title' => $prefix . ' edited', 'slug' => $prefix,
            'summary' => $prefix . ' retained summary', 'notes' => $prefix . ' retained notes', 'status' => 'published'];
        $response = $post('recipe_save.php', $fields);
        $otherForm = fetchUrl($baseUrl . BASE_URL . '/admin/recipe_form.php?id=' . $otherRecipeId, $adminSession['cookie'], 0);
        if (httpIntegrationStatusCode($otherForm) !== 200 || str_contains($otherForm['body'], $fields['summary'])
            || !str_contains($otherForm['body'], 'Other recipe summary')) {
            $issues[] = 'Failed save flash overwrote another recipe editor';
        }
        $form = fetchUrl($baseUrl . BASE_URL . '/admin/recipe_form.php?id=' . $recipeId, $adminSession['cookie'], 0);
        if (httpIntegrationStatusCode($response) !== 302 || $snapshot() !== $before || httpIntegrationStatusCode($form) !== 200
            || !str_contains($form['body'], 'Zadané údaje zůstaly zachované')
            || !str_contains($form['body'], $fields['summary']) || !str_contains($form['body'], $fields['notes'])
            || !httpIntegrationFieldHasAriaInvalid($form['body'], 'status')) {
            $issues[] = 'Save failure did not roll back recipe, retain input or mark accessible error';
        }
        $checkAria($form['body']);
        $pdo->exec("DROP TRIGGER {$trigger}");
        $triggerCreated = false;
        $response = $post('recipe_save.php', $fields);
        if (httpIntegrationStatusCode($response) !== 302 || !recipeHasPublishableStructure($pdo, $recipeId)) {
            $issues[] = 'Regular complete recipe save failed';
        }
        $response = $post('recipe_action.php', ['id' => $recipeId, 'action' => 'delete', 'confirm_action' => '1']);
        $response = $post('recipe_action.php', ['id' => $recipeId, 'action' => 'restore']);
        $restored = $snapshot();
        $response = $post('recipe_action.php', ['id' => $recipeId, 'action' => 'purge', 'confirm_action' => '1']);
        if (httpIntegrationStatusCode($response) !== 302 || $snapshot() !== $restored
            || $restored['cms_recipes'][0]['deleted_at'] !== null || $restored['cms_recipes'][0]['status'] !== 'draft') {
            $issues[] = 'Restored recipe was purged or did not remain draft';
        }
    } finally {
        if ($triggerCreated) {
            $pdo->exec("DROP TRIGGER {$trigger}");
        }
        if ($recipeId > 0) {
            $owner = $pdo->prepare('SELECT slug FROM cms_recipes WHERE id = ?');
            $owner->execute([$recipeId]);
            if ($owner->fetchColumn() !== $prefix) {
                throw new RuntimeException('Recipe HTTP cleanup refused a foreign fixture');
            }
            foreach (['cms_recipe_structure_snapshots', 'cms_recipe_steps', 'cms_recipe_ingredients', 'cms_recipe_ingredient_groups'] as $table) {
                $pdo->prepare('DELETE FROM ' . $table . ' WHERE recipe_id = ?')->execute([$recipeId]);
            }
            $pdo->prepare("DELETE FROM cms_revisions WHERE entity_type = 'recipe' AND entity_id = ?")->execute([$recipeId]);
            $pdo->prepare("DELETE FROM cms_content_locks WHERE entity_type = 'recipe' AND entity_id = ?")->execute([$recipeId]);
            deleteRedirectsTargetingPath($pdo, recipePublicPath($prefix));
            $pdo->prepare('DELETE FROM cms_recipes WHERE id = ? AND slug = ?')->execute([$recipeId, $prefix]);
        }
        if ($categoryId > 0) {
            if ($otherRecipeId > 0) {
                $pdo->prepare("DELETE FROM cms_content_locks WHERE entity_type = 'recipe' AND entity_id = ?")->execute([$otherRecipeId]);
                $pdo->prepare('DELETE FROM cms_recipes WHERE id = ? AND slug = ?')->execute([$otherRecipeId, $prefix . '-other']);
            }
            $pdo->prepare('DELETE FROM cms_recipe_categories WHERE id = ? AND slug = ?')->execute([$categoryId, $prefix]);
        }
        saveSetting('module_recipes', $oldModule);
    }
    return $issues;
}

/** @return array<string,string> */
function rc2GalleryZipContents(string $bytes): array
{
    $eocd = strrpos($bytes, "PK\x05\x06");
    if ($eocd === false || strlen($bytes) < $eocd + 22) {
        throw new RuntimeException('Gallery fixture response is not a complete ZIP');
    }
    $count = unpack('v', substr($bytes, $eocd + 10, 2))[1];
    $offset = unpack('V', substr($bytes, $eocd + 16, 4))[1];
    $contents = [];
    for ($index = 0; $index < $count; $index++) {
        if (substr($bytes, $offset, 4) !== "PK\x01\x02" || strlen($bytes) < $offset + 46) {
            throw new RuntimeException('Gallery fixture ZIP central directory is invalid');
        }
        $method = unpack('v', substr($bytes, $offset + 10, 2))[1];
        $compressedSize = unpack('V', substr($bytes, $offset + 20, 4))[1];
        $lengths = unpack('vname/vextra/vcomment', substr($bytes, $offset + 28, 6));
        $localOffset = unpack('V', substr($bytes, $offset + 42, 4))[1];
        $name = substr($bytes, $offset + 46, $lengths['name']);
        if (substr($bytes, $localOffset, 4) !== "PK\x03\x04") {
            throw new RuntimeException('Gallery fixture ZIP local entry is invalid');
        }
        $localLengths = unpack('vname/vextra', substr($bytes, $localOffset + 26, 4));
        $data = substr($bytes, $localOffset + 30 + $localLengths['name'] + $localLengths['extra'], $compressedSize);
        if ($method === 8) {
            $data = gzinflate($data);
        } elseif ($method !== 0) {
            throw new RuntimeException('Gallery fixture ZIP uses an unexpected compression method');
        }
        if (!is_string($data) || isset($contents[$name])) {
            throw new RuntimeException('Gallery fixture ZIP has invalid or duplicate entries');
        }
        $contents[$name] = $data;
        $offset += 46 + $lengths['name'] + $lengths['extra'] + $lengths['comment'];
    }
    return $contents;
}

/**
 * @param array{cookie:string,csrf:string} $adminSession
 * @return list<string>
 */
function rcAppmarketTransferChecks(PDO $pdo, string $baseUrl, array $adminSession): array
{
    $prefix = 'rc-app-' . bin2hex(random_bytes(6));
    $package = 'test.rc.' . str_replace('-', '', $prefix);
    $local = $prefix . '-local';
    $first = $prefix . '-first';
    $second = $prefix . '-second';
    $fingerprint = str_repeat('1', 64);
    $temporaryFiles = [];
    $issues = [];
    $apps = $pdo->prepare('SELECT id, slug, name, status FROM cms_appmarket_apps WHERE slug IN (?,?,?) ORDER BY slug');
    $slugs = [$local, $first, $second];
    try {
        $pdo->prepare("INSERT INTO cms_appmarket_apps (name,slug,package_id,status) VALUES (?,?,?,'published')")
            ->execute(['Původní aplikace', $local, $package]);
        $cert = ['fingerprint_sha256' => $fingerprint, 'is_active' => 1];
        $release = ['version_name' => '1.0', 'status' => 'published', 'file_storage_name' => 'local.zip',
            'certificate_id' => 5, 'certificate_fingerprint_sha256' => $fingerprint];
        $path = httpIntegrationCreateTempFile('rc-app-', (string)json_encode([
            'site' => 'cms',
            'appmarket_apps' => [
                ['id' => 1, 'name' => 'Kolize balíčku', 'package_id' => $package, 'slug' => $local],
                ['id' => 2, 'name' => 'První', 'slug' => $first, 'package_id' => $package . '.a'],
                ['id' => 3, 'name' => 'Druhá', 'slug' => $second],
                ['id' => 4, 'name' => 'Kolize adresy', 'slug' => $second],
            ],
            'appmarket_certificates' => [
                ['id' => 5, 'app_id' => 2] + $cert,
                ['id' => 6, 'app_id' => 1] + $cert,
            ],
            'appmarket_releases' => [
                ['id' => 1, 'app_id' => 1, 'version_code' => 10] + $release,
                ['id' => 2, 'app_id' => '2', 'version_code' => 20] + $release,
                ['id' => 3, 'app_id' => 3, 'version_code' => 30] + $release,
                ['id' => 4, 'app_id' => 4, 'version_code' => 40] + $release,
                ['id' => 5, 'app_id' => '2x', 'version_code' => 50] + $release,
                ['id' => 6, 'app_id' => 2, 'version_code' => 60, 'certificate_fingerprint_sha256' => str_repeat('2', 64)] + $release,
            ],
        ], JSON_THROW_ON_ERROR), $temporaryFiles);
        foreach ([6, 12] as $expectedSkipped) {
            $response = postMultipartUrl($baseUrl . BASE_URL . '/admin/import.php', [
                'csrf_token' => $adminSession['csrf'], 'confirm_json_import' => '1',
            ], ['import_file' => ['path' => $path, 'filename' => 'catalog.json', 'type' => 'application/json']], $adminSession['cookie'], 0);
            if (httpIntegrationStatusCode($response) !== 200
                || !str_contains($response['body'], 'kolizi nebo neúplným údajům: ' . $expectedSkipped . '.')
                || ($expectedSkipped === 6 && !str_contains($response['body'], 'certifikát vlastní aplikace: 2.'))) {
                $issues[] = 'Appmarket import summary omitted skipped rows or certificate mismatches: ' . $expectedSkipped;
            }
        }
        $apps->execute($slugs);
        $catalog = array_column($apps->fetchAll(PDO::FETCH_ASSOC), null, 'slug');
        if (($catalog[$local]['name'] ?? '') !== 'Původní aplikace' || $catalog[$local]['status'] !== 'published'
            || ($catalog[$first]['status'] ?? '') !== 'draft' || ($catalog[$second]['status'] ?? '') !== 'draft') {
            $issues[] = 'Appmarket import changed a local app or lost a draft';
        }
        $certs = $pdo->prepare('SELECT c.id, c.is_active, a.slug FROM cms_appmarket_certificates c
            JOIN cms_appmarket_apps a ON a.id=c.app_id WHERE a.slug IN (?,?,?)');
        $certs->execute($slugs);
        $rows = $certs->fetchAll(PDO::FETCH_ASSOC);
        $versions = $pdo->prepare('SELECT a.slug, r.version_code, r.certificate_id, r.status, r.file_storage_name
            FROM cms_appmarket_releases r JOIN cms_appmarket_apps a ON a.id=r.app_id
            WHERE a.slug IN (?,?,?) ORDER BY r.version_code');
        $versions->execute($slugs);
        $drafts = $versions->fetchAll(PDO::FETCH_ASSOC);
        if (count($rows) !== 1 || $rows[0]['slug'] !== $first || $rows[0]['is_active']
            || array_map('intval', array_column($drafts, 'version_code')) !== [20, 30, 60]
            || array_column($drafts, 'slug') !== [$first, $second, $first]
            || (int)$drafts[0]['certificate_id'] !== (int)$rows[0]['id']
            || $drafts[1]['certificate_id'] !== null || $drafts[2]['certificate_id'] !== null
            || array_column($drafts, 'status') !== ['draft', 'draft', 'draft']
            || array_column($drafts, 'file_storage_name') !== ['', '', '']) {
            $issues[] = 'Appmarket import crossed app boundaries, activated data or attached an unrelated certificate';
        }
    } finally {
        $apps->execute($slugs);
        foreach ($apps->fetchAll(PDO::FETCH_ASSOC) as $app) {
            $pdo->prepare('DELETE FROM cms_appmarket_releases WHERE app_id=?')->execute([$app['id']]);
            $pdo->prepare('DELETE FROM cms_appmarket_certificates WHERE app_id=?')->execute([$app['id']]);
            $pdo->prepare('DELETE FROM cms_appmarket_apps WHERE id=? AND slug=?')->execute([$app['id'], $app['slug']]);
        }
        foreach ($temporaryFiles as $path) {
            unlink($path);
        }
    }
    return $issues;
}

/**
 * @param array{cookie:string,csrf:string} $adminSession
 * @return list<string>
 */
function rc2GalleryFileHttpChecks(PDO $pdo, string $baseUrl, array $adminSession): array
{
    $prefix = 'rc2-gallery-' . bin2hex(random_bytes(8));
    $issues = [];
    $albumId = 0;
    $childId = 0;
    $photos = [];
    $temporaryFiles = [];
    $oldModule = getSetting('module_gallery', '0');
    $uploads = dirname(__DIR__) . '/uploads/';
    $gallery = $uploads . 'gallery/';
    $filename = $prefix . '.png';
    $outsideName = $prefix . '-outside.png';
    $sentinel = $prefix . '-OUTSIDE-GALLERY-SENTINEL';
    $outsidePath = $uploads . $outsideName;
    $imageBytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+j1ioAAAAASUVORK5CYII=', true);
    $insertPhoto = static function (string $storedName, string $suffix) use ($pdo, $prefix, &$photos, &$albumId): int {
        $slug = $prefix . '-' . $suffix;
        $pdo->prepare("INSERT INTO cms_gallery_photos (album_id,filename,title,slug,status,is_published) VALUES (?,?,?,?,'published',1)")
            ->execute([$albumId, $storedName, $prefix, $slug]);
        $id = (int)$pdo->lastInsertId();
        $photos[$slug] = $id;
        return $id;
    };
    try {
        saveSetting('module_gallery', '1');
        clearSettingsCache();
        if (!is_string($imageBytes) || !koraEnsureDirectory($gallery)
            || file_exists($outsidePath) || file_exists($gallery . $filename)) {
            throw new RuntimeException('Gallery fixture paths are not available');
        }
        if (file_put_contents($outsidePath, $sentinel) !== strlen($sentinel)
            || file_put_contents($gallery . $filename, $imageBytes) !== strlen($imageBytes)) {
            throw new RuntimeException('Cannot write Gallery fixture bytes');
        }
        $pdo->prepare("INSERT INTO cms_gallery_albums (name,slug,status,is_published) VALUES ('..',?,'published',1)")->execute([$prefix]);
        $albumId = (int)$pdo->lastInsertId();
        $pdo->prepare("INSERT INTO cms_gallery_albums (name,slug,parent_id,status,is_published) VALUES ('C:\\\\child',?,?,'published',1)")
            ->execute([$prefix . '-child', $albumId]);
        $childId = (int)$pdo->lastInsertId();
        $safeId = $insertPhoto($filename, 'safe');
        $badId = $insertPhoto('../' . $outsideName, 'legacy-unsafe');
        $badAlbumId = $insertPhoto('../' . $outsideName, 'legacy-unsafe-album');
        foreach (['GET', 'HEAD'] as $method) {
            foreach (['full', 'thumb'] as $size) {
                $response = requestRawUrl($method, $baseUrl . BASE_URL . '/gallery/image.php?id=' . $badId . '&size=' . $size, '', 'text/plain', '', 0);
                if (httpIntegrationStatusCode($response) !== 404 || str_contains($response['body'], $sentinel)
                    || !httpIntegrationHeaderContains($response, 'Cache-Control', 'no-store')) {
                    $issues[] = 'Gallery unsafe legacy file reference is readable: ' . $method . '/' . $size;
                }
            }
        }
        $safeResponse = fetchUrl($baseUrl . BASE_URL . '/gallery/image.php?id=' . $safeId, '', 0);
        $thumbResponse = fetchUrl($baseUrl . BASE_URL . '/gallery/image.php?id=' . $safeId . '&size=thumb', '', 0);
        if (httpIntegrationStatusCode($safeResponse) !== 200 || $safeResponse['body'] !== $imageBytes
            || !httpIntegrationHeaderContains($safeResponse, 'Cache-Control', 'max-age=0')
            || httpIntegrationStatusCode($thumbResponse) !== 200 || $thumbResponse['body'] !== $imageBytes) {
            $issues[] = 'Gallery valid image or safe missing-thumbnail fallback is broken';
        }
        $importAlbumId = (int)$pdo->query('SELECT MAX(id) FROM cms_gallery_albums')->fetchColumn() + 1;
        $importPhotoId = (int)$pdo->query('SELECT MAX(id) FROM cms_gallery_photos')->fetchColumn() + 1;
        $importFilename = $prefix . '-new.jpg';
        $importRows = [];
        foreach (['valid' => $importFilename, 'invalid' => '../' . $outsideName, 'windows' => '..\\' . $outsideName,
            'collision' => $filename, 'foreign' => $prefix . '-other.jpg'] as $suffix => $storedName) {
            $importRows[] = ['id' => $importPhotoId + count($importRows), 'album_id' => $suffix === 'foreign' ? $albumId : $importAlbumId,
                'filename' => $storedName, 'title' => $prefix, 'slug' => $prefix . '-import-' . $suffix, 'sort_order' => 1];
        }
        $importPath = httpIntegrationCreateTempFile('rc2-gallery-', (string)json_encode([
            'site' => 'cms',
            'gallery_albums' => [
                ['id' => $albumId, 'name' => 'Kolize', 'slug' => $prefix . '-conflict'],
                ['id' => $importAlbumId, 'name' => 'Starší album', 'slug' => $prefix . '-new', 'cover_photo_id' => $safeId],
            ],
            'gallery_photos' => $importRows,
        ], JSON_UNESCAPED_UNICODE), $temporaryFiles);
        $response = postMultipartUrl($baseUrl . BASE_URL . '/admin/import.php', [
            'csrf_token' => $adminSession['csrf'], 'confirm_json_import' => '1',
        ], ['import_file' => ['path' => $importPath, 'filename' => 'cms-gallery.json', 'type' => 'application/json']], $adminSession['cookie'], 0);
        if (httpIntegrationStatusCode($response) !== 200
            || !str_contains($response['body'], 'Přeskočené fotografie s neplatným názvem souboru: 2.')
            || !str_contains($response['body'], 'skryté ke kontrole: 2.')) {
            $issues[] = 'Gallery import does not report rejected filenames or legacy visibility';
        }
        $stmt = $pdo->prepare("SELECT p.filename,p.album_id,p.is_published,a.cover_photo_id,a.is_published AS album_visible
            FROM cms_gallery_photos p JOIN cms_gallery_albums a ON a.id = p.album_id WHERE p.slug LIKE ?");
        $stmt->execute([$prefix . '-import-%']);
        $imported = $stmt->fetchAll(PDO::FETCH_ASSOC);
        if (count($imported) !== 1 || $imported[0]['filename'] !== $importFilename
            || (int)$imported[0]['album_id'] !== $importAlbumId || $imported[0]['cover_photo_id'] !== null
            || $imported[0]['is_published'] || $imported[0]['album_visible']
            || httpIntegrationStatusCode(fetchUrl($baseUrl . BASE_URL . '/gallery/album.php?slug=' . $prefix . '-new', '', 0)) !== 404) {
            $issues[] = 'Gallery import mixed up ownership or published a legacy item';
        }

        $formUrl = $baseUrl . BASE_URL . '/admin/gallery_album_form.php?id=' . $albumId;
        $saveUrl = $baseUrl . BASE_URL . '/admin/gallery_album_save.php';
        $form = fetchUrl($formUrl, $adminSession['cookie'], 0);
        $review = extractHiddenInputValue($form['body'], 'album_review');
        $edit = ['id' => $albumId, 'album_review' => $review, 'name' => '..', 'slug' => $prefix, 'description' => 'Rozepsaný popis alba',
            'parent_id' => '', 'cover_photo_id' => $safeId, 'is_published' => '1'];
        $submitAlbum = static function (array $fields) use ($formUrl, $saveUrl, $adminSession): array {
            $token = extractHiddenInputValue(fetchUrl($formUrl, $adminSession['cookie'], 0)['body'], 'csrf_token');
            return postUrl($saveUrl, ['csrf_token' => $token] + $fields, $adminSession['cookie'], 0);
        };
        foreach (['cover_photo_id' => [$importPhotoId, 'cover'], 'parent_id' => [$childId, 'parent'],
            'default_license_url' => ['invalid', 'license_url'], 'slug' => [$prefix . '-child', 'slug']] as $field => [$value, $error]) {
            $rejected = $submitAlbum([$field => $value] + $edit);
            $html = fetchUrl($formUrl . '&err=' . $error, $adminSession['cookie'], 0)['body'];
            if (httpIntegrationStatusCode($rejected) !== 302 || !str_contains(responseLocationHeaderValue($rejected['headers']), 'err=' . $error)
                || !str_contains($html, 'id="' . $field . '-error"') || !str_contains($html, 'Rozepsaný popis alba</textarea>')
                || extractHiddenInputValue($html, 'album_review') !== $review) {
                $issues[] = 'Gallery album field error or draft recovery missing: ' . $field;
            }
        }
        $saved = $submitAlbum($edit);
        $late = $submitAlbum(['description' => 'Starý návrh'] + $edit);
        $conflict = fetchUrl($formUrl . '&err=changed', $adminSession['cookie'], 0)['body'];
        $readAlbum = $pdo->prepare('SELECT * FROM cms_gallery_albums WHERE id=?');
        $readAlbum->execute([$albumId]);
        $current = $readAlbum->fetch(PDO::FETCH_ASSOC);
        if ($review === '' || !str_ends_with(responseLocationHeaderValue($saved['headers']), '/admin/gallery_albums.php')
            || !str_contains(responseLocationHeaderValue($late['headers']), 'err=changed')
            || !str_contains($conflict, 'Starý návrh</textarea>') || str_contains($conflict, '>Uložit změny</button>')
            || !$current || (int)$current['cover_photo_id'] !== $safeId || $current['description'] !== $edit['description']) {
            $issues[] = 'Gallery album did not protect the newer revision';
        }
        $export = postUrl($baseUrl . BASE_URL . '/admin/gallery_export_zip.php', [
            'csrf_token' => $adminSession['csrf'], 'ids' => [$albumId], 'confirm_gallery_albums_bulk_action' => '1',
        ], $adminSession['cookie'], 0);
        if (httpIntegrationStatusCode($export) !== 200
            || !httpIntegrationHeaderContains($export, 'Content-Disposition', 'attachment')
            || !httpIntegrationHeaderContains($export, 'Cache-Control', 'no-store')) {
            $issues[] = 'Gallery safe ZIP export did not return an admin-only attachment';
        } else {
            $entries = rc2GalleryZipContents($export['body']);
            if (($entries['album/' . $filename] ?? null) !== $imageBytes || !array_key_exists('album/C__child/', $entries)
                || count($entries) !== 2) {
                $issues[] = 'Gallery ZIP did not preserve safe image and empty subalbum';
            }
            foreach ($entries as $name => $bytes) {
                if (str_starts_with($name, '/') || str_contains($name, '\\') || str_contains($name, ':')
                    || preg_match('~(?:^|/)\.\.?(/|$)~', $name) === 1 || str_contains($bytes, $sentinel)) {
                    $issues[] = 'Gallery ZIP has an unsafe member or outside bytes';
                }
            }
        }
        $leafSlug = $prefix . '-leaf';
        $alt = $prefix . ' pohled na náměstí';
        $root = $baseUrl . BASE_URL;
        $pdo->prepare("INSERT INTO cms_gallery_albums (name,slug,parent_id,status,is_published) VALUES (?,?,?,'published',1)")
            ->execute([$leafSlug, $leafSlug, $childId]);
        $leafId = (int)$pdo->lastInsertId();
        try {
            $pdo->prepare('UPDATE cms_gallery_photos SET album_id=?, alt_text=? WHERE id=?')->execute([$leafId, $alt, $safeId]);
            $widget = static fn (string $zone): string => renderWidget_gallery_preview(['id' => 1, 'title' => 'Galerie'], ['album_id' => $leafId], $zone);
            $photoUrl = $root . '/gallery/photo.php?slug=' . $prefix . '-safe';
            $albumUrl = $root . '/gallery/album.php?slug=' . $leafSlug;
            $imageUrl = $root . '/gallery/image.php?id=' . $safeId;
            $pickerUrl = $root . '/admin/content_reference_search.php?type=gallery&q=' . $prefix;
            $picker = json_decode(fetchUrl($pickerUrl, $adminSession['cookie'], 0)['body'], true);
            if (!in_array($alt, array_column($picker['results'] ?? [], 'media_alt'), true)) {
                $issues[] = 'Gallery picker lost the explicit alternative text';
            }
            foreach (['widget' => $widget('footer'), 'home' => $widget('homepage'), 'embed' => renderContentGalleryShortcode($leafSlug),
                'album' => fetchUrl($albumUrl, '', 0)['body'], 'photo' => fetchUrl($photoUrl, '', 0)['body']] as $surface => $html) {
                if (!str_contains((string)$html, 'alt="' . $alt . '"')) {
                    $issues[] = 'Gallery alt missing: ' . $surface;
                }
            }
            $childPage = fetchUrl($root . '/gallery/album.php?slug=' . $prefix . '-child', '', 0);
            if (!preg_match('/<img[^>]+class="gallery-card__image"[^>]*alt=""/', $childPage['body'])
                || !str_contains($childPage['body'], 'gallery-subalbum-title-' . $leafId)) {
                $issues[] = 'Gallery subalbum link must use its heading without repeating the cover name';
            }
            $albumsPage = fetchUrl($root . '/gallery/index.php?q=' . $prefix, '', 0);
            $invalidQuery = fetchUrl($root . '/gallery/index.php?q%5B%5D=ignored', '', 0);
            if (httpIntegrationStatusCode($invalidQuery) !== 200 || !preg_match('/name="q"\s+value=""/', $invalidQuery['body'])) {
                $issues[] = 'Gallery search did not ignore a non-text query';
            }
            if (!preg_match('/<img[^>]+class="gallery-card__image"[^>]*alt=""/', $albumsPage['body'])
                || !str_contains($albumsPage['body'], 'gallery-album-title-' . $leafId)) {
                $issues[] = 'Gallery album link must use its heading without repeating the cover name';
            }
            $pdo->prepare('UPDATE cms_gallery_albums SET is_published=0 WHERE id=?')->execute([$albumId]);
            foreach ([$photoUrl, $albumUrl, $imageUrl, $imageUrl . '&size=thumb'] as $url) {
                if (httpIntegrationStatusCode(fetchUrl($url, '', 0)) !== 404) {
                    $issues[] = 'Hidden grandparent did not block ' . parse_url($url, PHP_URL_PATH);
                }
            }
            $preview = fetchUrl($imageUrl, $adminSession['cookie'], 0);
            if ($preview['body'] !== $imageBytes || !httpIntegrationHeaderContains($preview, 'Cache-Control', 'no-store')) {
                $issues[] = 'Authorized preview of a hidden branch must remain private';
            }
            if ($widget('footer') !== '' || renderContentGalleryShortcode($leafSlug) !== '' || gallery_breadcrumb($leafId) !== []) {
                $issues[] = 'Hidden gallery branch in widget, embed or breadcrumb';
            }
            $widgetSettings = ['album_id' => $leafId];
            $availability = widgetInstanceAvailability(['widget_type' => 'gallery_preview', 'settings' => $widgetSettings, 'is_active' => 1]);
            $widgetForm = fetchUrl($root . '/admin/widgets.php', $adminSession['cookie'], 0);
            if ($availability['displayable'] || !str_contains(implode(' ', $availability['reasons']), 'není veřejné')
                || !str_contains($widgetForm['body'], $leafSlug . ' (neveřejné)')
                || !str_contains($widgetForm['body'], 'aria-describedby="wd-album-help"')
                || substr_count($widgetForm['body'], 'id="wd-album-help"') !== 1) {
                $issues[] = 'Gallery widget did not explain disabled album visibility';
            }
            $pdo->prepare("INSERT INTO cms_widgets (zone,widget_type,title,settings,sort_order,is_active) VALUES ('footer','gallery_preview',?,?,1,0)")
                ->execute([$leafSlug, json_encode($widgetSettings)]);
            $widgetId = (int)$pdo->lastInsertId();
            try {
                $readWidget = $pdo->prepare('SELECT settings FROM cms_widgets WHERE id=?');
                foreach ([[], ['widget_album_id' => 'invalid'], ['widget_album_id' => '0']] as $fields) {
                    $widgetEditHtml = fetchUrl($root . '/admin/widgets.php?edit=' . $widgetId, $adminSession['cookie'], 0)['body'];
                    $widgetEditHtml = substr($widgetEditHtml, (int)strpos($widgetEditHtml, 'id="widget-dialog-form"'));
                    $saved = postUrl($root . '/admin/widget_save.php', $fields + [
                        'csrf_token' => extractHiddenInputValue($widgetEditHtml, 'csrf_token'), 'widget_id' => $widgetId, 'title' => $leafSlug,
                        'widget_review' => extractHiddenInputValue($widgetEditHtml, 'widget_review'), 'zone' => 'footer',
                    ], $adminSession['cookie'], 0);
                    $readWidget->execute([$widgetId]);
                    $stored = json_decode((string)$readWidget->fetchColumn(), true);
                    $expected = ($fields['widget_album_id'] ?? '') === '0' ? 0 : $leafId;
                    if (httpIntegrationStatusCode($saved) !== 302 || ($stored['album_id'] ?? null) !== $expected) {
                        $issues[] = 'Widget scope must change to all photos only on explicit selection';
                    }
                }
            } finally {
                $pdo->prepare("DELETE FROM cms_widgets WHERE id=? AND widget_type='gallery_preview'")->execute([$widgetId]);
            }
            foreach (['picker' => fetchUrl($pickerUrl, $adminSession['cookie'], 0),
                'search' => fetchUrl($root . '/search.php?q=' . $prefix, '', 0), 'sitemap' => fetchUrl($root . '/sitemap.php', '', 0)] as $surface => $result) {
                if (httpIntegrationStatusCode($result) !== 200 || str_contains($result['body'], $leafSlug) || str_contains($result['body'], $prefix . '-safe')) {
                    $issues[] = 'Gallery hidden branch not excluded from ' . $surface;
                }
            }
            $adminPhotos = fetchUrl($root . '/admin/gallery_photos.php?album_id=' . $leafId, $adminSession['cookie'], 0);
            if (!str_contains($adminPhotos['body'], 'Skryto kvůli albu') || str_contains($adminPhotos['body'], 'href="' . BASE_URL . '/gallery/photo/' . $prefix . '-safe')) {
                $issues[] = 'Admin photo visibility did not reflect the hidden branch';
            }
            $pdo->prepare('UPDATE cms_gallery_albums SET is_published=1 WHERE id=?')->execute([$albumId]);
            if (fetchUrl($imageUrl, '', 0)['body'] !== $imageBytes || !str_contains($widget('footer'), $alt)) {
                $issues[] = 'Gallery branch did not recover when the ancestor became public again';
            }
        } finally {
            $pdo->prepare('UPDATE cms_gallery_albums SET is_published=1 WHERE id=?')->execute([$albumId]);
            $pdo->prepare('UPDATE cms_gallery_photos SET album_id=? WHERE id=?')->execute([$albumId, $safeId]);
            $pdo->prepare('DELETE FROM cms_gallery_albums WHERE id=? AND slug=?')->execute([$leafId, $leafSlug]);
        }
        saveSetting('module_gallery', '0');
        if (isModuleEnabled('gallery') || renderContentGalleryShortcode($prefix) !== '') {
            $issues[] = 'Disabled Gallery still rendered an embedded album';
        }
        $disabled = postUrl($baseUrl . BASE_URL . '/admin/gallery_export_zip.php', [
            'csrf_token' => $adminSession['csrf'], 'ids' => [$albumId], 'confirm_gallery_albums_bulk_action' => '1',
        ], $adminSession['cookie'], 0);
        if (httpIntegrationStatusCode($disabled) !== 403 || str_starts_with($disabled['body'], 'PK')) {
            $issues[] = 'Disabled Gallery module allowed a ZIP export';
        }
        saveSetting('module_gallery', '1');
        if (!isModuleEnabled('gallery') || renderContentGalleryShortcode($prefix) === '') {
            $issues[] = 'Gallery did not reappear after re-enabling the module in the same request';
        }
        $postGallery = static fn (string $endpoint, array $data): array => postUrl($baseUrl . BASE_URL . '/admin/' . $endpoint,
            ['csrf_token' => $adminSession['csrf']] + $data, $adminSession['cookie'], 0);
        $trash = static fn (string $action, string $module, int $id): array => $postGallery('trash.php',
            compact('action', 'module', 'id') + ['confirm_permanent_delete' => '1']);
        $inTrash = static function (string $module, int $id) use ($pdo): bool {
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM cms_{$module} WHERE id = ? AND deleted_at IS NOT NULL");
            $stmt->execute([$id]);
            return (int)$stmt->fetchColumn() === 1;
        };
        $list = BASE_URL . '/admin/gallery_photos.php?album_id=' . $albumId;
        $field = 'confirm_gallery_photo_delete_' . $safeId;
        $single = ['id' => $safeId, 'redirect' => $list];
        $postGallery('gallery_photo_delete.php', $single);
        $error = fetchUrl($baseUrl . $list . '&delete_error=confirm_required&delete_error_id=' . $safeId, $adminSession['cookie'], 0);
        if ($inTrash('gallery_photos', $safeId) || !str_contains($error['body'], 'for="' . $field . '"')
            || !str_contains($error['body'], 'aria-invalid="true"')) {
            $issues[] = 'Gallery did not require a fresh photo-specific confirmation';
        }
        $postGallery('gallery_photo_delete.php', [$field => '1'] + $single);
        $withoutPhoto = $postGallery('gallery_export_zip.php', ['ids' => [$albumId], 'confirm_gallery_albums_bulk_action' => '1']);
        if (!$inTrash('gallery_photos', $safeId) || httpIntegrationStatusCode($withoutPhoto) !== 200
            || array_key_exists('album/' . $filename, rc2GalleryZipContents($withoutPhoto['body']))) {
            $issues[] = 'Gallery ZIP included a trashed photo';
        }
        $trash('restore', 'gallery_photos', $safeId);
        $sharedId = $insertPhoto($filename, 'shared');
        $pdo->prepare('UPDATE cms_gallery_photos SET album_id = ? WHERE id = ?')->execute([$childId, $sharedId]);
        foreach ([['gallery_photos', $badId, 'confirm_bulk_delete'], ['gallery_albums', $albumId, 'confirm_gallery_albums_bulk_action']] as [$module, $id, $confirmation]) {
            $response = postUrl($baseUrl . BASE_URL . '/admin/bulk.php', [
                'csrf_token' => $adminSession['csrf'], 'module' => $module, 'action' => 'delete',
                'ids' => [$id], $confirmation => '1', 'redirect' => BASE_URL . '/admin/gallery_albums.php',
            ], $adminSession['cookie'], 0);
            if (httpIntegrationStatusCode($response) !== 302 || !$inTrash($module, $id)
                || file_get_contents($outsidePath) !== $sentinel || !is_file($gallery . $filename)) {
                $issues[] = $module . ': bulk trash damaged files or did not finish';
            }
        }
        $trash('purge', 'gallery_albums', $albumId);
        $trash('restore', 'gallery_albums', $childId);
        $trash('restore', 'gallery_photos', $safeId);
        if (!$inTrash('gallery_albums', $albumId) || !$inTrash('gallery_albums', $childId)
            || !$inTrash('gallery_photos', $sharedId) || !$inTrash('gallery_photos', $safeId)
            || httpIntegrationStatusCode(fetchUrl($baseUrl . BASE_URL . '/gallery/image.php?id=' . $safeId, '', 0)) !== 404) {
            $issues[] = 'Gallery trash lost parent-child integrity or public visibility protection';
        }
        $trash('restore', 'gallery_albums', $albumId);
        if ($inTrash('gallery_albums', $albumId) || !$inTrash('gallery_photos', $badId)
            || !$inTrash('gallery_albums', $childId) || !$inTrash('gallery_photos', $safeId)) {
            $issues[] = 'Gallery restore did not isolate the selected album';
        }
        $postGallery('bulk.php', ['module' => 'gallery_albums', 'action' => 'delete', 'ids' => [$albumId],
            'confirm_gallery_albums_bulk_action' => '1', 'redirect' => BASE_URL . '/admin/gallery_albums.php']);
        foreach ([$safeId, $badId, $badAlbumId] as $photoId) {
            $trash('purge', 'gallery_photos', $photoId);
        }
        clearstatcache(true, $gallery . $filename);
        if (!is_file($gallery . $filename)) {
            $issues[] = 'Gallery cleanup removed a file still needed by another trashed photo';
        }
        $trash('purge', 'gallery_photos', $sharedId);
        $trash('purge', 'gallery_albums', $childId);
        $trash('purge', 'gallery_albums', $albumId);
        clearstatcache(true, $gallery . $filename);
        $remaining = $pdo->prepare('SELECT COUNT(*) FROM cms_gallery_albums WHERE id IN (?,?)');
        $remaining->execute([$albumId, $childId]);
        if (file_exists($gallery . $filename) || (int)$remaining->fetchColumn() !== 0 || file_get_contents($outsidePath) !== $sentinel) {
            $issues[] = 'Gallery permanent cleanup left the original or albums behind or damaged an outside sentinel';
        }
    } finally {
        saveSetting('module_gallery', $oldModule);
        clearSettingsCache();
        $pdo->prepare("DELETE FROM cms_gallery_photos WHERE slug LIKE ?")->execute([$prefix . '-import-%']);
        $pdo->prepare('DELETE FROM cms_gallery_albums WHERE slug=?')->execute([$prefix . '-new']);
        $pdo->prepare("DELETE FROM cms_revisions WHERE entity_type='gallery_album' AND entity_id=?")->execute([$albumId]);
        foreach ($photos as $slug => $id) {
            $pdo->prepare('DELETE FROM cms_gallery_photos WHERE id=? AND slug=?')->execute([$id, $slug]);
        }
        foreach ([$childId => $prefix . '-child', $albumId => $prefix] as $id => $slug) {
            if ($id > 0) {
                $pdo->prepare('DELETE FROM cms_gallery_albums WHERE id=? AND slug=?')->execute([$id, $slug]);
            }
        }
        foreach ([$outsidePath, $gallery . $filename] as $path) {
            if (is_file($path)) {
                $expectedBytes = $path === $outsidePath ? $sentinel : $imageBytes;
                if (file_get_contents($path) !== $expectedBytes) {
                    throw new RuntimeException('Gallery fixture bytes changed; refusing filesystem cleanup');
                }
                unlink($path);
            }
        }
        foreach ($temporaryFiles as $path) {
            unlink($path);
        }
    }
    return $issues;
}

/**
 * @param array{cookie:string,csrf:string} $session
 */
function rc2MessageTopicEditChecks(PDO $pdo, string $root, string $module, int $id, array $session, callable $check): void
{
    $url = $root . $module . '_topics.php';
    $form = fetchUrl($url . '?edit=' . $id, $session['cookie'], 0);
    $review = extractHiddenInputValue($form['body'], 'topic_review');
    $read = static fn (): ?array => $module === 'chat' ? chatTopicById($pdo, $id, false) : contactTopicById($pdo, $id, false);
    $original = $read();
    $check($original !== null && $review !== '' && $review === messageTopicRevision($original), $module . ' review missing');
    $fields = [
        'action' => 'update', 'update_id' => $id, 'name' => $original['name'], 'slug' => $original['slug'],
        'sort_order' => '2', 'description' => 'New text', 'recipient_email' => 'routing@example.test', 'is_active' => '1',
    ];
    $submit = static function (array $values) use ($url, $session, $review): array {
        $csrf = extractHiddenInputValue(fetchUrl($url, $session['cookie'], 0)['body'], 'csrf_token');
        return postUrl($url, ['csrf_token' => $csrf, 'topic_review' => $review] + $values, $session['cookie'], 0);
    };
    $invalid = $submit(['sort_order' => '1.5', 'slug' => str_repeat('a', 151)] + $fields);
    $check(httpIntegrationStatusCode($invalid) === 200 && $read() === $original
        && httpIntegrationInputHasAttributes($invalid['body'], 'sort_order', [
            'aria-invalid' => 'true', 'aria-describedby' => 'sort_order-error', 'value' => '1.5',
        ]) && str_contains($invalid['body'], 'id="sort_order-error"') && str_contains($invalid['body'], 'id="slug-error"'),
        $module . ' invalid order or slug not explained or changed the record');
    $saved = $submit($fields);
    $current = $read();
    $check(httpIntegrationStatusCode($saved) === 302 && ($current['description'] ?? '') === 'New text'
        && ($module !== 'contact' || $current['recipient_email'] === 'routing@example.test'), $module . ' update failed');
    $stale = $submit(['description' => 'Retained draft'] + $fields);
    $check(httpIntegrationStatusCode($stale) === 200 && $read() === $current
        && str_contains($stale['body'], 'Nic jsme nepřepsali.') && str_contains($stale['body'], 'Retained draft</textarea>')
        && !str_contains($stale['body'], '>Uložit téma</button>'), $module . ' stale edit not rejected or draft lost');
    $submit(['action' => 'delete', 'id' => $id, 'confirm_' . $module . '_topic_delete_' . $id => '1']);
    $check($read() === $current, $module . ' stale delete went through');
}

/** @return list<string> */
function rc2ContactInboxHttpChecks(PDO $pdo, string $baseUrl): array
{
    $issues = [];
    $check = static function (bool $ok, string $message) use (&$issues): void {
        if (!$ok) {
            $issues[] = $message;
        }
    };
    $root = $baseUrl . BASE_URL . '/admin/';
    $prefix = 'rc2-inbox-' . bin2hex(random_bytes(5));
    $email = $prefix . '@example.test';
    $topic = $moderator = 0;
    $settings = [];
    try {
        foreach (['module_contact' => '1', 'contact_email' => 'inbox@example.test'] as $name => $value) {
            $settings[$name] = getSetting($name, '');
            saveSetting($name, $value);
        }
        clearSettingsCache();
        $pdo->prepare("INSERT INTO cms_users (email,password,first_name,last_name,role,is_superadmin,is_confirmed)
            VALUES (?,?,'RC2','Inbox','moderator',0,1)")
            ->execute([$email, password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT)]);
        $moderator = (int)$pdo->lastInsertId();
        $session = koraPrimeTestSession(['cms_logged_in' => true, 'cms_user_id' => $moderator,
            'cms_user_role' => 'moderator', 'cms_superadmin' => false]);
        $pdo->prepare('INSERT INTO cms_contact_topics (name,slug) VALUES (?,?)')->execute([$prefix, $prefix]);
        $topic = (int)$pdo->lastInsertId();
        $insert = $pdo->prepare("INSERT INTO cms_contact (sender_email,topic_id,subject,message,status,is_read,created_at)
            VALUES (?,?,?,'Text',?,?,'2026-01-02 12:00:00')");
        $ids = [];
        for ($i = 1; $i <= 24; $i++) {
            $insert->execute([$email, $i === 24 ? null : $topic, 'Dotaz [' . $i . ']', $i === 23 ? 'handled' : 'new', $i === 23 ? 1 : 0]);
            $ids[$i] = (int)$pdo->lastInsertId();
        }
        $get = static fn (string $url): array => fetchUrl($root . $url, $session['cookie'], 0);
        $path = 'contact.php?status=all&q=' . $prefix . '&topic_id=' . $topic;
        $return = BASE_URL . '/admin/' . $path . '&strana=2';
        $first = $get($path);
        $last = $get($path . '&strana=2');
        $check(str_contains($first['body'], '<main id="obsah" tabindex="-1">'), 'The admin skip link needs a focusable main landmark.');
        $check(httpIntegrationStatusCode($first) === 200 && httpIntegrationHeaderContains($first, 'Cache-Control', 'no-store')
            && str_contains($first['body'], 'Všechny (23)') && str_contains($first['body'], 'Nové (22)')
            && str_contains($first['body'], 'contact.php?status=handled&amp;q=' . $prefix . '&amp;topic_id=' . $topic)
            && str_contains($first['body'], 'Dotaz [3]') && !str_contains($first['body'], 'Dotaz [2]')
            && !str_contains($first['body'], 'Dotaz [24]') && str_contains($last['body'], 'Dotaz [2]')
            && str_contains($last['body'], 'Dotaz [23]') && str_contains($last['body'], 'value="' . h($return) . '"')
            && str_contains($last['body'], 'Stránkování kontaktních zpráv')
            && str_contains($last['body'], 'aria-labelledby="contact-table-caption"')
            && str_contains($last['body'], 'href="#contact-bulk-form"')
            && !preg_match('~<button[^>]*bulk-action-btn[^>]*disabled~', $last['body']),
            'Inbox must preserve the filtered counts, sort order, page, labels and no-script actions.');
        $id = $ids[1];
        $detail = 'contact_message.php?id=' . $id . '&redirect=' . rawurlencode($return);
        $self = BASE_URL . '/admin/' . $detail;
        $states = static function () use ($pdo, $email): array {
            $stmt = $pdo->prepare('SELECT id,status,is_read,inbox_revision,reply_body FROM cms_contact WHERE sender_email=? ORDER BY id');
            $stmt->execute([$email]);
            return array_column($stmt->fetchAll(PDO::FETCH_ASSOC), null, 'id');
        };
        $initial = $states();
        $view = $get($detail);
        $check(httpIntegrationStatusCode($view) === 200 && $states() === $initial
            && str_contains($view['body'], 'href="' . h($return) . '"')
            && str_contains($view['body'], 'aria-labelledby="contact-detail-caption"')
            && extractHiddenInputValue($view['body'], 'inbox_revision') === '1', 'GET detail must not mark a message read.');
        $post = static function (string $endpoint, array $fields) use ($session, $root, $return): array {
            return postUrl($root . $endpoint, $fields + ['csrf_token' => $session['csrf'], 'redirect' => $return], $session['cookie'], 0);
        };
        foreach (['contact_action.php', 'contact_delete.php', 'contact_bulk.php', 'contact_reply.php'] as $route) {
            $check(httpIntegrationStatusCode($get($route)) === 405, 'Contact action accepted GET: ' . $route);
        }
        $bulk = ['ids' => [$id, $ids[2]], 'inbox_revision' => [$id => 1, $ids[2] => 1], 'action' => 'handled'];
        $invalid = requestRawUrl('POST', $root . 'contact_bulk.php', http_build_query(['csrf_token' => 'invalid'] + $bulk),
            'application/x-www-form-urlencoded', $session['cookie'], 0);
        $check(httpIntegrationStatusCode($invalid) === 403 && $states() === $initial, 'Invalid CSRF changed the inbox.');
        $post('contact_bulk.php', ['ids' => [$id, $ids[2] . 'x']] + $bulk);
        $check($states() === $initial, 'Partial malformed selection must not write.');
        $post('contact_action.php', ['id' => $id, 'action' => 'read', 'inbox_revision' => 1]);
        $readDetail = $get($detail);
        $check(str_contains($readDetail['body'], 'Označit jako nové')
            && str_contains($readDetail['body'], 'name="action" value="new"')
            && !str_contains($readDetail['body'], 'name="action" value="read"'),
            'Read messages must offer an explicit return to new.');
        $post('contact_action.php', ['id' => $id, 'action' => 'new', 'inbox_revision' => 2]);
        $get($detail);
        $latest = $states();
        $check($latest[$id]['status'] === 'new' && (int)$latest[$id]['is_read'] === 0 && (int)$latest[$id]['inbox_revision'] === 3,
            'Mark as new must survive reopening and two updates in the same second.');
        $post('contact_bulk.php', $bulk);
        $post('contact_bulk.php', ['action' => 'delete', 'confirm_contact_bulk_delete' => '1'] + $bulk);
        $post('contact_delete.php', ['id' => $id, 'confirm_contact_delete_' . $id => '1', 'inbox_revision' => 1]);
        $check($states() === $latest, 'A stale row must abort the complete update or deletion.');
        $bulk['inbox_revision'][$id] = 3;
        $updated = $post('contact_bulk.php', $bulk);
        $latest = $states();
        $check(responseHasLocationHeader($updated['headers'], $return, $baseUrl)
            && $latest[$id]['status'] === 'handled' && (int)$latest[$ids[2]]['is_read'] === 1
            && (int)$latest[$id]['inbox_revision'] === 4, 'Current selection must update both rows and preserve the return page.');
        $reply = ['id' => $id, 'subject' => 'Odpověď', 'message' => 'Odeslaná odpověď', 'redirect' => $self,
            'inbox_revision' => 4, 'confirm_contact_reply_send_' . $id => '1'];
        $invalidReply = $post('contact_reply.php', ['subject' => str_repeat('ř', 256)] + $reply);
        $check(responseHasLocationHeader($invalidReply['headers'], $self . '&reply=invalid', $baseUrl)
            && str_contains($get($detail . '&reply=invalid')['body'], 'nejvýše 255 znaků') && $states() === $latest,
            'Overlong reply must have a field error before sending.');
        $post('contact_reply.php', $reply);
        $afterReply = $states();
        $retry = $post('contact_reply.php', ['message' => 'Rozepsaný text z druhé karty'] + $reply);
        $conflict = $get($detail . '&reply=conflict');
        $log = $pdo->prepare("SELECT detail FROM cms_log WHERE action='contact_reply' AND user_id=?");
        $log->execute([$moderator]);
        $check($afterReply[$id]['reply_body'] === $reply['message'] && $states() === $afterReply
            && $log->fetchAll(PDO::FETCH_COLUMN) === ['id=' . $id]
            && responseHasLocationHeader($retry['headers'], $self . '&reply=conflict', $baseUrl)
            && str_contains($conflict['body'], 'Zpráva se mezitím změnila.')
            && str_contains($conflict['body'], 'Rozepsaný text z druhé karty</textarea>')
            && !str_contains($conflict['body'], 'Odeslaná odpověď</textarea>'),
            'Repeated reply must preserve the draft and avoid duplicate delivery, stored replies or logged addresses.');
        saveSetting('contact_email', '');
        clearSettingsCache();
        $failed = $post('contact_reply.php', ['inbox_revision' => 5, 'message' => 'Neodeslaná odpověď'] + $reply);
        $check(responseHasLocationHeader($failed['headers'], $self . '&reply=failed', $baseUrl)
            && $states() === $afterReply && str_contains($get($detail . '&reply=failed')['body'], 'Neodeslaná odpověď</textarea>'),
            'Delivery failure must roll back and retain a draft.');
        rc2MessageTopicEditChecks($pdo, $root, 'contact', $topic, $session, $check);
        $review = extractHiddenInputValue($get('contact_topics.php?edit=' . $topic)['body'], 'topic_review');
        $removed = $post('contact_topics.php', ['topic_review' => $review, 'action' => 'delete', 'id' => $topic, 'confirm_contact_topic_delete_' . $topic => '1']);
        $staleList = $get($path);
        $post('contact_action.php', ['id' => $id, 'action' => 'new', 'inbox_revision' => 5]);
        $detached = $states();
        $check(responseHasLocationHeader($removed['headers'], BASE_URL . '/admin/contact_topics.php?ok=delete', $baseUrl)
            && (int)$detached[$id]['inbox_revision'] === 6 && $detached[$id]['status'] === 'handled'
            && (int)$detached[$ids[24]]['inbox_revision'] === 1
            && str_contains($staleList['body'], 'aria-describedby="contact-topic-unavailable"')
            && str_contains($staleList['body'], 'id="contact-topic-unavailable"')
            && str_contains($staleList['body'], 'href="contact.php?status=all&amp;q=' . $prefix . '">Zrušit pouze filtr tématu')
            && !str_contains($staleList['body'], 'Dotaz [24]'),
            'Removing a topic must invalidate only attached revisions and offer a way out of the stale filter.');
    } finally {
        foreach ($settings as $key => $value) {
            saveSetting($key, $value);
        }
        clearSettingsCache();
        $pdo->prepare('DELETE FROM cms_contact WHERE sender_email = ?')->execute([$email]);
        if ($topic) {
            $pdo->prepare('DELETE FROM cms_contact_topics WHERE id = ?')->execute([$topic]);
        }
        if ($moderator) {
            $pdo->prepare('DELETE FROM cms_log WHERE user_id = ?')->execute([$moderator]);
            $pdo->prepare('DELETE FROM cms_users WHERE id = ?')->execute([$moderator]);
        }
    }

    return $issues;
}

/** @return array<string,string> */
function rc2EmailReviewFields(string $html): array
{
    return [
        'csrf_token' => extractHiddenInputValue($html, 'csrf_token'),
        'email_review' => extractHiddenInputValue($html, 'email_review'),
        'confirm_email_action' => '1',
    ];
}

/** @return list<string> */
function rc2EmailActionHttpChecks(PDO $pdo, string $baseUrl): array
{
    $issues = [];
    $root = $baseUrl . BASE_URL . '/';
    $cookie = koraPrimeTestSession([])['cookie'];
    $prefix = 'rc2-link-' . bin2hex(random_bytes(6));
    $email = $prefix . '@example.test';
    $old = [
        'module_newsletter' => getSetting('module_newsletter', '0'),
        'public_registration_enabled' => getSetting('public_registration_enabled', '1'),
        'contact_email' => getSetting('contact_email', ''),
    ];
    $subscriberId = 0;
    $get = static fn (string $path): array => fetchUrl($root . $path, $cookie, 0);
    $submit = static fn (string $path, array $fields): array => postRawUrl(
        $root . $path, http_build_query($fields), 'application/x-www-form-urlencoded', $cookie, 0
    );
    $limits = ['register', 'account', 'subscribe_confirm', 'unsubscribe'];
    try {
        httpIntegrationClearLocalRateLimits($pdo, $limits);
        saveSetting('module_newsletter', '1');
        saveSetting('public_registration_enabled', '1');
        clearSettingsCache();
        $token = bin2hex(random_bytes(24));
        $pdo->prepare('INSERT INTO cms_subscribers (email,token,confirmed) VALUES (?,?,0)')->execute([$email, $token]);
        $subscriberId = (int)$pdo->lastInsertId();
        $state = static function () use ($pdo, $subscriberId): int {
            $value = $pdo->query('SELECT confirmed FROM cms_subscribers WHERE id = ' . $subscriberId)->fetchColumn();
            return $value === false ? -1 : (int)$value;
        };
        $path = 'subscribe_confirm.php';
        saveSetting('module_newsletter', '0');
        if (httpIntegrationStatusCode($get($path . '?token=' . $token)) !== 302 || $state() !== 0) {
            $issues[] = 'Vypnutý newsletter nesmí povolit aktivaci odběru.';
        }
        saveSetting('module_newsletter', '1');
        $review = $get($path . '?token=' . $token);
        $fields = rc2EmailReviewFields($review['body']);
        if ($state() !== 0 || $fields['email_review'] === '' || $fields['csrf_token'] === ''
            || str_contains($review['body'], $token) || str_contains($review['body'], $email)
            || !str_contains($review['body'], 'aria-labelledby="email-action-title"')
            || !str_contains($review['body'], 'id="email-action-title"')
            || !str_contains($review['body'], 'aria-describedby="email-action-help"')
            || !str_contains($review['body'], 'id="email-action-help"')
            || !str_contains($review['body'], 'Potvrdit odběr novinek')
            || !httpIntegrationHeaderContains($review, 'Referrer-Policy', 'no-referrer')) {
            $issues[] = 'Newsletter: kontrola odkazu změnila odběr, vypsala citlivé údaje nebo chybí popis akce.';
        }
        if (httpIntegrationStatusCode($submit($path, ['csrf_token' => 'invalid'] + $fields)) !== 403
            || httpIntegrationStatusCode($submit($path, ['confirm_email_action' => '0'] + $fields)) === 303
            || httpIntegrationStatusCode($submit('unsubscribe.php', $fields)) === 303 || $state() !== 0) {
            $issues[] = 'Newsletter: chybí ověření CSRF, výslovného souhlasu nebo typu akce.';
        }
        $review = $get($path . '?token=' . $token);
        $fields = rc2EmailReviewFields($review['body']);
        $confirmed = $submit($path, $fields);
        if (httpIntegrationStatusCode($confirmed) !== 303 || $state() !== 1
            || !httpIntegrationHeaderContains($confirmed, 'Location', '/subscribe_confirm.php')
            || str_contains(implode(' ', $confirmed['headers']), $token)
            || !str_contains($get($path)['body'], 'úspěšně potvrzen')
            || httpIntegrationStatusCode($submit($path, $fields)) === 303) {
            $issues[] = 'Newsletter: potvrzení musí fungovat právě jednou a vrátit výsledek bez tokenu.';
        }
        $path = 'unsubscribe.php';
        $remove = $get($path . '?token=' . $token);
        if ($state() !== 1 || !str_contains($remove['body'], 'Odhlásit odběr novinek')) {
            $issues[] = 'Newsletter: otevření odkazu pro odhlášení musí být jen náhled.';
        }
        $pdo->prepare('UPDATE cms_subscribers SET email = ? WHERE id = ?')->execute([$prefix . '-new@example.test', $subscriberId]);
        if (httpIntegrationStatusCode($submit($path, rc2EmailReviewFields($remove['body']))) === 303 || $state() !== 1) {
            $issues[] = 'Newsletter: změna e-mailu musí zneplatnit dřívější kontrolu.';
        }
        saveSetting('module_newsletter', '0');
        $remove = $get($path . '?token=' . $token);
        if (httpIntegrationStatusCode($submit($path, rc2EmailReviewFields($remove['body']))) !== 303 || $state() !== -1
            || !str_contains($get($path)['body'], 'úspěšně odhlášen')) {
            $issues[] = 'Newsletter: odhlášení ze starší zprávy musí fungovat i při vypnutém modulu.';
        }

        $register = static function (array $data) use ($get, $submit): string {
            $csrf = extractHiddenInputValue($get('register.php')['body'], 'csrf_token');
            return $submit('register.php', ['csrf_token' => $csrf] + $data)['body'];
        };
        $invalid = $register(['email' => ['invalid'], 'phone' => str_repeat('1', 21), 'password' => 'čččč']);
        foreach (['email', 'phone', 'first_name', 'last_name', 'password', 'password2'] as $name) {
            if (!str_contains($invalid, 'id="register-' . $name . '-error"')
                || !str_contains($invalid, 'aria-invalid="true" aria-describedby="' . ($name === 'phone' ? 'phone-hint ' : '') . 'register-' . $name . '-error"')) {
                $issues[] = 'Registrace: chybí vazba pole na chybu: ' . $name;
            }
        }
        $data = ['email' => $email, 'phone' => '123456789', 'first_name' => 'Jiří', 'last_name' => 'Test',
            'password' => 'Test-Registration-92', 'password2' => 'Test-Registration-92'];
        $lookup = $pdo->prepare('SELECT id, confirmation_token, password, is_confirmed FROM cms_users WHERE email = ?');
        saveSetting('contact_email', 'invalid');
        $failed = $register($data);
        saveSetting('contact_email', 'from@example.test');
        $lookup->execute([$email]);
        $pending = $lookup->fetch(PDO::FETCH_ASSOC);
        if (!$pending || !str_contains($failed, 'nepodařilo odeslat') || !str_contains($failed, 'value="Jiří"')
            || str_contains($failed, $data['password']) || str_contains($failed, 'id="register-success-message"')) {
            $issues[] = 'Registrace: selhání pošty musí umožnit opravu bez falešného úspěchu a bez hesla v HTML.';
        }
        if ($pending) {
            $resent = $register(['password' => 'ChangedTest1', 'password2' => 'ChangedTest1'] + $data);
            $lookup->execute([$email]);
            if ($pending !== $lookup->fetch(PDO::FETCH_ASSOC) || !str_contains($resent, 'id="register-resent-message"')) {
                $issues[] = 'Registrace: opakování změnilo původní údaje nebo zneplatnilo odkaz.';
            }
            $account = $get('confirm_email.php?token=' . $pending['confirmation_token']);
            $pdo->prepare('UPDATE cms_users SET confirmation_expires = DATE_SUB(NOW(), INTERVAL 1 MINUTE) WHERE id = ?')
                ->execute([$pending['id']]);
            $stale = $submit('confirm_email.php', rc2EmailReviewFields($account['body']));
            $lookup->execute([$email]);
            if (!str_contains($account['body'], 'Potvrdit e-mail') || httpIntegrationStatusCode($stale) === 303
                || (int)$lookup->fetchColumn(3) !== 0) {
                $issues[] = 'Odkaz, který vypršel po otevření, nesmí aktivovat účet.';
            }
        }
    } finally {
        foreach ($old as $key => $value) {
            saveSetting($key, $value);
        }
        clearSettingsCache();
        $pdo->prepare('DELETE FROM cms_subscribers WHERE id = ?')->execute([$subscriberId]);
        $pdo->prepare('DELETE FROM cms_users WHERE email = ?')->execute([$email]);
        httpIntegrationClearLocalRateLimits($pdo, $limits);
    }
    return $issues;
}

/** @return list<string> */
function rc2NewsletterInboxHttpChecks(PDO $pdo, string $baseUrl): array
{
    $issues = [];
    $prefix = 'rc2-mail-' . bin2hex(random_bytes(6)) . '-';
    $root = $baseUrl . BASE_URL . '/admin/';
    $oldSetting = getSetting('module_newsletter', '0');
    $adminId = 0;
    $ids = [];
    try {
        saveSetting('module_newsletter', '1');
        clearSettingsCache();
        foreach (['subscribe_confirm.php', 'unsubscribe.php'] as $endpoint) {
            $invalid = fetchUrl($baseUrl . BASE_URL . '/' . $endpoint . '?token%5B%5D=invalid', '', 0);
            if (httpIntegrationStatusCode($invalid) !== 200 || !str_contains($invalid['body'], 'neplatný')
                || !httpIntegrationHeaderContains($invalid, 'Cache-Control', 'no-store')) {
                $issues[] = 'Invalid newsletter link must show a readable, uncached error: ' . $endpoint;
            }
        }
        $pdo->prepare("INSERT INTO cms_users (email,password,first_name,last_name,role,is_superadmin,is_confirmed)
            VALUES (?,?,'RC2','Newsletter','admin',1,1)")
            ->execute([$prefix . 'admin@example.test', password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT)]);
        $adminId = (int)$pdo->lastInsertId();
        $session = koraPrimeTestSession(['cms_logged_in' => true, 'cms_user_id' => $adminId,
            'cms_user_role' => 'admin', 'cms_superadmin' => true]);
        $get = static fn (string $path): string => fetchUrl($root . $path, $session['cookie'], 0)['body'];
        $insert = $pdo->prepare('INSERT INTO cms_subscribers (email,token,confirmed) VALUES (?,?,0)');
        for ($i = 0; $i < 26; $i++) {
            $insert->execute([$prefix . $i . '@example.test', bin2hex(random_bytes(24))]);
            $ids[] = (int)$pdo->lastInsertId();
        }
        $list = 'newsletter.php?status=pending&q=' . $prefix;
        $first = $get($list);
        $last = $get($list . '&strana=2');
        if (preg_match_all('~<input[^>]+name="ids\[\]"~', $first) !== 25 || preg_match_all('~<input[^>]+name="ids\[\]"~', $last) !== 1
            || !str_contains($last, $prefix . '0@example.test')
            || !str_contains($first, 'q=' . $prefix . '&amp;strana=2')
            || !str_contains($last, rawurlencode(BASE_URL . '/admin/' . $list . '&strana=2'))
            || !str_contains($first, 'id="newsletter-check-control" hidden')
            || preg_match('/<button[^>]+bulk-action-btn[^>]+disabled/', $first)) {
            $issues[] = 'Subscriber pagination, return target or no-script fallback is broken';
        }
        $a = $ids[25];
        $b = $ids[24];
        $review = static fn (int $id): string => extractHiddenInputValue($first, 'subscriber_review[' . $id . ']');
        if (strlen($review($a)) !== 64 || strlen($review($b)) !== 64) {
            $issues[] = 'Missing subscriber review values';
        }
        $pdo->prepare('UPDATE cms_subscribers SET confirmed = 1 WHERE id = ?')->execute([$a]);
        $response = postUrl($root . 'newsletter_bulk.php', [
            'csrf_token' => extractHiddenInputValue($first, 'csrf_token'), 'action' => 'delete',
            'ids' => [$a, $b], 'subscriber_review' => [$a => $review($a), $b => $review($b)],
            'redirect' => BASE_URL . '/admin/' . $list, 'confirm_newsletter_bulk_action' => '1',
        ], $session['cookie'], 0);
        if (httpIntegrationStatusCode($response) !== 302 || !httpIntegrationHeaderContains($response, 'Location', 'error=selection_changed')
            || (int)$pdo->query("SELECT COUNT(*) FROM cms_subscribers WHERE id IN ($a,$b)")->fetchColumn() !== 2
            || !str_contains($get($list . '&error=selection_changed'), 'Výběr už neodpovídá')) {
            $issues[] = 'Stale subscriber selection must be rejected as a whole';
        }
        $detail = $get('newsletter_subscriber.php?id=' . $b);
        $activation = postUrl($root . 'newsletter_subscriber_action.php', [
            'csrf_token' => extractHiddenInputValue($detail, 'csrf_token'), 'action' => 'confirm', 'id' => $b,
            'subscriber_review' => extractHiddenInputValue($detail, 'subscriber_review'),
            'redirect' => BASE_URL . '/admin/newsletter_subscriber.php?id=' . $b,
        ], $session['cookie'], 0);
        if (!httpIntegrationHeaderContains($activation, 'Location', 'error=activation_required')
            || (int)$pdo->query("SELECT confirmed FROM cms_subscribers WHERE id=$b")->fetchColumn() !== 0
            || !str_contains($get('newsletter_subscriber.php?id=' . $b . '&error=activation_required'), 'aria-invalid="true"')) {
            $issues[] = 'Manual activation requires explicit confirmation and a field error';
        }
    } finally {
        if ($ids) {
            $pdo->exec('DELETE FROM cms_subscribers WHERE id IN (' . implode(',', $ids) . ')');
        }
        if ($adminId) {
            $pdo->prepare('DELETE FROM cms_log WHERE user_id = ?')->execute([$adminId]);
            $pdo->prepare('DELETE FROM cms_users WHERE id = ?')->execute([$adminId]);
        }
        saveSetting('module_newsletter', $oldSetting);
        clearSettingsCache();
    }

    return $issues;
}

/** @return list<string> */
function rc2FormsInboxHttpChecks(PDO $pdo, string $baseUrl): array
{
    $issues = [];
    $check = static function (bool $ok, string $message) use (&$issues): void {
        if (!$ok) {
            $issues[] = $message;
        }
    };
    $prefix = 'rc2-forms-' . bin2hex(random_bytes(6));
    $root = $baseUrl . BASE_URL . '/admin/';
    $oldSetting = getSetting('module_forms', '0');
    $adminId = 0;
    $forms = [];
    $fileName = $prefix . '.txt';
    $file = formUploadDirectory() . $fileName;
    try {
        saveSetting('module_forms', '1');
        clearSettingsCache();
        $pdo->prepare("INSERT INTO cms_users (email,password,first_name,last_name,role,is_superadmin,is_confirmed)
            VALUES (?,?,'RC2','Forms','admin',1,1)")
            ->execute([$prefix . '@example.test', password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT)]);
        $adminId = (int)$pdo->lastInsertId();
        $session = koraPrimeTestSession(['cms_logged_in' => true, 'cms_user_id' => $adminId,
            'cms_user_role' => 'admin', 'cms_superadmin' => true]);
        $get = static fn (string $path): array => fetchUrl($root . $path, $session['cookie'], 0);
        foreach (['one','two'] as $name) {
            $pdo->prepare("INSERT INTO cms_forms (title,slug,submitter_email_field) VALUES (?,?,'email')")
                ->execute([$prefix, $prefix . '-' . $name]);
            $forms[] = (int)$pdo->lastInsertId();
        }
        [$formId, $other] = $forms;
        $overview = $get('forms.php?q=' . $prefix)['body'];
        $deleteReview = extractHiddenInputValue($overview, 'form_delete_review_' . $formId);
        $data = ['email' => 'report@example.test', 'second' => 'other@example.test'];
        $insert = $pdo->prepare('INSERT INTO cms_form_submissions (form_id,reference_code,status,data) VALUES (?,?,?,?)');
        $insert->execute([$other, 'OTHER', 'new', json_encode($data)]);
        $foreign = (int)$pdo->lastInsertId();
        $insert->execute([$formId, 'EXCLUDED', 'closed', json_encode($data)]);
        $insert->execute([$formId, $prefix . '-last', 'resolved', json_encode($data)]);
        for ($i = 1; $i < FORM_INBOX_PAGE_SIZE; $i++) {
            $insert->execute([$formId, $prefix . '-' . $i, 'new', json_encode($data)]);
        }
        if (!is_dir(formUploadDirectory())) {
            mkdir(formUploadDirectory(), 0750, true);
        }
        file_put_contents($file, $prefix);
        $data['attachment'] = ['stored_name' => $fileName, 'original_name' => 'demo.txt'];
        $insert->execute([$formId, $prefix . '-first', 'new', json_encode($data)]);
        $id = (int)$pdo->lastInsertId();
        $list = 'form_submissions.php?id=' . $formId . '&status=all&q=' . $prefix;
        $detailPath = 'form_submission.php?id=' . $id . '&form_id=' . $formId;
        $staleDelete = postUrl($root . 'form_delete.php', [
            'csrf_token' => extractHiddenInputValue($overview, 'csrf_token'),
            'id' => $formId, 'confirm_form_delete_' . $formId => '1',
            'form_delete_review_' . $formId => $deleteReview,
        ], $session['cookie'], 0);
        $check(strlen($deleteReview) === 64 && str_contains(responseLocationHeaderValue($staleDelete['headers']), 'delete_error=changed')
            && (int)$pdo->query("SELECT COUNT(*) FROM cms_form_submissions WHERE form_id=$formId")->fetchColumn() === 27,
            'A new submission must invalidate a previous form deletion review');
        $check(str_contains($get('forms.php?q=' . $prefix)['body'], 'form_submissions.php?id=' . $formId . '&amp;status=all'),
            'Form overview count must link to all answers');
        $post = static function (string $handler, array $fields) use ($root, $get, $session, $check, $list, $formId): array {
            $csrf = extractHiddenInputValue($get($list)['body'], 'csrf_token');
            $response = postUrl($root . 'form_submission_' . $handler . '.php',
                ['csrf_token' => $csrf, 'form_id' => $formId] + $fields + ['redirect' => BASE_URL . '/admin/' . $list],
                $session['cookie'], 0);
            $check(httpIntegrationStatusCode($response) === 302, 'Form inbox action must redirect: ' . $handler);
            return $response;
        };
        $first = $get($list)['body'];
        $second = $get($list . '&strana=2')['body'];
        $review = extractHiddenInputValue($first, 'submission_review[' . $id . ']');
        $check(strlen($review) === 64 && preg_match_all('~<input[^>]+name="ids\[\]"~', $first) === FORM_INBOX_PAGE_SIZE,
            'Form inbox must paginate and carry a review per row');
        $check(str_contains($first, 'Všechny (26)') && str_contains($first, 'Vyřešené (1)')
            && str_contains($first, 'aria-labelledby="form-inbox-caption"') && str_contains($first, 'href="#form-submission-bulk-form"')
            && !preg_match('~<button[^>]*bulk-action-btn[^>]*disabled~', $first),
            'Form inbox must show filtered counts and allow keyboard selection without JavaScript');
        $check(str_contains($second, $prefix . '-last') && !str_contains($second, $prefix . '-first')
            && str_contains($second, 'status%3Dall') && str_contains($second, 'strana%3D2'),
            'Form inbox must retain all filters and the page on return from detail');
        $export = $list . '&strana=2&export=csv';
        $csvReview = $get($export)['body'];
        $csv = postUrl($root . $export, ['csrf_token' => extractHiddenInputValue($csvReview, 'csrf_token'),
            'confirm_form_submissions_csv_export' => '1'], $session['cookie'], 0);
        $check(str_contains($second, 'status=all&amp;q=' . $prefix . '&amp;strana=2&amp;export=csv')
            && str_contains($csvReview, 'Export zahrne 26 z 27') && str_contains($csv['body'], $prefix . '-first')
            && str_contains($csv['body'], $prefix . '-last') && !str_contains($csv['body'], 'EXCLUDED'),
            'CSV must include the complete filter, not only new records or one page');
        $download = 'form_submission_file.php?id=' . $id . '&field=attachment&index=';
        $check($get($download . '0')['body'] === $prefix && httpIntegrationStatusCode($get($download . '-1')) === 404
            && httpIntegrationStatusCode($get($download . 'invalid')) === 404, 'Invalid index must not select the first attachment');
        $otherList = $get('form_submissions.php?id=' . $other)['body'];
        $foreignReview = extractHiddenInputValue($otherList, 'submission_review[' . $foreign . ']');
        $bulk = ['ids' => [$id], 'submission_review' => [$id => $review], 'confirm_form_submissions_bulk_action' => '1'];
        $post('bulk', ['action' => 'delete', 'ids' => [$id, $foreign],
            'submission_review' => [$id => $review, $foreign => $foreignReview]] + $bulk);
        $check(strlen($foreignReview) === 64 && is_file($file)
            && (int)$pdo->query("SELECT COUNT(*) FROM cms_form_submissions WHERE id IN ($id,$foreign)")->fetchColumn() === 2,
            'Mixed form deletion must keep both rows and the attachment');
        $post('bulk', ['action' => 'new'] + $bulk);
        $historyCount = static fn (): int => (int)$pdo->query("SELECT COUNT(*) FROM cms_form_submission_history WHERE submission_id=$id")->fetchColumn();
        $check($historyCount() === 0, 'Unchanged status must not create history');
        $post('action', ['id' => $id, 'quick_action' => 'start', 'submission_review' => $review]);
        $post('bulk', ['action' => 'delete'] + $bulk);
        $post('delete', ['id' => $id, 'submission_review' => $review, 'confirm_form_submission_delete_' . $id => '1']);
        $post('action', ['id' => $id, 'submission_review' => $review, 'internal_note' => 'Draft note', 'labels' => 'Draft label',
            'status' => 'closed', 'priority' => 'medium', 'assigned_user_id' => '', 'redirect' => BASE_URL . '/admin/' . $detailPath]);
        $updated = $get($detailPath)['body'];
        $check($historyCount() === 1 && is_file($file) && str_contains($updated, 'Draft note')
            && (string)$pdo->query("SELECT status FROM cms_form_submissions WHERE id=$id")->fetchColumn() === 'in_progress',
            'Stale updates and deletes must preserve history, files and the draft');
        $replyReview = extractHiddenInputValue($updated, 'reply_review');
        $pdo->prepare("UPDATE cms_forms SET submitter_email_field='second' WHERE id=?")->execute([$formId]);
        $reply = $post('reply', ['id' => $id, 'subject' => 'Draft subject', 'message' => 'Draft body', 'reply_review' => $replyReview,
            'confirm_form_submission_reply_send_' . $id => '1', 'redirect' => BASE_URL . '/admin/' . $detailPath]);
        $retry = $get($detailPath . '&reply=conflict')['body'];
        $check(strlen($replyReview) === 64 && str_contains(responseLocationHeaderValue($reply['headers']), 'reply=conflict')
            && str_contains($retry, 'Draft body') && str_contains($retry, 'other@example.test') && $historyCount() === 1,
            'Changed recipient must stop delivery without losing reply text');
        $fresh = extractHiddenInputValue($retry, 'submission_review');
        $post('bulk', ['action' => 'delete', 'submission_review' => [$id => $fresh]] + $bulk);
        clearstatcache(true, $file);
        $check(!is_file($file) && $historyCount() === 0
            && !(int)$pdo->query("SELECT COUNT(*) FROM cms_form_submissions WHERE id=$id")->fetchColumn(),
            'Fresh reviewed deletion must clean up row, history and file');
    } finally {
        saveSetting('module_forms', $oldSetting);
        clearSettingsCache();
        foreach ($forms as $formId) {
            $pdo->prepare('DELETE h FROM cms_form_submission_history h INNER JOIN cms_form_submissions s ON h.submission_id=s.id WHERE s.form_id=?')->execute([$formId]);
            $pdo->prepare('DELETE FROM cms_form_submissions WHERE form_id=?')->execute([$formId]);
            $pdo->prepare('DELETE FROM cms_forms WHERE id=?')->execute([$formId]);
        }
        if ($adminId) {
            $pdo->prepare('DELETE FROM cms_log WHERE user_id = ?')->execute([$adminId]);
            $pdo->prepare('DELETE FROM cms_users WHERE id = ?')->execute([$adminId]);
        }
        if (is_file($file)) {
            unlink($file);
        }
    }
    return $issues;
}

/** @return list<string> */
function rc2ChatInboxHttpChecks(PDO $pdo, string $baseUrl): array
{
    $issues = [];
    $check = static function (bool $ok, string $message) use (&$issues): void {
        if (!$ok) {
            $issues[] = $message;
        }
    };
    $prefix = 'rc2-chat-' . bin2hex(random_bytes(6));
    $email = $prefix . '@example.test';
    $root = $baseUrl . BASE_URL . '/admin/';
    $moderator = $topic = 0;
    $ids = [];
    $oldSetting = getSetting('module_chat', '0');
    try {
        saveSetting('module_chat', '1');
        clearSettingsCache();
        $pdo->prepare("INSERT INTO cms_users (email,password,first_name,last_name,role,is_superadmin,is_confirmed)
            VALUES (?,?,'RC2','Chat','moderator',0,1)")
            ->execute([$email, password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT)]);
        $moderator = (int)$pdo->lastInsertId();
        $session = koraPrimeTestSession(['cms_logged_in' => true, 'cms_user_id' => $moderator,
            'cms_user_role' => 'moderator', 'cms_superadmin' => false]);
        $pdo->prepare('INSERT INTO cms_chat_topics (name,slug) VALUES (?,?)')->execute([$prefix, $prefix]);
        $topic = (int)$pdo->lastInsertId();
        foreach (['public', 'support'] as $type) {
            $ids[] = chatCreateSubmission($pdo, $topic, $prefix, $type, $prefix, $email, $prefix . '-' . $type)['id'];
        }
        [$public, $private] = $ids;
        $get = static fn (string $path): array => fetchUrl($root . $path, $session['cookie'], 0);
        $path = 'chat.php?q=' . $prefix;
        $state = static function (int $id) use ($pdo): array {
            $stmt = $pdo->prepare('SELECT * FROM cms_chat WHERE id = ?');
            $stmt->execute([$id]);
            return $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
        };
        $post = static function (string $handler, array $fields) use ($root, $get, $session, $check, $path): array {
            $csrf = extractHiddenInputValue($get($path)['body'], 'csrf_token');
            $response = postUrl($root . $handler . '.php', ['csrf_token' => $csrf] + $fields, $session['cookie'], 0);
            $check(httpIntegrationStatusCode($response) === 302, 'Chat action must redirect: ' . $handler);
            return $response;
        };
        $first = $get($path)['body'];
        $supportOnly = $get($path . '&type=support')['body'];
        $publicPath = 'chat_message.php?id=' . $public;
        $privatePath = 'chat_message.php?id=' . $private;
        $detail = $get($privatePath)['body'];
        $privateBefore = $state($private);
        $publicBefore = $state($public);
        $revisions = [];
        foreach ($ids as $id) {
            $revisions[$id] = extractHiddenInputValue($first, 'thread_revision[' . $id . ']');
            $check($revisions[$id] === '1' && str_contains($first, 'Vybrat zprávu č. ' . $id . ' od ' . $prefix), 'Chat row lacks revision or distinct name');
        }
        $check(str_contains($first, 'Všechny (2)') && str_contains($first, '?status=read&amp;q=' . $prefix)
            && str_contains($first, 'aria-labelledby="chat-table-caption"') && str_contains($first, 'href="#chat-bulk-form"')
            && !preg_match('~<button[^>]*bulk-action-btn[^>]*disabled~', $first)
            && str_contains($supportOnly, $prefix . '-support') && !str_contains($supportOnly, $prefix . '-public'),
            'Chat filters, accessible table or non-scripted selection broke');
        $check($privateBefore['status'] === 'new' && str_contains($detail, 'Označit jako přečtené')
            && !str_contains($detail, 'name="conversation_type"') && !str_contains($detail, 'name="is_pinned"')
            && !str_contains($detail, 'value="approve"'), 'Reading a private message must not mark it read or offer publication');
        $post('chat_update', ['id' => $private, 'thread_revision' => '1', 'status' => 'handled', 'topic_id' => $topic,
            'internal_note' => 'Should not save', 'conversation_type' => 'public', 'public_visibility' => 'approved', 'is_pinned' => '1']);
        $post('chat_bulk', ['ids' => $ids, 'thread_revision' => $revisions, 'action' => 'approve']);
        $check($state($private) === $privateBefore && $state($public) === $publicBefore, 'Mixed approval or changed private type was accepted');
        $pdo->prepare("UPDATE cms_chat SET conversation_type='public', public_visibility='approved', is_pinned=1, updated_at=updated_at WHERE id=?")->execute([$private]);
        $privateDetail = $get($privatePath)['body'];
        $check(str_contains($privateDetail, 'Nepřipnuto') && !str_contains($privateDetail, 'name="is_pinned"')
            && !str_contains($get($path . '&pin=pinned')['body'], $prefix . '-support'),
            'A stale pin must not be announced or listed for a private message');
        $pdo->prepare('UPDATE cms_chat SET is_pinned=0, updated_at=updated_at WHERE id=?')->execute([$private]);
        $inconsistent = $state($private);
        $check(str_contains($get($path . '&type=support&visibility=hidden')['body'], $prefix . '-support')
            && !str_contains($get($path . '&type=public')['body'], $prefix . '-support')
            && !str_contains($get($path . '%25')['body'], $prefix . '-support'),
            'Support reference must override inconsistent visibility; search wildcards are literal');
        $post('chat_action', ['id' => $private, 'action' => 'pin', 'thread_revision' => '1']);
        $check($state($private) === $inconsistent, 'A referenced private message must not be pinned');
        $pdo->prepare("UPDATE cms_chat SET conversation_type='support', public_visibility='hidden', updated_at=updated_at WHERE id=?")->execute([$private]);
        $post('chat_action', ['id' => $public, 'action' => 'approve', 'thread_revision' => '1']);
        $check(str_contains($get($path)['body'], 'name="action" value="pin"'), 'Approved message needs a pin action');
        $post('chat_update', ['id' => $public, 'thread_revision' => '2', 'topic_id' => $topic, 'status' => 'read',
            'internal_note' => 'Correct my date', 'public_visibility' => 'approved', 'is_pinned' => '1',
            'pinned_until' => '2000-01-01T10:00', 'redirect' => BASE_URL . '/admin/' . $publicPath]);
        $review = $get($publicPath . '&edit_error=1')['body'];
        $check(str_contains($review, 'value="2000-01-01T10:00" aria-invalid="true" aria-describedby="chat-pin-help chat-pin-error"')
            && str_contains($review, 'id="chat-pin-error"') && str_contains($review, 'Correct my date')
            && str_contains($review, 'Nepřipnuto') && str_contains($review, 'aria-describedby="chat-pin-help" checked')
            && str_contains($review, 'value="read" selected') && $state($public)['status'] === 'new',
            'Invalid pin date must retain the draft with a linked field error, without a partial save');
        $post('chat_action', ['id' => $public, 'action' => 'pin', 'thread_revision' => '2']);
        $check((int)($state($public)['is_pinned'] ?? 0) === 1, 'Pin failed');
        $old = extractHiddenInputValue($get($publicPath)['body'], 'thread_revision');
        $check($old === '3' && chatCreatePublicReply($pdo, $public, $prefix, '', 'More context'), 'New public reply failed');
        $withReply = $state($public);
        $post('chat_bulk', ['ids' => $ids, 'action' => 'delete', 'thread_revision' => [$public => $old, $private => '1'], 'confirm_chat_bulk_delete' => '1']);
        $post('chat_update', ['id' => $public, 'thread_revision' => $old, 'topic_id' => $topic, 'status' => 'handled',
            'internal_note' => 'Remember this draft', 'public_visibility' => 'hidden', 'redirect' => BASE_URL . '/admin/' . $publicPath]);
        $conflict = $get($publicPath . '&edit_error=1')['body'];
        $check($state($private) === $privateBefore && $state($public) === $withReply
            && str_contains($conflict, 'id="chat-previous-note" readonly') && str_contains($conflict, 'Remember this draft'),
            'New reply must invalidate bulk deletion and preserve the conflicting note separately');
        $post('chat_action', ['id' => $public, 'thread_revision' => '4', 'action' => 'hide']);
        $hidden = $state($public);
        $check(($hidden['public_visibility'] ?? '') === 'hidden' && !(int)$hidden['is_pinned'] && $hidden['pinned_by_user_id'] === null,
            'Hiding a thread must remove its pin');
        $post('chat_action', ['id' => $private, 'thread_revision' => '1', 'action' => 'read']);
        $post('chat_action', ['id' => $private, 'thread_revision' => '2', 'action' => 'new']);
        $get($privatePath);
        $new = $state($private);
        $check(($new['status'] ?? '') === 'new' && (int)$new['thread_revision'] === 3, 'Explicit unread state did not survive opening detail');
        rc2MessageTopicEditChecks($pdo, $root, 'chat', $topic, $session, $check);
        $review = extractHiddenInputValue($get('chat_topics.php?edit=' . $topic)['body'], 'topic_review');
        $post('chat_topics', ['topic_review' => $review, 'id' => $topic, 'action' => 'delete', 'confirm_chat_topic_delete_' . $topic => '1']);
        $detached = $state($private);
        $check((int)($detached['thread_revision'] ?? 0) === 4 && $detached['topic_id'] === null, 'Removing a topic should invalidate the open editor');
        $reply = $post('chat_reply', ['id' => $private, 'thread_revision' => '3', 'subject' => 'Draft', 'message' => 'Stale message',
            'confirm_chat_reply_send_' . $private => '1', 'redirect' => BASE_URL . '/admin/' . $privatePath]);
        $retry = $get($privatePath . '&reply=conflict')['body'];
        $check(str_contains(responseLocationHeaderValue($reply['headers']), 'reply=conflict')
            && str_contains($retry, 'Stale message') && $state($private) === $detached, 'Stale outbound reply must not send or discard the draft');
    } finally {
        saveSetting('module_chat', $oldSetting);
        clearSettingsCache();
        foreach ($ids as $id) {
            deleteChatMessage($pdo, $id);
        }
        if ($topic) {
            $pdo->prepare('DELETE FROM cms_chat_topics WHERE id = ? AND slug = ?')->execute([$topic, $prefix]);
        }
        if ($moderator) {
            $pdo->prepare('DELETE FROM cms_log WHERE user_id = ?')->execute([$moderator]);
            $pdo->prepare('DELETE FROM cms_users WHERE id = ?')->execute([$moderator]);
        }
    }

    return $issues;
}

/** @return list<string> */
function rc2CommentModerationHttpChecks(PDO $pdo, string $baseUrl): array
{
    $issues = [];
    $prefix = 'rc2-discussion-' . bin2hex(random_bytes(5));
    $root = $baseUrl . BASE_URL;
    $blog = $article = $moderator = 0;
    $settings = [];
    $check = static function (bool $ok, string $message) use (&$issues): void {
        if (!$ok) {
            $issues[] = $message;
        }
    };
    try {
        foreach (['module_blog' => '1', 'comment_notify_author_approve' => '0'] as $name => $value) {
            $settings[$name] = getSetting($name, '0');
            saveSetting($name, $value);
        }
        clearSettingsCache();
        $pdo->prepare("INSERT INTO cms_users (email,password,first_name,last_name,role,is_superadmin,is_confirmed)
            VALUES (?,?,'RC2','Comments','moderator',0,1)")
            ->execute([$prefix . '@example.test', password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT)]);
        $moderator = (int)$pdo->lastInsertId();
        $session = koraPrimeTestSession(['cms_logged_in' => true, 'cms_user_id' => $moderator,
            'cms_user_role' => 'moderator', 'cms_superadmin' => false]);
        $pdo->prepare('INSERT INTO cms_blogs (name,slug) VALUES (?,?)')->execute([$prefix, $prefix]);
        $blog = (int)$pdo->lastInsertId();
        $pdo->prepare("INSERT INTO cms_articles (blog_id,title,slug,content,status) VALUES (?,?,'discussion','Text','published')")
            ->execute([$blog, $prefix]);
        $article = (int)$pdo->lastInsertId();
        $insert = $pdo->prepare("INSERT INTO cms_comments (article_id,author_name,author_email,content,status,is_approved,created_at)
            VALUES (?,?,?,?,?,?,'2026-01-02 12:00:00')");
        $ids = [];
        for ($i = 1; $i <= 23; $i++) {
            $insert->execute([$article, $prefix, $prefix . '@example.test', 'Komentář [' . $i . ']',
                $i === 23 ? 'pending' : 'approved', $i === 23 ? 0 : 1]);
            $ids[$i] = (int)$pdo->lastInsertId();
        }
        $publicPath = '/' . $prefix . '/discussion';
        $first = fetchUrl($root . $publicPath, '', 0);
        $views = static fn (): int => (int)$pdo->query("SELECT view_count FROM cms_articles WHERE id={$article}")->fetchColumn();
        $before = $views();
        $last = fetchUrl($root . $publicPath . '?strana=2', '', 0);
        $result = fetchUrl($root . $publicPath . '?komentar=approved', '', 0);
        $check(httpIntegrationStatusCode($first) === 200 && httpIntegrationStatusCode($last) === 200
            && str_contains($first['body'], 'Komentáře (22)') && str_contains($first['body'], 'Komentář [20]')
            && !str_contains($first['body'], 'Komentář [21]') && str_contains($first['body'], '?strana=2#komentare-nadpis')
            && str_contains($last['body'], 'Komentář [21]') && !str_contains($last['body'], 'Komentář [20]')
            && str_contains($last['body'], 'Stránkování komentářů') && str_contains($last['body'], '?strana=1#komentare-nadpis')
            && str_contains($result['body'], 'Komentář [22]') && !str_contains($last['body'], 'Komentář [23]')
            && !str_contains($last['body'], $prefix . '@example.test') && $views() === $before,
            'Public discussion leaked data, lost pagination/anchors or inflated views.');
        $path = '/admin/comments.php?filter=all&q=' . $prefix;
        $returnPath = BASE_URL . $path . '&strana=2';
        $list = fetchUrl($root . $path, $session['cookie'], 0);
        $older = fetchUrl($baseUrl . $returnPath, $session['cookie'], 0);
        $check(httpIntegrationStatusCode($list) === 200 && httpIntegrationHeaderContains($list, 'Cache-Control', 'no-store')
            && str_contains($list['body'], 'Všechny (23)') && str_contains($list['body'], 'Schválené (22)')
            && str_contains($list['body'], 'comments.php?filter=spam&amp;q=' . $prefix)
            && str_contains($list['body'], 'Komentář [4]') && !str_contains($list['body'], 'Komentář [3]')
            && str_contains($older['body'], 'Komentář [3]') && !str_contains($older['body'], 'Komentář [4]')
            && str_contains($older['body'], 'value="' . h($returnPath) . '"')
            && str_contains($older['body'], 'name="expected_status[' . $ids[1] . ']" value="approved"')
            && str_contains($older['body'], 'aria-labelledby="comments-table-caption"')
            && str_contains($older['body'], 'Vybrat komentář č. ' . $ids[1])
            && str_contains($older['body'], 'href="#bulk-form"') && str_contains($older['body'], 'Stránkování moderace komentářů')
            && !preg_match('~<button[^>]*bulk-action-btn[^>]*disabled~', $older['body']),
            'Moderation must retain filter, search, stable page, accessible labels and usable no-script actions.');
        $post = static function (string $endpoint, array $fields) use ($session, $root, $returnPath): array {
            return postUrl($root . '/admin/' . $endpoint, $fields + ['csrf_token' => $session['csrf'], 'redirect' => $returnPath], $session['cookie'], 0);
        };
        $states = static fn (): array => $pdo->query("SELECT id, status FROM cms_comments WHERE article_id={$article} ORDER BY id")->fetchAll(PDO::FETCH_KEY_PAIR);
        $change = ['ids' => [$ids[1], $ids[2]], 'action' => 'trash', 'expected_status' => [$ids[1] => 'approved', $ids[2] => 'approved']];
        $original = $states();
        foreach (['comment_bulk.php', 'comment_action.php', 'comment_approve.php', 'comment_delete.php'] as $endpoint) {
            $check(httpIntegrationStatusCode(fetchUrl($root . '/admin/' . $endpoint, $session['cookie'], 0)) === 405,
                'Moderation must reject GET: ' . $endpoint);
        }
        $invalid = requestRawUrl('POST', $root . '/admin/comment_bulk.php', http_build_query(['csrf_token' => 'invalid'] + $change),
            'application/x-www-form-urlencoded', $session['cookie'], 0);
        $check(httpIntegrationStatusCode($invalid) === 403 && $states() === $original, 'Moderation accepted invalid CSRF.');
        foreach ([['ids' => [$ids[1], 'bad']], ['ids' => [$ids[1], [$ids[2]]]], ['expected_status' => [$ids[1] => 'approved']],
            ['action' => 'delete'], ['ids' => [$ids[1], $ids[2] . 'x']]] as $fields) {
            $post('comment_bulk.php', $fields + $change);
            $check($states() === $original, 'Malformed or unconfirmed selection caused partial writes.');
        }
        $pdo->prepare("UPDATE cms_comments SET status='spam', is_approved=0 WHERE id=?")->execute([$ids[2]]);
        $snapshot = $states();
        $post('comment_bulk.php', $change);
        $post('comment_bulk.php', ['action' => 'delete', 'confirm_comment_bulk_delete' => '1'] + $change);
        $post('comment_action.php', ['id' => $ids[2], 'action' => 'delete', 'expected_status' => 'approved', 'confirm_comment_delete_' . $ids[2] => '1']);
        $post('comment_approve.php', ['id' => $ids[2]]);
        $check($states() === $snapshot, 'Stale selection changed or removed comments.');
        $change['expected_status'][$ids[2]] = 'spam';
        $response = $post('comment_bulk.php', $change);
        $after = $states();
        $check(responseHasLocationHeader($response['headers'], $returnPath, $baseUrl)
            && $after[$ids[1]] === 'trash' && $after[$ids[2]] === 'trash' && $after[$ids[3]] === 'approved'
            && (int)$pdo->query("SELECT COUNT(*) FROM cms_comments WHERE article_id={$article} AND is_approved=1")->fetchColumn() === 20,
            'Bulk moderation failed to synchronize status or return to the correct page.');
        $pdo->prepare('DELETE FROM cms_comments WHERE id=?')->execute([$ids[1]]);
        $post('comment_bulk.php', ['action' => 'approve', 'expected_status' => [$ids[1] => 'trash', $ids[2] => 'trash']] + $change);
        $check($states()[$ids[2]] === 'trash', 'Missing comment must abort the complete selection.');
        $approval = ['action' => 'approve', 'ids' => [$ids[2], $ids[23]],
            'expected_status' => [$ids[2] => 'trash', $ids[23] => 'pending']];
        $snapshot = $states();
        $reset = "status='published', publish_at=NULL, unpublish_at=NULL, deleted_at=NULL";
        foreach (["status='draft'", 'publish_at=DATE_ADD(NOW(), INTERVAL 1 DAY)',
            'unpublish_at=DATE_SUB(NOW(), INTERVAL 1 DAY)', 'deleted_at=NOW()'] as $hidden) {
            $pdo->exec("UPDATE cms_articles SET {$reset} WHERE id={$article}");
            $pdo->exec("UPDATE cms_articles SET {$hidden} WHERE id={$article}");
            $post('comment_bulk.php', $approval);
            $check($states() === $snapshot, 'Approval accepted a non-public article: ' . $hidden);
        }
        $hiddenList = fetchUrl($root . '/admin/comments.php?filter=pending&q=' . $prefix, $session['cookie'], 0);
        $check(str_contains($hiddenList['body'], 'Článek není veřejně dostupný.')
            && !str_contains($hiddenList['body'], 'href="' . BASE_URL . $publicPath . '"')
            && !str_contains($hiddenList['body'], 'name="action" value="approve"'),
            'Moderator needs a reason instead of unavailable individual approval or a broken article link.');
        $pdo->exec("UPDATE cms_articles SET {$reset} WHERE id={$article}");
        $post('comment_bulk.php', $approval);
        $check((int)$pdo->query("SELECT COUNT(*) FROM cms_comments WHERE article_id={$article} AND status='approved' AND is_approved=1")->fetchColumn() === 22,
            'Publishing the parent article must allow approval again.');
    } finally {
        foreach ($settings as $key => $value) {
            saveSetting($key, $value);
        }
        clearSettingsCache();
        if ($article > 0) {
            $pdo->prepare('DELETE FROM cms_comments WHERE article_id=?')->execute([$article]);
            $pdo->prepare('DELETE FROM cms_articles WHERE id=?')->execute([$article]);
        }
        if ($blog > 0) {
            $pdo->prepare('DELETE FROM cms_blogs WHERE id=?')->execute([$blog]);
        }
        if ($moderator > 0) {
            $pdo->prepare('DELETE FROM cms_users WHERE id=?')->execute([$moderator]);
        }
    }

    return $issues;
}

/** @return list<string> */
function rc2ReviewQueueHttpChecks(PDO $pdo, string $baseUrl): array
{
    $issues = [];
    $prefix = 'rc2-queue-' . bin2hex(random_bytes(5));
    $admin = $baseUrl . BASE_URL . '/admin/';
    $settings = [];
    $records = [];
    $insert = static function (string $table, array $fields) use ($pdo, &$records): int {
        $columns = implode(',', array_keys($fields));
        $marks = implode(',', array_fill(0, count($fields), '?'));
        $pdo->prepare("INSERT INTO {$table} ({$columns}) VALUES ({$marks})")->execute(array_values($fields));
        $id = (int)$pdo->lastInsertId();
        $records[] = [$table, $id];
        return $id;
    };
    $check = static function (bool $ok, string $message) use (&$issues): void {
        if (!$ok) {
            $issues[] = $message;
        }
    };
    try {
        foreach (['blog', 'gallery', 'podcast', 'recipes', 'reservations'] as $module) {
            $key = 'module_' . $module;
            $settings[$key] = getSetting($key, '0');
            saveSetting($key, '1');
        }
        clearSettingsCache();
        $sessions = [];
        foreach (['admin', 'moderator', 'booking_manager'] as $role) {
            $account = $insert('cms_users', ['email' => $prefix . '-' . $role . '@example.test',
                'password' => password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT), 'first_name' => 'RC2',
                'last_name' => 'Review', 'role' => $role, 'is_superadmin' => 0, 'is_confirmed' => 1]);
            $sessions[$role] = koraPrimeTestSession(['cms_logged_in' => true, 'cms_user_id' => $account,
                'cms_user_role' => $role, 'cms_superadmin' => false]);
        }
        $get = static function (string $path, string $role = 'admin') use ($admin, $sessions, $check): string {
            $response = fetchUrl($admin . $path, $sessions[$role]['cookie'], 0);
            $check(httpIntegrationStatusCode($response) === 200 && httpIntegrationHeaderContains($response, 'Cache-Control', 'no-store'),
                'Review page unavailable or cacheable: ' . $path);
            return $response['body'];
        };
        $post = static function (string $path, array $fields, string $role = 'admin') use ($admin, $sessions, $check): void {
            $response = postUrl($admin . $path, ['csrf_token' => $sessions[$role]['csrf']] + $fields, $sessions[$role]['cookie'], 0);
            $check(httpIntegrationStatusCode($response) === 302, 'Review action failed: ' . $path);
        };
        $named = ['name' => $prefix, 'slug' => $prefix];
        $pending = ['status' => 'pending', 'created_at' => '2098-01-01 10:00:00'];
        $blog = $insert('cms_blogs', $named);
        $album = $insert('cms_gallery_albums', $named + $pending);
        $photo = $insert('cms_gallery_photos', ['album_id' => $album, 'filename' => $prefix . '.jpg',
            'title' => $prefix . '-photo', 'slug' => $prefix] + $pending);
        $insert('cms_podcast_shows', ['title' => $prefix . '-show', 'slug' => $prefix] + $pending);
        $recipeCategory = $insert('cms_recipe_categories', $named);
        $recipe = $insert('cms_recipes', ['category_id' => $recipeCategory, 'title' => $prefix . '-recipe', 'slug' => $prefix] + $pending);
        $pages = [];
        for ($i = 0; $i < 22; $i++) {
            $pages[] = $insert('cms_pages', ['title' => $prefix . '-page-' . $i, 'slug' => $prefix . '-' . $i,
                'blog_id' => $i === 21 ? $blog : null, 'is_published' => 0] + $pending);
        }
        $article = $insert('cms_articles', ['blog_id' => $blog, 'title' => $prefix, 'slug' => 'text', 'content' => 'Text']);
        $comment = $insert('cms_comments', ['article_id' => $article, 'author_name' => $prefix . '-author',
            'content' => str_repeat('text ', 60) . '<konec>'] + $pending);
        $resource = $insert('cms_res_resources', $named);
        $booking = $insert('cms_res_bookings', ['resource_id' => $resource, 'guest_name' => $prefix . '-guest',
            'booking_date' => date('Y-m-d', strtotime('+1 day')), 'start_time' => '00:01', 'end_time' => '00:30']);

        $queue = 'review_queue.php?scope=content&type=';
        $first = $get($queue . 'pages');
        $last = $get($queue . 'pages&strana=2');
        $check(str_contains($first, 'type=pages&amp;strana=2') && str_contains($first, 'Stránkování: Stránky')
            && str_contains($first, $prefix . '-page-21') && !str_contains($first, $prefix . '-page-0')
            && str_contains($last, 'Schválit<span class="sr-only">: Stránky, ' . $prefix . '-page-0, č. ' . $pages[0])
            && !str_contains($last, $prefix . '-page-21') && str_contains($last, 'aria-labelledby="queue-content-caption"'),
            'Pending content must page by ID on equal dates, retain type and name each action.');
        $mixed = $get('review_queue.php?scope[]=all&type[]=pages');
        $dashboard = $get('index.php');
        $check(preg_match('~Vše \(([0-9]+)\)~u', $mixed, $total) === 1 && (int)$total[1] >= 28
            && str_contains($dashboard, 'Máte <strong>' . $total[1] . '</strong> položek')
            && str_contains($dashboard, 'scope=content&amp;type=gallery_photos')
            && str_contains($first, '>' . $total[1] . ' čekajících položek</span>'),
            'Dashboard, filtered header and review queue must agree on accessible totals.');
        foreach (['content', 'comments', 'reservations'] as $group) {
            $caption = 'queue-' . $group . '-caption';
            $check(substr_count($mixed, 'aria-labelledby="' . $caption . '"') === 1 && substr_count($mixed, 'id="' . $caption . '"') === 1,
                'Missing or duplicate review table label: ' . $group);
        }
        foreach (['gallery_albums', 'gallery_photos', 'podcast_shows', 'recipes'] as $type) {
            $check(str_contains($mixed, 'scope=content&amp;type=' . $type), 'Missing summary link for ' . $type);
        }
        $check(str_contains($get($queue . 'podcast_shows'), $prefix . '-show'), 'Pending podcast show missing.');
        $recipes = $get($queue . 'recipes');
        $check(str_contains($recipes, 'recipe_form.php?id=' . $recipe . '"') && !str_contains($recipes, 'action="approve.php"'),
            'Recipes must pass through the editor before publication.');
        $check(str_contains($get($queue . 'gallery_photos'), 'gallery_photo_form.php?id=' . $photo . '&amp;album_id=' . $album),
            'Pending photo missing link to the correct album.');
        $pdo->prepare('UPDATE cms_gallery_albums SET deleted_at=NOW() WHERE id=?')->execute([$album]);
        $post('approve.php', ['module' => 'gallery_photos', 'id' => $photo]);
        $check(!str_contains($get($queue . 'gallery_photos'), $prefix . '-photo')
            && $pdo->query("SELECT status FROM cms_gallery_photos WHERE id={$photo}")->fetchColumn() === 'pending',
            'A photo of a trashed album was shown or approved.');
        $bookingView = $get('review_queue.php?scope=reservations', 'booking_manager');
        $check(str_contains($bookingView, 'res_booking_detail.php?id=' . $booking . '&amp;redirect=')
            && !str_contains($bookingView, 'action="res_booking_save.php"') && !str_contains($bookingView, 'queue-content-heading'),
            'Booking decisions must use the detail with confirmation, scoped to the role.');
        $returnPath = BASE_URL . '/admin/review_queue.php?scope=reservations';
        $detail = $get('res_booking_detail.php?id=' . $booking . '&redirect=' . rawurlencode($returnPath), 'booking_manager');
        $check(str_contains($detail, 'href="' . h($returnPath) . '"') && str_contains($detail, 'Zpět do fronty ke schválení')
            && str_contains($detail, 'name="confirm_reservation_status_approve"') && str_contains($detail, 'name="confirm_reservation_status_reject"'),
            'Reservation detail must name the queue return path and offer confirmation for both decisions.');
        $comments = $get('review_queue.php?scope=comments', 'moderator');
        $href = 'href="' . BASE_URL . '/' . $prefix . '/text"';
        $check(str_contains($comments, $href) && str_contains($comments, '&lt;konec&gt;')
            && str_contains($comments, 'name="expected_status" value="pending"') && !str_contains($comments, $prefix . '-recipe')
            && str_contains($get('comments.php?q=' . $prefix, 'moderator'), $href),
            'Comment moderation needs the full escaped text and the correct non-default blog link.');
        $context = lockPublicCommentsForApproval($pdo, [$comment]);
        $check((int)($context[0]['blog_id'] ?? 0) === $blog, 'Comment notification lacks blog context.');
        $decision = ['id' => $comment, 'expected_status' => 'pending', 'redirect' => BASE_URL . '/admin/review_queue.php?scope=comments'];
        $post('comment_action.php', ['action' => 'spam'] + $decision, 'moderator');
        $post('comment_action.php', ['action' => 'approve'] + $decision, 'moderator');
        $check($pdo->query("SELECT status FROM cms_comments WHERE id={$comment}")->fetchColumn() === 'spam'
            && str_contains($get('review_queue.php?scope=comments', 'moderator'), 'mezitím změnil jeho stav'),
            'Stale comment moderation must report a conflict without changing the new state.');
        saveSetting('module_blog', '0');
        clearSettingsCache();
        $post('approve.php', ['module' => 'pages', 'id' => $pages[21]]);
        $post('approve.php', ['module' => 'pages', 'id' => $pages[20]]);
        $filtered = $get($queue . 'pages');
        $check(!str_contains($filtered, $prefix . '-page-21') && str_contains($filtered, $prefix . '-page-19')
            && $pdo->query("SELECT status FROM cms_pages WHERE id={$pages[21]}")->fetchColumn() === 'pending'
            && $pdo->query("SELECT status FROM cms_pages WHERE id={$pages[20]}")->fetchColumn() === 'published',
            'Disabling the blog must exclude blog pages without blocking global pages.');
        $lastPage = $get($queue . 'pages&strana=999999');
        $check(str_contains($lastPage, 'Obsah čekající na schválení: Stránky')
            && !str_contains($lastPage, 'Zatím nic ke schválení.') && !str_contains($lastPage, 'strana=999999'),
            'After approval the content type must survive and an out-of-range page must clamp to the last available page.');
    } finally {
        foreach ($settings as $key => $value) {
            saveSetting($key, $value);
        }
        clearSettingsCache();
        foreach (array_reverse($records) as [$table, $id]) {
            $pdo->prepare("DELETE FROM {$table} WHERE id=?")->execute([$id]);
        }
    }

    return $issues;
}

/** @return list<string> */
function rc2ModuleRevisionHttpChecks(PDO $pdo, string $baseUrl): array
{
    $issues = [];
    $users = [];
    $articles = [];
    $blogId = 0;
    $newsId = 0;
    $pollId = 0;
    $placeId = 0;
    $prefix = 'rc2-revisions-' . bin2hex(random_bytes(5));
    $settings = [];
    foreach (['blog', 'news', 'polls', 'places'] as $module) {
        $settings['module_' . $module] = getSetting('module_' . $module, '0');
    }
    $check = static function (string $path, string $cookie, int $status, bool $visible) use ($baseUrl, $prefix, &$issues): void {
        $response = fetchUrl($baseUrl . BASE_URL . $path, $cookie, 0);
        if (httpIntegrationStatusCode($response) !== $status
            || str_contains($response['body'], $prefix . '-secret') !== $visible
            || ($status !== 302 && !httpIntegrationHeaderContains($response, 'Cache-Control', 'no-store'))) {
            $issues[] = $path . ': wrong authorization, leaked/missing revision, or missing private headers';
        }
    };
    try {
        foreach ($settings as $key => $value) {
            saveSetting($key, '1');
        }
        clearSettingsCache();
        $sessions = [];
        foreach (['author', 'editor', 'moderator'] as $role) {
            $pdo->prepare("INSERT INTO cms_users (email,password,first_name,last_name,role,is_superadmin,is_confirmed)
                VALUES (?,?,'RC2','Revision',?,0,1)")
                ->execute([$prefix . '-' . $role . '@example.test', password_hash('RC2-test-only-123!', PASSWORD_DEFAULT), $role]);
            $users[$role] = (int)$pdo->lastInsertId();
            $sessions[$role] = koraPrimeTestSession(['cms_logged_in' => true, 'cms_user_id' => $users[$role],
                'cms_user_role' => $role, 'cms_superadmin' => false]);
        }
        $pdo->prepare('INSERT INTO cms_blogs (name,slug) VALUES (?,?)')->execute([$prefix, $prefix]);
        $blogId = (int)$pdo->lastInsertId();
        $pdo->prepare("INSERT INTO cms_blog_members (blog_id,user_id,member_role) VALUES (?,?,'author')")
            ->execute([$blogId, $users['author']]);
        foreach (['author', 'editor'] as $role) {
            $pdo->prepare("INSERT INTO cms_articles (blog_id,author_id,title,slug,content,status) VALUES (?,?,?,?,?,'draft')")
                ->execute([$blogId, $users[$role], $prefix, $prefix . '-' . $role, 'Draft']);
            $articles[$role] = (int)$pdo->lastInsertId();
        }
        $pdo->prepare("INSERT INTO cms_news (title,slug,content,author_id,status) VALUES (?,?,?,?,'draft')")
            ->execute([$prefix, $prefix, 'Draft', $users['editor']]);
        $newsId = (int)$pdo->lastInsertId();
        $pdo->prepare('INSERT INTO cms_polls (question,slug) VALUES (?,?)')->execute([$prefix, $prefix]);
        $pollId = (int)$pdo->lastInsertId();
        $pdo->prepare('INSERT INTO cms_places (name,slug) VALUES (?,?)')->execute([$prefix, $prefix]);
        $placeId = (int)$pdo->lastInsertId();
        $targets = [['article', $articles['author']], ['article', $articles['editor']],
            ['news', $newsId], ['poll', $pollId], ['place', $placeId]];
        foreach ($targets as [$type, $id]) {
            $pdo->prepare('INSERT INTO cms_revisions (entity_type,entity_id,field_name,old_value,new_value) VALUES (?,?,?,?,?)')
                ->execute([$type, $id, 'content', $prefix . '-secret', 'Changed']);
            $path = '/admin/revisions.php?type=' . $type . '&id=' . $id;
            $check($path, '', 302, false);
            $check($path, $sessions['editor']['cookie'], 200, true);
            $check($path, $sessions['moderator']['cookie'], 403, false);
            $owned = $type === 'article' && $id === $articles['author'];
            $check($path, $sessions['author']['cookie'], $owned ? 200 : 403, $owned);
        }
        foreach ($targets as [$type, $id]) {
            $module = ['article' => 'articles', 'news' => 'news', 'poll' => 'polls', 'place' => 'places'][$type];
            $table = ['article' => 'cms_articles', 'news' => 'cms_news', 'poll' => 'cms_polls', 'place' => 'cms_places'][$type];
            $response = postUrl($baseUrl . BASE_URL . '/admin/trash.php', [
                'csrf_token' => $sessions['editor']['csrf'], 'module' => $module, 'id' => $id,
                'action' => 'purge', 'confirm_permanent_delete' => '1',
            ], $sessions['editor']['cookie'], 0);
            $parent = $pdo->prepare("SELECT COUNT(*) FROM {$table} WHERE id=? AND deleted_at IS NULL");
            $parent->execute([$id]);
            $revision = $pdo->prepare('SELECT COUNT(*) FROM cms_revisions WHERE entity_type=? AND entity_id=?');
            $revision->execute([$type, $id]);
            if (httpIntegrationStatusCode($response) !== 302
                || !responseHasLocationHeader($response['headers'], BASE_URL . '/admin/trash.php?err=invalid_action', $baseUrl)
                || (int)$parent->fetchColumn() !== 1 || (int)$revision->fetchColumn() !== 1) {
                $issues[] = $module . ': confirmed trash purge damaged an active fixture or its revision';
            }
        }
        $articleId = $articles['author'];
        $history = '/admin/revisions.php?type=article&id=' . $articleId;
        $url = $baseUrl . BASE_URL . $history;
        $cookie = $sessions['author']['cookie'];
        $title = 'Žluťoučký <pokus> & "citace"';
        $pdo->prepare('UPDATE cms_articles SET title = ? WHERE id = ?')->execute([$title, $articleId]);
        $pdo->prepare("UPDATE cms_users SET first_name = '', last_name = '' WHERE id = ?")->execute([$users['editor']]);
        $addRevision = $pdo->prepare("INSERT INTO cms_revisions
            (entity_type,entity_id,field_name,old_value,new_value,user_id,created_at)
            VALUES ('article',?,?,?,?,?,'2020-03-01 09:00:00')");
        $long = str_repeat('Dlouhý text & obsah. ', 600);
        $addRevision->execute([$articleId, 'content', $long . 'konec před', $long . 'konec po', $users['editor']]);
        $longId = (int)$pdo->lastInsertId();
        for ($i = 1; $i <= 49; $i++) {
            $addRevision->execute([$articleId, 'title', 'před ' . $i, $title, $users['editor']]);
        }
        $addRevision->execute([$articleId, 'preview_token', $prefix . '-token', 'token', null]);
        $tokenId = (int)$pdo->lastInsertId();
        $first = fetchUrl($url, $cookie, 0);
        $last = fetchUrl($url . '&strana=3', $cookie, 0);
        $escapedTitle = h('Historie revizí – ' . $title . ' (strana 1 z 3)');
        if (httpIntegrationStatusCode($first) !== 200 || !str_contains($first['body'], '<title>' . $escapedTitle)
            || !str_contains($first['body'], '<h1>' . $escapedTitle . '</h1>')
            || !str_contains($first['body'], 'Celkem změn polí: 51.')
            || !str_contains($first['body'], 'Stránkování historie revizí')
            || !str_contains($first['body'], h(BASE_URL . $history . '&strana=2'))
            || !str_contains($first['body'], 'Uživatel č. ' . $users['editor'])
            || str_contains($first['body'] . $last['body'], $prefix . '-editor@example.test')
            || str_contains($first['body'] . $last['body'], $prefix . '-token')
            || str_contains($first['body'], 'id="revize-' . $longId . '"')
            || httpIntegrationStatusCode($last) !== 200
            || !str_contains($last['body'], 'id="revize-' . $longId . '"')
            || !str_contains($last['body'], h(BASE_URL . $history . '&revize=' . $longId . '&strana=3'))
            || str_contains($last['body'], 'Dlouhý text')) {
            $issues[] = 'Revision list must escape headings once, omit email/tokens, page by date and ID and defer long values.';
        }
        $detail = fetchUrl($url . '&revize=' . $longId . '&strana=3', $cookie, 0);
        if (httpIntegrationStatusCode($detail) !== 200 || !httpIntegrationHeaderContains($detail, 'Cache-Control', 'no-store')
            || !str_contains($detail['body'], h(BASE_URL . $history . '&strana=3#revize-' . $longId))
            || !str_contains($detail['body'], 'Původní hodnota') || !str_contains($detail['body'], 'Nová hodnota')
            || !str_contains(strip_tags($detail['body']), h($long . 'konec před'))
            || !str_contains(strip_tags($detail['body']), h($long . 'konec po'))
            || str_contains($detail['body'], $prefix . '-editor@example.test')) {
            $issues[] = 'Revision comparison must include both complete values, private headers and the correct return anchor.';
        }
        foreach (['before', 'after'] as $side) {
            if (substr_count($detail['body'], 'id="revision-' . $side . '"') !== 1
                || !str_contains($detail['body'], 'href="#revision-' . $side . '"')
                || !str_contains($detail['body'], 'aria-labelledby="revision-' . $side . '-heading"')
                || substr_count($detail['body'], 'id="revision-' . $side . '-heading"') !== 1) {
                $issues[] = 'Revision comparison needs a unique jump target and a named section for ' . $side;
            }
        }
        foreach ([$url . '&revize=' . $tokenId, $url . '&revize[]=1',
            $baseUrl . BASE_URL . '/admin/revisions.php?type=article&id=' . $articles['editor'] . '&revize=' . $longId,
            $baseUrl . BASE_URL . '/admin/revisions.php?type=place&id=' . $placeId . '&revize=' . $longId] as $unavailableUrl) {
            $unavailable = fetchUrl($unavailableUrl, $sessions['editor']['cookie'], 0);
            if (httpIntegrationStatusCode($unavailable) !== 404 || str_contains($unavailable['body'], $prefix . '-token')
                || str_contains($unavailable['body'], 'Dlouhý text') || !str_contains($unavailable['body'], 'Zpět na historii revizí')) {
                $issues[] = 'Revision detail must not load a token, malformed selection or unrelated changes.';
            }
        }
        $check($history . '&revize=' . $longId, $sessions['moderator']['cookie'], 403, false);
        $post = postUrl($url, [], $cookie, 0);
        if (httpIntegrationStatusCode($post) !== 405) {
            $issues[] = 'Revision history must be read-only.';
        }
        saveSetting('module_blog', '0');
        clearSettingsCache();
        $check('/admin/revisions.php?type=article&id=' . $articles['author'], $sessions['editor']['cookie'], 403, false);
        $check($history . '&revize=' . $longId, $cookie, 403, false);
    } finally {
        foreach ($settings as $key => $value) {
            saveSetting($key, $value);
        }
        clearSettingsCache();
        foreach ($articles as $id) {
            $pdo->prepare("DELETE FROM cms_revisions WHERE entity_type='article' AND entity_id=?")->execute([$id]);
            $pdo->prepare('DELETE FROM cms_articles WHERE id=?')->execute([$id]);
        }
        foreach ([['news', 'cms_news', $newsId], ['poll', 'cms_polls', $pollId], ['place', 'cms_places', $placeId]] as [$type, $table, $id]) {
            if ($id > 0) {
                $pdo->prepare('DELETE FROM cms_revisions WHERE entity_type=? AND entity_id=?')->execute([$type, $id]);
                $pdo->prepare("DELETE FROM {$table} WHERE id=?")->execute([$id]);
            }
        }
        if ($blogId > 0) {
            $pdo->prepare('DELETE FROM cms_blog_members WHERE blog_id=?')->execute([$blogId]);
            $pdo->prepare('DELETE FROM cms_blogs WHERE id=?')->execute([$blogId]);
        }
        foreach ($users as $id) {
            $pdo->prepare('DELETE FROM cms_users WHERE id=?')->execute([$id]);
        }
    }
    return $issues;
}

/** @return list<string> */
function rc2TrashHttpChecks(PDO $pdo, string $baseUrl, array $adminSession): array
{
    $issues = [];
    $fixtures = [];
    $prefix = 'rc2-trash-' . bin2hex(random_bytes(6));
    $trigger = 'rc2_trash_' . bin2hex(random_bytes(6));
    $triggerCreated = false;
    $foodOrderId = 0;
    $insert = static function (string $module, string $table, string $type, array $fields) use ($pdo, $prefix, &$fixtures): int {
        $fields['slug'] = $prefix . '-' . $module;
        $columns = implode(',', array_keys($fields));
        $placeholders = implode(',', array_fill(0, count($fields), '?'));
        $pdo->prepare("INSERT INTO {$table} ({$columns}) VALUES ({$placeholders})")->execute(array_values($fields));
        $id = (int)$pdo->lastInsertId();
        $fixtures[] = ['module' => $module, 'table' => $table, 'type' => $type, 'id' => $id, 'slug' => $fields['slug']];
        $pdo->prepare('INSERT INTO cms_revisions (entity_type,entity_id,field_name,old_value,new_value) VALUES (?,?,?,?,?)')
            ->execute([$type, $id, 'content', $prefix, 'Changed']);
        return $id;
    };
    $snapshot = static function (array $fixture) use ($pdo): array {
        $parent = $pdo->prepare('SELECT * FROM ' . $fixture['table'] . ' WHERE id=?');
        $parent->execute([$fixture['id']]);
        $revisions = $pdo->prepare('SELECT * FROM cms_revisions WHERE entity_type=? AND entity_id=? ORDER BY id');
        $revisions->execute([$fixture['type'], $fixture['id']]);
        $rows = ['parent' => $parent->fetchAll(), 'revisions' => $revisions->fetchAll()];
        $children = match ($fixture['module']) {
            'food_cards' => ['cms_food_sections' => 'card_id', 'cms_food_items' => 'card_id',
                'cms_food_item_variants' => 'card_id', 'cms_food_orders' => 'card_id'],
            'podcasts' => ['cms_podcast_chapters' => 'episode_id'],
            'podcast_shows' => ['cms_podcasts' => 'show_id'],
            'gallery_albums' => ['cms_gallery_photos' => 'album_id'],
            default => [],
        };
        foreach ($children as $table => $column) {
            $stmt = $pdo->prepare("SELECT * FROM {$table} WHERE {$column}=? ORDER BY id");
            $stmt->execute([$fixture['id']]);
            $rows[$table] = $stmt->fetchAll();
        }
        if ($fixture['module'] === 'food_cards') {
            $stmt = $pdo->prepare('SELECT i.* FROM cms_food_order_items i INNER JOIN cms_food_orders o ON o.id=i.order_id WHERE o.card_id=? ORDER BY i.id');
            $stmt->execute([$fixture['id']]);
            $rows['cms_food_order_items'] = $stmt->fetchAll();
        }
        return $rows;
    };
    $purge = static function (array $fixture, bool $confirmed = true) use ($baseUrl, $adminSession): array {
        return postUrl($baseUrl . BASE_URL . '/admin/trash.php', [
            'csrf_token' => $adminSession['csrf'], 'module' => $fixture['module'], 'id' => $fixture['id'],
            'action' => 'purge', 'confirm_permanent_delete' => $confirmed ? '1' : '0',
        ], $adminSession['cookie'], 0);
    };
    try {
        $albumId = $insert('gallery_albums', 'cms_gallery_albums', 'gallery_album', ['name' => $prefix]);
        $insert('gallery_photos', 'cms_gallery_photos', 'gallery_photo', ['album_id' => $albumId, 'filename' => $prefix . '.jpg']);
        $showId = $insert('podcast_shows', 'cms_podcast_shows', 'podcast_show', ['title' => $prefix]);
        $episodeId = $insert('podcasts', 'cms_podcasts', 'podcast_episode', ['show_id' => $showId, 'title' => $prefix]);
        $pdo->prepare('INSERT INTO cms_podcast_chapters (episode_id,title) VALUES (?,?)')->execute([$episodeId, $prefix]);
        $foodId = $insert('food_cards', 'cms_food_cards', 'food', ['title' => $prefix]);
        $foodFixture = $fixtures[count($fixtures) - 1];
        $pdo->prepare('INSERT INTO cms_food_sections (card_id,title) VALUES (?,?)')->execute([$foodId, $prefix]);
        $sectionId = (int)$pdo->lastInsertId();
        $pdo->prepare('INSERT INTO cms_food_items (card_id,section_id,title) VALUES (?,?,?)')->execute([$foodId, $sectionId, $prefix]);
        $foodItemId = (int)$pdo->lastInsertId();
        $pdo->prepare('INSERT INTO cms_food_item_variants (card_id,item_id,label) VALUES (?,?,?)')->execute([$foodId, $foodItemId, $prefix]);
        $pdo->prepare('INSERT INTO cms_food_orders (card_id,card_title,reference_code,customer_name,customer_email) VALUES (?,?,?,?,?)')
            ->execute([$foodId, $prefix, $prefix, 'RC2 fixture', 'fixture@example.test']);
        $foodOrderId = (int)$pdo->lastInsertId();
        $pdo->prepare('INSERT INTO cms_food_order_items (order_id,item_id,item_title) VALUES (?,?,?)')->execute([$foodOrderId, $foodItemId, $prefix]);
        $insert('downloads', 'cms_downloads', 'download', ['title' => $prefix]);
        $insert('pages', 'cms_pages', 'page', ['title' => $prefix]);
        $insert('faq', 'cms_faqs', 'faq', ['question' => $prefix, 'answer' => 'Fixture answer']);
        $insert('events', 'cms_events', 'event', ['title' => $prefix, 'event_date' => date('Y-m-d')]);
        $insert('board', 'cms_board', 'board', ['title' => $prefix, 'posted_date' => date('Y-m-d')]);
        foreach ($fixtures as $fixture) {
            $before = $snapshot($fixture);
            $response = $purge($fixture);
            if (httpIntegrationStatusCode($response) !== 302
                || !responseHasLocationHeader($response['headers'], BASE_URL . '/admin/trash.php?err=invalid_action', $baseUrl)
                || $snapshot($fixture) !== $before) {
                $issues[] = $fixture['module'] . ': confirmed trash purge changed an active fixture or related data';
            }
        }
        $pdo->prepare('UPDATE cms_food_cards SET deleted_at=NOW() WHERE id=?')->execute([$foodId]);
        $before = $snapshot($foodFixture);
        $response = $purge($foodFixture, false);
        $confirmationPath = BASE_URL . '/admin/trash.php?' . http_build_query([
            'err' => 'confirm_purge', 'purge_module' => 'food_cards', 'purge_id' => $foodId,
        ]);
        if (httpIntegrationStatusCode($response) !== 302
            || !responseHasLocationHeader($response['headers'], $confirmationPath, $baseUrl) || $snapshot($foodFixture) !== $before) {
            $issues[] = 'Food trash purge without confirmation changed stored data';
        }
        // Fail after child cleanup to prove that the actual endpoint rolls every deletion back.
        $pdo->exec("CREATE TRIGGER {$trigger} BEFORE DELETE ON cms_food_cards FOR EACH ROW
            BEGIN IF OLD.id = {$foodId} THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='RC2 fixture rollback'; END IF; END");
        $triggerCreated = true;
        $response = $purge($foodFixture);
        if (httpIntegrationStatusCode($response) !== 302
            || !responseHasLocationHeader($response['headers'], BASE_URL . '/admin/trash.php?err=invalid_action', $baseUrl)
            || $snapshot($foodFixture) !== $before) {
            $issues[] = 'Food failed trash purge did not roll back sections, items, variants, orders and revisions';
        }
        $pdo->exec("DROP TRIGGER {$trigger}");
        $triggerCreated = false;
        $response = $purge($foodFixture);
        $after = $snapshot($foodFixture);
        $orderItems = $pdo->prepare('SELECT COUNT(*) FROM cms_food_order_items WHERE order_id=?');
        $orderItems->execute([$foodOrderId]);
        if (httpIntegrationStatusCode($response) !== 302
            || !responseHasLocationHeader($response['headers'], BASE_URL . '/admin/trash.php?ok=purged', $baseUrl)
            || array_filter($after, static fn (array $rows): bool => $rows !== []) !== []
            || (int)$orderItems->fetchColumn() !== 0) {
            $issues[] = 'Food confirmed trash purge left fixture data behind';
        }
    } finally {
        if ($triggerCreated) {
            $pdo->exec("DROP TRIGGER {$trigger}");
        }
        foreach (array_reverse($fixtures) as $fixture) {
            $owner = $pdo->prepare('SELECT slug FROM ' . $fixture['table'] . ' WHERE id=?');
            $owner->execute([$fixture['id']]);
            $slug = $owner->fetchColumn();
            if ($slug !== false && $slug !== $fixture['slug']) {
                throw new RuntimeException('RC2 trash fixture owner changed; refusing cleanup');
            }
            if ($fixture['module'] === 'food_cards') {
                if ($foodOrderId > 0) {
                    $pdo->prepare('DELETE FROM cms_food_order_items WHERE order_id=?')->execute([$foodOrderId]);
                }
                foreach (['cms_food_orders', 'cms_food_item_variants', 'cms_food_items', 'cms_food_sections'] as $table) {
                    $pdo->prepare("DELETE FROM {$table} WHERE card_id=?")->execute([$fixture['id']]);
                }
            } elseif ($fixture['module'] === 'podcasts') {
                $pdo->prepare('DELETE FROM cms_podcast_chapters WHERE episode_id=?')->execute([$fixture['id']]);
            }
            $pdo->prepare('DELETE FROM cms_revisions WHERE entity_type=? AND entity_id=?')->execute([$fixture['type'], $fixture['id']]);
            $pdo->prepare('DELETE FROM ' . $fixture['table'] . ' WHERE id=?')->execute([$fixture['id']]);
        }
    }
    return $issues;
}
