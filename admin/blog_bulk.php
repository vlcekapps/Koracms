<?php

require_once __DIR__ . '/../db.php';
requireLogin(BASE_URL . '/admin/login.php');
requireModuleEnabled('blog');
requireHttpMethods(['POST']);
verifyCsrf();

$selection = blogSelectionIds($_POST['ids'] ?? []);
$hasInvalidId = $selection === null;
$ids = $selection ?? [];
$action = is_string($_POST['action'] ?? null) ? trim($_POST['action']) : '';
$redirect = internalRedirectTarget(is_string($_POST['redirect'] ?? null) ? $_POST['redirect'] : '', BASE_URL . '/admin/blog.php');

/**
 * @param array<string,mixed> $context
 */
$setFlash = static function (string $type, string $message, array $context = []): void {
    $_SESSION['blog_transfer_flash'] = array_merge([
        'type' => $type,
        'message' => $message,
    ], $context);
};

/** @param list<int> $ids */
function adminBlogBulkLockSelection(PDO $pdo, array $ids): bool
{
    $scope = adminEditableArticleScope();
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $pdo->prepare(
        "SELECT a.id FROM cms_articles a
         WHERE a.id IN ({$placeholders}) AND {$scope['sql']}
         ORDER BY a.id FOR UPDATE"
    );
    $stmt->execute([...$ids, ...$scope['params']]);
    return count($stmt->fetchAll(PDO::FETCH_COLUMN)) === count($ids);
}

