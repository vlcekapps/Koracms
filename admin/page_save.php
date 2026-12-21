<?php

require_once __DIR__ . '/../db.php';
requireCapability('content_manage_shared', 'Přístup odepřen. Pro správu statických stránek nemáte potřebné oprávnění.');
requireHttpMethods(['POST']);
verifyCsrf();

/**
 * @param array<string, mixed> $values
 */
function pageSaveRedirectWithFlash(string $fallback, string $errorCode, array $values): void
{
    $key = bin2hex(random_bytes(16));
    $pending = $_SESSION['page_form_flash'] ?? [];
    $pending = array_filter($pending, static fn ($entry): bool => is_array($entry) && ($entry['expires'] ?? 0) > time());
    $pending[$key] = ['expires' => time() + 900, 'values' => $values];
    $_SESSION['page_form_flash'] = array_slice($pending, -5, null, true);
    header('Location: ' . appendUrlQuery($fallback, ['err' => $errorCode, 'restore' => $key]));
    exit;
}

$id = inputInt('post', 'id');
$text = static fn (string $key): string => is_string($_POST[$key] ?? null) ? trim($_POST[$key]) : '';
$title = $text('title');
$rawSlug = $text('slug');
$slug = pageSlug($rawSlug !== '' ? $rawSlug : $title);
$content = is_string($_POST['content'] ?? null) ? $_POST['content'] : '';
$isPublished = $text('is_published') === '1' ? 1 : 0;
$showInNav = $text('show_in_nav') === '1' ? 1 : 0;
$adminNote = $text('admin_note');
$selectedBlogId = inputInt('post', 'blog_id');
$requestedStatusInput = $text('article_status');

$publishAt = $text('publish_at');
$publishAtSql = null;
$unpublishAt = $text('unpublish_at');
$unpublishAtSql = null;
$redirect = internalRedirectTarget($text('redirect'), BASE_URL . '/admin/pages.php');
if (isset($_POST['id']) && $id === null) {
    $_SESSION['admin_content_error'] = 'Stránku se nepodařilo určit. Zopakujte výběr.';
    header('Location: ' . $redirect);
    exit;
}
$fallbackParams = ['redirect' => $redirect];
if ($id !== null) {
    $fallbackParams['id'] = $id;
} elseif ($selectedBlogId !== null) {
    $fallbackParams['blog_id'] = $selectedBlogId;
}
$fallback = BASE_URL . '/admin/page_form.php?' . http_build_query($fallbackParams);
$formValues = [
    'id' => $id,
    'title' => $title,
    'slug' => $rawSlug !== '' ? $rawSlug : $slug,
    'content' => $content,
    'blog_id' => $selectedBlogId,
    'is_published' => $isPublished,
    'show_in_nav' => $showInNav,
    'article_status' => $requestedStatusInput,
    'publish_at' => $publishAt,
    'unpublish_at' => $unpublishAt,
    'admin_note' => $adminNote,
];

foreach (array_keys($formValues) as $field) {
    if (isset($_POST[$field]) && !is_string($_POST[$field])) {
        unset($formValues[$field]);
        pageSaveRedirectWithFlash($fallback, 'invalid', $formValues);
    }
}
if ($id !== null && !isset($_POST['content'])) {
    unset($formValues['content']);
    pageSaveRedirectWithFlash($fallback, 'invalid', $formValues);
}
if ($selectedBlogId === null && $text('blog_id') !== '') {
    pageSaveRedirectWithFlash($fallback, 'blog', $formValues);
}
if ($publishAt !== '') {
    $publishAtSql = validateDateTimeLocal($publishAt);
    if ($publishAtSql === null) {
        pageSaveRedirectWithFlash($fallback, 'publish_at', $formValues);
    }
}

if ($unpublishAt !== '') {
    $unpublishAtSql = validateDateTimeLocal($unpublishAt);
    if ($unpublishAtSql === null) {
        pageSaveRedirectWithFlash($fallback, 'unpublish_at', $formValues);
    }
}

