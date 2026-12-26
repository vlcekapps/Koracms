<?php

require_once __DIR__ . '/../db.php';
requireCapability('content_manage_shared', 'Přístup odepřen. Pro správu podcastů nemáte potřebné oprávnění.');
requireModuleEnabled('podcast');
requireHttpMethods(['POST']);
verifyCsrf();

$id = inputInt('post', 'id');
$redirect = internalRedirectTarget((string)($_POST['redirect'] ?? ''), BASE_URL . '/admin/podcast_shows.php');
$ok = false;
if ($id !== null && ($_POST['confirm_podcast_show_delete_' . $id] ?? null) === '1') {
    $pdo = db_connect();
    try {
        $pdo->beginTransaction();
        $parent = $pdo->prepare("SELECT * FROM cms_podcast_shows WHERE id = ? AND deleted_at IS NULL FOR UPDATE");
        $parent->execute([$id]);
        $target = $parent->fetch();
        $members = podcastShowMemberIds($pdo, [$id], true);
        if ($target && ($_POST['podcast_show_review_' . $id] ?? null) === podcastRemovalReview($target, $members[$id] ?? [])) {
            // Visibility follows the show; retain each episode's own trash state.
            $stmt = $pdo->prepare("UPDATE cms_podcast_shows SET deleted_at = NOW() WHERE id = ? AND deleted_at IS NULL");
            $stmt->execute([$id]);
            if ($stmt->rowCount() === 1) {
                logAction('podcast_show_delete', "id={$id} soft=true");
                $pdo->commit();
                $ok = true;
            }
        }
        if (!$ok) {
            $pdo->rollBack();
        }
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        koraLog('error', 'Podcast removal failed', ['exception' => $e]);
    }
}
if (!$ok) {
    $redirect = BASE_URL . '/admin/podcast_shows.php?delete_error=1';
}

header('Location: ' . $redirect);
exit;
