<?php

declare(strict_types=1);

/** @param list<string> $owned */
function rcGalleryCreateTestPng(string $filename, string $bytes, array &$owned): void
{
    $directory = rtrim(galleryPhotoUploadDirectory(), '/\\');
    $info = @getimagesizefromstring($bytes);
    if (!$info || $info[2] !== IMAGETYPE_PNG || !preg_match('/\Arc-gallery-[a-f0-9]{12}-[0-9]+\.png\z/', $filename)
        || is_link(dirname($directory)) || is_link($directory)
        || (!is_dir($directory) && !mkdir($directory, 0755, true) && !is_dir($directory))) {
        throw new RuntimeException('Nelze připravit testovací PNG galerie.');
    }

    $path = $directory . DIRECTORY_SEPARATOR . $filename;
    $stream = @fopen($path, 'xb');
    if ($stream === false) {
        throw new RuntimeException('Testovací PNG galerie nelze vytvořit bez přepsání souboru.');
    }
    $owned[] = $path;
    try {
        if (fwrite($stream, $bytes) !== strlen($bytes) || !fflush($stream)) {
            throw new RuntimeException('Testovací PNG galerie se nezapsalo celé.');
        }
    } finally {
        fclose($stream);
    }
}

/** @param list<string> $owned */
function rcGalleryRemoveTestPngs(array $owned): bool
{
    $ok = true;
    foreach ($owned as $path) {
        clearstatcache(true, $path);
        if (is_link(dirname(dirname($path))) || is_link(dirname($path)) || is_link($path)
            || (file_exists($path) && !@unlink($path))) {
            $ok = false;
        }
    }
    return $ok;
}

