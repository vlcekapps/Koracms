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

if ($ids === [] || !in_array($action, ['delete', 'publish', 'hide'], true) || $module === '') {
    $_SESSION['admin_content_error'] = 'Zvolte akci a vyberte alespoň jednu položku.';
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

$pdo = db_connect();

$moduleConfig = match ($module) {
    'news' => ['table' => 'cms_news', 'capability' => 'news_manage_own', 'log_prefix' => 'news'],
    'events' => ['table' => 'cms_events', 'capability' => 'content_manage_shared', 'log_prefix' => 'event'],
    'pages' => ['table' => 'cms_pages', 'capability' => 'content_manage_shared', 'log_prefix' => 'page'],
    'faq' => ['table' => 'cms_faqs', 'capability' => 'content_manage_shared', 'log_prefix' => 'faq'],
    'board' => ['table' => 'cms_board', 'capability' => 'content_manage_shared', 'log_prefix' => 'board'],
    'downloads' => ['table' => 'cms_downloads', 'capability' => 'content_manage_shared', 'log_prefix' => 'download'],
    'polls' => ['table' => 'cms_polls', 'capability' => 'content_manage_shared', 'log_prefix' => 'poll'],
    'food' => ['table' => 'cms_food_cards', 'capability' => 'content_manage_shared', 'log_prefix' => 'food'],
    'gallery_photos' => ['table' => 'cms_gallery_photos', 'capability' => 'content_manage_shared', 'log_prefix' => 'gallery_photo'],
    'gallery_albums' => ['table' => 'cms_gallery_albums', 'capability' => 'content_manage_shared', 'log_prefix' => 'gallery_album'],
    'blog_categories' => ['table' => 'cms_categories', 'capability' => 'blog_manage_all', 'log_prefix' => 'blog_category'],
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
    && $_POST['confirm_gallery_albums_bulk_action'] === '1';
if ($module === 'gallery_albums' && $action === 'delete' && !$galleryAlbumsBulkConfirmed) {
    header('Location: ' . appendUrlQuery($redirect, ['error' => 'gallery_bulk_confirm_required']));
    exit;
}

$genericBulkDeleteConfirmed = isset($_POST['confirm_bulk_delete'])
    && $_POST['confirm_bulk_delete'] === '1';
if ($action === 'delete' && $module !== 'gallery_albums' && !$genericBulkDeleteConfirmed) {
    header('Location: ' . appendUrlQuery($redirect, ['error' => 'bulk_delete_confirm_required']));
    exit;
}

$table = $moduleConfig['table'];
$ph = implode(',', array_fill(0, count($ids), '?'));
if ($action === 'delete' && !adminBulkUsesTrash($module) && $module !== 'blog_categories') {
    adminForbidden('Tuto hromadnou akci nelze provést.');
}

$where = "id IN ({$ph})";
if ($module !== 'blog_categories') {
    $where .= ' AND deleted_at IS NULL';
}
$params = $ids;
if ($module === 'news' && canManageOwnNewsOnly()) {
    $where .= ' AND author_id = ?';
    $params[] = currentUserId();
}
$notices = [];
try {
    $pdo->beginTransaction();
    $columns = match ($module) {
        'board', 'faq' => '*',
        'pages' => 'id, blog_id',
        default => 'id',
    };
    $selection = $pdo->prepare("SELECT {$columns} FROM {$table} WHERE {$where} ORDER BY id FOR UPDATE");
    $selection->execute($params);
    $rows = $selection->fetchAll(PDO::FETCH_ASSOC);
    if (count($rows) !== count($ids)) {
        $pdo->rollBack();
        $_SESSION['admin_content_error'] = 'Některá položka už není dostupná. Nic se nezměnilo. Vyberte položky znovu.';
        header('Location: ' . $redirect);
        exit;
    }
    if ($module === 'faq') {
        $reviews = is_array($_POST['faq_reviews'] ?? null) ? $_POST['faq_reviews'] : [];
        foreach ($rows as $question) {
            if (($reviews[(int)$question['id']] ?? null) !== faqEditorReview($question)) {
                $pdo->rollBack();
                $_SESSION['admin_content_error'] = 'Výběr obsahuje změněnou otázku. Nic se nezměnilo. Zkontrolujte otázky a vyberte je znovu.';
                header('Location: ' . $redirect);
                exit;
            }
        }
    }
    if ($module === 'blog_categories') {
        $pdo->prepare("UPDATE cms_articles SET category_id = NULL WHERE category_id IN ({$ph})")->execute($ids);
        $update = $pdo->prepare("DELETE FROM cms_categories WHERE id IN ({$ph})");
    } else {
        $change = match ($action) {
            'delete' => 'deleted_at = NOW()',
            'publish' => $module === 'news' ? "status = 'published'" : "status = 'published', is_published = 1",
            'hide' => $module === 'news' ? "status = IF(status = 'published', 'draft', status)" : 'is_published = 0',
        };
        if ($module === 'downloads' && $action !== 'publish') {
            $change .= ', is_current_version = 0';
        }
        $update = $pdo->prepare("UPDATE {$table} SET {$change} WHERE {$where}");
    }
    $update->execute($params);
    $changed = $update->rowCount();
    if ($action === 'delete' && $changed !== count($ids)) {
        throw new RuntimeException('Počet přesunutých položek neodpovídá výběru.');
    }

    if ($module === 'gallery_albums' && $action === 'delete') {
        galleryTrashAlbumContents($pdo, $ids);
    }
    if ($module === 'pages' && $action === 'delete') {
        foreach (array_unique(array_column($rows, 'blog_id')) as $blogId) {
            if ($blogId === null) {
                normalizePageNavigationOrder($pdo);
            } else {
                normalizeBlogPageNavigationOrder($pdo, (int)$blogId);
            }
        }
    }
    if ($module === 'board') {
        $now = (string)$pdo->query('SELECT NOW()')->fetchColumn();
        foreach ($rows as $previous) {
            if ($action === 'delete') {
                recordBoardPublicationEvent($pdo, $previous, 'deleted', currentUserId(), true);
                deleteRedirectsTargetingPath($pdo, boardPublicPath($previous), true);
            } elseif ($action === 'hide') {
                if (boardIsPubliclyReachable($previous, $now)) {
                    recordBoardPublicationEvent($pdo, $previous, 'hidden', currentUserId(), true);
                }
            } else {
                $published = array_replace($previous, ['status' => 'published', 'is_published' => 1]);
                if (shouldSendBoardPublicationNotice($previous, $published, $now)) {
                    recordBoardPublicationEvent($pdo, $published, 'published', currentUserId(), true);
                    $notices[] = $published;
                }
            }
        }
    }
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
if ($changed > 0) {
    logAction($moduleConfig['log_prefix'] . '_bulk_' . $action, 'ids=' . implode(',', $ids) . ($action === 'delete' && adminBulkUsesTrash($module) ? ' soft=true' : ''));
}
$_SESSION['admin_content_status'] = match ($action) {
    'delete' => match ($module) {
        'blog_categories' => 'Počet smazaných kategorií: ' . $changed . '.',
        'gallery_albums' => 'Počet vybraných alb přesunutých do Koše: ' . $changed . '. V Koši jsou také jejich podalba a fotografie.',
        default => 'Počet položek přesunutých do Koše: ' . $changed . '.',
    },
    'publish' => 'Počet změn při publikování: ' . $changed . '. Plánované termíny zůstávají v platnosti.',
    'hide' => 'Počet změn při skrytí: ' . $changed . '.',
};
foreach ($notices as $notice) {
    sendBoardNoticeAfterCommit($pdo, $notice);
}

header('Location: ' . $redirect);
exit;
