<?php
require_once __DIR__ . '/layout.php';
requireCapability('content_manage_shared', 'Přístup odepřen.');

$pdo = db_connect();
$perPage = 24;
$mediaDeleteDisabledReason = 'Použité médium nelze smazat.';
$mediaDeleteConfirmErrorMessage = 'Před smazáním zaškrtněte potvrzení kontroly konkrétního souboru. Soubor i jeho miniatury se z knihovny odstraní.';
$mediaDeleteFilesystemErrorMessage = 'Soubor se nepodařilo bezpečně odstranit z úložiště. Záznam zůstal v knihovně, zkontrolujte oprávnění úložiště a zkuste akci znovu.';
$mediaUploadLimitLabel = koraUploadMaxSizeLabel();
$mediaUploadNoFileErrorMessage = 'Vyberte alespoň jeden podporovaný soubor do ' . $mediaUploadLimitLabel . ': JPEG, PNG, GIF, WebP, audio, video, WebVTT titulky nebo dokument. SVG knihovna z bezpečnostních důvodů nepřijímá.';
$mediaUploadFileErrorMessage = 'Některé soubory se nepodařilo nahrát. Zkontrolujte, že každý vybraný soubor má podporovaný formát, není SVG a nepřekračuje ' . $mediaUploadLimitLabel . '.';
$mediaReplacementFileErrorMessage = 'Náhradní soubor se nepodařilo nahrát. Vyberte podporovaný soubor do ' . $mediaUploadLimitLabel . ' ve stejné MIME rodině jako původní médium; u veřejného souboru zachovejte stejnou příponu. SVG knihovna nepřijímá.';

/**
 * @param array<string,mixed> $media
 * @return array{url:string,thumb:string,notice:string}
 */
function mediaAdminAvailability(array $media): array
{
    $url = mediaAvailableOriginalPath($media) !== '' ? mediaFileUrl($media) : '';
    $thumb = '';
    $notice = '';
    if ($url === '') {
        $notice = 'Originál není dostupný nebo je neúplný. Před změnou viditelnosti jej obnovte ze zálohy nebo v detailu zvolte Nahradit soubor.';
    } elseif (mediaCanPreviewImage($media)) {
        if (mediaAvailableThumbPath($media) !== '') {
            $thumb = mediaThumbUrl($media);
        } else {
            $notice = 'Náhled není dostupný. Originál lze otevřít. Obnovte odpovídající miniaturu ze zálohy.';
        }
    }
    if (mediaHasPublicCopy($media)) {
        $notice = trim($notice . ' Pozor: ve veřejném úložišti je soubor nebo náhled tohoto soukromého média. Prověřte jeho přístupnost a zabezpečte veřejnou kopii.');
    }
    return ['url' => $url, 'thumb' => $thumb, 'notice' => $notice];
}

/**
 * @return array<string, string>
 */
function mediaAdminTypeOptions(): array
{
    return [
        '' => 'Všechny typy',
        'image' => 'Obrázky',
        'audio' => 'Audio',
        'video' => 'Video',
        'application' => 'Dokumenty a soubory',
        'text' => 'Textové soubory',
        'svg' => 'SVG soubory',
    ];
}

/**
 * @return array<string, string>
 */
function mediaAdminUsageOptions(): array
{
    return [
        '' => 'Použité i nepoužité',
        'used' => 'Jen použité',
        'unused' => 'Jen nepoužité',
    ];
}

/**
 * @return array<string, string>
 */
function mediaAdminMetadataOptions(): array
{
    return [
        '' => 'Všechna metadata',
        'missing_alt' => 'Chybí alt text',
        'missing_credit_license' => 'Chybí kredit nebo licence',
        'incomplete' => 'Neúplná metadata',
    ];
}

/**
 * @return array{
 *   q: string,
 *   type: string,
 *   visibility: string,
 *   collection: int,
 *   metadata: string,
 *   collection_edit: int,
 *   uploader: int,
 *   usage: string,
 *   page: int,
 *   edit: int
 * }
 */