/** @return list<string> */
function rcGalleryNavigationChecks(PDO $pdo, string $baseUrl, string $cookie, string $png): array
{
    $issues = [];
    $prefix = 'rc-gallery-' . bin2hex(random_bytes(6));
    $root = $baseUrl . BASE_URL . '/admin/';
    $pdo->prepare("INSERT INTO cms_gallery_albums (name,slug,description,status,is_published)
        VALUES (?,?,'','published',1)")->execute([$prefix, $prefix]);
    $albumId = (int)$pdo->lastInsertId();
    $list = 'gallery_photos.php?album_id=' . $albumId;
    $form = 'gallery_photo_form.php?album_id=' . $albumId;
    $get = static fn (string $path): string => fetchUrl($root . $path, $cookie, 0)['body'];
    $submit = static fn (string $action, string $html, array $data): array => postUrl(
        $root . $action,
        ['csrf_token' => extractHiddenInputValue($html, 'csrf_token'), 'album_id' => $albumId] + $data,
        $cookie,
        0
    );
    $public = static fn (int $i, string $query = ''): string => fetchUrl($baseUrl . BASE_URL . '/gallery/photo/' . $prefix . '-' . $i . $query, '', 0)['body'];
    $ids = [];
    $ownedPngs = [];
    try {
        $bytes = file_get_contents($png);
        if ($bytes === false) {
            throw new RuntimeException('Chybí zdrojové PNG pro test galerie.');
        }
        foreach ([20, 25, 27, 28] as $number) {
            rcGalleryCreateTestPng($prefix . '-' . $number . '.png', $bytes, $ownedPngs);
        }

        $insert = $pdo->prepare("INSERT INTO cms_gallery_photos
            (album_id,filename,title,slug,caption,sort_order,status,is_published,license_url)
            VALUES (?,?,?,?,?,?,?,?,?)");
        for ($i = 1; $i <= 29; $i++) {
            $insert->execute([$albumId, $prefix . '-' . $i . '.png', 'Obrázek ' . $i, $prefix . '-' . $i,
                $i === 19 || $i === 29 ? '' : 'Vltava', $i, $i === 21 ? 'pending' : 'published', $i === 22 ? 0 : 1,
                $i === 29 ? 'https://example.test/rights' : '']);
            $ids[$i] = (int)$pdo->lastInsertId();
        }

        $albumPath = galleryAlbumPublicPath(['slug' => $prefix]);
        $detail = $public(18, '?q=Vltava');
        $next = galleryPhotoPublicPath(['slug' => $prefix . '-20'], ['q' => 'Vltava', 'strana' => 2]);
        if (!str_contains($detail, 'Fotografie 18 z 25') || !str_contains($detail, 'href="' . h($next) . '"')
            || !str_contains($detail, 'Fotografie není dostupná.')
            || str_contains($detail, 'gallery/image.php?id=' . $ids[18] . '&amp;size=')
            || !str_contains($detail, 'Následující<span class="sr-only"> fotografie: Obrázek 20')
            || str_contains($detail, $prefix . '-19') || str_contains($detail, $prefix . '-21') || str_contains($detail, $prefix . '-22')) {
            $issues[] = 'Sousední fotografie musí respektovat hledání, zveřejnění a druhou stránku.';
        }
        $second = $public(20, '?q=Vltava&strana=1');
        if (!str_contains($second, 'Fotografie 19 z 25') || !str_contains($second, h($albumPath . '?q=Vltava&strana=2'))
            || !str_contains($second, $prefix . '-18?q=Vltava"')
            || !str_contains($public(19, '?q=Vltava'), 'Fotografie už neodpovídá hledání')
            || !str_contains($public(29), 'href="https://example.test/rights"')) {
            $issues[] = 'Chybí správný návrat do výsledků, obnova neplatného kontextu nebo samostatná licence.';
        }
        $legacy = fetchUrl($baseUrl . BASE_URL . '/gallery/album.php?id=' . $albumId . '&q=Vltava&strana=2', '', 0);
        $albumHtml = fetchUrl($baseUrl . $albumPath . '?q=Vltava&strana=2', '', 0)['body'];
        if (!httpIntegrationHeaderContains($legacy, 'Location', $albumPath . '?q=Vltava&strana=2')
            || !str_contains($albumHtml, 'aria-labelledby="gallery-album-search-title"')
            || !str_contains($albumHtml, 'href="' . h($next) . '"')) {
            $issues[] = 'Starší URL alba a výpis musí zachovat dotaz a číslo stránky.';
        }
        $context = ['galerie_q' => $prefix, 'galerie_strana' => 2];
        $contextQuery = http_build_query($context);
        $albumReturn = appendUrlQuery($albumPath . '?q=Vltava&strana=2', $context);
        $galleryReturn = BASE_URL . '/gallery/index.php?q=' . $prefix . '&strana=2';
        $contextAlbum = fetchUrl($baseUrl . $albumReturn, '', 0)['body'];
        $contextPhoto = $public(20, '?q=Vltava&strana=1&' . $contextQuery);
        $previous = galleryPhotoPublicPath(['slug' => $prefix . '-18'], ['q' => 'Vltava'] + $context);
        if (!str_contains($contextAlbum, 'name="galerie_q" value="' . $prefix . '"')
            || !str_contains($contextAlbum, 'name="galerie_strana" value="2"')
            || !str_contains($contextAlbum, 'href="' . h(appendUrlQuery($next, $context)) . '"')
            || !str_contains($contextAlbum, 'href="' . h($galleryReturn) . '">Galerie</a>')
            || !str_contains($contextPhoto, 'href="' . h($galleryReturn) . '">Galerie</a>')
            || !str_contains($contextPhoto, 'href="' . h($albumReturn) . '">' . $prefix . '</a>')
            || !str_contains($contextPhoto, 'href="' . h($albumReturn) . '">Zpět na výsledky v albu')
            || !str_contains($contextPhoto, 'href="' . h(appendUrlQuery($albumPath, $context)) . '">Celé album')
            || substr_count($contextPhoto, 'href="' . h($previous) . '"') < 2
            || !preg_match('~class="[^"]*js-copy-link[^"]*" data-url="[^"]*/gallery/photo/' . preg_quote($prefix, '~') . '-20"~', $contextPhoto)) {
            $issues[] = 'Hledání alb a snímků musí zůstat oddělená v navigaci, formuláři i náhledech, ne v odkazu ke sdílení.';
        }
        if (!str_contains($albumHtml, '<span class="sr-only">Obrázek 20: </span>')
            || !str_contains($detail, '<span class="sr-only">Obrázek 20: </span>')
            || !str_contains($albumHtml, 'alt="Vltava"')
            || !str_contains(fetchUrl($baseUrl . $albumPath . '?q=' . $prefix . '-none', '', 0)['body'], 'Hledání bez výsledků')) {
            $issues[] = 'Shodný popisek náhledů nesmí potlačit název cíle a prázdný filtr neznamená prázdné album.';
        }

        $filtered = $get($list . '&metadata=missing_alt&strana=2');
        $first = $get($list);
        if (!str_contains($first, 'aria-labelledby="gallery-photo-filter-title"') || !str_contains($first, 'Stránkování fotografií v administraci')
            || !str_contains($first, 'name="neighbor_down" value="' . $ids[26] . '"')
            || str_contains($first, 'id="photo-' . $ids[26] . '"')
            || !str_contains($filtered, 'id="photo-' . $ids[26] . '"') || str_contains($filtered, 'gallery_photo_reorder.php')
            || !str_contains($get($list . '&status=hidden&metadata=missing_alt&q=neexistuje'), 'Pro zvolený filtr')) {
            $issues[] = 'Admin výpis musí stránkovat, vysvětlit prázdný filtr a nenabízet přesun filtrované části.';
        }

        $edit = $form . '&id=' . $ids[25] . '&metadata=missing_alt';
        $original = $get($edit);
        $move = ['id' => $ids[25], 'position' => 25, 'direction' => 'down', 'neighbor_down' => $ids[26]];
        $moved = $submit('gallery_photo_reorder.php', $first, $move);
        $position = static fn (): int => (int)$pdo->query('SELECT sort_order FROM cms_gallery_photos WHERE id=' . $ids[25])->fetchColumn();
        if (!httpIntegrationHeaderContains($moved, 'Location', $list . '&strana=2#photo-' . $ids[25]) || $position() !== 26) {
            $issues[] = 'Přesun fotografie přes hranici stránky musí vést k přesunutému řádku.';
        }
        $submit('gallery_photo_reorder.php', $get($list), $move);
        if ($position() !== 26 || !str_contains($get($list), 'Fotografii se nepodařilo přesunout')) {
            $issues[] = 'Opakování starého přesunu nesmí změnit pořadí.';
        }
        $data = ['mode' => 'edit', 'id' => $ids[25], 'title' => 'Opravený titulek', 'slug' => $prefix . '-25',
            'is_published' => '1', 'metadata' => 'missing_alt', 'sort_order' => 25];
        $stale = $submit('gallery_photo_save.php', $original, $data + ['photo_review' => extractHiddenInputValue($original, 'photo_review')]);
        if (!httpIntegrationHeaderContains($stale, 'Location', 'err=changed') || $position() !== 26) {
            $issues[] = 'Starý editor nesmí vrátit mezitím změněné pořadí.';
        }
        $fresh = $get($edit . '&strana=2');
        $data['photo_review'] = extractHiddenInputValue($fresh, 'photo_review');
        $data['sort_order'] = 26;
        $data['strana'] = 2;
        $saved = $submit('gallery_photo_save.php', $fresh, $data);
        if (!httpIntegrationHeaderContains($saved, 'Location', $list . '&metadata=missing_alt&strana=2')
            || extractHiddenInputValue($fresh, 'strana') !== '2' || !str_contains($public(25), 'Opravený titulek')
            || !$pdo->query("SELECT 1 FROM cms_revisions WHERE entity_type='gallery_photo' AND entity_id=" . $ids[25])->fetchColumn()) {
            $issues[] = 'Uložení fotografie musí zachovat filtry, stránku i historii.';
        }

        $upload = $get($form);
        $sent = postMultipartUrl($root . 'gallery_photo_save.php', [
            'csrf_token' => extractHiddenInputValue($upload, 'csrf_token'), 'album_id' => (string)$albumId, 'mode' => 'upload',
        ], [
            'photos[0]' => ['path' => $png, 'filename' => $prefix . '-upload.png', 'type' => 'image/png'],
            'photos[1]' => ['path' => __DIR__ . '/../VERSION', 'filename' => 'chyba.png', 'type' => 'image/png'],
        ], $cookie, 0);
        $retry = $get($form);
        if (!httpIntegrationHeaderContains($sent, 'Location', $form)
            || !str_contains($retry, 'Počet uložených fotografií: 1.') || !str_contains($retry, 'chyba.png:')
            || !str_contains($retry, 'aria-describedby="gallery-photos-help photos-error"')
            || !str_contains($retry, 'id="photos-error"') || str_contains($get($form), 'chyba.png:')
            || (int)$pdo->query('SELECT COUNT(*) FROM cms_gallery_photos WHERE album_id=' . $albumId)->fetchColumn() !== 30) {
            $issues[] = 'Částečné nahrání musí uvést uložený počet a chybu konkrétního souboru právě jednou.';
        }
        $lastFile = $pdo->prepare('SELECT filename FROM cms_gallery_photos WHERE album_id = ? ORDER BY id DESC LIMIT 1');
        $lastFile->execute([$albumId]);
        $thumbnail = galleryPhotoStoredPath((string)$lastFile->fetchColumn(), 'thumb');
        $dimensions = $thumbnail !== '' ? getimagesize($thumbnail) : false;
        if (!$dimensions || $dimensions[0] !== 1 || $dimensions[1] !== 300) {
            $issues[] = 'Miniatura úzkého snímku 1 × 1200 musí mít nenulové rozměry 1 × 300.';
        }

        $unnamed = $pdo->prepare("UPDATE cms_gallery_photos SET title='', caption=?, alt_text=? WHERE album_id=? AND id=?");
        // Po přesunu je před snímkem 27 snímek 25.
        $unnamed->execute(['Most & řeka', 'Oblouk mostu', $albumId, $ids[25]]);
        $unnamed->execute(['', 'Pohled na řeku', $albumId, $ids[27]]);
        $unnamed->execute(['', '', $albumId, $ids[28]]);
        $fallback = $public(27);
        $fallbackAlbum = fetchUrl($baseUrl . $albumPath . '?strana=2', '', 0)['body'];
        if (!str_contains($fallback, '>Pohled na řeku</h1>')
            || !str_contains($fallback, 'Předchozí<span class="sr-only"> fotografie: Most &amp; řeka')
            || !str_contains($fallback, 'Následující<span class="sr-only"> fotografie: Fotografie č. ' . $ids[28])
            || !str_contains($fallback, 'alt="Oblouk mostu"')
            || !str_contains($fallbackAlbum, 'alt="Fotografie č. ' . $ids[28] . '"')
            || !str_contains($fallbackAlbum, 'alt="Pohled na řeku"')) {
            $issues[] = 'Bez titulku musí navigace použít popisek, alternativní text nebo číslo snímku, nikoli název souboru.';
        }
        $unnamed->execute(['Most 100%_nový', 'Oblouk mostu', $albumId, $ids[25]]);
        $unnamed->execute(['Břeh 100%_nový', 'Pěšina podél vody', $albumId, $ids[26]]);
        $literal = fetchUrl($baseUrl . $albumPath . '?q=' . rawurlencode('%_'), '', 0)['body'];
        if (!str_contains($literal, 'alt="Oblouk mostu"') || str_contains($literal, 'alt="Pohled na řeku"')
            || !str_contains($literal, 'Pěšina podél vody') || !str_contains($literal, 'Fotografie není dostupná.')
            || !str_contains($literal, 'href="' . h(galleryPhotoPublicPath(['slug' => $prefix . '-26'], ['q' => '%_'])) . '"')) {
            $issues[] = 'Vyhledávání fotografií musí hledat znaky % a _ doslova.';
        }
        $issues = array_merge($issues, rcGalleryAlbumOrderChecks($pdo, $baseUrl, $prefix));
    } finally {
        if (!rcGalleryRemoveTestPngs($ownedPngs)) {
            $issues[] = 'Nepodařilo se odstranit vlastní testovací PNG galerie.';
        }
        $rows = $pdo->prepare('SELECT id, filename FROM cms_gallery_photos WHERE album_id = ?');
        $rows->execute([$albumId]);
        foreach ($rows->fetchAll(PDO::FETCH_ASSOC) as $row) {
            if (!in_array((int)$row['id'], $ids, true)) {
                deleteGalleryPhotoFile((string)$row['filename']);
                deleteGalleryPhotoFile(presentationWebpVariantPath((string)$row['filename']));
            }
        }
        if (isset($ids[25])) {
            $pdo->prepare("DELETE FROM cms_revisions WHERE entity_type = 'gallery_photo' AND entity_id = ?")->execute([$ids[25]]);
        }
        $pdo->prepare('DELETE FROM cms_gallery_photos WHERE album_id = ?')->execute([$albumId]);
        $pdo->prepare('DELETE FROM cms_gallery_albums WHERE id = ?')->execute([$albumId]);
    }
    return $issues;
}

/** @return list<string> */
function rcGalleryAlbumOrderChecks(PDO $pdo, string $baseUrl, string $prefix): array
{
    $ids = [];
    $query = $prefix . '%_';
    $insert = $pdo->prepare("INSERT INTO cms_gallery_albums (name,slug,updated_at,status,is_published)
        VALUES (?,?,'2020-01-01 12:00:00','published',1)");
    try {
        for ($i = 1; $i <= 14; $i++) {
            $insert->execute([$i === 14 ? $prefix . 'xx' : $query, $prefix . '-album-' . $i]);
            $ids[$i] = (int)$pdo->lastInsertId();
        }
        $path = BASE_URL . '/gallery/index.php?q=' . rawurlencode($query);
        $first = fetchUrl($baseUrl . $path, '', 0)['body'];
        $second = fetchUrl($baseUrl . $path . '&strana=2', '', 0)['body'];
        $last = galleryAlbumPublicPath(['slug' => $prefix . '-album-13'], ['galerie_q' => $query, 'galerie_strana' => 2]);
        if (!str_contains($first, 'role="search" aria-labelledby="gallery-index-search-title"')
            || !str_contains($first, 'id="gallery-index-search-title"')
            || !str_contains($first, '13 alb')
            || !str_contains($first, 'id="gallery-album-title-' . $ids[12] . '"')
            || str_contains($first, 'id="gallery-album-title-' . $ids[13] . '"')
            || !str_contains($second, 'href="' . h($last) . '"')
            || str_contains($second, 'id="gallery-album-title-' . $ids[12] . '"')) {
            return ['Hledání alb musí mít název, chápat % a _ doslova a při shodě času i názvu stránkovat podle ID.'];
        }
        return [];
    } finally {
        $remove = $pdo->prepare('DELETE FROM cms_gallery_albums WHERE id=? AND slug=?');
        foreach ($ids as $i => $id) {
            $remove->execute([$id, $prefix . '-album-' . $i]);
        }
    }
}
