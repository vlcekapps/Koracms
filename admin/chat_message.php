<?php
require_once __DIR__ . '/layout.php';
requireCapability('messages_manage', 'Přístup odepřen. Pro správu chat zpráv nemáte potřebné oprávnění.');

requireModuleEnabled('chat');
$pdo = db_connect();
$messageId = inputInt('get', 'id');
$redirect = internalRedirectTarget(is_string($_GET['redirect'] ?? null) ? $_GET['redirect'] : '', BASE_URL . '/admin/chat.php');

if ($messageId === null) {
    header('Location: ' . $redirect);
    exit;
}

$stmt = $pdo->prepare(
    "SELECT c.id, c.thread_revision, c.topic_id, c.topic_label, c.conversation_type, c.reference_code,
            c.name, c.email, c.web, c.message, c.status, c.public_visibility, c.created_at, c.updated_at,
            c.is_pinned, c.pinned_until, c.pinned_at, c.pinned_by_user_id,
            c.approved_at, c.approved_by_user_id, c.internal_note, c.replied_at, c.replied_by_user_id,
            c.replied_subject, c.replied_to_email, c.replied_body,
            t.name AS topic_name, t.slug AS topic_slug,
            au.email AS approved_by_email, au.first_name AS approved_by_first_name, au.last_name AS approved_by_last_name, au.nickname AS approved_by_nickname,
            ru.email AS replied_by_email, ru.first_name AS replied_by_first_name, ru.last_name AS replied_by_last_name, ru.nickname AS replied_by_nickname
     FROM cms_chat c
     LEFT JOIN cms_chat_topics t ON t.id = c.topic_id
     LEFT JOIN cms_users au ON au.id = c.approved_by_user_id
     LEFT JOIN cms_users ru ON ru.id = c.replied_by_user_id
     WHERE c.id = ?"
);
$stmt->execute([$messageId]);
$message = $stmt->fetch() ?: null;

if (!$message) {
    $_SESSION['admin_content_error'] = 'Zpráva už není dostupná. Zkontrolujte aktuální seznam.';
    header('Location: ' . $redirect);
    exit;
}

$messageStatus = normalizeMessageStatus((string)($message['status'] ?? 'new'));
$isPublic = chatThreadIsPublicType($message);
if (!$isPublic) {
    $message['public_visibility'] = 'hidden';
}
$editFlash = [];
if (isset($_GET['edit_error']) && ($_SESSION['chat_edit_error']['id'] ?? null) === $messageId) {
    $editFlash = $_SESSION['chat_edit_error'];
    unset($_SESSION['chat_edit_error']);
}
$editErrors = $editFlash['errors'] ?? [];
if ($editFlash && ($editFlash['revision'] ?? 0) !== (int)$message['thread_revision']) {
    $editErrors = ['conflict' => 'Vlákno se změnilo. Zkontrolujte aktuální údaje a porovnejte poznámky.'];
}
$editFields = array_keys($editErrors);
$noteValue = (string)($message['internal_note'] ?? '');
$noteConflict = isset($editErrors['conflict']) && $editFlash['note'] !== $noteValue;
$currentlyPinned = chatActionAllowed($message, 'pin') && chatMessageIsPinned($message);
$pinActive = $currentlyPinned;
$pinValue = $pinActive ? substr(str_replace(' ', 'T', (string)$message['pinned_until']), 0, 16) : '';
$editStatus = $messageStatus;
$editVisibility = $message['public_visibility'];
$editTopic = $message['topic_id'];
if ($editFlash && !isset($editErrors['conflict'])) {
    $noteValue = $editFlash['note'];
    if (!isset($editErrors['status'])) {
        $editStatus = $editFlash['status'];
    }
    if (!isset($editErrors['topic_id'])) {
        $editTopic = $editFlash['topic'];
    }
    if ($isPublic && !isset($editErrors['visibility'])) {
        $editVisibility = $editFlash['visibility'];
        $pinActive = $editFlash['pin'];
        $pinValue = $editFlash['until'];
    }
}

$visibilityDefinitions = chatPublicVisibilityDefinitions();
$statusDefinitions = messageStatusDefinitions();
$topics = chatTopics($pdo, false);
$historyEntries = chatHistoryEntries($pdo, $messageId);
$threadReplies = chatAdminReplies($pdo, $messageId);
$selfRedirect = BASE_URL . '/admin/chat_message.php?id=' . (int)$message['id'] . '&redirect=' . rawurlencode($redirect);
$approvedByLabel = trim((string)($message['approved_by_email'] ?? '')) !== ''
    ? formSubmissionAssigneeDisplayName([
        'email' => (string)($message['approved_by_email'] ?? ''),
        'first_name' => (string)($message['approved_by_first_name'] ?? ''),
        'last_name' => (string)($message['approved_by_last_name'] ?? ''),
        'nickname' => (string)($message['approved_by_nickname'] ?? ''),
    ])
    : '–';
