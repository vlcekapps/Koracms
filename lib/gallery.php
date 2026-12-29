<?php

// Galerie – breadcrumb, cover, thumbnail – extrahováno z db.php

// ─────────────────────────────── Galerie ──────────────────────────────────

const GALLERY_ALBUM_PAGE_SIZE = 18;
const GALLERY_ADMIN_PAGE_SIZE = 25;

/** @param array<string,mixed> $input
 * @return array<string,string|int>
 */
function galleryAdminPhotoFilters(array $input): array
{
    $filters = [];
    if (is_string($input['q'] ?? null) && trim($input['q']) !== '') {
        $filters['q'] = mb_substr(trim($input['q']), 0, 255);
    }
    foreach (['status' => ['pending', 'published', 'hidden'], 'sort' => ['newest', 'title'], 'metadata' => ['missing_alt']] as $name => $allowed) {
        $value = $input[$name] ?? null;
        if (is_string($value) && in_array($value, $allowed, true)) {
            $filters[$name] = $value;
        }
    }
    $page = filter_var($input['strana'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 2]]);
    if ($page !== false) {
        $filters['strana'] = $page;
    }
    return $filters;
}

/** @param array<string,mixed> $input */
function galleryAdminPhotosUrl(int $albumId, array $input): string
{
    $base = BASE_URL . '/admin/gallery_photos.php?album_id=' . $albumId;
    return internalRedirectTarget(appendUrlQuery($base, galleryAdminPhotoFilters($input)), $base);
}

/** @param array<string,mixed> $album */
function galleryAlbumReview(array $album): string
{
    $values = [];
    foreach (['id', 'parent_id', 'name', 'slug', 'description', 'cover_photo_id', 'default_credit', 'default_license_label',
        'default_license_url', 'status', 'is_published', 'updated_at'] as $name) {
        $values[] = (string)($album[$name] ?? '');
    }
    return hash('sha256', serialize($values));
}

/** @param array<string,mixed> $photo */
function galleryPhotoReview(array $photo): string
{
    $values = [];
    foreach (['id', 'album_id', 'filename', 'title', 'slug', 'alt_text', 'caption', 'description',
        'credit', 'license_label', 'license_url', 'taken_at', 'location_label', 'sort_order', 'status', 'is_published'] as $name) {
        $values[] = (string)($photo[$name] ?? '');
    }
    return hash('sha256', serialize($values));
}

/** @return array<string,mixed>|null */
function galleryLockAlbum(PDO $pdo, int $albumId): ?array
{
    $stmt = $pdo->prepare('SELECT * FROM cms_gallery_albums WHERE id = ? AND deleted_at IS NULL FOR UPDATE');
    $stmt->execute([$albumId]);
    return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
}

/**
 * Check the exact adjacent pair seen by the editor, including across page boundaries.
 * @return int|null New one-based position, or null if the displayed order is stale.
 */
