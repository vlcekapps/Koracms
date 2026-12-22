<?php

require_once __DIR__ . '/../db.php';
requireCapability('messages_manage', 'Přístup odepřen. Pro správu chat zpráv nemáte potřebné oprávnění.');
requireModuleEnabled('chat');
requireHttpMethods(['POST']);
verifyCsrf();

$postedText = static fn (string $key): string => is_string($_POST[$key] ?? null) ? trim($_POST[$key]) : '';
$redirect = internalRedirectTarget($postedText('redirect'), BASE_URL . '/admin/chat.php');
$messageId = inputInt('post', 'id');
if ($messageId === null) {
    header('Location: ' . $redirect);
    exit;
}

$pdo = db_connect();
$selection = chatThreadSelection([$messageId], [$messageId => $_POST['thread_revision'] ?? null]);
$status = $postedText('status');
$topicId = inputInt('post', 'topic_id');
$note = $postedText('internal_note');
$until = $postedText('pinned_until');
$errors = [];
try {
    $pdo->beginTransaction();
    // Take the topic lock before the message, just as in topic deletion.
    $topic = null;
    if ($topicId !== null) {
        $stmt = $pdo->prepare('SELECT name FROM cms_chat_topics WHERE id = ? FOR UPDATE');
        $stmt->execute([$topicId]);
        $topic = $stmt->fetchColumn();
    }
    $thread = lockChatThreads($pdo, $selection)[$messageId] ?? null;
    if (!$thread) {
        $errors['conflict'] = 'Vlákno se změnilo. Zkontrolujte aktuální údaje a porovnejte poznámky.';
    } else {
        $public = $thread['conversation_type'] === 'public';
        $visibility = $public ? $postedText('public_visibility') : 'hidden';
        $pin = $public && $visibility === 'approved' && ($_POST['is_pinned'] ?? null) === '1';
        $pinUntil = $pin && $until !== '' ? chatPinUntil($until) : null;
        if (!isset(messageStatusDefinitions()[$status])) {
            $errors['status'] = 'Vyberte stav zprávy.';
        }
        if (!isset(chatPublicVisibilityDefinitions()[$visibility])
            || (isset($_POST['conversation_type']) && $_POST['conversation_type'] !== $thread['conversation_type'])
            || (!$public && (isset($_POST['is_pinned']) || ($_POST['public_visibility'] ?? 'hidden') !== 'hidden'))) {
            $errors['visibility'] = 'Typ zprávy nelze měnit. Soukromý dotaz nelze zveřejnit ani připnout.';
        }
        if ($topic === false || ($topicId === null && ($_POST['topic_id'] ?? null) !== '')) {
            $errors['topic_id'] = 'Vyberte existující téma nebo možnost Bez tématu.';
        }
        if ($pin && ($until !== '' || !is_string($_POST['pinned_until'] ?? '')) && $pinUntil === null) {
            $errors['pinned_until'] = 'Zadejte platné datum a čas v budoucnu nebo pole ponechte prázdné.';
        }
        if (!is_string($_POST['internal_note'] ?? null) || strlen($note) > 65535) {
            $errors['internal_note'] = 'Zkontrolujte a zkraťte interní poznámku.';
        }
    }

    if (!$thread || $errors) {
        $pdo->rollBack();
        $_SESSION['chat_edit_error'] = [
            'id' => $messageId, 'revision' => $selection[$messageId] ?? 0, 'errors' => $errors,
            'note' => $note, 'until' => $until, 'pin' => $pin ?? false,
            'status' => $status, 'visibility' => $visibility ?? '', 'topic' => $topicId,
        ];
        header('Location: ' . appendUrlQuery($redirect, ['edit_error' => 1]));
        exit;
    }

    $actor = currentUserId();
    $changes = [];
    if ($status !== $thread['status']) {
        $changes[] = 'Stav: ' . messageStatusLabel($status) . '.';
    }
    if ($visibility !== $thread['public_visibility']) {
        $changes[] = 'Viditelnost: ' . chatPublicVisibilityLabel($visibility) . '.';
    }
    if (($topicId ?? 0) !== (int)$thread['topic_id']) {
        $changes[] = $topicId ? 'Téma: ' . (string)$topic . '.' : 'Téma bylo odebráno.';
    }
    $pinChanged = $pin !== (bool)$thread['is_pinned'] || (string)$pinUntil !== (string)$thread['pinned_until'];
    if ($pinChanged) {
        $changes[] = $pin ? 'Připnutí bylo upraveno.' : 'Připnutí bylo zrušeno.';
    }
    if ($note !== (string)$thread['internal_note']) {
        $changes[] = $note === '' ? 'Interní poznámka byla smazána.' : 'Interní poznámka byla upravena.';
    }
    if ($changes) {
        $approved = $visibility === 'approved';
        $wasApproved = $thread['public_visibility'] === 'approved';
        $now = date('Y-m-d H:i:s');
        $label = $topicId === null && $thread['topic_id'] === null ? $thread['topic_label'] : (string)$topic;
        $pdo->prepare("UPDATE cms_chat SET status = ?, public_visibility = ?, topic_id = ?, topic_label = ?,
            is_pinned = ?, pinned_until = ?, pinned_at = ?, pinned_by_user_id = ?,
            approved_at = ?, approved_by_user_id = ?, internal_note = ?, updated_at = NOW(),
            thread_revision = thread_revision + 1 WHERE id = ?")->execute([
                $status, $visibility, $topicId, $label,
                (int)$pin, $pinUntil, $pin ? ($pinChanged ? $now : $thread['pinned_at']) : null,
                $pin ? ($pinChanged ? $actor : $thread['pinned_by_user_id']) : null,
                $approved ? ($wasApproved ? $thread['approved_at'] : $now) : null,
                $approved ? ($wasApproved ? $thread['approved_by_user_id'] : $actor) : null,
                $note, $messageId,
            ]);
        chatHistoryCreate($pdo, $messageId, $actor, 'workflow', implode(' ', $changes));
    }
    $pdo->commit();
    if ($changes) {
        logAction('chat_update', 'id=' . $messageId . ';status=' . $status . ';visibility=' . $visibility);
    }
    $_SESSION['admin_content_status'] = $changes ? 'Změny zprávy byly uloženy.' : 'Zpráva už má zvolené nastavení.';
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    koraLog('warning', 'chat edit failed', ['code' => $e->getCode()]);
    $_SESSION['chat_edit_error'] = ['id' => $messageId, 'errors' => ['conflict' => 'Zápis se nepodařilo potvrdit. Zkontrolujte aktuální údaje.'], 'note' => $note];
    $redirect = appendUrlQuery($redirect, ['edit_error' => 1]);
}
header('Location: ' . $redirect);
exit;