$repliedByLabel = trim((string)($message['replied_by_email'] ?? '')) !== ''
    ? formSubmissionAssigneeDisplayName([
        'email' => (string)($message['replied_by_email'] ?? ''),
        'first_name' => (string)($message['replied_by_first_name'] ?? ''),
        'last_name' => (string)($message['replied_by_last_name'] ?? ''),
        'nickname' => (string)($message['replied_by_nickname'] ?? ''),
    ])
    : '–';
$replyStatus = is_string($_GET['reply'] ?? null) ? $_GET['reply'] : '';
$replyConfirmField = 'confirm_chat_reply_send_' . $messageId;
$replyConfirmId = 'confirm-chat-reply-send-' . $messageId;
$replyReviewId = 'chat-reply-review-' . $messageId;
$replyConfirmErrorId = 'confirm-chat-reply-send-' . $messageId . '-error';
$replyFormErrorId = 'chat-reply-form-error';
$replyHasFormError = in_array($replyStatus, ['invalid', 'confirm_required', 'failed', 'conflict', 'uncertain'], true);
$replyFlash = $replyHasFormError ? adminReplyFlashPull('chat', $messageId) : [];
$replyHasFlash = $replyFlash !== [];
$replyFlashErrorFields = $replyHasFlash ? $replyFlash['error_fields'] : [];
$replyFieldErrors = match ($replyStatus) {
    'invalid' => $replyFlashErrorFields !== [] ? $replyFlashErrorFields : ['reply_subject', 'reply_message'],
    'confirm_required' => $replyFlashErrorFields !== [] ? $replyFlashErrorFields : [$replyConfirmField],
    default => [],
};
$replySubjectValue = $replyHasFlash
    ? (string)$replyFlash['subject']
    : (trim((string)($message['replied_subject'] ?? '')) !== ''
        ? (string)$message['replied_subject']
        : 'Re: zpráva z chatu – ' . getSetting('site_name', 'Kora CMS'));
$replyMessageValue = $replyHasFlash
    ? (string)$replyFlash['message']
    : "Dobrý den,\n\nděkujeme za vaši zprávu v chatu.\n\n";
$replyFieldErrorMessages = inboxReplyErrors($replySubjectValue, $replyMessageValue === '' ? '' : chatEmailHistory($replySubjectValue, $replyMessageValue)) + [
    'reply_subject' => 'Zadejte předmět odpovědi, aby příjemce poznal, k jaké zprávě se vracíte.',
    'reply_message' => 'Doplňte text odpovědi. Nestačí prázdná zpráva.',
    $replyConfirmField => 'Před odesláním potvrďte, že jste zkontrolovali příjemce, předmět a text odpovědi.',
];
$messageDeleteConfirmError = trim((string)($_GET['error'] ?? '')) === 'chat_delete_confirm_required'
    && inputInt('get', 'delete_id') === $messageId;
$messageDeleteConfirmField = 'confirm_chat_delete_' . $messageId;
$messageDeleteConfirmId = 'confirm-chat-message-delete-' . $messageId;
$messageDeleteReviewId = 'chat-message-delete-review-' . $messageId;
$messageDeleteFieldErrorId = 'confirm-chat-message-delete-' . $messageId . '-error';
$messageDeleteErrorFields = $messageDeleteConfirmError ? [$messageDeleteConfirmField] : [];
$replyDeleteConfirmError = trim((string)($_GET['error'] ?? '')) === 'chat_reply_delete_confirm_required';
$replyDeleteErrorId = inputInt('get', 'delete_reply_id');
$feedbackCode = trim((string)($_GET['ok'] ?? ''));

adminHeader('Chat zpráva č. ' . $messageId);
?>

<?php if ($editErrors): ?>
  <div role="alert" class="error" id="chat-edit-error">
    <p>Nastavení se nepodařilo uložit. Zkontrolujte aktuální hodnoty před dalším uložením.</p>
    <ul><?php foreach ($editErrors as $problem): ?><li><?= h($problem) ?></li><?php endforeach; ?></ul>
    <a href="#chat-workflow">Přejít k nastavení zprávy</a>
  </div>
<?php endif; ?>
<?php if ($messageDeleteConfirmError): ?>
  <p id="chat-message-delete-error" class="error" role="alert" aria-atomic="true">Chat zprávu nelze trvale smazat bez potvrzení. U pole Potvrzení trvalého smazání je konkrétní nápověda.</p>