function galleryMovePhoto(PDO $pdo, int $albumId, int $photoId, int $neighborId, int $position, string $direction): ?int
{
    if (!in_array($direction, ['up', 'down'], true) || $position < 1) {
        return null;
    }
    $pdo->beginTransaction();
    try {
        if (galleryLockAlbum($pdo, $albumId) === null) {
            return null;
        }
        $stmt = $pdo->prepare('SELECT id, sort_order FROM cms_gallery_photos
            WHERE album_id = ? AND deleted_at IS NULL ORDER BY sort_order, id FOR UPDATE');
        $stmt->execute([$albumId]);
        $order = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
        $ids = array_map('intval', array_keys($order));
        $from = $position - 1;
        $to = $from + ($direction === 'up' ? -1 : 1);
        if (($ids[$from] ?? null) !== $photoId || ($ids[$to] ?? null) !== $neighborId) {
            return null;
        }
        [$ids[$to], $ids[$from]] = [$photoId, $neighborId];
        // Keep manual gaps when possible. Tied positions need deterministic renumbering.
        $positions = array_values($order);
        $renumber = count(array_unique($positions)) !== count($positions);
        $update = $pdo->prepare('UPDATE cms_gallery_photos SET sort_order = ? WHERE id = ? AND album_id = ? AND deleted_at IS NULL');
        foreach ($ids as $index => $id) {
            $newOrder = $renumber ? $index : (int)$positions[$index];
            if ($newOrder !== (int)$order[$id]) {
                $update->execute([$newOrder, $id, $albumId]);
                if ($update->rowCount() !== 1) {
                    throw new RuntimeException('Photo order changed during save.');
                }
            }
        }
        $pdo->commit();
        return $to + 1;
    } finally {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
    }
}


/** @return array{sql:string,params:list<string|int>} Shared by album pages and photo navigation. */
function galleryPhotoSelection(int $albumId, string $search): array
{
    $sql = 'p.album_id = ? AND ' . galleryPhotoPublicVisibilitySql('p');
    $params = [$albumId];
    if ($search !== '') {
        $sql .= " AND (p.title LIKE ? ESCAPE '!' OR p.caption LIKE ? ESCAPE '!' OR p.description LIKE ? ESCAPE '!' OR p.slug LIKE ? ESCAPE '!' OR p.filename LIKE ? ESCAPE '!')";
        $params = array_merge($params, array_fill(0, 5, siteSearchLikePattern($search)));
    }
    return ['sql' => $sql, 'params' => $params];
}

/** @return array{q:?string,strana:?int} */
function galleryPhotoListingQuery(string $search, int $position): array
{
    $page = intdiv(max(0, $position - 1), GALLERY_ALBUM_PAGE_SIZE) + 1;
    return ['q' => $search !== '' ? $search : null, 'strana' => $page > 1 ? $page : null];
}

/**
 * Fetch a bounded window, including the current photo, without loading every ID.
 * @param array<string,mixed> $photo
 * @return array{position:?int,count:int,search:string,previous:?array<string,mixed>,next:?array<string,mixed>,related:list<array<string,mixed>>}
 */
function galleryPhotoNavigation(PDO $pdo, array $photo, string $search): array
{
    $id = (int)$photo['id'];
    $order = (int)$photo['sort_order'];
    $selection = galleryPhotoSelection((int)$photo['album_id'], $search);
    $rank = $pdo->prepare("SELECT COUNT(*) AS total,
        COUNT(CASE WHEN p.sort_order < ? OR (p.sort_order = ? AND p.id < ?) THEN 1 END) AS preceding_count,
        COUNT(CASE WHEN p.id = ? THEN 1 END) AS included
        FROM cms_gallery_photos p WHERE {$selection['sql']}");
    $rank->execute(array_merge([$order, $order, $id, $id], $selection['params']));
    $row = $rank->fetch(PDO::FETCH_ASSOC);
    if (!$row || !(int)$row['included']) {
        if ($search !== '') {
            return galleryPhotoNavigation($pdo, $photo, '');
        }
        return ['position' => null, 'count' => 0, 'search' => '', 'previous' => null, 'next' => null, 'related' => []];
    }
    $position = (int)$row['preceding_count'] + 1;
    $total = (int)$row['total'];
    $offset = max(0, min($position - 4, $total - 7));
    $nearby = $pdo->prepare("SELECT p.* FROM cms_gallery_photos p WHERE {$selection['sql']}
        ORDER BY p.sort_order, p.id LIMIT 7 OFFSET {$offset}");
    $nearby->execute($selection['params']);
    $related = [];
    $previous = $next = null;
    foreach ($nearby->fetchAll(PDO::FETCH_ASSOC) as $index => $other) {
        if ((int)$other['id'] === $id) {
            continue;
        }
        $number = $offset + $index + 1;
        $other = hydratePublicGalleryPhotoPresentation($other);
        $other['public_path'] = galleryPhotoPublicPath($other, galleryPhotoListingQuery($search, $number));
        if ($number === $position - 1) {
            $previous = $other;
        } elseif ($number === $position + 1) {
            $next = $other;
        }
        $related[] = $other;
    }
    return ['position' => $position, 'count' => $total, 'search' => $search, 'previous' => $previous, 'next' => $next, 'related' => $related];
}

/**
 * The caller has locked and trashed the selected roots in this transaction.
 * Mark children before visiting them, even for overlapping roots or cycles.
 * @param list<int> $albumIds
 */
function galleryTrashAlbumContents(PDO $pdo, array $albumIds): void
{
    while ($albumIds !== []) {
        $marks = implode(',', array_fill(0, count($albumIds), '?'));
        $pdo->prepare("UPDATE cms_gallery_photos SET deleted_at = NOW() WHERE album_id IN ({$marks}) AND deleted_at IS NULL")
            ->execute($albumIds);
        $children = $pdo->prepare("SELECT id FROM cms_gallery_albums WHERE parent_id IN ({$marks}) AND deleted_at IS NULL ORDER BY id FOR UPDATE");
        $children->execute($albumIds);
        $albumIds = array_map('intval', $children->fetchAll(PDO::FETCH_COLUMN));
        if ($albumIds !== []) {
            $childMarks = implode(',', array_fill(0, count($albumIds), '?'));
            $pdo->prepare("UPDATE cms_gallery_albums SET deleted_at = NOW() WHERE id IN ({$childMarks})")->execute($albumIds);
        }
    }
}

function galleryStoredFilename(string $filename): string
{
    if ($filename === '' || strlen($filename) > 255
        || preg_match('/[\x00-\x1f\x7f<>:"\/\\\\|?*]/', $filename) === 1
        || preg_match('/\A(?:CON|PRN|AUX|NUL|COM[1-9]|LPT[1-9])(?:\.|\z)/i', $filename) === 1
        || !in_array(strtolower(pathinfo($filename, PATHINFO_EXTENSION)), ['jpg', 'jpeg', 'png', 'gif', 'webp'], true)
    ) {
        return '';
    }

    return $filename;
}

function galleryPhotoStoredPath(string $filename, string $size = 'full', ?string $galleryDirectory = null): string
{
    $filename = galleryStoredFilename($filename);
    if ($filename === '') {
        return '';
    }
    $root = realpath($galleryDirectory ?? galleryPhotoUploadDirectory());
    if ($root === false) {
        return '';
    }
    $directory = $size === 'thumb' ? realpath($root . '/thumbs') : $root;
    if ($directory === false) {
        return '';
    }
    $rootPrefix = rtrim(str_replace('\\', '/', $root), '/') . '/';
    $directoryPrefix = rtrim(str_replace('\\', '/', $directory), '/') . '/';
    if ($directoryPrefix !== $rootPrefix && !str_starts_with($directoryPrefix, $rootPrefix)) {
        return '';
    }
    $candidate = $directory . DIRECTORY_SEPARATOR . $filename;
    // Imported names and filesystem links must never turn a photo into a different file.
    if (is_link($candidate)) {
        return '';
    }
    $resolved = realpath($candidate);
    if ($resolved === false || !str_starts_with(str_replace('\\', '/', $resolved), $directoryPrefix)
        || !is_file($resolved) || !is_readable($resolved)) {
        return '';
    }

    return $resolved;
}

// Pouze pro čtení ověřené cesty. I poškozený soubor musí jít při úklidu odstranit.
function galleryUsableImagePath(string $storedPath): string
{
    if ($storedPath === '') {
        return '';
    }

    $info = @getimagesize($storedPath);
    if (!$info || $info[0] <= 0 || $info[1] <= 0
        || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_GIF, IMAGETYPE_WEBP], true)) {
        return '';
    }

    return $storedPath;
}

/**
 * @param array<string,mixed> $photo
 * @return array<string,mixed>
 */
function hydratePublicGalleryPhotoPresentation(array $photo): array
{
    $filename = (string)($photo['filename'] ?? '');
    $full = galleryUsableImagePath(galleryPhotoStoredPath($filename)) !== '';
    // Endpoint miniatury umí použít originál. Opačně by náhled vydával za originál.
    $preview = $full || galleryUsableImagePath(galleryPhotoStoredPath($filename, 'thumb')) !== '';
    $photo['image_url'] = $full ? galleryPhotoMediaPath($photo) : '';
    $photo['thumb_url'] = $preview ? galleryPhotoMediaPath($photo, 'thumb') : '';

    return hydrateGalleryPhotoPresentation($photo);
}

function galleryArchiveSegment(string $name): string
{
    $name = preg_replace('/[\x00-\x1f\x7f<>:"\/\\\\|?*]/', '_', $name) ?? '';
    $name = trim($name, " .\t\r\n");
    if ($name === '') {
        return 'album';
    }
    if (preg_match('/\A(?:CON|PRN|AUX|NUL|COM[1-9]|LPT[1-9])(?:\.|\z)/i', $name) === 1) {
        $name = '_' . $name;
    }

    return $name;
}

function galleryCountLabel(int $count, string $one, string $few, string $many): string
{
    return $count . ' ' . ($count === 1 ? $one : ($count >= 2 && $count <= 4 ? $few : $many));
}

/**
 * Pro MySQL 5.7 bez rekurzivního CTE: z publikovaných rodičů ponecháme
 * pouze větve dosažitelné z kořene. Cykly a sirotci se do nich nedostanou.
 *
 * @param array<int, int|null> $parents
 * @return list<int>
 */
function galleryReachableAlbumIds(array $parents): array
{
    $ids = [];
    $children = [];
    foreach ($parents as $id => $parentId) {
        if ($parentId === null) {
            $ids[] = $id;
        } else {
            $children[$parentId][] = $id;
        }
    }
    for ($i = 0; isset($ids[$i]); ++$i) {
        foreach ($children[$ids[$i]] ?? [] as $childId) {
            $ids[] = $childId;
        }
    }

    return $ids;
}

/** @return list<int> */
function galleryPublicParentIds(PDO $pdo): array
{
    static $cached = null;
    if ($cached !== null && PHP_SAPI !== 'cli' && !$pdo->inTransaction()) {
        return $cached;
    }
    $rows = $pdo->query(
        "SELECT a.id, a.parent_id FROM cms_gallery_albums a
         INNER JOIN (SELECT DISTINCT parent_id FROM cms_gallery_albums WHERE parent_id IS NOT NULL) tree
            ON tree.parent_id = a.id
         WHERE " . galleryAlbumOwnVisibilitySql('a')
    );
    $parents = [];
    foreach ($rows as $row) {
        $parents[(int)$row['id']] = $row['parent_id'] === null ? null : (int)$row['parent_id'];
    }
    $ids = galleryReachableAlbumIds($parents);
    if (PHP_SAPI !== 'cli' && !$pdo->inTransaction()) {
        $cached = $ids;
    }

    return $ids;
}

// Při doručování jednotlivých obrázků stačí ověřit jedinou větev.
function galleryHasPublicAncestors(PDO $pdo, ?int $parentId): bool
{
    if ($parentId === null) {
        return true;
    }
    $stmt = $pdo->prepare("SELECT parent_id FROM cms_gallery_albums WHERE id = ? AND " . galleryAlbumOwnVisibilitySql());
    $seen = [];
    while ($parentId !== null) {
        if (isset($seen[$parentId])) {
            return false;
        }
        $seen[$parentId] = true;
        $stmt->execute([$parentId]);
        $row = $stmt->fetch();
        if (!$row) {
            return false;
        }
        $parentId = $row['parent_id'] === null ? null : (int)$row['parent_id'];
    }

    return true;
}

/**
 * Sestaví drobečkový trail od kořene po dané album.
 * Vrací pole [ ['id'=>…, 'name'=>…], … ] od nejstaršího k aktuálnímu.
 *
 * @return list<array{id:int,name:string,slug:string,public_path:string}>
 */
function gallery_breadcrumb(int $albumId): array
{
    $pdo   = db_connect();
    $trail = [];
    $id    = $albumId;
    $seen  = [];
    $stmt = $pdo->prepare("SELECT id, name, slug, parent_id FROM cms_gallery_albums WHERE id = ? AND " . galleryAlbumOwnVisibilitySql());
    while ($id !== null) {
        if (isset($seen[$id])) {
            return [];
        }
        $seen[$id] = true;
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        if (!$row) {
            return [];
        }
        array_unshift($trail, [
            'id' => (int)$row['id'],
            'name' => (string)$row['name'],
            'slug' => galleryAlbumSlug((string)($row['slug'] ?? '')),
            'public_path' => galleryAlbumPublicPath($row),
        ]);
        $id = $row['parent_id'] !== null ? (int)$row['parent_id'] : null;
    }
    return $trail;
}

/**
 * Vrátí URL náhledové miniatury alba.
 * Při výpadku úložiště neprocházet kvůli jedné obálce celý strom.
 */
function gallery_cover_url(int $albumId, int $depth = 0): string
{
    $remaining = 2 * GALLERY_ALBUM_PAGE_SIZE;
    return galleryFindCoverUrl($albumId, $depth, $remaining);
}

/** @param array<string,mixed> $photo */
function galleryAvailableCoverUrl(array $photo): string
{
    $filename = (string)$photo['filename'];
    if (galleryUsableImagePath(galleryPhotoStoredPath($filename, 'thumb')) !== ''
        || galleryUsableImagePath(galleryPhotoStoredPath($filename)) !== '') {
        return galleryPhotoMediaPath($photo, 'thumb');
    }

    return '';
}

function galleryFindCoverUrl(int $albumId, int $depth, int &$remaining): string
{
    if ($depth > 4 || $remaining <= 0) {
        return '';
    }
    --$remaining;
    $pdo = db_connect();

    $stmt = $pdo->prepare("SELECT cover_photo_id FROM cms_gallery_albums WHERE id = ? AND " . galleryAlbumPublicVisibilitySql());
    $stmt->execute([$albumId]);
    $album = $stmt->fetch();
    if (!$album || $remaining <= 0) {
        return '';
    }

    $photoSql = 'SELECT id, filename FROM cms_gallery_photos WHERE album_id = ? AND ' . galleryPhotoPublicVisibilitySql();
    $coverId = (int)$album['cover_photo_id'];
    if ($coverId > 0) {
        --$remaining;
        $stmt = $pdo->prepare($photoSql . ' AND id = ?');
        $stmt->execute([$albumId, $coverId]);
        $photo = $stmt->fetch();
        $cover = $photo ? galleryAvailableCoverUrl($photo) : '';
        if ($cover !== '' || $remaining <= 0) {
            return $cover;
        }
    }

    $stmt = $pdo->prepare($photoSql . " AND id <> ? ORDER BY sort_order, id LIMIT {$remaining}");
    $stmt->execute([$albumId, $coverId]);
    while ($photo = $stmt->fetch()) {
        --$remaining;
        $cover = galleryAvailableCoverUrl($photo);
        if ($cover !== '') {
            return $cover;
        }
    }

    if ($depth >= 4 || $remaining <= 0) {
        return '';
    }
    $stmt = $pdo->prepare(
        "SELECT id
         FROM cms_gallery_albums
         WHERE parent_id = ?
           AND " . galleryAlbumPublicVisibilitySql() . "
         ORDER BY name, id
         LIMIT {$remaining}"
    );
    $stmt->execute([$albumId]);
    foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $childId) {
        $cover = galleryFindCoverUrl((int)$childId, $depth + 1, $remaining);
        if ($cover !== '' || $remaining <= 0) {
            return $cover;
        }
    }

    return '';
}

