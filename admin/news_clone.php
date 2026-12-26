<?php

/**
 * Duplikace novinky – vytvoří kopii s novým ID, stavem „draft" a aktuálním uživatelem jako autorem.
 * POST: csrf_token, id
 */
require_once __DIR__ . '/../db.php';
requireLogin(BASE_URL . '/admin/login.php');
requireModuleEnabled('news');
requireHttpMethods(['POST']);
verifyCsrf();

$id = inputInt('post', 'id');
if ($id === null) {
    header('Location: ' . BASE_URL . '/admin/news.php?clone_error=1');
    exit;
}
$pdo = db_connect();
try {
    $pdo->beginTransaction();
    $ownOnly = canManageOwnNewsOnly();
    $stmt = $pdo->prepare(
        'SELECT title, slug, content, admin_note, meta_title, meta_description
         FROM cms_news WHERE id = ? AND deleted_at IS NULL'
         . ($ownOnly ? ' AND author_id = ?' : '') . ' FOR UPDATE'
    );
    $stmt->execute($ownOnly ? [$id, currentUserId()] : [$id]);
    $source = $stmt->fetch();
    if (!$source) {
        $pdo->rollBack();
        header('Location: ' . BASE_URL . '/admin/news.php?clone_error=1');
        exit;
    }

    $newSlug = uniqueNewsSlug($pdo, rtrim(substr((string)$source['slug'], 0, 249), '-') . '-kopie');
    $pdo->prepare(
        "INSERT INTO cms_news
            (title, slug, content, admin_note, meta_title, meta_description, status, preview_token, author_id)
         VALUES (?, ?, ?, ?, ?, ?, 'draft', ?, ?)"
    )->execute([
        mb_substr((string)$source['title'], 0, 247) . ' (kopie)',
        $newSlug,
        $source['content'],
        $source['admin_note'],
        $source['meta_title'],
        $source['meta_description'],
        bin2hex(random_bytes(16)),
        currentUserId(),
    ]);
    $newId = (int)$pdo->lastInsertId();
    $pdo->commit();
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    koraLog('warning', 'news clone failed', ['id' => $id, 'exception' => $exception]);
    header('Location: ' . BASE_URL . '/admin/news.php?clone_error=1');
    exit;
}

logAction('news_clone', "source_id={$id} new_id={$newId} title=" . (string)$source['title']);

header('Location: ' . BASE_URL . '/admin/news_form.php?id=' . $newId);
exit;
