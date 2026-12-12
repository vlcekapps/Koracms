<?php

/**
 * Generický bulk handler pro admin moduly.
 * POST parametry: module, action, ids[], csrf_token, redirect
 */
require_once __DIR__ . '/../db.php';
requireLogin(BASE_URL . '/admin/login.php');
requireHttpMethods(['POST']);
verifyCsrf();

$module = is_string($_POST['module'] ?? null) ? trim($_POST['module']) : '';
$action = is_string($_POST['action'] ?? null) ? trim($_POST['action']) : '';
$redirect = internalRedirectTarget(is_string($_POST['redirect'] ?? null) ? trim($_POST['redirect']) : '', BASE_URL . '/admin/index.php');
$ids = [];
foreach (is_array($_POST['ids'] ?? null) ? $_POST['ids'] : [] as $rawId) {
    $itemId = filter_var($rawId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($itemId === false) {
        $_SESSION['admin_content_error'] = 'Výběr obsahuje neplatnou položku. Vyberte položky znovu.';
        header('Location: ' . $redirect);
        exit;
    }
    $ids[$itemId] = $itemId;
}
$ids = array_values($ids);

if ($ids === [] || $action === '' || $module === '') {
    header('Location: ' . $redirect);
    exit;
}

/**
 * @param array<string,mixed> $context
 */
function adminBulkLogFailure(string $operation, array $context = []): void
{
    koraLog('warning', 'admin bulk operation failed', array_merge([
        'operation' => $operation,
    ], $context));
}

function adminBulkLogFileDeleteFailure(string $module, int $entityId, string $fileRole, string $filePath): void
{
    adminBulkLogFailure('file_delete', [
        'module' => $module,
        'entity_id' => $entityId,
        'file_role' => $fileRole,
        'file_extension' => strtolower((string)pathinfo($filePath, PATHINFO_EXTENSION)),
    ]);
}

$pdo = db_connect();

$moduleConfig = match ($module) {
    'news' => [
        'table'      => 'cms_news',
        'capability' => 'news_manage_own',
        'own_column' => 'author_id',
        'own_check'  => static fn (): bool => canManageOwnNewsOnly(),
        'log_prefix' => 'news',
        'cleanup'    => null,
    ],
    'events' => [
        'table'      => 'cms_events',
        'capability' => 'content_manage_shared',
        'own_column' => null,
        'own_check'  => null,
        'log_prefix' => 'event',
        'cleanup'    => null,
    ],
    'pages' => [
        'table'      => 'cms_pages',
        'capability' => 'content_manage_shared',
        'own_column' => null,
        'own_check'  => null,
        'log_prefix' => 'page',
        'cleanup'    => null,
    ],
    'faq' => [
        'table'      => 'cms_faqs',
        'capability' => 'content_manage_shared',
        'own_column' => null,
        'own_check'  => null,
        'log_prefix' => 'faq',
        'cleanup'    => null,
    ],
    'board' => [
        'table'      => 'cms_board',
        'capability' => 'content_manage_shared',
        'own_column' => null,
        'own_check'  => null,
        'log_prefix' => 'board',
        'cleanup'    => static function (PDO $pdo, array $deleteIds): void {
            $dir = dirname(__DIR__) . '/uploads/board/images/';
            foreach ($deleteIds as $id) {
                $stmt = $pdo->prepare("SELECT id, slug, image_file FROM cms_board WHERE id = ?");
                $stmt->execute([$id]);
                $document = $stmt->fetch() ?: null;
                if (!$document) {
                    continue;
                }
                deleteRedirectsTargetingPath($pdo, boardPublicPath($document));
                $pdo->prepare("DELETE FROM cms_board_publication_events WHERE board_id = ?")->execute([$id]);
                $pdo->prepare("DELETE FROM cms_revisions WHERE entity_type = 'board' AND entity_id = ?")->execute([$id]);
                $file = (string)($document['image_file'] ?? '');
                if ($file !== '' && is_file($dir . $file)) {
                    if (!unlink($dir . $file)) {
                        adminBulkLogFileDeleteFailure('board', (int)$id, 'image_file', $dir . $file);
                    }
                }
            }
        },
    ],
    'downloads' => [
        'table'      => 'cms_downloads',
        'capability' => 'content_manage_shared',
        'own_column' => null,
        'own_check'  => null,
        'log_prefix' => 'download',
        'cleanup'    => static function (PDO $pdo, array $deleteIds): void {
            $dir = dirname(__DIR__) . '/uploads/downloads/';
            $imgDir = $dir . 'images/';
            foreach ($deleteIds as $id) {
                $stmt = $pdo->prepare("SELECT filename, image_file FROM cms_downloads WHERE id = ?");
                $stmt->execute([$id]);
                $row = $stmt->fetch();
                if ($row) {
                    foreach (['filename' => $dir, 'image_file' => $imgDir] as $col => $path) {
                        $f = trim((string)($row[$col] ?? ''));
                        if ($f !== '' && is_file($path . $f)) {
                            if (!unlink($path . $f)) {
                                adminBulkLogFileDeleteFailure('downloads', (int)$id, (string)$col, $path . $f);
                            }
                        }
                    }
                }
            }
        },
    ],
    'polls' => [
        'table'      => 'cms_polls',
        'capability' => 'content_manage_shared',
        'own_column' => null,
        'own_check'  => null,
        'log_prefix' => 'poll',
        'cleanup'    => static function (PDO $pdo, array $deleteIds): void {
            foreach ($deleteIds as $deleteId) {
                pollDeletePermanently($pdo, (int)$deleteId, false);
            }
        },
    ],
    'food' => [
        'table'      => 'cms_food_cards',
        'capability' => 'content_manage_shared',
        'own_column' => null,
        'own_check'  => null,
        'log_prefix' => 'food',
        'cleanup'    => static function (PDO $pdo, array $deleteIds): void {
            $ph = implode(',', array_fill(0, count($deleteIds), '?'));
            $orderStmt = $pdo->prepare("SELECT id FROM cms_food_orders WHERE card_id IN ({$ph})");
            $orderStmt->execute($deleteIds);
            $orderIds = array_map('intval', array_column($orderStmt->fetchAll(), 'id'));
            if ($orderIds !== []) {
                $orderPh = implode(',', array_fill(0, count($orderIds), '?'));
                $pdo->prepare("DELETE FROM cms_food_order_items WHERE order_id IN ({$orderPh})")->execute($orderIds);
            }
            $pdo->prepare("DELETE FROM cms_food_orders WHERE card_id IN ({$ph})")->execute($deleteIds);
            $pdo->prepare("DELETE FROM cms_food_item_variants WHERE card_id IN ({$ph})")->execute($deleteIds);
            $pdo->prepare("DELETE FROM cms_food_items WHERE card_id IN ({$ph})")->execute($deleteIds);
            $pdo->prepare("DELETE FROM cms_food_sections WHERE card_id IN ({$ph})")->execute($deleteIds);
            $pdo->prepare("DELETE FROM cms_revisions WHERE entity_type = 'food' AND entity_id IN ({$ph})")->execute($deleteIds);
        },
    ],
    'gallery_photos' => [
        'table'      => 'cms_gallery_photos',
        'capability' => 'content_manage_shared',
        'own_column' => null,
        'own_check'  => null,
        'log_prefix' => 'gallery_photo',
        'cleanup'    => static function (PDO $pdo, array $deleteIds): void {
            foreach ($deleteIds as $id) {
                $stmt = $pdo->prepare("SELECT id, filename, slug FROM cms_gallery_photos WHERE id = ?");
                $stmt->execute([$id]);
                $photo = $stmt->fetch() ?: null;
                if ($photo === null) {
                    continue;
                }
                deleteGalleryPhotoFile((string)$photo['filename']);
                $pdo->prepare("DELETE FROM cms_redirects WHERE new_path = ?")->execute([galleryPhotoPublicPath($photo)]);
                $pdo->prepare("DELETE FROM cms_revisions WHERE entity_type = 'gallery_photo' AND entity_id = ?")->execute([(int)$photo['id']]);
            }
        },
    ],
    'gallery_albums' => [
        'table'      => 'cms_gallery_albums',
        'capability' => 'content_manage_shared',
        'own_column' => null,
        'own_check'  => null,
        'log_prefix' => 'gallery_album',
        'cleanup'    => static function (PDO $pdo, array $deleteIds): void {
            // Rekurzivní sběr všech podalb
            $allIds = $deleteIds;
            $queue = $deleteIds;
            while ($queue !== []) {
                $ph = implode(',', array_fill(0, count($queue), '?'));
                $sub = $pdo->prepare("SELECT id FROM cms_gallery_albums WHERE parent_id IN ({$ph})");
                $sub->execute($queue);
                $queue = [];
                foreach ($sub->fetchAll(PDO::FETCH_COLUMN) as $subId) {
                    if (!in_array((int)$subId, $allIds, true)) {
                        $allIds[] = (int)$subId;
                        $queue[] = (int)$subId;
                    }
                }
            }
            foreach ($allIds as $id) {
                $albumStmt = $pdo->prepare("SELECT id, slug FROM cms_gallery_albums WHERE id = ?");
                $albumStmt->execute([$id]);
                $album = $albumStmt->fetch() ?: null;

                $photos = $pdo->prepare("SELECT id, filename, slug FROM cms_gallery_photos WHERE album_id = ?");
                $photos->execute([$id]);
                foreach ($photos->fetchAll() as $photo) {
                    deleteGalleryPhotoFile((string)$photo['filename']);
                    $pdo->prepare("DELETE FROM cms_redirects WHERE new_path = ?")->execute([galleryPhotoPublicPath($photo)]);
                    $pdo->prepare("DELETE FROM cms_revisions WHERE entity_type = 'gallery_photo' AND entity_id = ?")->execute([(int)$photo['id']]);
                }
                $pdo->prepare("DELETE FROM cms_gallery_photos WHERE album_id = ?")->execute([$id]);
                if ($album) {
                    $pdo->prepare("DELETE FROM cms_redirects WHERE new_path = ?")->execute([galleryAlbumPublicPath($album)]);
                }
                $pdo->prepare("DELETE FROM cms_revisions WHERE entity_type = 'gallery_album' AND entity_id = ?")->execute([$id]);
                $pdo->prepare("DELETE FROM cms_gallery_albums WHERE id = ?")->execute([$id]);
            }
        },
    ],
    'blog_categories' => [
        'table'      => 'cms_categories',
        'capability' => 'blog_manage_all',
        'own_column' => null,
        'own_check'  => null,
        'log_prefix' => 'blog_category',
        'cleanup'    => static function (PDO $pdo, array $deleteIds): void {
            $ph = implode(',', array_fill(0, count($deleteIds), '?'));
            $pdo->prepare("UPDATE cms_articles SET category_id = NULL WHERE category_id IN ({$ph})")->execute($deleteIds);
        },
    ],
    default => null,
};

if ($moduleConfig === null) {
    header('Location: ' . $redirect);
    exit;
}

requireCapability($moduleConfig['capability']);
$moduleKey = adminContentModuleKey($module);
if ($moduleKey !== null) {
    requireModuleEnabled($moduleKey);
}
if ($action === 'publish' || $action === 'hide') {
    if (in_array($module, ['polls', 'blog_categories'], true)) {
        adminForbidden('Tento typ obsahu nepodporuje hromadnou změnu publikace.');
    }
    requireCapability(adminContentApprovalCapability($module));
}

$galleryAlbumsBulkConfirmed = isset($_POST['confirm_gallery_albums_bulk_action'])
    && (string)$_POST['confirm_gallery_albums_bulk_action'] === '1';
if ($module === 'gallery_albums' && $action === 'delete' && !$galleryAlbumsBulkConfirmed) {
    header('Location: ' . appendUrlQuery($redirect, ['error' => 'gallery_bulk_confirm_required']));
    exit;
}

$genericBulkDeleteConfirmed = isset($_POST['confirm_bulk_delete'])
    && (string)$_POST['confirm_bulk_delete'] === '1';
if ($action === 'delete' && $module !== 'gallery_albums' && !$genericBulkDeleteConfirmed) {
    header('Location: ' . appendUrlQuery($redirect, ['error' => 'bulk_delete_confirm_required']));
    exit;
}

if (in_array($module, ['news', 'faq'], true) && in_array($action, ['delete', 'publish', 'hide'], true)) {
    $table = $moduleConfig['table'];
    $ph = implode(',', array_fill(0, count($ids), '?'));
    $where = "id IN ({$ph}) AND deleted_at IS NULL";
    $params = $ids;
    if ($module === 'news' && canManageOwnNewsOnly()) {
        $where .= ' AND author_id = ?';
        $params[] = currentUserId();
    }
    try {
        $pdo->beginTransaction();
        $selection = $pdo->prepare("SELECT id FROM {$table} WHERE {$where} FOR UPDATE");
        $selection->execute($params);
        if (count($selection->fetchAll(PDO::FETCH_COLUMN)) !== count($ids)) {
            $pdo->rollBack();
            $_SESSION['admin_content_error'] = 'Některá položka už není dostupná. Nic se nezměnilo. Vyberte položky znovu.';
            header('Location: ' . $redirect);
            exit;
        }
        $change = match ($action) {
            'delete' => 'deleted_at = NOW()',
            'publish' => $module === 'faq' ? "status = 'published', is_published = 1" : "status = 'published'",
            'hide' => $module === 'faq' ? 'is_published = 0' : "status = 'pending'",
        };
        $update = $pdo->prepare("UPDATE {$table} SET {$change} WHERE {$where}");
        $update->execute($params);
        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        adminBulkLogFailure($action, ['module' => $module, 'exception' => $exception]);
        $_SESSION['admin_content_error'] = 'Hromadnou akci se nepodařilo dokončit. Zkontrolujte seznam a zkuste to znovu.';
        header('Location: ' . $redirect);
        exit;
    }
    if ($update->rowCount() > 0) {
        logAction($module . '_bulk_' . $action, 'ids=' . implode(',', $ids) . ($action === 'delete' ? ' soft=true' : ''));
    }
} elseif ($action === 'delete') {
    $ownCheck = $moduleConfig['own_check'];
    $table = $moduleConfig['table'];

    // Zjistíme skutečné IDčka (s kontrolou vlastnictví)
    if ($ownCheck !== null && $ownCheck()) {
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $pdo->prepare("SELECT id FROM {$table} WHERE id IN ({$ph}) AND {$moduleConfig['own_column']} = ?");
        $stmt->execute(array_merge($ids, [currentUserId()]));
        $deleteIds = array_column($stmt->fetchAll(), 'id');
    } else {
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $pdo->prepare("SELECT id FROM {$table} WHERE id IN ({$ph})");
        $stmt->execute($ids);
        $deleteIds = array_column($stmt->fetchAll(), 'id');
    }

    $deleteIds = array_map('intval', $deleteIds);

    if ($deleteIds !== []) {
        // Cleanup (soubory, vazební tabulky)
        if ($moduleConfig['cleanup'] !== null) {
            ($moduleConfig['cleanup'])($pdo, $deleteIds);
        }

        // Smazání záznamů
        $ph = implode(',', array_fill(0, count($deleteIds), '?'));
        if ($module !== 'polls') {
            $pdo->prepare("DELETE FROM {$table} WHERE id IN ({$ph})")->execute($deleteIds);
        }

        logAction($moduleConfig['log_prefix'] . '_bulk_delete', 'ids=' . implode(',', $deleteIds));
    }
} elseif ($action === 'publish') {
    $ph = implode(',', array_fill(0, count($ids), '?'));
    $table = $moduleConfig['table'];
    $previousBoardDocuments = [];
    if ($module === 'board') {
        $previousStmt = $pdo->prepare("SELECT * FROM cms_board WHERE id IN ({$ph})");
        $previousStmt->execute($ids);
        foreach ($previousStmt->fetchAll() as $document) {
            $previousBoardDocuments[(int)$document['id']] = $document;
        }
    }

    // Ověříme, zda tabulka má sloupec status
    try {
        if ($module === 'board') {
            $pdo->prepare("UPDATE {$table} SET status = 'published', is_published = 1 WHERE id IN ({$ph}) AND deleted_at IS NULL")->execute($ids);
            $updatedStmt = $pdo->prepare("SELECT * FROM cms_board WHERE id IN ({$ph})");
            $updatedStmt->execute($ids);
            foreach ($updatedStmt->fetchAll() as $updatedDocument) {
                $documentId = (int)($updatedDocument['id'] ?? 0);
                $previousDocument = $previousBoardDocuments[$documentId] ?? [];
                if ($previousDocument !== [] && shouldSendBoardPublicationNotice($previousDocument, $updatedDocument, (string)$pdo->query('SELECT NOW()')->fetchColumn())) {
                    recordBoardPublicationEvent($pdo, $updatedDocument, 'published', currentUserId());
                    $sentNotifications = notifyBoardSubscribers($pdo, $updatedDocument);
                    if ($sentNotifications > 0) {
                        logAction('board_notify', "id={$documentId} sent={$sentNotifications}");
                    }
                }
            }
        } else {
            $pdo->prepare("UPDATE {$table} SET status = 'published' WHERE id IN ({$ph}) AND deleted_at IS NULL")->execute($ids);
        }
        logAction($moduleConfig['log_prefix'] . '_bulk_publish', 'ids=' . implode(',', $ids));
    } catch (\PDOException $e) {
        adminBulkLogFailure('publish', [
            'module' => $module,
            'item_count' => count($ids),
            'exception' => $e,
        ]);
    }
} elseif ($action === 'hide') {
    $ph = implode(',', array_fill(0, count($ids), '?'));
    $table = $moduleConfig['table'];
    $previousBoardDocuments = [];
    if ($module === 'board') {
        $previousStmt = $pdo->prepare("SELECT * FROM cms_board WHERE id IN ({$ph})");
        $previousStmt->execute($ids);
        foreach ($previousStmt->fetchAll() as $document) {
            $previousBoardDocuments[(int)$document['id']] = $document;
        }
    }

    try {
        $pdo->prepare("UPDATE {$table} SET status = 'pending' WHERE id IN ({$ph}) AND deleted_at IS NULL")->execute($ids);
        if ($module === 'board') {
            $updatedStmt = $pdo->prepare("SELECT * FROM cms_board WHERE id IN ({$ph})");
            $updatedStmt->execute($ids);
            foreach ($updatedStmt->fetchAll() as $updatedDocument) {
                $documentId = (int)($updatedDocument['id'] ?? 0);
                if (isset($previousBoardDocuments[$documentId]) && boardIsPubliclyReachable($previousBoardDocuments[$documentId], (string)$pdo->query('SELECT NOW()')->fetchColumn())) {
                    recordBoardPublicationEvent($pdo, $updatedDocument, 'hidden', currentUserId());
                }
            }
        }
        logAction($moduleConfig['log_prefix'] . '_bulk_hide', 'ids=' . implode(',', $ids));
    } catch (\PDOException $e) {
        adminBulkLogFailure('hide', [
            'module' => $module,
            'item_count' => count($ids),
            'exception' => $e,
        ]);
    }
}

header('Location: ' . $redirect);
exit;