/**
 * Vytvoří miniaturu obrázku (max. $maxDim px na delší straně).
 * Vrátí true při úspěchu, false při selhání.
 */
function gallery_make_thumb(string $src, string $dst, int $maxDim = 300): bool
{
    $info = @getimagesize($src);
    if (!$info) {
        return false;
    }
    [$w, $h, $type] = $info;
    if ($w <= 0 || $h <= 0 || $maxDim < 1) {
        return false;
    }

    $image = match ($type) {
        IMAGETYPE_JPEG => @imagecreatefromjpeg($src),
        IMAGETYPE_PNG  => @imagecreatefrompng($src),
        IMAGETYPE_GIF  => @imagecreatefromgif($src),
        IMAGETYPE_WEBP => @imagecreatefromwebp($src),
        default        => false,
    };
    if (!$image) {
        return false;
    }

    if ($w <= $maxDim && $h <= $maxDim) {
        $newW = $w;
        $newH = $h;
    } elseif ($w >= $h) {
        $newW = $maxDim;
        $newH = max(1, (int)round($h * $maxDim / $w));
    } else {
        $newH = $maxDim;
        $newW = max(1, (int)round($w * $maxDim / $h));
    }

    $thumb = imagecreatetruecolor($newW, $newH);
    if ($type === IMAGETYPE_PNG || $type === IMAGETYPE_GIF) {
        imagealphablending($thumb, false);
        imagesavealpha($thumb, true);
    }
    imagecopyresampled($thumb, $image, 0, 0, 0, 0, $newW, $newH, $w, $h);

    $ok = match ($type) {
        IMAGETYPE_JPEG => imagejpeg($thumb, $dst, 85),
        IMAGETYPE_PNG  => imagepng($thumb, $dst, 6),
        IMAGETYPE_GIF  => imagegif($thumb, $dst),
        IMAGETYPE_WEBP => imagewebp($thumb, $dst, 85),
        default        => false,
    };
    return (bool)$ok;
}

