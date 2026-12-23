<?php

require_once __DIR__ . '/../db.php';
requireCapability('settings_manage', 'Přístup odepřen.');
require_once dirname(__DIR__) . '/lib/widget_admin.php';
requireHttpMethods(['POST']);
verifyCsrf();

$target = BASE_URL . '/admin/widgets.php';

$id = inputInt('post', 'widget_id');
if ($id === null) {
    header('Location: ' . $target . '?error=changed');
    exit;
}

$pdo = db_connect();
try {
    $pdo->beginTransaction();
    $widget = lockedWidget($pdo, $id, $_POST['widget_review'] ?? null);
    $exists = static function (string $field, int $refId) use ($pdo): bool {
        $sql = match ($field) {
            'blog_id' => 'SELECT id FROM cms_blogs WHERE id = ?',
            'album_id' => 'SELECT id FROM cms_gallery_albums WHERE id = ? AND deleted_at IS NULL',
            'show_id' => 'SELECT id FROM cms_podcast_shows WHERE id = ?',
            'form_id' => 'SELECT id FROM cms_forms WHERE id = ? AND is_active = 1',
            default => throw new LogicException('Neznámý typ zdroje widgetu.'),
        };
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$refId]);
        return (bool)$stmt->fetchColumn();
    };
    $edit = widgetEditInput($widget, $_POST, $exists, widgetFeaturedSources());
    if ($edit['errors'] !== []) {
        $pdo->rollBack();
        $key = bin2hex(random_bytes(12));
        $drafts = $_SESSION['widget_errors'] ?? [];
        $drafts[$key] = [
            'id' => $id, 'review' => widgetReview($widget),
            'values' => $edit['values'], 'errors' => $edit['errors'],
        ];
        $_SESSION['widget_errors'] = array_slice($drafts, -3, null, true);
        header('Location: ' . $target . '?edit=' . $id . '&retry=' . $key . '#widget-editor');
        exit;
    }
    $values = $edit['values'];
    $zone = $values['zone'];
    $sortOrder = $zone === $widget['zone'] ? (int)$widget['sort_order'] : nextWidgetPosition($pdo, $zone);
    $pdo->prepare('UPDATE cms_widgets SET title = ?, zone = ?, settings = ?, sort_order = ?, is_active = ? WHERE id = ?')
        ->execute([$values['title'], $zone, json_encode((object)$edit['settings'], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), $sortOrder, (int)$values['is_active'], $id]);
    logAction('widget_save', "id={$id} type={$widget['widget_type']} zone={$zone}");
    $pdo->commit();
    header('Location: ' . $target . '?zone=' . rawurlencode($zone) . '&saved=' . $id . '#widget-item-' . $id);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    if (!$e instanceof DomainException) {
        widgetLogError('save', 'admin', $e, $id);
    }
    header('Location: ' . $target . '?error=' . ($e instanceof DomainException ? 'changed' : 'save'));
}
exit;