<?php elseif ($replyDeleteConfirmError): ?>
  <p id="chat-reply-delete-error" class="error" role="alert" aria-atomic="true">Chatovou odpověď nelze trvale smazat bez potvrzení. U pole Potvrzení trvalého smazání odpovědi je konkrétní nápověda.</p>
<?php endif; ?>
<?php if ($feedbackCode === 'reply_deleted'): ?>
  <p class="success" role="status" aria-atomic="true">Chatová odpověď byla trvale smazána a ve workflow historii zůstal záznam o smazání.</p>
<?php elseif ($feedbackCode !== ''): ?>
  <p class="success" role="status">Chat zpráva byla aktualizována.</p>
<?php endif; ?>
<?php if ($replyStatus === 'sent'): ?>
  <p class="success" role="status" aria-atomic="true">Odpověď odesílateli byla úspěšně odeslána.</p>
<?php elseif ($replyStatus === 'missing'): ?>
  <p class="error" role="alert" aria-atomic="true">U této zprávy není dostupná žádná platná e-mailová adresa pro odpověď.</p>
<?php elseif ($replyStatus === 'invalid'): ?>
  <p id="<?= h($replyFormErrorId) ?>" class="error" role="alert" aria-atomic="true">Odpověď nejde odeslat, protože chybí povinný obsah nebo potvrzení kontroly. U zvýrazněných polí je konkrétní nápověda.</p>
<?php elseif ($replyStatus === 'confirm_required'): ?>
  <p id="<?= h($replyFormErrorId) ?>" class="error" role="alert" aria-atomic="true">Odpověď nejde odeslat bez potvrzení kontroly příjemce a obsahu. U pole Potvrzení odeslání je konkrétní nápověda.</p>
<?php elseif ($replyStatus === 'conflict'): ?>
  <p id="<?= h($replyFormErrorId) ?>" class="error" role="alert" aria-atomic="true">Vlákno se změnilo. Odpověď se neodeslala. Zkontrolujte historii a svůj návrh.</p>
<?php elseif ($replyStatus === 'uncertain'): ?>
  <p id="<?= h($replyFormErrorId) ?>" class="error" role="alert" aria-atomic="true">Pošta převzala odpověď, ale zápis se nepodařilo potvrdit. Neodesílejte ji znovu bez ověření.</p>
<?php elseif ($replyStatus === 'failed'): ?>
  <p id="<?= h($replyFormErrorId) ?>" class="error" role="alert" aria-atomic="true">Odpověď se nepodařilo odeslat. Rozepsaný obsah zůstal zachovaný; před dalším pokusem jej zkontrolujte a znovu potvrďte odeslání.</p>
<?php endif; ?>

<div class="button-row">
  <a href="<?= h($redirect) ?>" class="btn">Zpět na přehled chat zpráv</a>
  <a href="<?= h(BASE_URL . '/chat/index.php') ?>" class="btn" target="_blank" rel="noopener noreferrer">Zobrazit veřejný chat<?= newWindowLinkSrOnlySuffix() ?></a>
</div>

