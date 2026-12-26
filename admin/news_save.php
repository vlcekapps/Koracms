<?php

require_once __DIR__ . '/layout.php';
requireLogin(BASE_URL . '/admin/login.php');
requireModuleEnabled('news');
requireHttpMethods(['POST']);
verifyCsrf();

$pdo = db_connect();
$id = inputInt('post', 'id');
$textField = static fn (string $key): string => is_string($_POST[$key] ?? null) ? trim($_POST[$key]) : '';
$title = $textField('title');
$submittedSlug = $textField('slug');
$content = $textField('content');
$adminNote = $textField('admin_note');
$metaTitle = $textField('meta_title');
$metaDescription = $textField('meta_description');

$redirectBase = BASE_URL . '/admin/news_form.php';
$redirectToForm = static function (string $errorCode) use ($redirectBase, $id) {
    adminEditorFormFlashStore('news', $id, $_POST);
    $query = $id !== null
        ? '?id=' . $id . '&err=' . rawurlencode($errorCode)
        : '?err=' . rawurlencode($errorCode);
    header('Location: ' . $redirectBase . $query);
    exit;
};

if (array_key_exists('id', $_POST) && $id === null) {
    $redirectToForm('missing');
}
$readSchedule = static function (string $key) use ($textField, $redirectToForm): ?string {
    if (!is_string($_POST[$key] ?? '')) {
        $redirectToForm($key);
    }
    $value = $textField($key);
    if ($value === '') {
        return null;
    }
    $date = validateDateTimeLocal($value);
    if ($date === null || (int)substr($date, 0, 4) < 1000) {
        $redirectToForm($key);
    }
    return $date;
};
$publishAtSql = $readSchedule('publish_at');
$unpublishAtSql = $readSchedule('unpublish_at');
if ($publishAtSql !== null && $unpublishAtSql !== null && $unpublishAtSql <= $publishAtSql) {
    $redirectToForm('schedule');
}
if (mb_strlen($title) > 255) {
    $redirectToForm('title');
}
if (mb_strlen($metaTitle) > 160) {
    $redirectToForm('meta_title');
}

if ($title === '' || $content === '') {
    $redirectToForm('required');
}

$slug = newsSlug($submittedSlug !== '' ? $submittedSlug : $title);
if ($slug === '') {
    $redirectToForm('slug');
}

$uniqueSlug = uniqueNewsSlug($pdo, $slug, $id);
if ($submittedSlug !== '' && $uniqueSlug !== $slug) {
    $redirectToForm('slug');
}
$slug = $uniqueSlug;

$wasNew = $id === null;
try {
    $pdo->beginTransaction();
    $oldData = null;
    $ownerSql = canManageOwnNewsOnly() ? ' AND author_id = ?' : '';
    $ownerParams = canManageOwnNewsOnly() ? [currentUserId()] : [];
    if ($id !== null) {
        $existingStmt = $pdo->prepare('SELECT *, (' . newsPublicVisibilitySql() . ') AS publicly_visible FROM cms_news WHERE id = ? AND deleted_at IS NULL' . $ownerSql . ' FOR UPDATE');
        $existingStmt->execute([$id, ...$ownerParams]);
        $oldData = $existingStmt->fetch() ?: null;
        if ($oldData === null) {
            $pdo->rollBack();
            $redirectToForm('missing');
        }
    }
    $status = $textField('article_status');
    if (!in_array($status, ['draft', 'pending', 'published'], true)) {
        $status = $oldData['status'] ?? 'draft';
    }
    if ($status === 'published' && !currentUserHasCapability('news_approve')) {
        $status = !empty($oldData['publicly_visible']) ? 'published' : 'pending';
    }
    $previewToken = (string)($oldData['preview_token'] ?? '');
    if ($previewToken === '') {
        $previewToken = bin2hex(random_bytes(16));
    }
    $values = [$title, $slug, $content, $publishAtSql, $unpublishAtSql, $status, $adminNote, $metaTitle, $metaDescription, $previewToken, currentUserId()];
    if ($oldData !== null) {
        $createdAtClause = $status === 'published' && ($oldData['status'] ?? '') !== 'published' ? ', created_at = NOW()' : '';
        $pdo->prepare(
            "UPDATE cms_news SET title = ?, slug = ?, content = ?, publish_at = ?, unpublish_at = ?, status = ?,
             admin_note = ?, meta_title = ?, meta_description = ?, preview_token = ?, author_id = COALESCE(author_id, ?),
             updated_at = NOW(){$createdAtClause} WHERE id = ? AND deleted_at IS NULL{$ownerSql}"
        )->execute([...$values, $id, ...$ownerParams]);
        $savedStmt = $pdo->prepare('SELECT * FROM cms_news WHERE id = ?');
        $savedStmt->execute([$id]);
        $savedData = $savedStmt->fetch();
        saveRevision($pdo, 'news', $id, newsRevisionSnapshot($oldData), newsRevisionSnapshot($savedData), true);
        upsertPathRedirect($pdo, newsPublicPath($oldData), newsPublicPath($savedData), 301, true);
    } else {
        $pdo->prepare(
            'INSERT INTO cms_news (title, slug, content, publish_at, unpublish_at, status, admin_note,
             meta_title, meta_description, preview_token, author_id) VALUES (?,?,?,?,?,?,?,?,?,?,?)'
        )->execute($values);
        $id = (int)$pdo->lastInsertId();
    }
    $pdo->commit();
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    koraLog('warning', 'news save failed', ['id' => $id, 'exception' => $exception]);
    $isSlugConflict = $exception instanceof PDOException && (int)($exception->errorInfo[1] ?? 0) === 1062;
    $redirectToForm($isSlugConflict ? 'slug' : 'save');
}

adminEditorFormFlashTake('news', $wasNew ? null : $id);
logAction($wasNew ? 'news_add' : 'news_edit', "id={$id} title={$title} slug={$slug} status={$status}");
if ($wasNew && $status === 'pending') {
    try {
        notifyPendingContent('Novinka', $title, '/admin/news.php');
    } catch (Throwable $exception) {
        koraLog('warning', 'news pending notification failed', ['id' => $id, 'exception' => $exception]);
    }
}

// Uvolnění zámku obsahu po úspěšném uložení
releaseContentLock('news', $id);

header('Location: ' . BASE_URL . '/admin/news.php');
exit;