if ($publishAtSql !== null && $unpublishAtSql !== null && $unpublishAtSql <= $publishAtSql) {
    pageSaveRedirectWithFlash($fallback, 'publish_range', $formValues);
}
if ($title === '') {
    pageSaveRedirectWithFlash($fallback, 'required', $formValues);
}
if (mb_strlen($title) > 255) {
    pageSaveRedirectWithFlash($fallback, 'title_length', $formValues);
}
if ($slug === '' || strlen($slug) > 255) {
    pageSaveRedirectWithFlash($fallback, 'slug_format', $formValues);
}

$targetBlogId = null;
if ($selectedBlogId !== null) {
    $targetBlog = getBlogById($selectedBlogId);
    if (!$targetBlog) {
        pageSaveRedirectWithFlash($fallback, 'blog', $formValues);
    }
    $targetBlogId = (int)$targetBlog['id'];
}
$formValues['blog_id'] = $targetBlogId;

$pdo = db_connect();
$uniqueSlug = uniquePageSlug($pdo, $slug, $id, $targetBlogId);
if ($uniqueSlug !== $slug) {
    pageSaveRedirectWithFlash($fallback, $targetBlogId === null ? 'slug_global' : 'slug_blog', $formValues);
}

$notifyPending = false;
try {
    $pdo->beginTransaction();
    if ($id !== null) {
        $oldStmt = $pdo->prepare(
            "SELECT id, title, slug, content, blog_id, blog_nav_order, is_published, show_in_nav, nav_order, publish_at, unpublish_at, status, admin_note, preview_token
             FROM cms_pages
             WHERE id = ? AND deleted_at IS NULL FOR UPDATE"
        );
        $oldStmt->execute([$id]);
        $oldData = $oldStmt->fetch();
        if (!$oldData) {
            $pdo->rollBack();
            $_SESSION['admin_content_error'] = 'Stránka už není dostupná. Změny nebyly uloženy. Zkontrolujte Koš.';
            header('Location: ' . $redirect);
            exit;
        }

        if (($oldData['preview_token'] ?? '') === '') {
            $previewToken = bin2hex(random_bytes(16));
            $pdo->prepare("UPDATE cms_pages SET preview_token = ? WHERE id = ?")->execute([$previewToken, $id]);
        }

        $oldBlogId = !empty($oldData['blog_id']) ? (int)$oldData['blog_id'] : null;
        $oldWasGlobal = $oldBlogId === null;
        $newIsGlobal = $targetBlogId === null;

        $persistedShowInNav = $newIsGlobal ? $showInNav : 0;
        $persistedNavOrder = (int)($oldData['nav_order'] ?? 0);
        $persistedBlogNavOrder = (int)($oldData['blog_nav_order'] ?? 0);

        if ($newIsGlobal) {
            if (!$oldWasGlobal) {
                $persistedNavOrder = nextPageNavigationOrder($pdo);
                $persistedBlogNavOrder = 0;
            } elseif ($persistedNavOrder <= 0) {
                $persistedNavOrder = nextPageNavigationOrder($pdo);
            }
        } else {
            $persistedShowInNav = 0;
            if ($oldBlogId !== $targetBlogId || $persistedBlogNavOrder <= 0) {
                $persistedBlogNavOrder = nextBlogPageNavigationOrder($pdo, $targetBlogId);
            }
        }

        $requestedStatus = $requestedStatusInput;
        if (!in_array($requestedStatus, ['draft', 'pending', 'published'], true)) {
            $requestedStatus = $oldData['status'] ?? 'published';
        }
        if ($requestedStatus === 'published' && !currentUserHasCapability('content_approve_shared')
            && ($oldData['status'] !== 'published' || ((int)$oldData['is_published'] !== 1 && $isPublished === 1))) {
            $requestedStatus = 'pending';
        }
        $notifyPending = $requestedStatus === 'pending' && $oldData['status'] !== 'pending';
        $newValues = [
            'title' => $title,
            'slug' => $slug,
            'content' => $content,
            'blog_id' => $targetBlogId,
            'blog_nav_order' => $newIsGlobal ? 0 : $persistedBlogNavOrder,
            'is_published' => $isPublished,
            'show_in_nav' => $persistedShowInNav,
            'nav_order' => $newIsGlobal ? $persistedNavOrder : (int)($oldData['nav_order'] ?? 0),
            'status' => $requestedStatus,
            'publish_at' => $publishAtSql,
            'unpublish_at' => $unpublishAtSql,
            'admin_note' => $adminNote,
        ];
        saveRevision($pdo, 'page', $id, array_intersect_key($oldData, $newValues), $newValues, true);

        // Při první publikaci aktualizovat created_at na čas publikace
        $publishingNow = $requestedStatus === 'published' && ($oldData['status'] ?? '') !== 'published';

        $pdo->prepare(
            "UPDATE cms_pages
             SET title = ?, slug = ?, content = ?, blog_id = ?, blog_nav_order = ?, is_published = ?, show_in_nav = ?, nav_order = ?, publish_at = ?, unpublish_at = ?, status = ?, admin_note = ?"
             . ($publishingNow ? ", created_at = NOW()" : "") . "
             WHERE id = ? AND deleted_at IS NULL"
        )->execute([
            $title,
            $slug,
            $content,
            $targetBlogId,
            $newIsGlobal ? 0 : $persistedBlogNavOrder,
            $isPublished,
            $persistedShowInNav,
            $newIsGlobal ? $persistedNavOrder : (int)($oldData['nav_order'] ?? 0),
            $publishAtSql,
            $unpublishAtSql,
            $requestedStatus,
            $adminNote,
            $id,
        ]);

        if ($oldWasGlobal && !$newIsGlobal) {
            normalizePageNavigationOrder($pdo);
        } elseif (!$oldWasGlobal && $oldBlogId !== $targetBlogId) {
            normalizeBlogPageNavigationOrder($pdo, $oldBlogId);
        }

        logAction('page_edit', 'id=' . $id . ', title=' . mb_substr($title, 0, 80));
    } else {
        $requestedStatus = $requestedStatusInput;
        if (!in_array($requestedStatus, ['draft', 'pending', 'published'], true)) {
            $requestedStatus = $isPublished === 1 ? 'published' : 'draft';
        }
        if ($requestedStatus === 'published' && !currentUserHasCapability('content_approve_shared')) {
            $requestedStatus = 'pending';
        }
        $status = $requestedStatus;
        $isPublished = currentUserHasCapability('content_approve_shared') ? $isPublished : 0;
        $persistedShowInNav = $targetBlogId === null ? $showInNav : 0;
        $navOrder = $targetBlogId === null ? nextPageNavigationOrder($pdo) : 0;
        $blogNavOrder = $targetBlogId !== null ? nextBlogPageNavigationOrder($pdo, $targetBlogId) : 0;
        $previewToken = bin2hex(random_bytes(16));

        $pdo->prepare(
            "INSERT INTO cms_pages (title, slug, content, blog_id, blog_nav_order, is_published, show_in_nav, nav_order, publish_at, unpublish_at, admin_note, preview_token, status)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
        )->execute([
            $title,
            $slug,
            $content,
            $targetBlogId,
            $blogNavOrder,
            $isPublished,
            $persistedShowInNav,
            $navOrder,
            $publishAtSql,
            $unpublishAtSql,
            $adminNote,
            $previewToken,
            $status,
        ]);
        $newId = (int)$pdo->lastInsertId();
        logAction('page_add', 'id=' . $newId . ', title=' . mb_substr($title, 0, 80));
        $notifyPending = $status === 'pending';
    }

    $pdo->commit();
} catch (\Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    if ($e instanceof \PDOException && (int)($e->errorInfo[1] ?? 0) === 1062) {
        pageSaveRedirectWithFlash($fallback, $targetBlogId === null ? 'slug_global' : 'slug_blog', $formValues);
    }
    koraLog('warning', 'admin page save failed', ['page_id' => $id, 'exception' => $e]);
    pageSaveRedirectWithFlash($fallback, 'save_failed', $formValues);
}

// Uvolnění zámku obsahu po úspěšném uložení
if ($id !== null) {
    releaseContentLock('page', $id);
}
if ($notifyPending) {
    notifyPendingContent('Stránka', $title, '/admin/pages.php');
}

header('Location: ' . $redirect);
exit;