/**
 * Vygeneruje WebP verzi obrázku vedle originálu.
 * Vrátí cestu k WebP souboru nebo '' při selhání.
 */
function generateWebp(string $srcPath, int $quality = 80): string
{
    if (!function_exists('imagewebp')) {
        return '';
    }
    $info = @getimagesize($srcPath);
    if (!$info) {
        return '';
    }
    [$w, $h, $type] = $info;
    if ($type === IMAGETYPE_WEBP) {
        return $srcPath;
    }

    $image = match ($type) {
        IMAGETYPE_JPEG => @imagecreatefromjpeg($srcPath),
        IMAGETYPE_PNG  => @imagecreatefrompng($srcPath),
        IMAGETYPE_GIF  => @imagecreatefromgif($srcPath),
        default        => false,
    };
    if (!$image) {
        return '';
    }

    $webpPath = preg_replace('/\.[a-z]+$/i', '.webp', $srcPath);
    if ($webpPath === $srcPath) {
        $webpPath .= '.webp';
    }

    if ($type === IMAGETYPE_PNG || $type === IMAGETYPE_GIF) {
        imagealphablending($image, true);
        imagesavealpha($image, true);
    }

    $ok = @imagewebp($image, $webpPath, $quality);
    return $ok ? $webpPath : '';
}

