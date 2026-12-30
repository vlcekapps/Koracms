<?php

require_once __DIR__ . '/../db.php';
requireLogin(BASE_URL . '/admin/login.php');
requireHttpMethods(['POST']);
verifyCsrf();

$module = is_string($_POST['module'] ?? null) ? trim($_POST['module']) : '';
$id = inputInt('post', 'id');
$redirect = internalRedirectTarget(is_string($_POST['redirect'] ?? null) ? $_POST['redirect'] : '', BASE_URL . '/admin/index.php');

$moduleConfig = [
    'articles' => ['table' => 'cms_articles', 'has_published' => false],
    'news' => ['table' => 'cms_news', 'has_published' => false],
    'podcasts' => ['table' => 'cms_podcasts', 'has_published' => false],
    'podcast_shows' => ['table' => 'cms_podcast_shows', 'has_published' => true],
    'events' => ['table' => 'cms_events', 'has_published' => true],
    'faq' => ['table' => 'cms_faqs', 'has_published' => true],
    'places' => ['table' => 'cms_places', 'has_published' => true],
    'pages' => ['table' => 'cms_pages', 'has_published' => true],
    'downloads' => ['table' => 'cms_downloads', 'has_published' => true],
    'food' => ['table' => 'cms_food_cards', 'has_published' => true],
    'board' => ['table' => 'cms_board', 'has_published' => true],
    'gallery_albums' => ['table' => 'cms_gallery_albums', 'has_published' => true],
    'gallery_photos' => ['table' => 'cms_gallery_photos', 'has_published' => true],
];

if ($id !== null && isset($moduleConfig[$module])) {
    $config = $moduleConfig[$module];
    requireCapability(adminContentApprovalCapability($module), 'Přístup odepřen. Pro schvalování tohoto obsahu nemáte potřebné oprávnění.');
    $moduleKey = adminContentModuleKey($module);
    if ($moduleKey !== null) {
        requireModuleEnabled($moduleKey);
    }

    $pdo = db_connect();
    try {
        $pdo->beginTransaction();
        if ($module === 'faq') {
            $review = $pdo->prepare("SELECT * FROM cms_faqs WHERE id = ? AND deleted_at IS NULL AND status = 'pending' FOR UPDATE");
            $review->execute([$id]);
            $question = $review->fetch(PDO::FETCH_ASSOC);
            if ($question && ($_POST['faq_review'] ?? null) !== faqEditorReview($question)) {
                $pdo->rollBack();
                $_SESSION['admin_content_error'] = 'Otázka se mezitím změnila. Před schválením ji znovu zkontrolujte.';
                header('Location: ' . $redirect);
                exit;
            }
        }
        $previousBoardDocument = null;
        if ($module === 'board') {
            $previousStmt = $pdo->prepare("SELECT * FROM cms_board WHERE id = ? AND deleted_at IS NULL AND status = 'pending' FOR UPDATE");
            $previousStmt->execute([$id]);
            $previousBoardDocument = $previousStmt->fetch() ?: null;
        }
        $visibility = $config['has_published'] ? ', is_published = 1' : '';
        $approve = $pdo->prepare(
            "UPDATE {$config['table']} item SET status = 'published'{$visibility}
             WHERE id = ? AND deleted_at IS NULL AND status = 'pending'" . pendingContentParentSql($module)
        );
        $approve->execute([$id]);
        if ($approve->rowCount() !== 1) {
            $pdo->rollBack();
            $_SESSION['admin_content_error'] = 'Položka už nečeká na schválení nebo není dostupná. Stav se nezměnil.';
            header('Location: ' . $redirect);
            exit;
        }
        $notice = null;
        if ($previousBoardDocument !== null) {
            $updatedBoardDocument = array_replace($previousBoardDocument, ['status' => 'published', 'is_published' => 1]);
            if (shouldSendBoardPublicationNotice($previousBoardDocument, $updatedBoardDocument, (string)$pdo->query('SELECT NOW()')->fetchColumn())) {
                recordBoardPublicationEvent($pdo, $updatedBoardDocument, 'published', currentUserId(), true);
                $notice = $updatedBoardDocument;
            }
        }
        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        koraLog('warning', 'approval failed', ['module' => $module, 'id' => $id, 'exception' => $exception]);
        $_SESSION['admin_content_error'] = 'Schválení se nepodařilo uložit. Zkontrolujte položku a zkuste to znovu.';
        header('Location: ' . $redirect);
        exit;
    }
    if ($notice !== null) {
        sendBoardNoticeAfterCommit($pdo, $notice);
    }
    logAction('approve', "module={$module} id={$id}");
    $_SESSION['admin_content_status'] = 'Položka č. ' . $id . ' byla schválena.';
}

header('Location: ' . $redirect);
exit;