<div class="table-responsive" role="region" aria-labelledby="chat-detail-caption" tabindex="0">
<table>
  <caption id="chat-detail-caption" class="sr-only">Detail chat zprávy</caption>
  <tbody>
    <tr>
      <th scope="row">Jméno</th>
      <td><?= h((string)$message['name']) ?></td>
    </tr>
    <tr>
      <th scope="row">Typ zprávy</th>
      <td><strong><?= h(chatConversationTypeLabel($isPublic ? 'public' : 'support')) ?></strong></td>
    </tr>
    <tr>
      <th scope="row">Referenční kód</th>
      <td><?= trim((string)($message['reference_code'] ?? '')) !== '' ? h((string)$message['reference_code']) : '–' ?></td>
    </tr>
    <tr>
      <th scope="row">Téma</th>
      <td><?= trim((string)($message['topic_name'] ?? $message['topic_label'] ?? '')) !== '' ? h((string)($message['topic_name'] ?? $message['topic_label'])) : 'Bez tématu' ?></td>
    </tr>
    <tr>
      <th scope="row">E-mail</th>
      <td>
        <?php if (filter_var($message['email'], FILTER_VALIDATE_EMAIL)): ?>
          <a href="mailto:<?= h((string)$message['email']) ?>"><?= h((string)$message['email']) ?></a>
        <?php else: ?>
          –
        <?php endif; ?>
      </td>
    </tr>
    <tr>
      <th scope="row">Web</th>
      <td>
        <?php if (chatWebsiteUrl((string)$message['web']) !== ''): ?>
          <a href="<?= h((string)$message['web']) ?>" target="_blank" rel="nofollow noopener noreferrer"><?= h((string)$message['web']) ?><?= newWindowLinkSrOnlySuffix() ?></a>
        <?php else: ?>
          –
        <?php endif; ?>
      </td>
    </tr>
    <tr>
      <th scope="row">Stav</th>
      <td><strong><?= h(messageStatusLabel((string)$message['status'])) ?></strong></td>
    </tr>
    <tr>
      <th scope="row">Veřejně</th>
      <td><strong><?= h(chatPublicVisibilityLabel((string)$message['public_visibility'])) ?></strong></td>
    </tr>
    <tr>
      <th scope="row">Připnutí</th>
      <td>
        <?php if ($currentlyPinned): ?>
          Připnuto<?= trim((string)($message['pinned_until'] ?? '')) !== '' ? ' do ' . h(formatCzechDate((string)$message['pinned_until'])) : '' ?>
        <?php else: ?>
          Nepřipnuto
        <?php endif; ?>
      </td>
    </tr>
    <tr>
      <th scope="row">Přijato</th>
      <td><time datetime="<?= h(str_replace(' ', 'T', (string)$message['created_at'])) ?>"><?= formatCzechDate((string)$message['created_at']) ?></time></td>
    </tr>
    <tr>
      <th scope="row">Naposledy změněno</th>
      <td><time datetime="<?= h(str_replace(' ', 'T', (string)$message['updated_at'])) ?>"><?= formatCzechDate((string)$message['updated_at']) ?></time></td>
    </tr>
    <tr>
      <th scope="row">Schváleno</th>
      <td>
        <?php if (!empty($message['approved_at'])): ?>
          <time datetime="<?= h(str_replace(' ', 'T', (string)$message['approved_at'])) ?>"><?= formatCzechDate((string)$message['approved_at']) ?></time>
          <br><small><?= h($approvedByLabel) ?></small>
        <?php else: ?>
          –
        <?php endif; ?>
      </td>
    </tr>
    <tr>
      <th scope="row">Poslední odpověď</th>
      <td>
        <?php if (!empty($message['replied_at'])): ?>
          <time datetime="<?= h(str_replace(' ', 'T', (string)$message['replied_at'])) ?>"><?= formatCzechDate((string)$message['replied_at']) ?></time>
          <br><small><?= h(trim((string)($message['replied_subject'] ?? '')) !== '' ? (string)$message['replied_subject'] : 'Bez předmětu') ?></small>
          <br><small><?= h(trim((string)($message['replied_to_email'] ?? '')) !== '' ? (string)$message['replied_to_email'] : '–') ?></small>
          <br><small><?= h($repliedByLabel) ?></small>
          <?php if (trim((string)($message['replied_body'] ?? '')) !== ''): ?>
            <br><small>Text poslední odpovědi je uložen níže.</small>
          <?php endif; ?>
        <?php else: ?>
          –
        <?php endif; ?>
      </td>
    </tr>
    <tr>
      <th scope="row">Interní poznámka</th>
      <td><?= nl2br(h(trim((string)($message['internal_note'] ?? '')) !== '' ? (string)$message['internal_note'] : '–')) ?></td>
    </tr>
    <tr>
      <th scope="row">Zpráva</th>
      <td class="table-cell--prewrap"><?= h((string)$message['message']) ?></td>
    </tr>
    <?php if (trim((string)($message['replied_body'] ?? '')) !== ''): ?>
      <tr>
        <th scope="row">Text poslední odpovědi</th>
        <td class="table-cell--prewrap"><?= h((string)$message['replied_body']) ?></td>
      </tr>
    <?php endif; ?>
  </tbody>
</table>
</div>