/**
 * Vrátí URL webp verze obrázku, pokud soubor existuje.
 */
function webpUrl(string $originalUrl): string
{
    $webpUrl = preg_replace('/\.[a-z]+$/i', '.webp', $originalUrl);
    $docRoot = rtrim($_SERVER['DOCUMENT_ROOT'] ?? dirname(__DIR__), '/\\');
    $basePath = rtrim(BASE_URL, '/');
    $relativePath = $basePath !== '' ? str_replace($basePath, '', parse_url($webpUrl, PHP_URL_PATH) ?? '') : (parse_url($webpUrl, PHP_URL_PATH) ?? '');
    $webpPath = $docRoot . $relativePath;
    if ($webpUrl !== $originalUrl && is_file($webpPath)) {
        return $webpUrl;
    }
    return '';
}

/**
 * Vrátí <picture> element s WebP source pokud existuje, jinak prostý <img>.
 */
function pictureTag(string $src, string $alt, string $class = '', string $attrs = '', bool $lazy = true): string
{
    $webp = webpUrl($src);
    $classAttr = $class !== '' ? ' class="' . h($class) . '"' : '';
    $lazyAttr = $lazy ? ' loading="lazy"' : '';
    $img = '<img src="' . h($src) . '" alt="' . h($alt) . '"' . $classAttr . $lazyAttr . ($attrs !== '' ? ' ' . $attrs : '') . '>';
    if ($webp !== '') {
        return '<picture><source srcset="' . h($webp) . '" type="image/webp">' . $img . '</picture>';
    }
    return $img;
}