if ($action === 'move') {
    unset($_SESSION['blog_transfer_selection']);
}
if ($action === 'delete') {
    $deleteFlashContext = ['selected_ids' => $ids];
    if ($ids === [] || $hasInvalidId) {
        $setFlash(
            'error',
            'Vyberte znovu články, které chcete přesunout do Koše.',
            array_merge($deleteFlashContext, ['code' => 'article_bulk_delete_selection_required'])
        );
        header('Location: ' . $redirect);
        exit;
    }
    if (($_POST['confirm_article_bulk_delete'] ?? '') !== '1') {
        $setFlash(
            'error',
            'Hromadný přesun článků do Koše nejde provést bez potvrzení kontroly dopadu.',
            array_merge($deleteFlashContext, ['code' => 'article_bulk_delete_confirm_required'])
        );
        header('Location: ' . $redirect);
        exit;
    }

    $pdo = db_connect();
    try {
        $pdo->beginTransaction();
        if (!adminBlogBulkLockSelection($pdo, $ids)) {
            $pdo->rollBack();
            $setFlash(
                'error',
                'Vybraný seznam článků se změnil nebo obsahuje položky, které nemůžete přesunout do Koše. Zkontrolujte výběr a potvrďte akci znovu.',
                array_merge($deleteFlashContext, ['code' => 'article_bulk_delete_selection_invalid'])
            );
            header('Location: ' . $redirect);
            exit;
        }

        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $updateParams = $ids;
        $ownershipSql = '';
        if (canManageOwnBlogOnly()) {
            $ownershipSql = ' AND author_id = ?';
            $updateParams[] = currentUserId();
        }
        $updateStmt = $pdo->prepare(
            "UPDATE cms_articles SET deleted_at = NOW()
             WHERE id IN ({$placeholders}) AND deleted_at IS NULL{$ownershipSql}"
        );
        $updateStmt->execute($updateParams);
        if ($updateStmt->rowCount() !== count($ids)) {
            throw new RuntimeException('Počet přesunutých článků neodpovídá potvrzenému výběru.');
        }

        logAction('article_bulk_delete', 'ids=' . implode(',', $ids) . ' soft=true');
        $pdo->commit();
        $message = count($ids) === 1
            ? 'Vybraný článek byl přesunut do Koše. Lze jej obnovit ve správě Koše.'
            : 'Vybrané články (' . count($ids) . ') byly přesunuty do Koše. Lze je obnovit ve správě Koše.';
        $setFlash('success', $message, ['code' => 'article_bulk_delete_success']);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        koraLog('warning', 'admin blog bulk soft delete failed', [
            'operation' => 'article_bulk_soft_delete',
            'article_count' => count($ids),
            'exception' => $e,
        ]);
        $setFlash(
            'error',
            'Články se nepodařilo přesunout do Koše. Data zůstala beze změny; zkontrolujte výběr a zkuste akci znovu.',
            array_merge($deleteFlashContext, ['code' => 'article_bulk_delete_failed'])
        );
    }

    header('Location: ' . $redirect);
    exit;
} elseif ($ids === []) {
    $setFlash('error', 'Vyberte znovu alespoň jeden článek. Nic se nezměnilo.', ['code' => 'article_bulk_invalid']);
} elseif ($action === 'move') {
    $pdo = db_connect();
    $writableBlogs = getWritableBlogsForUser();
    if (count($writableBlogs) < 2) {
        unset($_SESSION['blog_transfer_selection']);
        $setFlash('error', 'Přesun článků se zobrazí až ve chvíli, kdy máte přístup alespoň do dvou blogů.');
        header('Location: ' . $redirect);
        exit;
    }

    $articles = loadTransferableBlogArticles($pdo, $ids);
    if (count($articles) !== count($ids)) {
        unset($_SESSION['blog_transfer_selection']);
        $setFlash('error', 'Vybraný seznam článků se změnil nebo obsahuje položky, které nemůžete přesouvat.');
        header('Location: ' . $redirect);
        exit;
    }

    $_SESSION['blog_transfer_selection'] = [
        'ids' => array_map('intval', $ids),
        'redirect' => $redirect,
        'created_at' => time(),
    ];

    header('Location: ' . BASE_URL . '/admin/blog_transfer.php');
    exit;
} elseif (in_array($action, ['set_draft', 'set_pending', 'set_published'], true)) {
    $pdo = db_connect();
    $newStatus = substr($action, 4);
    $failureContext = ['code' => 'article_bulk_invalid', 'selected_ids' => $ids];
    if ($newStatus === 'published' && !currentUserHasCapability('blog_approve')) {
        $setFlash('error', 'Články nemůžete přímo publikovat. Můžete je předat ke schválení.', $failureContext);
    } else {
        try {
            $pdo->beginTransaction();
            if (!adminBlogBulkLockSelection($pdo, $ids)) {
                $pdo->rollBack();
                $setFlash('error', 'Některé články už nejsou dostupné nebo je nemůžete upravit. Stav žádného článku se nezměnil. Zkontrolujte výběr.', $failureContext);
            } else {
                $placeholders = implode(',', array_fill(0, count($ids), '?'));
                $publishSql = $newStatus === 'published' ? 'created_at = NOW(), ' : '';
                $stmt = $pdo->prepare(
                    "UPDATE cms_articles SET {$publishSql}status = ?, updated_at = NOW()
                     WHERE id IN ({$placeholders}) AND deleted_at IS NULL AND status <> ?"
                );
                $stmt->execute([$newStatus, ...$ids, $newStatus]);
                $changed = $stmt->rowCount();
                if ($changed > 0) {
                    logAction('article_bulk_status', "status={$newStatus} changed={$changed} ids=" . implode(',', $ids));
                }
                $pdo->commit();
                $label = ['draft' => 'Koncept', 'pending' => 'Čeká na schválení', 'published' => 'Publikováno'][$newStatus];
                $setFlash('success', "Stav: {$label}. Vybráno: " . count($ids) . ". Změněno: {$changed}.");
            }
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            koraLog('warning', 'admin article bulk status failed', ['exception' => $e]);
            $setFlash('error', 'Změnu stavu se nepodařilo uložit. Zkontrolujte výběr a zkuste akci znovu.', $failureContext);
        }
    }
} else {
    $setFlash('error', 'Neznámá hromadná akce. Vyberte akci z nabídky.', ['code' => 'article_bulk_invalid']);
}

header('Location: ' . $redirect);
exit;