<h2>Rychlé kroky</h2>
<div class="button-row">
  <?php if ($isPublic && (string)$message['public_visibility'] !== 'approved'): ?>
    <form method="post" action="<?= BASE_URL ?>/admin/chat_action.php">
      <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
      <input type="hidden" name="id" value="<?= (int)$message['id'] ?>">
      <input type="hidden" name="thread_revision" value="<?= (int)$message['thread_revision'] ?>">
      <input type="hidden" name="action" value="approve">
      <input type="hidden" name="redirect" value="<?= h($selfRedirect) ?>">
      <button type="submit" class="btn">Schválit pro veřejný web</button>
    </form>
  <?php endif; ?>
  <?php if ($isPublic && (string)$message['public_visibility'] !== 'hidden'): ?>
    <form method="post" action="<?= BASE_URL ?>/admin/chat_action.php">
      <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
      <input type="hidden" name="id" value="<?= (int)$message['id'] ?>">
      <input type="hidden" name="thread_revision" value="<?= (int)$message['thread_revision'] ?>">
      <input type="hidden" name="action" value="hide">
      <input type="hidden" name="redirect" value="<?= h($selfRedirect) ?>">
      <button type="submit" class="btn">Skrýt z veřejného webu</button>
    </form>
  <?php endif; ?>
  <?php if ($messageStatus !== 'new'): ?>
    <form method="post" action="<?= BASE_URL ?>/admin/chat_action.php">
      <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
      <input type="hidden" name="id" value="<?= (int)$message['id'] ?>">
      <input type="hidden" name="thread_revision" value="<?= (int)$message['thread_revision'] ?>">
      <input type="hidden" name="action" value="new">
      <input type="hidden" name="redirect" value="<?= h($selfRedirect) ?>">
      <button type="submit" class="btn">Označit jako nové</button>
    </form>
  <?php endif; ?>
  <?php if ($messageStatus !== 'read'): ?>
    <form method="post" action="<?= BASE_URL ?>/admin/chat_action.php">
      <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
      <input type="hidden" name="id" value="<?= (int)$message['id'] ?>">
      <input type="hidden" name="thread_revision" value="<?= (int)$message['thread_revision'] ?>">
      <input type="hidden" name="action" value="read">
      <input type="hidden" name="redirect" value="<?= h($selfRedirect) ?>">
      <button type="submit" class="btn">Označit jako přečtené</button>
    </form>
  <?php endif; ?>
  <?php if ($messageStatus !== 'handled'): ?>
    <form method="post" action="<?= BASE_URL ?>/admin/chat_action.php">
      <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
      <input type="hidden" name="id" value="<?= (int)$message['id'] ?>">
      <input type="hidden" name="thread_revision" value="<?= (int)$message['thread_revision'] ?>">
      <input type="hidden" name="action" value="handled">
      <input type="hidden" name="redirect" value="<?= h($selfRedirect) ?>">
      <button type="submit" class="btn">Označit jako vyřízené</button>
    </form>
  <?php endif; ?>
  <form method="post" action="<?= BASE_URL ?>/admin/chat_action.php" id="chat-message-delete-form-<?= $messageId ?>" class="admin-inline-form" novalidate
        data-confirm="Smazat tuto chat zprávu trvale?"<?= $messageDeleteConfirmError ? ' aria-describedby="chat-message-delete-error"' : '' ?>>
    <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
    <input type="hidden" name="id" value="<?= (int)$message['id'] ?>">
    <input type="hidden" name="thread_revision" value="<?= (int)$message['thread_revision'] ?>">
    <input type="hidden" name="action" value="delete">
    <input type="hidden" name="redirect" value="<?= h($selfRedirect) ?>">
    <input type="hidden" name="success_redirect" value="<?= h($redirect) ?>">
    <fieldset class="admin-inline-fieldset">
      <legend class="sr-only">Trvalé smazání chat zprávy od <?= h((string)$message['name']) ?></legend>
      <p id="<?= h($messageDeleteReviewId) ?>" class="field-help field-help--flush">Odstraní zprávu, kontaktní údaje, interní poznámku, <?= count($historyEntries) ?> záznamů workflow historie a <?= count($threadReplies) ?> veřejných odpovědí. Akci nelze vrátit.</p>
      <label for="<?= h($messageDeleteConfirmId) ?>" class="admin-checkbox-label">
        <input type="checkbox" id="<?= h($messageDeleteConfirmId) ?>" name="<?= h($messageDeleteConfirmField) ?>" value="1" required aria-required="true"<?= adminFieldAttributes($messageDeleteConfirmField, $messageDeleteErrorFields, [], [$messageDeleteReviewId], $messageDeleteFieldErrorId) ?>>
        Potvrzuji trvalé smazání této chat zprávy, její historie a odpovědí.
      </label>
      <?php adminRenderFieldError($messageDeleteConfirmField, $messageDeleteErrorFields, [], 'Před trvalým smazáním potvrďte, že jste zkontrolovali zprávu, historii, odpovědi a nevratnost akce.', $messageDeleteFieldErrorId); ?>
      <button type="submit" class="btn btn-danger">Smazat</button>
    </fieldset>
  </form>
</div>