/**
 * Vygeneruje responsive velikosti obrázku při uploadu.
 * Vrátí pole vytvořených cest [šířka => cesta].
 *
 * @return array<int,string>
 */
function generateResponsiveSizes(string $srcPath, string $destDir, string $baseName): array
{
    $sizes = [400, 800, 1200];
    $generated = [];
    $info = @getimagesize($srcPath);
    if (!$info) {
        return [];
    }
    [$origW, $origH, $type] = $info;

    foreach ($sizes as $maxW) {
        if ($origW <= $maxW) {
            continue;
        }
        $ext = pathinfo($baseName, PATHINFO_EXTENSION);
        $name = pathinfo($baseName, PATHINFO_FILENAME);
        $resizedName = $name . '-' . $maxW . 'w.' . $ext;
        $destPath = $destDir . $resizedName;

        if (is_file($destPath)) {
            $generated[$maxW] = $resizedName;
            continue;
        }

        if (gallery_make_thumb($srcPath, $destPath, $maxW)) {
            generateWebp($destPath);
            $generated[$maxW] = $resizedName;
        }
    }
    return $generated;
}

/**
 * Sestaví cestu ke složce alba z hierarchie parent_id.
 * Např. album "MyDva Kafé" pod "2024" pod "Výlety" → "Výlety/2024/MyDva Kafé"
 */
