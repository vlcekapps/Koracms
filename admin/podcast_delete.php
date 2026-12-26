<?php

require_once __DIR__ . '/../db.php';
requireCapability('content_manage_shared', 'Přístup odepřen. Pro správu podcastů nemáte potřebné oprávnění.');
requireModuleEnabled('podcast');
requireHttpMethods(['POST']);
verifyCsrf();

$id     = inputInt('post', 'id');
$showId = inputInt('post', 'show_id');
$redirect = internalRedirectTarget((string)($_POST['redirect'] ?? ''), $showId ? BASE_URL . '/admin/podcast.php?show_id=' . (int)$showId : BASE_URL . '/admin/podcast_shows.php');

$ok = false;
if ($id !== null && $showId !== null && ($_POST['confirm_podcast_delete_' . $id] ?? null) === '1') {
    $pdo = db_connect();
    try {
        $pdo->beginTransaction();
        $parent = $pdo->prepare("SELECT * FROM cms_podcast_shows WHERE id = ? AND deleted_at IS NULL FOR UPDATE");
        $parent->execute([$showId]);
        $episode = $pdo->prepare("SELECT * FROM cms_podcasts WHERE id = ? AND show_id = ? AND deleted_at IS NULL FOR UPDATE");
        $episode->execute([$id, $showId]);
        $target = $parent->fetch() ? $episode->fetch() : false;
        if ($target && ($_POST['podcast_review_' . $id] ?? null) === podcastRemovalReview($target)) {
            $stmt = $pdo->prepare("UPDATE cms_podcasts SET deleted_at = NOW() WHERE id = ? AND show_id = ? AND deleted_at IS NULL");
            $stmt->execute([$id, $showId]);
            if ($stmt->rowCount() === 1) {
                logAction('podcast_delete', "id={$id} soft=true");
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
    $redirect = BASE_URL . ($showId ? '/admin/podcast.php?show_id=' . (int)$showId . '&delete_error=1' : '/admin/podcast_shows.php?delete_error=1');
}

header('Location: ' . $redirect);
exit;
