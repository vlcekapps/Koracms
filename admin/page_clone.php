<?php

/**
 * Duplikace stránky – vytvoří kopii s novým ID, stavem „draft" a skrytou viditelností.
 * POST: csrf_token, id
 */
require_once __DIR__ . '/../db.php';
requireCapability('content_manage_shared', 'Přístup odepřen. Pro správu statických stránek nemáte potřebné oprávnění.');
requireHttpMethods(['POST']);
verifyCsrf();

$redirect = internalRedirectTarget(is_string($_POST['redirect'] ?? null) ? $_POST['redirect'] : '', BASE_URL . '/admin/pages.php');
$id = inputInt('post', 'id');
if ($id === null) {
    $_SESSION['admin_content_error'] = 'Stránku ke kopírování se nepodařilo určit.';
    header('Location: ' . $redirect);
    exit;
}

$pdo = db_connect();

try {
    $pdo->beginTransaction();
    $stmt = $pdo->prepare(
        "SELECT id, title, slug, content, blog_id, admin_note
         FROM cms_pages
         WHERE id = ? AND deleted_at IS NULL FOR UPDATE"
    );
    $stmt->execute([$id]);
    $source = $stmt->fetch();
    if (!$source) {
        $pdo->rollBack();
        $_SESSION['admin_content_error'] = 'Stránka už není dostupná. Aktualizujte seznam nebo zkontrolujte Koš.';
        header('Location: ' . $redirect);
        exit;
    }

    $sourceBlogId = !empty($source['blog_id']) ? (int)$source['blog_id'] : null;
    $newSlug = uniquePageSlug($pdo, substr((string)$source['slug'], 0, 249) . '-kopie', null, $sourceBlogId);
    $pdo->prepare(
        "INSERT INTO cms_pages
            (title, slug, content, blog_id, admin_note, status, is_published, preview_token, nav_order, blog_nav_order)
         VALUES (?, ?, ?, ?, ?, 'draft', 0, ?, ?, ?)"
    )->execute([
        mb_substr((string)$source['title'], 0, 247) . ' (kopie)',
        $newSlug,
        (string)($source['content'] ?? ''),
        $sourceBlogId,
        (string)($source['admin_note'] ?? ''),
        generateArticlePreviewToken(),
        $sourceBlogId === null ? nextPageNavigationOrder($pdo) : 0,
        $sourceBlogId !== null ? nextBlogPageNavigationOrder($pdo, $sourceBlogId) : 0,
    ]);
    $newId = (int)$pdo->lastInsertId();
    logAction('page_clone', "source_id={$id} new_id={$newId}");
    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    koraLog('warning', 'admin page clone failed', ['page_id' => $id, 'exception' => $e]);
    $_SESSION['admin_content_error'] = 'Kopii stránky se nepodařilo vytvořit. Zkontrolujte seznam a zkuste akci znovu.';
    header('Location: ' . $redirect);
    exit;
}

header('Location: ' . BASE_URL . '/admin/page_form.php?' . http_build_query(['id' => $newId, 'redirect' => $redirect]));
exit;