function buildAlbumPath(PDO $pdo, int $albumId): string
{
    $parts = [];
    $id = $albumId;
    $seen = [];
    while ($id !== null && !in_array($id, $seen, true)) {
        $seen[] = $id;
        $stmt = $pdo->prepare("SELECT id, name, parent_id FROM cms_gallery_albums WHERE id = ?");
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        if (!$row) {
            break;
        }
        $name = galleryArchiveSegment((string)$row['name']);
        array_unshift($parts, $name);
        $id = $row['parent_id'] !== null ? (int)$row['parent_id'] : null;
    }
    return implode('/', $parts);
}

/**
 * Rekurzivně sesbírá všechny fotky z alba a jeho podalb.
 * Vrací pole [['zip_path' => 'Album/Sub/photo.jpg', 'disk_path' => '/abs/path/photo.jpg'], ...]
 * Prázdná alba vrací záznam s 'empty_dir' => true.
 *
 * @return list<array{zip_path:string,disk_path:string,empty_dir:bool}>
 */
function collectAlbumTree(PDO $pdo, int $albumId, string $basePath, string $galleryDir): array
{
    $entries = [];
    $seen = [];

    $collect = static function (int $id, string $path) use ($pdo, $galleryDir, &$entries, &$seen, &$collect): void {
        if (in_array($id, $seen, true)) {
            return;
        }
        $seen[] = $id;

        // Fotky tohoto alba
        $stmt = $pdo->prepare("SELECT id, filename FROM cms_gallery_photos WHERE album_id = ? AND deleted_at IS NULL ORDER BY sort_order, id");
        $stmt->execute([$id]);
        $photos = $stmt->fetchAll();

        if (empty($photos)) {
            $entries[] = ['zip_path' => $path . '/', 'disk_path' => '', 'empty_dir' => true];
        }

        foreach ($photos as $photo) {
            $filename = galleryStoredFilename((string)$photo['filename']);
            $diskPath = galleryPhotoStoredPath($filename, 'full', $galleryDir);
            $entries[] = [
                'zip_path' => $path . '/' . ($filename !== '' ? $filename : 'fotografie-' . (int)$photo['id']),
                'disk_path' => $diskPath,
                'empty_dir' => false,
            ];
        }

        // Podřazená alba
        $subStmt = $pdo->prepare("SELECT id, name FROM cms_gallery_albums WHERE parent_id = ? AND deleted_at IS NULL ORDER BY name");
        $subStmt->execute([$id]);
        foreach ($subStmt->fetchAll() as $sub) {
            $subName = galleryArchiveSegment((string)$sub['name']);
            $collect((int)$sub['id'], $path . '/' . $subName);
        }
    };

    $safeBasePath = implode('/', array_map(static fn (string $segment): string => galleryArchiveSegment($segment), explode('/', str_replace('\\', '/', $basePath))));
    $collect($albumId, $safeBasePath);
    return $entries;
}
