<?php

/**
 * Duplikace článku – vytvoří kopii s novým ID, stavem „draft" a aktuálním uživatelem jako autorem.
 * POST: csrf_token, id
 */
require_once __DIR__ . '/../db.php';
requireLogin(BASE_URL . '/admin/login.php');
requireModuleEnabled('blog');
requireHttpMethods(['POST']);
verifyCsrf();

$id = inputInt('post', 'id');
$redirect = internalRedirectTarget(is_string($_POST['redirect'] ?? null) ? $_POST['redirect'] : '', BASE_URL . '/admin/blog.php');
$pdo = db_connect();
try {
    $pdo->beginTransaction();
    $source = $id === null ? null : adminEditableArticle($pdo, $id, true);
    if (!$source) {
        $pdo->rollBack();
        $_SESSION['blog_transfer_flash'] = ['type' => 'error', 'message' => 'Článek už není dostupný nebo jej nemůžete kopírovat. Aktualizujte výběr.'];
        header('Location: ' . $redirect);
        exit;
    }

    $blogId = (int)$source['blog_id'];
    $newSlug = uniqueArticleSlug($pdo, substr((string)$source['slug'], 0, 249) . '-kopie', null, $blogId);
    $pdo->prepare(
        "INSERT INTO cms_articles
            (title, slug, perex, content, category_id, blog_id, comments_enabled,
             meta_title, meta_description, image_file, status, preview_token, author_id,
             created_at, updated_at)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'draft', ?, ?, NOW(), NOW())"
    )->execute([
        mb_substr((string)$source['title'], 0, 247) . ' (kopie)',
        $newSlug,
        (string)($source['perex'] ?? ''),
        (string)($source['content'] ?? ''),
        $source['category_id'],
        $blogId,
        (int)($source['comments_enabled'] ?? 1),
        (string)($source['meta_title'] ?? ''),
        (string)($source['meta_description'] ?? ''),
        (string)($source['image_file'] ?? ''),
        generateArticlePreviewToken(),
        currentUserId(),
    ]);
    $newId = (int)$pdo->lastInsertId();
    $pdo->prepare(
        'INSERT INTO cms_article_tags (article_id, tag_id)
         SELECT ?, t.id FROM cms_article_tags atg JOIN cms_tags t ON t.id = atg.tag_id
         WHERE atg.article_id = ? AND t.blog_id = ?'
    )->execute([$newId, $id, $blogId]);
    logAction('article_clone', "source_id={$id} new_id={$newId}");
    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    koraLog('warning', 'admin article clone failed', ['article_id' => $id, 'exception' => $e]);
    $_SESSION['blog_transfer_flash'] = ['type' => 'error', 'message' => 'Kopii článku se nepodařilo vytvořit. Zkontrolujte seznam a zkuste to znovu.'];
    header('Location: ' . $redirect);
    exit;
}

header('Location: ' . BASE_URL . '/admin/blog_form.php?id=' . $newId);
exit;