<h2 id="chat-workflow" tabindex="-1">Workflow zprávy</h2>
<form method="post" action="<?= BASE_URL ?>/admin/chat_update.php"<?= $editErrors ? ' aria-describedby="chat-edit-error"' : '' ?>>
  <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
  <input type="hidden" name="id" value="<?= (int)$message['id'] ?>">
  <input type="hidden" name="thread_revision" value="<?= (int)$message['thread_revision'] ?>">
  <input type="hidden" name="redirect" value="<?= h($selfRedirect) ?>">
  <fieldset>
    <legend>Nastavení workflow</legend>

    <label for="chat-status">Stav inboxu</label>
    <select id="chat-status" name="status"<?= adminFieldAttributes('status', $editFields, [], [], 'chat-status-error') ?>>
      <?php foreach ($statusDefinitions as $statusKey => $definition): ?>
        <option value="<?= h($statusKey) ?>"<?= $statusKey === $editStatus ? ' selected' : '' ?>>
          <?= h((string)$definition['label']) ?>
        </option>
      <?php endforeach; ?>
    </select>

    <?php adminRenderFieldError('status', $editFields, [], $editErrors['status'] ?? '', 'chat-status-error'); ?>
    <?php if ($isPublic): ?>
    <label for="chat-visibility">Veřejná viditelnost</label>
    <select id="chat-visibility" name="public_visibility"<?= adminFieldAttributes('visibility', $editFields, [], [], 'chat-visibility-error') ?>>
      <?php foreach ($visibilityDefinitions as $visibilityKey => $definition): ?>
        <option value="<?= h($visibilityKey) ?>"<?= $visibilityKey === $editVisibility ? ' selected' : '' ?>>
          <?= h((string)$definition['label']) ?>
        </option>
      <?php endforeach; ?>
    </select>

    <?php adminRenderFieldError('visibility', $editFields, [], $editErrors['visibility'] ?? '', 'chat-visibility-error'); ?>
    <?php else: ?>
      <p>Soukromý dotaz zůstane neveřejný. Odpovědět můžete e-mailem.</p>
    <?php endif; ?>

    <label for="chat-topic">Téma</label>
    <select id="chat-topic" name="topic_id"<?= adminFieldAttributes('topic_id', $editFields, [], [], 'chat-topic-error') ?>>
      <option value="">Bez tématu</option>
      <?php foreach ($topics as $topic): ?>
        <option value="<?= (int)$topic['id'] ?>"<?= (int)$editTopic === (int)$topic['id'] ? ' selected' : '' ?>>
          <?= h((string)$topic['name']) ?><?= (int)$topic['is_active'] !== 1 ? ' (vypnuté)' : '' ?>
        </option>
      <?php endforeach; ?>
    </select>

    <?php adminRenderFieldError('topic_id', $editFields, [], $editErrors['topic_id'] ?? '', 'chat-topic-error'); ?>
    <?php if ($isPublic): ?>
    <p id="chat-pin-help" class="field-help">Připnutí platí pouze pro zveřejněné zprávy. Skrytím se zruší. Bez data platí do odvolání.</p>
    <label class="checkbox-label">
      <input type="checkbox" name="is_pinned" value="1" aria-describedby="chat-pin-help"<?= $pinActive ? ' checked' : '' ?>>
      Připnout zprávu ve veřejném chatu
    </label>

    <label for="chat-pinned-until">Připnout do</label>
    <input type="datetime-local" id="chat-pinned-until" name="pinned_until"
           value="<?= h($pinValue) ?>"<?= adminFieldAttributes('pinned_until', $editFields, [], ['chat-pin-help'], 'chat-pin-error') ?>>
    <?php adminRenderFieldError('pinned_until', $editFields, [], $editErrors['pinned_until'] ?? '', 'chat-pin-error'); ?>
    <?php endif; ?>

    <label for="chat-note">Interní poznámka</label>
    <textarea id="chat-note" name="internal_note" rows="4"<?= adminFieldAttributes('internal_note', $editFields, [], [], 'chat-note-error') ?>><?= h($noteValue) ?></textarea>
    <?php adminRenderFieldError('internal_note', $editFields, [], $editErrors['internal_note'] ?? '', 'chat-note-error'); ?>
    <?php if ($noteConflict): ?>
      <label for="chat-previous-note">Váš neuložený návrh poznámky pro porovnání</label>
      <textarea id="chat-previous-note" readonly rows="4"><?= h($editFlash['note']) ?></textarea>
    <?php endif; ?>

    <button type="submit" class="btn">Uložit workflow</button>
  </fieldset>
</form>

<h2>Veřejné odpovědi ve vlákně</h2>
<?php if ($threadReplies === []): ?>
  <p>Zatím tu nejsou žádné odpovědi.</p>