function mediaAdminStateFromRequest(): array
{
    // Sdílený pager používá strana, starší odkazy knihovny používaly page.
    $page = filter_var($_GET['strana'] ?? $_GET['page'] ?? '1', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $edit = filter_var($_GET['edit'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $uploader = filter_var($_GET['uploader'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $collection = filter_var($_GET['collection'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $collectionEdit = filter_var($_GET['collection_edit'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

    $type = mediaAdminQuery('type');
    if (!array_key_exists($type, mediaAdminTypeOptions())) {
        $type = '';
    }

    $visibility = mediaAdminQuery('visibility');
    if (!isset(mediaVisibilityOptions()[$visibility])) {
        $visibility = '';
    }

    $usage = mediaAdminQuery('usage');
    if (!array_key_exists($usage, mediaAdminUsageOptions())) {
        $usage = '';
    }

    $metadata = mediaAdminQuery('metadata');
    if (!array_key_exists($metadata, mediaAdminMetadataOptions())) {
        $metadata = '';
    }

    return [
        'q' => mediaAdminQuery('q'),
        'type' => $type,
        'visibility' => $visibility,
        'collection' => $collection !== false ? (int)$collection : 0,
        'metadata' => $metadata,
        'collection_edit' => $collectionEdit !== false ? (int)$collectionEdit : 0,
        'uploader' => $uploader !== false ? (int)$uploader : 0,
        'usage' => $usage,
        'page' => $page !== false ? (int)$page : 1,
        'edit' => $edit !== false ? (int)$edit : 0,
    ];
}

/**
 * @param array{
 *   q: string,
 *   type: string,
 *   visibility: string,
 *   collection: int,
 *   metadata: string,
 *   collection_edit: int,
 *   uploader: int,
 *   usage: string,
 *   page: int,
 *   edit: int
 * } $state
 */
function mediaAdminPath(array $state): string
{
    $query = [];
    if (trim($state['q']) !== '') {
        $query['q'] = trim((string)$state['q']);
    }
    if (trim($state['type']) !== '') {
        $query['type'] = trim((string)$state['type']);
    }
    if (trim($state['visibility']) !== '') {
        $query['visibility'] = trim((string)$state['visibility']);
    }
    if ((int)$state['collection'] > 0) {
        $query['collection'] = (int)$state['collection'];
    }
    if (trim((string)$state['metadata']) !== '') {
        $query['metadata'] = trim((string)$state['metadata']);
    }
    if ((int)$state['collection_edit'] > 0) {
        $query['collection_edit'] = (int)$state['collection_edit'];
    }
    if ($state['uploader'] > 0) {
        $query['uploader'] = (int)$state['uploader'];
    }
    if (trim($state['usage']) !== '') {
        $query['usage'] = trim((string)$state['usage']);
    }
    if ($state['page'] > 1) {
        $query['strana'] = (int)$state['page'];
    }
    if ($state['edit'] > 0) {
        $query['edit'] = (int)$state['edit'];
    }

    return BASE_URL . '/admin/media.php' . ($query !== [] ? '?' . http_build_query($query) : '');
}

function mediaAdminQuery(string $key): string
{
    return is_string($_GET[$key] ?? null) ? trim($_GET[$key]) : '';
}

function mediaAdminRedirectTarget(string $fallback): string
{
    $requestedTarget = is_string($_POST['return_to'] ?? null) ? trim($_POST['return_to']) : '';
    return internalRedirectTarget($requestedTarget, $fallback);
}

function mediaAdminRedirectWithFlash(string $target): void
{
    header('Location: ' . $target);
    exit;
}

/**
 * @return list<array{id:int|string,label:string}>
 */
function mediaAdminUploaderOptions(PDO $pdo): array
{
    $stmt = $pdo->query(
        "SELECT u.id,
                COALESCE(NULLIF(u.nickname, ''), NULLIF(TRIM(CONCAT(u.first_name, ' ', u.last_name)), ''), u.email) AS label
         FROM cms_users u
         INNER JOIN cms_media m ON m.uploaded_by = u.id
         GROUP BY u.id, label
         ORDER BY label"
    );

    return $stmt ? $stmt->fetchAll() : [];
}

/**
 * @return array{0:string,1:list<string>}
 */
function mediaAdminTypeSql(string $type): array
{
    return match ($type) {
        'image' => ["m.mime_type LIKE ? AND m.mime_type <> 'image/svg+xml'", ['image/%']],
        'audio' => ["m.mime_type LIKE ?", ['audio/%']],
        'video' => ["m.mime_type LIKE ?", ['video/%']],
        'application' => ["m.mime_type LIKE ?", ['application/%']],
        'text' => ["m.mime_type LIKE ?", ['text/%']],
        'svg' => ["m.mime_type = ?", ['image/svg+xml']],
        default => ['', []],
    };
}

function mediaAdminMetadataSql(string $metadata): string
{
    $missingImageAlt = "(m.mime_type LIKE 'image/%' AND m.mime_type <> 'image/svg+xml' AND TRIM(COALESCE(m.alt_text, '')) = '')";
    $missingCreditOrLicense = "(TRIM(COALESCE(m.credit, '')) = '' OR TRIM(COALESCE(m.license_label, '')) = '')";

    return match ($metadata) {
        'missing_alt' => $missingImageAlt,
        'missing_credit_license' => $missingCreditOrLicense,
        'incomplete' => '(' . $missingImageAlt . ' OR ' . $missingCreditOrLicense . ')',
        default => '',
    };
}

/**
 * @param array{
 *   q: string,
 *   type: string,
 *   visibility: string,
 *   collection: int,
 *   metadata: string,
 *   collection_edit: int,
 *   uploader: int,
 *   usage: string,
 *   page: int,
 *   edit: int
 * } $state
 * @return list<array<string, mixed>>
 */
function mediaAdminFetchItems(PDO $pdo, array $state): array
{
    $where = [];
    $params = [];

    if ($state['q'] !== '') {
        $like = '%' . strtr($state['q'], ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
        $matches = [];
        foreach (['m.original_name', 'm.alt_text', 'm.caption', 'm.description', 'm.credit', 'm.license_label', 'c.name'] as $column) {
            $matches[] = $column . " LIKE ? ESCAPE '!'";
            $params[] = $like;
        }
        $where[] = '(' . implode(' OR ', $matches) . ')';
    }

    if ($state['visibility'] !== '') {
        $where[] = 'm.visibility = ?';
        $params[] = $state['visibility'];
    }

    if ((int)$state['uploader'] > 0) {
        $where[] = 'm.uploaded_by = ?';
        $params[] = (int)$state['uploader'];
    }

    if ((int)$state['collection'] > 0) {
        $where[] = 'm.collection_id = ?';
        $params[] = (int)$state['collection'];
    }

    [$typeSql, $typeParams] = mediaAdminTypeSql((string)$state['type']);
    if ($typeSql !== '') {
        $where[] = $typeSql;
        $params = array_merge($params, $typeParams);
    }

    $metadataSql = mediaAdminMetadataSql((string)$state['metadata']);
    if ($metadataSql !== '') {
        $where[] = $metadataSql;
    }

    $whereSql = $where !== [] ? 'WHERE ' . implode(' AND ', $where) : '';

    $stmt = $pdo->prepare(
        "SELECT m.*,
                COALESCE(NULLIF(u.nickname, ''), NULLIF(TRIM(CONCAT(u.first_name, ' ', u.last_name)), ''), u.email, '—') AS uploader_name,
                c.name AS collection_name
         FROM cms_media m
         LEFT JOIN cms_users u ON u.id = m.uploaded_by
         LEFT JOIN cms_media_collections c ON c.id = m.collection_id
         {$whereSql}
         ORDER BY m.created_at DESC, m.id DESC"
    );
    $stmt->execute($params);
    $items = $stmt->fetchAll();

    if ($state['usage'] !== '') {
        $items = array_values(array_filter(
            $items,
            static function (array $item) use ($state): bool {
                $used = mediaHasUsage($item);
                return $state['usage'] === 'used' ? $used : !$used;
            }
        ));
    }

    return $items;
}

$state = mediaAdminStateFromRequest();
$fallbackState = $state;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();

    $action = is_string($_POST['action'] ?? null) ? $_POST['action'] : '';
    $fallbackTarget = mediaAdminPath($fallbackState);
    $target = mediaAdminRedirectTarget($fallbackTarget);

    if ($action === 'save_collection' || $action === 'delete_collection') {
        $create = $action === 'save_collection' && ($_POST['collection_id'] ?? null) === '0';
        $id = $create ? 0 : inputInt('post', 'collection_id');
        $review = is_string($_POST['collection_review'] ?? null) ? $_POST['collection_review'] : '';
        if ($id === null || ($create && isset($_POST['collection_review']))) {
            mediaFlashSet('error', 'Kolekci nelze určit. Otevřete aktuální přehled.');
            mediaAdminRedirectWithFlash($target);
        }

        if ($action === 'delete_collection') {
            $confirm = 'confirm_media_collection_delete_' . $id;
            if (($_POST[$confirm] ?? null) !== '1') {
                $detail = 'Před smazáním potvrďte odebrání této kolekce. Soubory zůstanou v knihovně.';
                mediaFlashSetFieldError($confirm, $detail);
                mediaFlashSet('error', $detail);
                mediaAdminRedirectWithFlash($target);
            }
            try {
                $deleted = mediaCollectionWrite($pdo, $id, $review, static function () use ($pdo, $id): bool {
                    $pdo->prepare('UPDATE cms_media SET collection_id = NULL, media_revision = media_revision + 1 WHERE collection_id = ?')
                        ->execute([$id]);
                    $delete = $pdo->prepare('DELETE FROM cms_media_collections WHERE id = ?');
                    $delete->execute([$id]);
                    return $delete->rowCount() === 1;
                });
            } catch (Throwable $e) {
                koraLog('warning', 'media collection delete failed', ['id' => $id, 'code' => $e->getCode()]);
                $deleted = false;
            }
            if (!$deleted) {
                mediaFlashSet('error', 'Kolekci se nepodařilo smazat. Ověřte v přehledu, zda se mezitím nezměnila.');
                mediaAdminRedirectWithFlash($target);
            }
            mediaFlashSet('success', 'Kolekce byla smazána. Média v knihovně zůstala zachovaná.');
            logAction('media_collection_delete', 'id=' . $id);
            if ($state['collection'] === $id) {
                $state['collection'] = 0;
                $state['page'] = 1;
            }
            if ($state['collection_edit'] === $id) {
                $state['collection_edit'] = 0;
            }
            mediaAdminRedirectWithFlash(mediaAdminPath($state));
        }

        $errors = [];
        $fields = mediaEditorValues($_POST, true, $errors);
        $slug = $fields['slug'] !== '' ? normalizeMediaCollectionSlug($fields['slug']) : uniqueMediaCollectionSlug($pdo, $fields['name'], $id);
        $problem = 'Kolekci se nepodařilo uložit. Zkontrolujte označená pole.';
        if ($fields['slug'] !== '' && mediaCollectionSlugExists($pdo, $slug, $id)) {
            $errors['collection_slug'] = 'Slug kolekce už existuje. Zadejte jiný, nebo jej ponechte prázdný.';
        }
        if (!$errors) {
            $values = [$fields['name'], $slug, $fields['description'], $fields['default_visibility'],
                $fields['default_credit'], $fields['default_license_label'], normalizeMediaLicenseUrl($fields['default_license_url']),
                $fields['sort_order']];
            try {
                $saved = mediaCollectionWrite($pdo, $id, $review, static function () use ($pdo, $id, $values): bool {
                    if ($id === 0) {
                        return $pdo->prepare('INSERT INTO cms_media_collections
                            (name, slug, description, default_visibility, default_credit, default_license_label, default_license_url, sort_order)
                            VALUES (?, ?, ?, ?, ?, ?, ?, ?)')->execute($values);
                    }
                    return $pdo->prepare('UPDATE cms_media_collections SET name = ?, slug = ?, description = ?,
                        default_visibility = ?, default_credit = ?, default_license_label = ?, default_license_url = ?, sort_order = ?
                        WHERE id = ?')->execute([...$values, $id]);
                });
                $problem = 'Kolekce se mezitím změnila nebo už neexistuje. Nic jsme nepřepsali. Porovnejte rozepsané hodnoty s aktuálním přehledem.';
            } catch (PDOException $e) {
                $saved = false;
                if ((int)($e->errorInfo[1] ?? 0) === 1062) {
                    $errors['collection_slug'] = 'Slug kolekce už existuje. Zadejte jiný.';
                } else {
                    koraLog('warning', 'media collection save failed', ['code' => $e->getCode()]);
                    $problem = 'Zápis kolekce se nezdařil. Zkontrolujte přehled a zkuste akci znovu.';
                }
            }
            if ($saved) {
                $savedId = $create ? (int)$pdo->lastInsertId() : $id;
                mediaFlashSet('success', $create ? 'Kolekce médií byla vytvořena.' : 'Kolekce médií byla uložena.');
                logAction($create ? 'media_collection_create' : 'media_collection_update', 'id=' . $savedId);
                mediaAdminRedirectWithFlash(mediaAdminPath(array_merge($state, ['collection_edit' => 0])));
            }
        }
        mediaEditorFailure('collection', $id, $review, $fields, $errors, $problem);
        mediaAdminRedirectWithFlash($target);
    }

    if ($action === 'upload') {
        // Po chybě nevracej soukromý upload na veřejnou výchozí volbu.
        $_SESSION['media_upload_retry'] = ['collection' => '', 'visibility' => 'private'];
        $choice = $_POST['upload_collection_id'] ?? '';
        $uploadCollection = mediaReviewedCollection($pdo, $choice);
        if ($choice !== '' && $uploadCollection === null) {
            $problem = 'Kolekce už není dostupná nebo se změnila. Zkontrolujte výchozí viditelnost a vyberte soubory znovu.';
            mediaFlashSet('error', $problem);
            mediaFlashSetFieldError('upload_collection_id', $problem);
            mediaAdminRedirectWithFlash($target);
        }
        $uploadVisibility = $uploadCollection['default_visibility'] ?? $_POST['upload_visibility'] ?? null;
        if (!is_string($uploadVisibility) || !isset(mediaVisibilityOptions()[$uploadVisibility])) {
            $problem = 'Vyberte viditelnost nahrávaných souborů a znovu zvolte soubory.';
            mediaFlashSet('error', $problem);
            mediaFlashSetFieldError('upload_visibility', $problem);
            mediaAdminRedirectWithFlash($target);
        }
        $_SESSION['media_upload_retry'] = [
            'collection' => $uploadCollection !== null ? mediaCollectionChoice($uploadCollection) : '',
            'visibility' => ($_POST['upload_visibility'] ?? null) === 'private' ? 'private' : $uploadVisibility,
        ];
        $files = $_FILES['media_files'] ?? null;
        $uploadedCount = 0;
        $uploadedImage = false;
        $errors = [];

        if (!is_array($files) || !isset($files['name']) || !is_array($files['name'])) {
            mediaFlashSet('error', $mediaUploadNoFileErrorMessage);
            mediaFlashSetFieldError('media_files', $mediaUploadNoFileErrorMessage);
            mediaAdminRedirectWithFlash($target);
        }

        $count = count($files['name']);
        for ($i = 0; $i < $count; $i++) {
            $singleFile = [
                'name' => $files['name'][$i] ?? '',
                'type' => $files['type'][$i] ?? '',
                'tmp_name' => $files['tmp_name'][$i] ?? '',
                'error' => $files['error'][$i] ?? UPLOAD_ERR_NO_FILE,
                'size' => $files['size'][$i] ?? 0,
            ];

            if ($singleFile['name'] === '' && (int)$singleFile['error'] === UPLOAD_ERR_NO_FILE) {
                continue;
            }

            $stored = mediaStoreUploadedFile($singleFile, $uploadVisibility, null, static function (array $stored) use ($pdo, $uploadCollection, $uploadVisibility): bool {
                return mediaCollectionWrite(
                    $pdo,
                    (int)($uploadCollection['id'] ?? 0),
                    $uploadCollection !== null ? mediaCollectionReview($uploadCollection) : null,
                    static fn (): bool => $pdo->prepare(
                        "INSERT INTO cms_media
                 (filename, original_name, mime_type, file_size, folder, collection_id, alt_text, caption, description,
                  credit, license_label, license_url, visibility, uploaded_by)
                 VALUES (?, ?, ?, ?, 'media', ?, '', '', '', ?, ?, ?, ?, ?)"
                    )->execute([
                $stored['filename'],
                $stored['original_name'],
                $stored['mime_type'],
                (int)$stored['file_size'],
                $uploadCollection !== null ? (int)$uploadCollection['id'] : null,
                $uploadCollection !== null ? trim((string)($uploadCollection['default_credit'] ?? '')) : '',
                $uploadCollection !== null ? trim((string)($uploadCollection['default_license_label'] ?? '')) : '',
                $uploadCollection !== null ? normalizeMediaLicenseUrl((string)($uploadCollection['default_license_url'] ?? '')) : '',
                $uploadVisibility,
                currentUserId(),
                ])
                );
            });
            if (!$stored['ok']) {
                $errors[] = ($singleFile['name'] !== '' ? $singleFile['name'] : 'Soubor') . ': ' . $stored['error'];
                continue;
            }
            $uploadedCount++;
            $uploadedImage = $uploadedImage || mediaCanPreviewImage($stored);
        }

        if ($uploadedCount === 0 && $errors === []) {
            mediaFlashSet('error', $mediaUploadNoFileErrorMessage);
            mediaFlashSetFieldError('media_files', $mediaUploadNoFileErrorMessage);
            mediaAdminRedirectWithFlash($target);
        }

        if ($uploadedCount > 0) {
            $summary = $uploadedCount === 1 ? 'Nahráno.' : 'Počet nahraných souborů: ' . $uploadedCount . '.';
            $summary .= ' Viditelnost: ' . mediaVisibilityOptions()[$uploadVisibility] . '.';
            if ($uploadedImage) {
                $summary .= ' Nezapomeňte vyplnit alt text u obrázků.';
            }
            mediaFlashSet('success', $summary);
            logAction('media_upload', 'count=' . $uploadedCount . ';visibility=' . $uploadVisibility);
        }
        if ($errors !== []) {
            mediaFlashSet('error', 'Počet nenahraných souborů: ' . count($errors) . '. Podrobnosti najdete u výběru souborů.');
            $mediaUploadFileErrorMessage .= ' Znovu vyberte jen neúspěšné soubory. Detaily: ' . implode(' ', $errors);
            mediaFlashSetFieldError('media_files', $mediaUploadFileErrorMessage);
        } else {
            unset($_SESSION['media_upload_retry']);
        }

        mediaAdminRedirectWithFlash($target);
    }

    if ($action === 'update_meta') {
        $mediaId = inputInt('post', 'media_id');
        $media = $mediaId !== null ? mediaGetById($mediaId) : null;
        if ($media === null) {
            mediaFlashSet('error', 'Médium nebylo nalezeno.');
            mediaAdminRedirectWithFlash($target);
        }

        $review = is_string($_POST['media_revision'] ?? null) ? $_POST['media_revision'] : '';
        $errors = [];
        $fields = mediaEditorValues($_POST, false, $errors);
        $collectionId = (int)$fields['collection_id'];
        if ($collectionId > 0 && mediaCollectionById($pdo, $collectionId) === null) {
            $errors['collection_id'] = 'Vybraná kolekce nebyla nalezena.';
        }
        $newVisibility = $fields['visibility'];
        if ($newVisibility === 'private' && mediaIsPublic($media) && mediaHasUsage($media)) {
            $errors['visibility'] = 'Použité médium nelze přepnout do soukromého režimu, dokud je vložené v obsahu.';
        }
        if ($newVisibility === 'public' && !mediaIsPublic($media) && ($_POST['confirm_media_publish'] ?? null) !== '1') {
            $errors['confirm_media_publish'] = 'Potvrďte, že se soubor smí zpřístupnit veřejnosti.';
        }
        if ($errors || !mediaRevisionMatches($media, $review)) {
            $message = !mediaRevisionMatches($media, $review)
                ? 'Médium se mezitím změnilo. Nic jsme nepřepsali. Porovnejte rozepsané údaje s aktuálním stavem.'
                : implode(' ', $errors);
            mediaEditorFailure('media', (int)$mediaId, $review, $fields, $errors, $message);
            mediaAdminRedirectWithFlash($target);
        }

        $saveMetadata = static function () use ($pdo, $collectionId, $fields, $media): bool {
            return mediaCollectionWrite($pdo, $collectionId, null, static fn (): bool => mediaPersistChange(
                $pdo,
                $media,
                'collection_id = ?, alt_text = ?, caption = ?, description = ?, credit = ?, license_label = ?, license_url = ?, visibility = ?',
                [$collectionId ?: null, $fields['alt_text'], $fields['caption'], $fields['description'], $fields['credit'],
                    $fields['license_label'], normalizeMediaLicenseUrl($fields['license_url']), $fields['visibility']]
            ));
        };
        $switchResult = mediaSwitchVisibility($media, $newVisibility, $saveMetadata);
        if (!$switchResult['ok']) {
            mediaEditorFailure('media', (int)$mediaId, $review, $fields, [], (string)($switchResult['error'] ?? 'Metadata se nepodařilo bezpečně uložit.'));
            mediaAdminRedirectWithFlash($target);
        }

        mediaFlashSet('success', 'Metadata média byla uložena.');
        logAction('media_update', 'id=' . $mediaId);
        mediaAdminRedirectWithFlash($target);
    }

    if ($action === 'replace') {
        $mediaId = inputInt('post', 'media_id');
        $media = $mediaId !== null ? mediaGetById($mediaId) : null;
        if ($media === null) {
            mediaFlashSet('error', 'Médium nebylo nalezeno.');
            mediaAdminRedirectWithFlash($target);
        }

        if (!mediaRevisionMatches($media, $_POST['media_revision'] ?? null)) {
            mediaFlashSet('error', 'Médium se mezitím změnilo. Před další akcí zkontrolujte aktuální soubor.');
            mediaAdminRedirectWithFlash($target);
        }
        if (($_POST['confirm_media_replace'] ?? null) !== '1') {
            $problem = 'Potvrďte nahrazení původního souboru a vyberte nový soubor znovu.';
            mediaFlashSetFieldError('confirm_media_replace', $problem);
            mediaFlashSet('error', $problem);
            mediaAdminRedirectWithFlash($target);
        }
        $stored = mediaStoreUploadedFile(
            $_FILES['replacement_file'] ?? [],
            normalizeMediaVisibility((string)$media['visibility']),
            $media,
            static fn (array $stored): bool => mediaPersistChange(
                $pdo,
                $media,
                'filename = ?, original_name = ?, mime_type = ?, file_size = ?',
                [$stored['filename'], $stored['original_name'], $stored['mime_type'], (int)$stored['file_size']]
            )
        );
        if (!$stored['ok']) {
            mediaFlashSet('error', $mediaReplacementFileErrorMessage . ' Detail: ' . (string)$stored['error']);
            mediaFlashSetFieldError('replacement_file', $mediaReplacementFileErrorMessage);
            mediaAdminRedirectWithFlash($target);
        }

        mediaFlashSet('success', 'Soubor byl nahrazen bez změny jeho ID.');
        logAction('media_replace', 'id=' . $mediaId);
        mediaAdminRedirectWithFlash($target);
    }

    if ($action === 'delete') {
        $mediaId = inputInt('post', 'media_id');
        $media = $mediaId !== null ? mediaGetById($mediaId) : null;
        if ($media === null) {
            mediaFlashSet('error', 'Médium nebylo nalezeno.');
            mediaAdminRedirectWithFlash($target);
        }

        if (mediaHasUsage($media)) {
            mediaFlashSet('error', 'Použité médium nelze smazat, dokud je vložené v obsahu.');
            mediaAdminRedirectWithFlash($target);
        }

        $confirmFieldName = 'confirm_media_delete_' . $mediaId;
        $confirmMediaDelete = isset($_POST[$confirmFieldName])
            && $_POST[$confirmFieldName] === '1';
        if (!$confirmMediaDelete) {
            mediaFlashSet('error', $mediaDeleteConfirmErrorMessage);
            mediaFlashSetFieldError($confirmFieldName, $mediaDeleteConfirmErrorMessage);
            mediaAdminRedirectWithFlash($target);
        }

        if (!mediaRevisionMatches($media, $_POST['media_revision'] ?? null)) {
            mediaFlashSet('error', 'Médium se mezitím změnilo. Před další akcí zkontrolujte aktuální soubor.');
            mediaAdminRedirectWithFlash($target);
        }
        if (!mediaDeletePhysicalFiles($media, null, null, static fn (): bool => mediaPersistChange($pdo, $media, ''))) {
            mediaFlashSet('error', $mediaDeleteFilesystemErrorMessage);
            mediaAdminRedirectWithFlash($target);
        }
        mediaFlashSet('success', 'Soubor byl smazán.');
        logAction('media_delete', 'id=' . $mediaId);
        mediaAdminRedirectWithFlash($target);
    }

    if ($action === 'bulk') {
        $selected = mediaBulkSelection($_POST['media_ids'] ?? null, $_POST['media_versions'] ?? null);
        if (!$selected) {
            mediaFlashSet('error', 'Vyberte média z aktuální stránky a zkontrolujte výběr.');
            mediaAdminRedirectWithFlash($target);
        }
        $bulkAction = $_POST['bulk_action'] ?? '';
        if (!in_array($bulkAction, ['make_public', 'make_private', 'assign_collection', 'apply_collection_defaults', 'delete_unused'], true)) {
            $problem = 'Vyberte hromadnou akci a znovu označte média na této stránce.';
            mediaFlashSet('error', $problem);
            mediaFlashSetFieldError('bulk_action', $problem);
            mediaAdminRedirectWithFlash($target);
        }
        $bulkCollection = null;
        if (in_array($bulkAction, ['assign_collection', 'apply_collection_defaults'], true)) {
            $bulkCollection = mediaReviewedCollection($pdo, $_POST['bulk_collection_id'] ?? null);
            if ($bulkCollection === null) {
                $detail = 'Vyberte aktuální kolekci. Pokud se změnily výchozí údaje, zkontrolujte je znovu.';
                mediaFlashSet('error', $detail);
                mediaFlashSetFieldError('bulk_collection_id', $detail);
                mediaAdminRedirectWithFlash($target);
            }
        }
        if (in_array($bulkAction, ['delete_unused', 'make_public'], true)) {
            $confirm = 'confirm_media_bulk_' . $bulkAction;
            if (($_POST[$confirm] ?? null) !== '1') {
                $problem = $bulkAction === 'delete_unused'
                    ? 'Před provedením potvrďte smazání vybraných nepoužitých médií.'
                    : 'Před provedením potvrďte zveřejnění vybraných médií.';
                mediaFlashSet('error', $problem);
                mediaFlashSetFieldError($confirm, $problem);
                mediaAdminRedirectWithFlash($target);
            }
        }

        $placeholders = implode(',', array_fill(0, count($selected), '?'));
        $stmt = $pdo->prepare("SELECT * FROM cms_media WHERE id IN ({$placeholders}) ORDER BY id");
        $stmt->execute(array_keys($selected));
        $mediaRows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        if (count($selected) !== count($mediaRows) || array_filter(
            $mediaRows,
            static fn (array $row): bool => !mediaRevisionMatches($row, $selected[(int)$row['id']] ?? null)
        )) {
            mediaFlashSet('error', 'Výběr se mezitím změnil. Nic jsme neupravili, vyberte média znovu.');
            mediaAdminRedirectWithFlash($target);
        }

        $updatedCount = 0;
        $deletedCount = 0;
        $blockedCount = 0;
        foreach ($mediaRows as $media) {
            if ($bulkAction === 'make_public' || $bulkAction === 'make_private') {
                $visibility = $bulkAction === 'make_public' ? 'public' : 'private';
                if ($media['visibility'] === $visibility) {
                    continue;
                }
                if ($visibility === 'private' && mediaHasUsage($media)) {
                    $blockedCount++;
                    continue;
                }
                $result = mediaSwitchVisibility(
                    $media,
                    $visibility,
                    static fn (): bool => mediaPersistChange($pdo, $media, 'visibility = ?', [$visibility])
                );
                if ($result['ok']) {
                    $updatedCount++;
                } else {
                    $blockedCount++;
                }
                continue;
            }

            if ($bulkCollection !== null) {
                $set = 'collection_id = ?';
                $values = [(int)$bulkCollection['id']];
                if ($bulkAction === 'apply_collection_defaults') {
                    $set .= ", credit = CASE WHEN TRIM(COALESCE(credit, '')) = '' THEN ? ELSE credit END,
                        license_label = CASE WHEN TRIM(COALESCE(license_label, '')) = '' THEN ? ELSE license_label END,
                        license_url = CASE WHEN TRIM(COALESCE(license_url, '')) = '' THEN ? ELSE license_url END";
                    $values[] = $bulkCollection['default_credit'];
                    $values[] = $bulkCollection['default_license_label'];
                    $values[] = normalizeMediaLicenseUrl((string)$bulkCollection['default_license_url']);
                }
                if (mediaCollectionWrite(
                    $pdo,
                    (int)$bulkCollection['id'],
                    mediaCollectionReview($bulkCollection),
                    static fn (): bool => mediaPersistChange($pdo, $media, $set, $values)
                )) {
                    $updatedCount++;
                } else {
                    $blockedCount++;
                }
                continue;
            }

            if ($bulkAction === 'delete_unused') {
                if (mediaHasUsage($media) || !mediaDeletePhysicalFiles(
                    $media,
                    null,
                    null,
                    static fn (): bool => mediaPersistChange($pdo, $media, '')
                )) {
                    $blockedCount++;
                    continue;
                }
                $deletedCount++;
            }
        }

        if ($blockedCount > 0 && $updatedCount + $deletedCount === 0) {
            mediaFlashSet('error', 'U ' . $blockedCount . ' médií byla akce zablokována kvůli použití, souběžné změně nebo chybě souboru.');
            mediaAdminRedirectWithFlash($target);
        }

        if ($bulkAction === 'make_public') {
            mediaFlashSet('success', 'Veřejně označeno ' . $updatedCount . ' médií.');
        } elseif ($bulkAction === 'make_private') {
            mediaFlashSet('success', 'Soukromě označeno ' . $updatedCount . ' médií.');
        } elseif ($bulkAction === 'assign_collection') {
            mediaFlashSet('success', 'Do kolekce přiřazeno ' . $updatedCount . ' médií.');
        } elseif ($bulkAction === 'apply_collection_defaults') {
            mediaFlashSet('success', 'Výchozí metadata z kolekce doplněna u ' . $updatedCount . ' médií.');
        } elseif ($bulkAction === 'delete_unused') {
            mediaFlashSet('success', 'Smazáno ' . $deletedCount . ' nepoužitých médií.');
        }

        if ($blockedCount > 0) {
            mediaFlashSet('error', 'U ' . $blockedCount . ' médií byla akce zablokována kvůli použití, souběžné změně nebo chybě souboru.');
        }

        logAction('media_bulk', 'action=' . $bulkAction . ';count=' . count($mediaRows));
        mediaAdminRedirectWithFlash($target);
    }
}

$flash = mediaFlashPull();
$mediaFieldErrors = mediaFlashPullFieldErrors();
$successMessages = array_values(array_filter((array)($flash['success'] ?? []), 'is_string'));
$errorMessages = array_values(array_filter((array)($flash['error'] ?? []), 'is_string'));

$editItem = $state['edit'] > 0 ? mediaGetById($state['edit']) : null;
// Načteme jeden výskyt navíc, abychom poznali, zda je seznam zkrácený.
$editUsages = $editItem ? mediaFindUsages($editItem, 51) : [];
$moreUsages = count($editUsages) > 50;
if ($moreUsages) {
    $editUsages = array_slice($editUsages, 0, 50);
}
$allItems = mediaAdminFetchItems($pdo, $state);
$totalItems = count($allItems);
$totalPages = max(1, (int)ceil($totalItems / $perPage));
if ($state['page'] > $totalPages) {
    $state['page'] = $totalPages;
}
$offset = ($state['page'] - 1) * $perPage;
$items = array_slice($allItems, $offset, $perPage);

$usageFlags = [];
foreach ($items as $item) {
    $usageFlags[(int)$item['id']] = mediaHasUsage($item);
}

$uploaderOptions = mediaAdminUploaderOptions($pdo);
$collectionOptions = mediaCollectionOptions($pdo);
$hasFilters = $state['q'] !== '' || $state['type'] !== '' || $state['visibility'] !== '' || $state['usage'] !== ''
    || $state['metadata'] !== '' || $state['collection'] > 0 || $state['uploader'] > 0;
$collectionsById = array_column($collectionOptions, null, 'id');
$unknownCollection = $state['collection'] > 0 && !isset($collectionsById[$state['collection']]);
$unknownUploader = $state['uploader'] > 0 && !isset(array_column($uploaderOptions, null, 'id')[$state['uploader']]);
$uploadRetry = $_SESSION['media_upload_retry'] ?? [];
unset($_SESSION['media_upload_retry']);
$uploadChoice = $uploadRetry['collection'] ?? '';
$uploadVisibility = $uploadRetry['visibility'] ?? 'public';
if ($uploadChoice !== '') {
    $currentCollection = $collectionsById[(int)$uploadChoice] ?? null;
    if (!$currentCollection || mediaCollectionChoice($currentCollection) !== $uploadChoice) {
        $uploadChoice = '';
        $uploadVisibility = 'private';
        $mediaFieldErrors['upload_collection_id'] = 'Kolekce se mezitím změnila nebo už není dostupná. Vyberte ji znovu a ověřte viditelnost.';
        $errorMessages[] = $mediaFieldErrors['upload_collection_id'];
    }
}
$editCollection = $state['collection_edit'] > 0 ? mediaCollectionById($pdo, $state['collection_edit']) : null;
$retry = $_SESSION['media_editor_retry'] ?? null;
unset($_SESSION['media_editor_retry']);
$collectionReview = $editCollection ? mediaCollectionReview($editCollection) : '';
$collectionDraft = $editCollection;
$mediaDraft = $editItem;
$collectionConflict = false;
$mediaConflict = false;
if (is_array($retry) && $retry['editor'] === 'collection' && $retry['id'] === $state['collection_edit']) {
    $collectionDraft = $retry['values'];
    if (!isset(mediaVisibilityOptions()[$collectionDraft['default_visibility']])) {
        $collectionDraft['default_visibility'] = $editCollection['default_visibility'] ?? 'private';
    }
    $collectionConflict = $collectionReview !== $retry['review'] || ($retry['id'] > 0 && !$editCollection);
} elseif (is_array($retry) && $retry['editor'] === 'media' && $editItem && $retry['id'] === (int)$editItem['id']) {
    $mediaDraft = $retry['values'] + $editItem;
    if (!isset(mediaVisibilityOptions()[$mediaDraft['visibility']])) {
        $mediaDraft['visibility'] = $editItem['visibility'];
    }
    $mediaConflict = !mediaRevisionMatches($editItem, $retry['review']);
}
$draftCollectionId = (int)($mediaDraft['collection_id'] ?? 0);
$missingDraftCollection = $draftCollectionId > 0 && !isset($collectionsById[$draftCollectionId]);
if ($missingDraftCollection && !isset($mediaFieldErrors['collection_id'])) {
    $mediaFieldErrors['collection_id'] = 'Vybraná kolekce už není dostupná. Vyberte jinou kolekci nebo možnost Bez kolekce.';
    $errorMessages[] = $mediaFieldErrors['collection_id'];
}
$mediaFieldErrorNames = array_keys($mediaFieldErrors);
$fieldAttributes = static fn (string $field, array $help = []): string =>
    adminFieldAttributes($field, $mediaFieldErrorNames, [], $help);
$fieldError = static function (string $field) use ($mediaFieldErrorNames, $mediaFieldErrors): void {
    adminRenderFieldError($field, $mediaFieldErrorNames, [], $mediaFieldErrors[$field] ?? '');
};
if ($state['edit'] && !$editItem) {
    $errorMessages[] = 'Médium už není dostupné. Vyberte jiný soubor z přehledu.';
}
if ($state['collection_edit'] && !$editCollection && !$collectionConflict) {
    $errorMessages[] = 'Kolekce už není dostupná. Vyberte jinou kolekci z přehledu.';
}
// Odeslání bez fragmentu: po přesměrování nesmí kotva výsledků přeskočit hlášky.
$postPath = mediaAdminPath($state);
$basePath = mediaAdminPath(array_merge($state, ['page' => 1, 'edit' => 0]));
$pagerBase = $basePath . (str_contains($basePath, '?') ? '&' : '?');

adminHeader('Knihovna médií');
?>
<?php foreach ($successMessages as $message): ?>
  <p class="success" role="status"><?= h($message) ?></p>
<?php endforeach; ?>
<?php foreach ($errorMessages as $message): ?>
  <p class="error" role="alert" aria-atomic="true"><?= h($message) ?></p>
<?php endforeach; ?>
<?php if ($editItem && ($successMessages || $errorMessages)): ?>
  <p><a href="#media-edit-title">Přejít na úpravu média: <?= h(mediaOriginalName($editItem)) ?></a></p>
<?php endif; ?>

<form method="post" action="<?= h($postPath) ?>" enctype="multipart/form-data" novalidate class="media-upload-form">
  <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
  <input type="hidden" name="action" value="upload">
  <input type="hidden" name="return_to" value="<?= h($postPath) ?>">
  <fieldset>
    <legend>Nahrát soubory do knihovny</legend>
    <label for="media_files">Vyberte soubory <span aria-hidden="true">*</span></label>
    <input type="file" id="media_files" name="media_files[]" multiple required aria-required="true"
           accept="image/jpeg,image/png,image/gif,image/webp,audio/*,video/*,.vtt,text/vtt,.pdf,.zip,.doc,.docx,.xls,.xlsx,.csv,.txt"
           <?= adminFieldAttributes('media_files', $mediaFieldErrorNames, [], ['media-upload-help'], 'media-upload-error') ?>>
    <small id="media-upload-help" class="field-help">Obrázky, audio, video, WebVTT titulky a dokumenty. SVG už knihovna z bezpečnostních důvodů nepřijímá. Max <?= h($mediaUploadLimitLabel) ?> na soubor.</small>
    <?php adminRenderFieldError('media_files', $mediaFieldErrorNames, [], $mediaFieldErrors['media_files'] ?? '', 'media-upload-error'); ?>

    <label for="upload_collection_id">Kolekce médií</label>
    <select id="upload_collection_id" name="upload_collection_id" <?= $fieldAttributes('upload_collection_id', ['upload-collection-help']) ?>>
      <option value="">Bez kolekce</option>
      <?php foreach ($collectionOptions as $collection): ?>
        <?php $choice = mediaCollectionChoice($collection); ?>
        <option value="<?= h($choice) ?>"<?= $choice === $uploadChoice ? ' selected' : '' ?>><?= h((string)$collection['name']) ?> (<?= h(mediaVisibilityOptions()[$collection['default_visibility']]) ?>)</option>
      <?php endforeach; ?>
    </select>
    <?php $fieldError('upload_collection_id'); ?>
    <small id="upload-collection-help" class="field-help">Při uploadu do kolekce se použije její výchozí viditelnost, kredit a licence.</small>

    <label for="upload_visibility">Viditelnost nových souborů bez kolekce</label>
    <select id="upload_visibility" name="upload_visibility"<?= $fieldAttributes('upload_visibility', ['upload-visibility-help']) ?>>
      <?php foreach (mediaVisibilityOptions() as $visibilityValue => $visibilityLabel): ?>
        <option value="<?= h($visibilityValue) ?>"<?= $uploadVisibility === $visibilityValue ? ' selected' : '' ?>><?= h($visibilityLabel) ?></option>
      <?php endforeach; ?>
    </select>
    <?php $fieldError('upload_visibility'); ?>
    <small id="upload-visibility-help" class="field-help">Veřejná média lze vkládat do obsahu. Soukromá média se vydávají jen přes chráněný endpoint pro správce obsahu. Pokud vyberete kolekci, má přednost výchozí viditelnost kolekce.</small>

    <button type="submit" class="btn media-upload-submit">Nahrát soubory</button>
  </fieldset>
</form>

<section class="media-collections-section" aria-labelledby="media-collections-heading">
  <h2 id="media-collections-heading" tabindex="-1">Kolekce médií</h2>
  <p class="field-help">Kolekce pomáhají držet větší knihovnu jako archiv: nové uploady mohou převzít výchozí viditelnost, kredit a licenci.</p>

  <form method="post" action="<?= h($postPath) ?>" novalidate class="media-collection-form">
    <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
    <input type="hidden" name="action" value="save_collection">
    <input type="hidden" name="collection_id" value="<?= $collectionConflict ? '' : (int)($editCollection['id'] ?? 0) ?>">
    <?php if ($editCollection && !$collectionConflict): ?>
      <input type="hidden" name="collection_review" value="<?= h($collectionReview) ?>">
    <?php endif; ?>
    <input type="hidden" name="return_to" value="<?= h($postPath) ?>">
    <fieldset>
      <legend><?= $editCollection !== null ? 'Upravit kolekci médií' : 'Přidat kolekci médií' ?></legend>

      <label for="collection_name">Název kolekce <span aria-hidden="true">*</span></label>
      <input type="text" id="collection_name" name="collection_name" maxlength="160"<?= $fieldAttributes('collection_name') ?> required aria-required="true" value="<?= h((string)($collectionDraft['name'] ?? '')) ?>">
      <?php $fieldError('collection_name'); ?>

      <label for="collection_slug">Slug kolekce</label>
      <input type="text" id="collection_slug" name="collection_slug" maxlength="180"<?= $fieldAttributes('collection_slug', ['collection-slug-help']) ?> value="<?= h((string)($collectionDraft['slug'] ?? '')) ?>">
      <?php $fieldError('collection_slug'); ?>
      <small id="collection-slug-help" class="field-help">Prázdný slug se vygeneruje z názvu. Slug musí být unikátní.</small>

      <label for="collection_description">Popis kolekce</label>
      <textarea id="collection_description" name="collection_description"<?= $fieldAttributes('collection_description') ?> rows="3"><?= h((string)($collectionDraft['description'] ?? '')) ?></textarea>
      <?php $fieldError('collection_description'); ?>

      <label for="collection_default_visibility">Výchozí viditelnost</label>
      <select id="collection_default_visibility" name="collection_default_visibility"<?= $fieldAttributes('collection_default_visibility') ?>>
        <?php foreach (mediaVisibilityOptions() as $visibilityValue => $visibilityLabel): ?>
          <option value="<?= h($visibilityValue) ?>"<?= normalizeMediaVisibility((string)($collectionDraft['default_visibility'] ?? 'public')) === $visibilityValue ? ' selected' : '' ?>><?= h($visibilityLabel) ?></option>
        <?php endforeach; ?>
      </select>
      <?php $fieldError('collection_default_visibility'); ?>

      <label for="collection_default_credit">Výchozí kredit</label>
      <input type="text" id="collection_default_credit" name="collection_default_credit" maxlength="255"<?= $fieldAttributes('collection_default_credit') ?> value="<?= h((string)($collectionDraft['default_credit'] ?? '')) ?>">
      <?php $fieldError('collection_default_credit'); ?>

      <label for="collection_default_license_label">Výchozí licence</label>
      <input type="text" id="collection_default_license_label" name="collection_default_license_label" maxlength="120"<?= $fieldAttributes('collection_default_license_label') ?> value="<?= h((string)($collectionDraft['default_license_label'] ?? '')) ?>">
      <?php $fieldError('collection_default_license_label'); ?>

      <label for="collection_default_license_url">URL licence</label>
      <input type="url" id="collection_default_license_url" name="collection_default_license_url" maxlength="255"<?= $fieldAttributes('collection_default_license_url', ['collection-license-help']) ?> value="<?= h((string)($collectionDraft['default_license_url'] ?? '')) ?>">
      <?php $fieldError('collection_default_license_url'); ?>
      <small id="collection-license-help" class="field-help">Použijte jen bezpečné adresy začínající http:// nebo https://.</small>

      <label for="collection_sort_order">Pořadí</label>
      <input type="number" id="collection_sort_order" name="collection_sort_order"<?= $fieldAttributes('collection_sort_order') ?> min="0" step="1" max="2147483647" value="<?= h((string)($collectionDraft['sort_order'] ?? '0')) ?>">
      <?php $fieldError('collection_sort_order'); ?>

      <div class="button-row">
        <?php if ($collectionConflict): ?>
          <a class="btn" href="<?= h(mediaAdminPath($state)) ?>">Načíst aktuální stav kolekce</a>
        <?php else: ?>
          <button type="submit" class="btn btn-success"><?= $editCollection !== null ? 'Uložit kolekci' : 'Přidat kolekci' ?></button>
        <?php endif; ?>
        <?php if ($editCollection !== null): ?>
          <a href="<?= h(mediaAdminPath(array_merge($state, ['collection_edit' => 0]))) ?>" class="btn">Zrušit úpravu kolekce</a>
        <?php endif; ?>
      </div>
    </fieldset>
  </form>

  <?php if ($collectionOptions === []): ?>
    <p>Zatím není vytvořená žádná kolekce médií.</p>
  <?php else: ?>
    <div class="table-responsive" role="region" tabindex="0" aria-labelledby="media-table-caption">
      <table>
        <caption id="media-table-caption">Přehled kolekcí médií</caption>
        <thead>
          <tr>
            <th scope="col">Kolekce</th>
            <th scope="col">Výchozí metadata</th>
            <th scope="col">Pořadí</th>
            <th scope="col">Akce</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($collectionOptions as $collection): ?>
            <tr>
              <th scope="row">
                <?= h((string)$collection['name']) ?>
                <span class="table-meta"><?= h((string)$collection['slug']) ?></span>
              </th>
              <td>
                <span class="table-meta"><?= h(mediaVisibilityOptions()[normalizeMediaVisibility((string)$collection['default_visibility'])] ?? 'Veřejné') ?></span>
                <?php if (trim((string)($collection['default_credit'] ?? '')) !== ''): ?>
                  <span class="table-meta">Kredit: <?= h((string)$collection['default_credit']) ?></span>
                <?php endif; ?>
                <?php if (trim((string)($collection['default_license_label'] ?? '')) !== ''): ?>
                  <span class="table-meta">Licence: <?= h((string)$collection['default_license_label']) ?></span>
                <?php endif; ?>
              </td>
              <td><?= (int)$collection['sort_order'] ?></td>
              <td>
                <div class="button-row">
                  <a class="btn" href="<?= h(mediaAdminPath(array_merge($state, ['collection_edit' => (int)$collection['id']]))) ?>#media-collections-heading">Upravit<span class="sr-only"> kolekci <?= h((string)$collection['name']) ?></span></a>
                  <?php $confirmCollection = 'confirm_media_collection_delete_' . (int)$collection['id']; ?>
                  <form method="post" action="<?= h($postPath) ?>" class="inline-form">
                    <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
                    <input type="hidden" name="action" value="delete_collection">
                    <input type="hidden" name="collection_id" value="<?= (int)$collection['id'] ?>">
                    <input type="hidden" name="return_to" value="<?= h($postPath) ?>">
                    <input type="hidden" name="collection_review" value="<?= h(mediaCollectionReview($collection)) ?>">
                    <fieldset>
                      <legend class="sr-only">Smazání kolekce <?= h((string)$collection['name']) ?></legend>
                      <label>
                        <input type="checkbox" name="<?= h($confirmCollection) ?>" value="1"<?= $fieldAttributes($confirmCollection) ?>>
                        Potvrzuji smazání kolekce <?= h((string)$collection['name']) ?>. Soubory zůstanou v knihovně.
                      </label>
                      <?php $fieldError($confirmCollection); ?>
                      <button type="submit" class="btn btn-danger">Smazat<span class="sr-only"> kolekci <?= h((string)$collection['name']) ?></span></button>
                    </fieldset>
                  </form>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</section>

<form method="get" action="<?= h(BASE_URL . '/admin/media.php') ?>#media-results" class="media-filter-form">
  <fieldset>
    <legend>Filtry knihovny médií</legend>
    <div class="media-filter-grid">
      <div>
        <label for="q">Hledat</label>
        <input type="search" id="q" name="q" value="<?= h($state['q']) ?>" aria-describedby="media-search-help">
        <small id="media-search-help" class="field-help">Hledá v názvu souboru i kolekce, alt textu, titulku, popisu, kreditu a názvu licence.</small>
      </div>
      <div>
        <label for="type">Typ média</label>
        <select id="type" name="type">
          <?php foreach (mediaAdminTypeOptions() as $value => $label): ?>
            <option value="<?= h($value) ?>"<?= $state['type'] === $value ? ' selected' : '' ?>><?= h($label) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div>
        <label for="visibility">Viditelnost</label>
        <select id="visibility" name="visibility">
          <option value="">Veřejná i soukromá</option>
          <?php foreach (mediaVisibilityOptions() as $value => $label): ?>
            <option value="<?= h($value) ?>"<?= $state['visibility'] === $value ? ' selected' : '' ?>><?= h($label) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div>
        <label for="collection">Kolekce</label>
        <select id="collection" name="collection">
          <option value="">Všechny kolekce</option>
          <?php if ($unknownCollection): ?>
            <option value="<?= $state['collection'] ?>" selected>Nedostupná kolekce (ID <?= $state['collection'] ?>)</option>
          <?php endif; ?>
          <?php foreach ($collectionOptions as $collection): ?>
            <option value="<?= (int)$collection['id'] ?>"<?= (int)$state['collection'] === (int)$collection['id'] ? ' selected' : '' ?>><?= h((string)$collection['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div>
        <label for="metadata">Kontrola metadat</label>
        <select id="metadata" name="metadata">
          <?php foreach (mediaAdminMetadataOptions() as $value => $label): ?>
            <option value="<?= h($value) ?>"<?= $state['metadata'] === $value ? ' selected' : '' ?>><?= h($label) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div>
        <label for="usage">Použití</label>
        <select id="usage" name="usage">
          <?php foreach (mediaAdminUsageOptions() as $value => $label): ?>
            <option value="<?= h($value) ?>"<?= $state['usage'] === $value ? ' selected' : '' ?>><?= h($label) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div>
        <label for="uploader">Nahrál uživatel</label>
        <select id="uploader" name="uploader">
          <option value="">Všichni uživatelé</option>
          <?php if ($unknownUploader): ?>
            <option value="<?= $state['uploader'] ?>" selected>Nedostupný uživatel (ID <?= $state['uploader'] ?>)</option>
          <?php endif; ?>
          <?php foreach ($uploaderOptions as $uploader): ?>
            <option value="<?= (int)$uploader['id'] ?>"<?= (int)$state['uploader'] === (int)$uploader['id'] ? ' selected' : '' ?>><?= h((string)$uploader['label']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="button-row media-filter-actions">
        <button type="submit" class="btn">Použít filtry</button>
        <?php if ($hasFilters): ?>
          <a href="media.php#media-results" class="btn">Zrušit filtry</a>
        <?php endif; ?>
      </div>
    </div>
  </fieldset>
</form>

<h2 id="media-results" tabindex="-1" aria-describedby="media-result-summary">Výsledky knihovny médií</h2>
<p id="media-result-summary" class="field-help media-result-summary" role="status">
  Nalezeno médií: <strong><?= number_format($totalItems, 0, ',', ' ') ?></strong>.
  <?php if ($items !== []): ?>
    Zobrazeno <?= $offset + 1 ?> až <?= $offset + count($items) ?>. Stránka <?= $state['page'] ?> z <?= $totalPages ?>.
  <?php endif; ?>
</p>
<a href="#q">Upravit filtry</a>
<p class="field-help">Použitá média nelze smazat ani přepnout do soukromého režimu, dokud zůstávají vložená v obsahu.</p>

<?php if ($items === []): ?>
  <?php if ($hasFilters): ?>
    <p>Žádná média neodpovídají zadanému filtru. <a href="media.php#media-results">Zrušit filtry</a></p>
  <?php else: ?>
    <p>Knihovna zatím neobsahuje žádná média. <a href="#media_files">Nahrát soubory</a></p>
  <?php endif; ?>
<?php else: ?>
  <form method="post" action="<?= h($postPath) ?>" class="media-bulk-form">
    <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
    <input type="hidden" name="action" value="bulk">
    <input type="hidden" name="return_to" value="<?= h($postPath) ?>">
    <fieldset>
      <legend>Hromadné akce s médii</legend>
      <div class="button-row media-bulk-actions">
        <label for="bulk_action" class="media-bulk-label">Akce</label>
        <select id="bulk_action" name="bulk_action" class="media-bulk-select"<?= $fieldAttributes('bulk_action', ['media-bulk-help']) ?>>
          <option value="">Vyberte akci</option>
          <option value="make_public">Změnit na veřejné</option>
          <option value="make_private">Změnit na soukromé</option>
          <option value="assign_collection">Přiřadit do kolekce</option>
          <option value="apply_collection_defaults">Doplnit výchozí metadata kolekce</option>
          <option value="delete_unused">Smazat nepoužitá</option>
        </select>
        <?php $fieldError('bulk_action'); ?>
        <label for="bulk_collection_id" class="media-bulk-label">Kolekce pro akci</label>
        <select id="bulk_collection_id" name="bulk_collection_id" class="media-bulk-select"<?= $fieldAttributes('bulk_collection_id') ?>>
          <option value="">Vyberte kolekci</option>
          <?php foreach ($collectionOptions as $collection): ?>
            <option value="<?= h(mediaCollectionChoice($collection)) ?>"><?= h((string)$collection['name']) ?></option>
          <?php endforeach; ?>
        </select>
        <?php $fieldError('bulk_collection_id'); ?>
      </div>
      <p class="field-help" id="media-bulk-help">Označte média na této stránce. Potvrzení je potřeba jen pro zveřejnění nebo smazání. Potvrďte pouze zvolenou akci.</p>
      <label>
        <input type="checkbox" name="confirm_media_bulk_make_public" value="1"<?= $fieldAttributes('confirm_media_bulk_make_public', ['media-bulk-help']) ?>>
        Potvrzuji zpřístupnění vybraných souborů veřejnosti.
      </label>
      <?php $fieldError('confirm_media_bulk_make_public'); ?>
      <label>
        <input type="checkbox" name="confirm_media_bulk_delete_unused" value="1"<?= $fieldAttributes('confirm_media_bulk_delete_unused', ['media-bulk-help']) ?>>
        Potvrzuji trvalé smazání vybraných nepoužitých souborů a jejich náhledů.
      </label>
      <?php $fieldError('confirm_media_bulk_delete_unused'); ?>
      <div class="button-row">
        <button type="submit" class="btn">Provést</button>
      </div>

      <div class="media-grid">
        <?php foreach ($items as $item):
            $mediaId = (int)$item['id'];
            $mediaName = mediaOriginalName($item);
            $kind = mediaDisplayKind($item);
            $availability = mediaAdminAvailability($item);
            $previewUrl = $availability['thumb'];
            $fileUrl = $availability['url'];
            $isUsed = $usageFlags[$mediaId] ?? false;
            $isPublic = mediaIsPublic($item);
            $isSvg = mediaIsSvgMime((string)$item['mime_type']);
            $editUrl = mediaAdminPath(array_merge($state, ['edit' => $mediaId]));
            $mediaDeleteConfirmField = 'confirm_media_delete_' . $mediaId;
            $mediaDeleteConfirmId = 'confirm-media-delete-' . $mediaId;
            $mediaDeleteReviewId = 'media-delete-review-' . $mediaId;
            $mediaDeleteErrorId = 'confirm-media-delete-error-' . $mediaId;
            ?>
          <article class="media-card" aria-labelledby="media-title-<?= $mediaId ?>">
            <input type="hidden" name="media_versions[<?= $mediaId ?>]" value="<?= (int)$item['media_revision'] ?>">
            <div class="media-card__header">
              <label class="media-card__checkbox">
                <input type="checkbox" name="media_ids[]" value="<?= $mediaId ?>"<?php if ($availability['notice'] !== ''): ?> aria-describedby="media-availability-<?= $mediaId ?>"<?php endif; ?>>
                Vybrat<span class="sr-only"> <?= h($mediaName) ?>, číslo <?= $mediaId ?></span>
              </label>
              <span class="status-badge <?= $isUsed ? 'status-badge--published' : 'status-badge--neutral' ?>"><?= $isUsed ? 'Použité' : 'Nepoužité' ?></span>
            </div>

            <?php if ($previewUrl !== ''): ?>
              <a href="<?= h($fileUrl) ?>" target="_blank" rel="noopener noreferrer" class="media-card__link">
                <img src="<?= h($previewUrl) ?>" alt="<?= h(trim((string)($item['alt_text'] ?? '')) !== '' ? (string)$item['alt_text'] : $mediaName) ?>" loading="lazy" class="media-card__image">
                <?= newWindowLinkSrOnlySuffix() ?>
              </a>
            <?php else: ?>
              <div class="media-card__placeholder">
                <?= h(strtoupper($kind === 'file' ? ($isSvg ? 'SVG' : 'FILE') : $kind)) ?>
              </div>
            <?php endif; ?>

            <div class="media-card__body">
              <div>
                <strong class="media-card__title" id="media-title-<?= $mediaId ?>"><?= h($mediaName) ?></strong>
                <?php if ($availability['notice'] !== ''): ?>
                  <p class="field-help" id="media-availability-<?= $mediaId ?>"><strong>Dostupnost:</strong> <?= h($availability['notice']) ?></p>
                <?php endif; ?>
                <span class="table-meta"><?= h((string)$item['mime_type']) ?> · <?= h(number_format(((int)$item['file_size']) / 1024, 0, ',', ' ')) ?> KB</span>
                <span class="table-meta">Nahrál: <?= h((string)$item['uploader_name']) ?></span>
                <?php if (trim((string)($item['collection_name'] ?? '')) !== ''): ?>
                  <span class="table-meta">Kolekce: <?= h((string)$item['collection_name']) ?></span>
                <?php endif; ?>
              </div>

              <div class="status-stack">
                <span class="status-badge <?= $isPublic ? 'status-badge--published' : 'status-badge--hidden' ?>"><?= $isPublic ? 'Veřejné' : 'Soukromé' ?></span>
                <?php $metadataStatus = mediaMetadataStatus($item); ?>
                <span class="status-badge <?= $metadataStatus === 'complete' ? 'status-badge--published' : 'status-badge--pending' ?>"><?= h(mediaMetadataStatusLabel($item)) ?></span>
                <?php if (trim((string)($item['caption'] ?? '')) !== ''): ?>
                  <span class="table-meta">Titulek: <?= h((string)$item['caption']) ?></span>
                <?php endif; ?>
                <?php if (trim((string)($item['credit'] ?? '')) !== ''): ?>
                  <span class="table-meta">Kredit: <?= h((string)$item['credit']) ?></span>
                <?php endif; ?>
                <?php if (trim((string)($item['license_label'] ?? '')) !== ''): ?>
                  <span class="table-meta">Licence: <?= h((string)$item['license_label']) ?></span>
                <?php endif; ?>
              </div>

              <div class="button-row">
                <a href="<?= h($editUrl) ?>#media-edit-title" class="btn">Upravit<span class="sr-only"> <?= h($mediaName) ?>, číslo <?= $mediaId ?></span></a>
                <?php if ($fileUrl !== ''): ?>
                  <a href="<?= h($fileUrl) ?>" class="btn" target="_blank" rel="noopener noreferrer">Otevřít<span class="sr-only"> <?= h($mediaName) ?>, číslo <?= $mediaId ?></span><?= newWindowLinkSrOnlySuffix() ?></a>
                <?php endif; ?>
                <?php if ($isPublic && $fileUrl !== ''): ?>
                  <button type="button" class="btn" data-copy="<?= h($fileUrl) ?>" data-label="<?= h($mediaName) ?>"><span data-copy-text>Kopírovat URL</span><span class="sr-only"> <?= h($mediaName) ?>, číslo <?= $mediaId ?></span></button>
                <?php endif; ?>
              </div>

              <div class="button-row">
                <?php if (!$isUsed): ?>
                  <p id="<?= h($mediaDeleteReviewId) ?>" class="field-help media-delete-review">Smazání odstraní soubor <?= h($mediaName) ?>, jeho metadata a odvozené miniatury z knihovny médií. Nejprve zkontrolujte, že soubor není potřeba v obsahu ani v redakčním archivu.</p>
                  <label for="<?= h($mediaDeleteConfirmId) ?>" class="admin-checkbox-label media-delete-confirm">
                    <input type="checkbox"
                           id="<?= h($mediaDeleteConfirmId) ?>"
                           name="<?= h($mediaDeleteConfirmField) ?>"
                           value="1"
                           required
                           aria-required="true"
                           form="delete-media-<?= $mediaId ?>"
                           <?= adminFieldAttributes($mediaDeleteConfirmField, $mediaFieldErrorNames, [], [$mediaDeleteReviewId], $mediaDeleteErrorId) ?>>
                    Potvrzuji kontrolu a chci médium smazat.<span class="sr-only"> <?= h($mediaName) ?>, číslo <?= $mediaId ?></span>
                  </label>
                  <?php adminRenderFieldError($mediaDeleteConfirmField, $mediaFieldErrorNames, [], $mediaFieldErrors[$mediaDeleteConfirmField] ?? '', $mediaDeleteErrorId); ?>
                <?php endif; ?>
                <button type="submit"
                        form="delete-media-<?= $mediaId ?>"
                        class="btn btn-danger"
                        <?= $isUsed ? ' disabled aria-disabled="true"' : '' ?>
                        data-confirm="Smazat soubor <?= h($mediaName) ?>?">Smazat<span class="sr-only"> <?= h($mediaName) ?>, číslo <?= $mediaId ?></span><?php if ($isUsed): ?><span class="sr-only"> – <?= h($mediaDeleteDisabledReason) ?></span><?php endif; ?></button>
              </div>
            </div>
          </article>
        <?php endforeach; ?>
      </div>
    </fieldset>
  </form>

  <?php foreach ($items as $item): ?>
    <form id="delete-media-<?= (int)$item['id'] ?>" action="<?= h($postPath) ?>" method="post" hidden novalidate>
      <fieldset>
        <legend>Smazání média <?= h(mediaOriginalName($item)) ?></legend>
        <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
        <input type="hidden" name="action" value="delete">
        <input type="hidden" name="media_id" value="<?= (int)$item['id'] ?>">
        <input type="hidden" name="media_revision" value="<?= (int)$item['media_revision'] ?>">
        <input type="hidden" name="return_to" value="<?= h(mediaAdminPath(array_merge($state, ['edit' => 0]))) ?>">
      </fieldset>
    </form>
  <?php endforeach; ?>

  <?= renderPager($state['page'], $totalPages, $pagerBase, 'Stránkování knihovny médií', 'Předchozí', 'Další', 'media-results') ?>
<?php endif; ?>

<?php if ($editItem !== null): ?>
  <?php $editAvailability = mediaAdminAvailability($editItem); ?>
  <section class="media-edit-section" aria-labelledby="media-edit-title">
    <h2 class="media-edit-title" id="media-edit-title" tabindex="-1">Úprava média: <?= h(mediaOriginalName($editItem)) ?></h2>
    <?php if ($editAvailability['notice'] !== ''): ?>
      <p class="field-help" id="media-edit-availability"><strong>Dostupnost:</strong> <?= h($editAvailability['notice']) ?></p>
    <?php endif; ?>
    <?php if (!isset($usageFlags[(int)$editItem['id']])): ?>
      <p class="field-help">Toto médium není na aktuální stránce výsledků. <a href="#q">Upravit filtry</a></p>
    <?php endif; ?>
    <p class="field-help">Zde upravíte metadata, viditelnost a případně nahradíte soubor bez změny jeho ID a odkazů.</p>

    <div class="media-edit-grid">
      <div>
        <form method="post" action="<?= h($postPath) ?>" novalidate>
          <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
          <input type="hidden" name="action" value="update_meta">
          <input type="hidden" name="media_revision" value="<?= $mediaConflict ? '' : (int)$editItem['media_revision'] ?>">
          <input type="hidden" name="media_id" value="<?= (int)$editItem['id'] ?>">
          <input type="hidden" name="return_to" value="<?= h($postPath) ?>">
          <fieldset>
            <legend>Metadata a viditelnost</legend>

            <label for="collection_id">Kolekce</label>
            <select id="collection_id" name="collection_id"<?= $fieldAttributes('collection_id', ['collection-id-help']) ?>>
              <option value="">Bez kolekce</option>
              <?php if ($missingDraftCollection): ?>
                <option value="<?= $draftCollectionId ?>" selected>Nedostupná kolekce (ID <?= $draftCollectionId ?>)</option>
              <?php endif; ?>
              <?php foreach ($collectionOptions as $collection): ?>
                <option value="<?= (int)$collection['id'] ?>"<?= $draftCollectionId === (int)$collection['id'] ? ' selected' : '' ?>><?= h((string)$collection['name']) ?></option>
              <?php endforeach; ?>
            </select>
            <?php $fieldError('collection_id'); ?>
            <small id="collection-id-help" class="field-help">Zařazení do kolekce pomáhá filtrovat archiv. Změna kolekce sama nepřepisuje už vyplněná metadata média.</small>

            <label for="alt_text">Alt text</label>
            <input type="text" id="alt_text" name="alt_text" maxlength="500"<?= $fieldAttributes('alt_text', ['alt-text-help']) ?> value="<?= h((string)($mediaDraft['alt_text'] ?? '')) ?>">
            <?php $fieldError('alt_text'); ?>
            <?php if (trim((string)($mediaDraft['alt_text'] ?? '')) === '' && mediaCanPreviewImage($editItem)): ?>
              <small id="alt-text-help" class="field-help media-alt-warning"><strong>Upozornění:</strong> Obrázek nemá vyplněný alt text. Pro přístupnost (WCAG 2.2) jej prosím doplňte.</small>
            <?php else: ?>
              <small id="alt-text-help" class="field-help">Popis obrázku pro čtečky obrazovky a vyhledávače.</small>
            <?php endif; ?>

            <label for="caption">Titulek</label>
            <textarea id="caption" name="caption"<?= $fieldAttributes('caption') ?> rows="3" class="media-caption-textarea"><?= h((string)($mediaDraft['caption'] ?? '')) ?></textarea>
            <?php $fieldError('caption'); ?>

            <label for="description">Popis</label>
            <textarea id="description" name="description"<?= $fieldAttributes('description', ['media-description-help']) ?> rows="4"><?= h((string)($mediaDraft['description'] ?? '')) ?></textarea>
            <?php $fieldError('description'); ?>
            <small id="media-description-help" class="field-help">Delší interní nebo redakční popis média. Picker jej použije ve výsledku hledání, ale nevkládá ho do HTML obrázku.</small>

            <label for="credit">Kredit</label>
            <input type="text" id="credit" name="credit" maxlength="255"<?= $fieldAttributes('credit') ?> value="<?= h((string)($mediaDraft['credit'] ?? '')) ?>">
            <?php $fieldError('credit'); ?>

            <label for="license_label">Licence</label>
            <input type="text" id="license_label" name="license_label" maxlength="120"<?= $fieldAttributes('license_label') ?> value="<?= h((string)($mediaDraft['license_label'] ?? '')) ?>">
            <?php $fieldError('license_label'); ?>

            <label for="license_url">URL licence</label>
            <input type="url" id="license_url" name="license_url" maxlength="255"<?= $fieldAttributes('license_url', ['license-url-help']) ?> value="<?= h((string)($mediaDraft['license_url'] ?? '')) ?>">
            <?php $fieldError('license_url'); ?>
            <small id="license-url-help" class="field-help">Volitelné. Povolené jsou jen adresy začínající http:// nebo https://.</small>

            <label for="visibility_edit">Viditelnost</label>
            <select id="visibility_edit" name="visibility"<?= $fieldAttributes('visibility', $editAvailability['notice'] !== '' ? ['visibility-edit-help', 'media-edit-availability'] : ['visibility-edit-help']) ?>>
              <?php foreach (mediaVisibilityOptions() as $visibilityValue => $visibilityLabel): ?>
                <option value="<?= h($visibilityValue) ?>"<?= normalizeMediaVisibility((string)($mediaDraft['visibility'] ?? $editItem['visibility'])) === $visibilityValue ? ' selected' : '' ?>><?= h($visibilityLabel) ?></option>
              <?php endforeach; ?>
            </select>
            <?php $fieldError('visibility'); ?>
            <small id="visibility-edit-help" class="field-help">Soukromé médium knihovna nabízí jen oprávněným uživatelům a nezobrazuje ho ve veřejném výběru médií.</small>
            <?php if (!mediaIsPublic($editItem)): ?>
              <label>
                <input type="checkbox" name="confirm_media_publish" value="1" autocomplete="off"<?= $fieldAttributes('confirm_media_publish') ?>>
                Při změně na veřejné potvrzuji zveřejnění tohoto souboru.
              </label>
              <?php $fieldError('confirm_media_publish'); ?>
            <?php endif; ?>

            <div class="button-row media-edit-actions">
              <?php if ($mediaConflict): ?>
                <a class="btn" href="<?= h(mediaAdminPath($state)) ?>#media-edit-title">Načíst aktuální údaje média</a>
              <?php else: ?>
                <button type="submit" class="btn btn-success">Uložit metadata</button>
              <?php endif; ?>
              <a href="<?= h(mediaAdminPath(array_merge($state, ['edit' => 0]))) ?>#media-results" class="btn">Zavřít detail</a>
            </div>
          </fieldset>
        </form>

        <form method="post" action="<?= h($postPath) ?>" enctype="multipart/form-data" novalidate class="media-replace-form">
          <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
          <input type="hidden" name="action" value="replace">
          <input type="hidden" name="media_revision" value="<?= (int)$editItem['media_revision'] ?>">
          <input type="hidden" name="media_id" value="<?= (int)$editItem['id'] ?>">
          <input type="hidden" name="return_to" value="<?= h($postPath) ?>">
          <fieldset>
            <legend>Nahradit soubor</legend>
            <label for="replacement_file">Nový soubor</label>
            <input type="file" id="replacement_file" name="replacement_file" required aria-required="true"
                   accept="image/jpeg,image/png,image/gif,image/webp,audio/*,video/*,.vtt,text/vtt,.pdf,.zip,.doc,.docx,.xls,.xlsx,.csv,.txt"
                   <?= adminFieldAttributes('replacement_file', $mediaFieldErrorNames, [], ['replacement-file-help'], 'replacement-file-error') ?>>
            <small id="replacement-file-help" class="field-help">Náhradní soubor musí zůstat ve stejné MIME rodině. U veřejných souborů se zachovává i přípona, aby staré odkazy zůstaly funkční.</small>
            <?php adminRenderFieldError('replacement_file', $mediaFieldErrorNames, [], $mediaFieldErrors['replacement_file'] ?? '', 'replacement-file-error'); ?>
            <label>
              <input type="checkbox" name="confirm_media_replace" value="1"<?= $fieldAttributes('confirm_media_replace', ['replacement-file-help']) ?>>
              Potvrzuji nahrazení souboru <?= h(mediaOriginalName($editItem)) ?> i na místech, kde je použitý.
            </label>
            <?php $fieldError('confirm_media_replace'); ?>
            <button type="submit" class="btn media-replace-submit">Nahradit soubor</button>
          </fieldset>
        </form>
      </div>

      <div>
        <fieldset>
          <legend>Informace o souboru</legend>
          <dl class="media-info-list">
            <dt><strong>ID</strong></dt>
            <dd><?= (int)$editItem['id'] ?></dd>
            <dt><strong>Název</strong></dt>
            <dd class="media-info-list__value--break"><?= h(mediaOriginalName($editItem)) ?></dd>
            <dt><strong>MIME</strong></dt>
            <dd><?= h((string)$editItem['mime_type']) ?></dd>
            <dt><strong>Velikost</strong></dt>
            <dd><?= h(number_format(((int)$editItem['file_size']) / 1024, 0, ',', ' ')) ?> KB</dd>
            <dt><strong>Kolekce</strong></dt>
            <dd><?= h((string)($editItem['collection_id'] ?? '') !== '' && (int)($editItem['collection_id'] ?? 0) > 0 ? (string)(mediaCollectionById($pdo, (int)$editItem['collection_id'])['name'] ?? 'Neznámá kolekce') : 'Bez kolekce') ?></dd>
            <dt><strong>Stav metadat</strong></dt>
            <dd><?= h(mediaMetadataStatusLabel($editItem)) ?></dd>
            <?php if ($editAvailability['url'] !== ''): ?>
              <dt><strong>URL</strong></dt>
              <dd class="media-info-list__value--url"><a href="<?= h($editAvailability['url']) ?>" target="_blank" rel="noopener noreferrer"><?= h($editAvailability['url']) ?><?= newWindowLinkSrOnlySuffix() ?></a></dd>
            <?php endif; ?>
            <dt><strong>Použití</strong></dt>
            <dd><?= $editUsages === [] ? 'Nepoužité' : ($moreUsages ? 'Více než 50 výskytů' : 'Počet výskytů: ' . count($editUsages)) ?></dd>
          </dl>
        </fieldset>

        <fieldset class="media-usage-fieldset">
          <legend>Použití v obsahu</legend>
          <?php if ($editUsages === []): ?>
            <p class="media-empty-usage">Toto médium zatím není nikde nalezené.</p>
          <?php else: ?>
            <?php if ($moreUsages): ?>
              <p>Zobrazeno je pouze prvních 50 výskytů.</p>
            <?php endif; ?>
            <ul class="media-usage-list">
              <?php foreach ($editUsages as $usage): ?>
                <li>
                  <strong><?= h((string)$usage['label']) ?>:</strong>
                  <?php if (trim((string)$usage['admin_url']) !== ''): ?>
                    <a href="<?= h((string)$usage['admin_url']) ?>"><?= h((string)$usage['title']) ?></a>
                  <?php else: ?>
                    <?= h((string)$usage['title']) ?>
                  <?php endif; ?>
                </li>
              <?php endforeach; ?>
            </ul>
          <?php endif; ?>
        </fieldset>
      </div>
    </div>
  </section>
<?php endif; ?>

<script nonce="<?= cspNonce() ?>">
(() => {
  const liveRegion = document.getElementById('a11y-live');
  const setLiveStatus = (message) => {
    if (!liveRegion) {
      return;
    }
    liveRegion.textContent = '';
    window.setTimeout(() => {
      liveRegion.textContent = message;
    }, 30);
  };

  document.querySelectorAll('[data-copy]').forEach((button) => {
    const caption = button.querySelector('[data-copy-text]');
    if (!caption) return;
    const originalText = caption.textContent;
    let resetTimer;
    button.addEventListener('click', async () => {
      const url = button.getAttribute('data-copy') || '';
      const label = button.getAttribute('data-label') || 'soubor';
      if (!url) {
        return;
      }

      try {
        await navigator.clipboard.writeText(url);
        window.clearTimeout(resetTimer);
        caption.textContent = 'Zkopírováno';
        setLiveStatus('URL pro ' + label + ' byla zkopírována do schránky.');
        resetTimer = window.setTimeout(() => {
          caption.textContent = originalText;
        }, 1600);
      } catch (error) {
        window.prompt('Kopírování do schránky se nepodařilo. Zkopírujte URL ručně:', url);
        setLiveStatus('Kopírování do schránky se nepodařilo, zobrazilo se náhradní dialogové okno.');
      }
    });
  });
})();
</script>

<?php adminFooter(); ?>