<?php else: ?>
  <div class="table-responsive" role="region" aria-labelledby="chat-replies-caption" tabindex="0">
  <table>
    <caption id="chat-replies-caption">Odpovědi na chat zprávu</caption>
    <thead>
      <tr>
        <th scope="col">Autor</th>
        <th scope="col">Odpověď</th>
        <th scope="col">Stav</th>
        <th scope="col">Přijato</th>
        <th scope="col">Akce</th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($threadReplies as $reply): ?>
        <?php
        $replyId = (int)$reply['id'];
          $replyDeleteConfirmField = 'confirm_chat_reply_delete_' . $replyId;
          $replyDeleteConfirmId = 'confirm-chat-reply-delete-' . $replyId;
          $replyDeleteReviewId = 'chat-reply-delete-review-' . $replyId;
          $replyDeleteFieldErrorId = 'confirm-chat-reply-delete-' . $replyId . '-error';
          $replyDeleteHasError = $replyDeleteConfirmError && $replyDeleteErrorId === $replyId;
          $replyDeleteErrorFields = $replyDeleteHasError ? [$replyDeleteConfirmField] : [];
          ?>
        <tr>
          <td>
            <strong><?= h((string)$reply['name']) ?></strong>
            <?php if (trim((string)($reply['email'] ?? '')) !== ''): ?>
              <br><a href="mailto:<?= h((string)$reply['email']) ?>"><?= h((string)$reply['email']) ?></a>
            <?php endif; ?>
          </td>
          <td class="table-cell--prewrap"><?= h((string)$reply['message']) ?></td>
          <td><strong><?= h(chatReplyStatusLabel((string)$reply['status'])) ?></strong></td>
          <td><time datetime="<?= h(str_replace(' ', 'T', (string)$reply['created_at'])) ?>"><?= formatCzechDate((string)$reply['created_at']) ?></time></td>
          <td class="actions">
            <?php foreach (['approve' => 'Schválit', 'hide' => 'Skrýt'] as $replyAction => $replyLabel): ?>
              <?php if (($replyAction === 'approve' && (!$isPublic || $message['public_visibility'] !== 'approved' || $reply['status'] === 'approved')) || ($replyAction === 'hide' && $reply['status'] === 'hidden')) {
                  continue;
              } ?>
              <form method="post" action="<?= BASE_URL ?>/admin/chat_reply_action.php">
                <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
                <input type="hidden" name="id" value="<?= $replyId ?>">
                <input type="hidden" name="chat_id" value="<?= $messageId ?>">
                <input type="hidden" name="thread_revision" value="<?= (int)$message['thread_revision'] ?>">
                <input type="hidden" name="action" value="<?= h($replyAction) ?>">
                <input type="hidden" name="redirect" value="<?= h($selfRedirect) ?>">
                <button type="submit" class="btn"><?= h($replyLabel) ?><span class="sr-only"> odpověď č. <?= $replyId ?> od <?= h((string)$reply['name']) ?></span></button>
              </form>
            <?php endforeach; ?>
            <form method="post" action="<?= BASE_URL ?>/admin/chat_reply_action.php" id="chat-reply-delete-form-<?= $replyId ?>" class="admin-inline-form" novalidate
                  data-confirm="Smazat tuto odpověď trvale?"<?= $replyDeleteHasError ? ' aria-describedby="chat-reply-delete-error"' : '' ?>>
              <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
              <input type="hidden" name="id" value="<?= $replyId ?>">
              <input type="hidden" name="chat_id" value="<?= $messageId ?>">
              <input type="hidden" name="thread_revision" value="<?= (int)$message['thread_revision'] ?>">
              <input type="hidden" name="action" value="delete">
              <input type="hidden" name="redirect" value="<?= h($selfRedirect) ?>">
              <fieldset class="admin-inline-fieldset">
                <legend class="sr-only">Trvalé smazání chatové odpovědi č. <?= $replyId ?> od <?= h((string)$reply['name']) ?></legend>
                <p id="<?= h($replyDeleteReviewId) ?>" class="field-help field-help--flush">Odstraní text odpovědi, kontaktní údaje autora a stav moderace. Ve workflow historii zůstane záznam o smazání. Akci nelze vrátit.</p>
                <label for="<?= h($replyDeleteConfirmId) ?>" class="admin-checkbox-label">
                  <input type="checkbox" id="<?= h($replyDeleteConfirmId) ?>" name="<?= h($replyDeleteConfirmField) ?>" value="1" required aria-required="true"<?= adminFieldAttributes($replyDeleteConfirmField, $replyDeleteErrorFields, [], [$replyDeleteReviewId], $replyDeleteFieldErrorId) ?>>
                  Potvrzuji trvalé smazání této chatové odpovědi.
                </label>
                <?php adminRenderFieldError($replyDeleteConfirmField, $replyDeleteErrorFields, [], 'Před trvalým smazáním potvrďte, že jste zkontrolovali odpověď a nevratnost akce.', $replyDeleteFieldErrorId); ?>
                <button type="submit" class="btn btn-danger">Smazat<span class="sr-only"> odpověď č. <?= $replyId ?> od <?= h((string)$reply['name']) ?></span></button>
              </fieldset>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
  </div>
<?php endif; ?>

<h2>Odpověď odesílateli</h2>
<?php if (!filter_var((string)$message['email'], FILTER_VALIDATE_EMAIL)): ?>
  <p>Tato zpráva neobsahuje platnou e-mailovou adresu, takže na ni nejde odpovědět přímo z administrace.</p>
<?php else: ?>
  <form method="post" action="<?= BASE_URL ?>/admin/chat_reply.php" novalidate<?= $replyHasFormError ? ' aria-describedby="' . h($replyFormErrorId) . '"' : '' ?>>
    <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
    <input type="hidden" name="id" value="<?= (int)$message['id'] ?>">
    <input type="hidden" name="thread_revision" value="<?= (int)$message['thread_revision'] ?>">
    <input type="hidden" name="redirect" value="<?= h($selfRedirect) ?>">
    <fieldset>
      <legend>Obsah e-mailové odpovědi</legend>

      <label for="reply-to">Komu</label>
      <input type="email" id="reply-to" value="<?= h((string)$message['email']) ?>" readonly>

      <label for="reply-subject">Předmět</label>
      <input type="text" id="reply-subject" name="subject" maxlength="255" required aria-required="true"
             value="<?= h($replySubjectValue) ?>"<?= adminFieldAttributes('reply_subject', $replyFieldErrors, [], [], 'reply-subject-error') ?>>
      <?php adminRenderFieldError('reply_subject', $replyFieldErrors, [], $replyFieldErrorMessages['reply_subject'], 'reply-subject-error'); ?>

      <label for="reply-message">Text odpovědi</label>
      <textarea id="reply-message" name="message" rows="6" required aria-required="true"<?= adminFieldAttributes('reply_message', $replyFieldErrors, [], [], 'reply-message-error') ?>><?= h($replyMessageValue) ?></textarea>
      <?php adminRenderFieldError('reply_message', $replyFieldErrors, [], $replyFieldErrorMessages['reply_message'], 'reply-message-error'); ?>
    </fieldset>

    <fieldset class="admin-fieldset-card admin-fieldset-spaced" aria-describedby="<?= h($replyReviewId) ?>">
      <legend>Kontrola odeslání</legend>
      <p id="<?= h($replyReviewId) ?>" class="field-help field-help--flush">E-mail se po potvrzení nevratně odešle na <strong><?= h((string)$message['email']) ?></strong>. Před odesláním zkontrolujte příjemce, předmět a text; odpověď se také uloží do historie chatové zprávy.</p>
      <label for="<?= h($replyConfirmId) ?>" class="admin-checkbox-label">
        <input type="checkbox" id="<?= h($replyConfirmId) ?>" name="<?= h($replyConfirmField) ?>" value="1" required aria-required="true"<?= adminFieldAttributes($replyConfirmField, $replyFieldErrors, [], [$replyReviewId], $replyConfirmErrorId) ?>>
        Potvrzuji, že jsem zkontroloval(a) příjemce, předmět a text odpovědi.
      </label>
      <?php adminRenderFieldError($replyConfirmField, $replyFieldErrors, [], $replyFieldErrorMessages[$replyConfirmField], $replyConfirmErrorId); ?>
    </fieldset>

    <div class="button-row admin-action-row">
      <button type="submit" class="btn" data-confirm="Opravdu odeslat tuto odpověď na <?= h((string)$message['email']) ?>?">Odeslat odpověď</button>
    </div>
  </form>
<?php endif; ?>

<h2>Historie zprávy</h2>
<?php if ($historyEntries === []): ?>
  <p>Zatím tu není žádná historie změn.</p>
<?php else: ?>
  <ul>
    <?php foreach ($historyEntries as $historyEntry): ?>
      <li>
        <strong><?= h(chatHistoryActorLabel($historyEntry)) ?></strong>
        <span>· <time datetime="<?= h(str_replace(' ', 'T', (string)$historyEntry['created_at'])) ?>"><?= formatCzechDate((string)$historyEntry['created_at']) ?></time></span>
        <br><?= nl2br(h((string)$historyEntry['message'])) ?>
      </li>
    <?php endforeach; ?>
  </ul>
<?php endif; ?>

<?php adminFooter(); ?>
