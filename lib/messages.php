<?php

// Správa zpráv, inboxu a přehled ke schválení – extrahováno z db.php

/**
 * @return array<string, array{label:string}>
 */
function messageStatusDefinitions(): array
{
    return [
        'new' => ['label' => 'Nové'],
        'read' => ['label' => 'Přečtené'],
        'handled' => ['label' => 'Vyřízené'],
    ];
}

function normalizeMessageStatus(string $status): string
{
    $normalized = trim($status);
    return array_key_exists($normalized, messageStatusDefinitions()) ? $normalized : 'new';
}

function messageStatusLabel(string $status): string
{
    $normalized = normalizeMessageStatus($status);
    return messageStatusDefinitions()[$normalized]['label'] ?? 'Nové';
}

function messageStatusReadValue(string $status): int
{
    return normalizeMessageStatus($status) === 'new' ? 0 : 1;
}

/**
 * @return array<string, int>
 */
function inboxStatusCounts(PDO $pdo, string $tableName, bool $hasLegacyReadColumn = false): array
{
    $counts = array_fill_keys(array_keys(messageStatusDefinitions()), 0);

    try {
        $rows = $pdo->query("SELECT status, COUNT(*) AS cnt FROM {$tableName} GROUP BY status")->fetchAll();
        foreach ($rows as $row) {
            $statusKey = normalizeMessageStatus((string)($row['status'] ?? 'new'));
            $counts[$statusKey] = (int)($row['cnt'] ?? 0);
        }
    } catch (\PDOException $e) {
        if ($hasLegacyReadColumn) {
            try {
                $counts['new'] = (int)$pdo->query("SELECT COUNT(*) FROM {$tableName} WHERE is_read = 0")->fetchColumn();
                $counts['read'] = (int)$pdo->query("SELECT COUNT(*) FROM {$tableName} WHERE is_read = 1")->fetchColumn();
            } catch (\PDOException $fallbackError) {
                return $counts;
            }
        }
    }

    return $counts;
}

function newInboxMessageCount(string $tableName, bool $hasLegacyReadColumn = false): int
{
    try {
        return (int)db_connect()->query(
            "SELECT COUNT(*) FROM {$tableName} WHERE status = 'new'"
        )->fetchColumn();
    } catch (\PDOException $e) {
        if ($hasLegacyReadColumn) {
            try {
                return (int)db_connect()->query(
                    "SELECT COUNT(*) FROM {$tableName} WHERE is_read = 0"
                )->fetchColumn();
            } catch (\PDOException $fallbackError) {
                return 0;
            }
        }

        return 0;
    }
}

function unreadContactCount(): int
{
    if (!isModuleEnabled('contact')) {
        return 0;
    }

    return newInboxMessageCount('cms_contact', true);
}

function unreadChatCount(): int
{
    if (!isModuleEnabled('chat')) {
        return 0;
    }

    return newInboxMessageCount('cms_chat');
}

function totalUnreadMessageCount(): int
{
    return unreadContactCount() + unreadChatCount();
}

/** @param array<string,mixed> $subscriber */
function newsletterSubscriberReview(array $subscriber): string
{
    return hash('sha256', serialize([
        (int)$subscriber['id'], (string)$subscriber['email'], (int)$subscriber['confirmed'], (string)$subscriber['token'],
    ]));
}

/**
 * Compare identities, not just counts: a new subscription can replace an old one.
 * @param iterable<array<string,mixed>> $rows
 * @return array{count:int,hash:string}
 */
function newsletterAudience(iterable $rows): array
{
    $hash = hash_init('sha256');
    $count = 0;
    foreach ($rows as $row) {
        hash_update($hash, newsletterSubscriberReview($row));
        $count++;
    }
    return ['count' => $count, 'hash' => hash_final($hash)];
}

function newsletterConfirmedRecipients(PDO $pdo): \PDOStatement
{
    return $pdo->query('SELECT id, email, confirmed, token FROM cms_subscribers WHERE confirmed = 1 ORDER BY id');
}

/**
 * All selected subscriptions must still match. Never hold row locks during mail transport.
 * @param array<int,string> $selection
 * @return list<array<string,mixed>>|null
 */
function newsletterApplySelection(PDO $pdo, array $selection, string $action): ?array
{
    if (!$selection || !in_array($action, ['confirm', 'delete', 'resend'], true)) {
        return null;
    }
    $ids = array_keys($selection);
    $marks = implode(',', array_fill(0, count($ids), '?'));
    $pdo->beginTransaction();
    try {
        $lock = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
        $stmt = $pdo->prepare("SELECT id, email, confirmed, token FROM cms_subscribers WHERE id IN ({$marks}) ORDER BY id" . $lock);
        $stmt->execute($ids);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        if (count($rows) !== count($ids)) {
            $pdo->rollBack();
            return null;
        }
        foreach ($rows as $row) {
            if (!hash_equals(newsletterSubscriberReview($row), $selection[(int)$row['id']])) {
                $pdo->rollBack();
                return null;
            }
        }
        if ($action === 'delete') {
            $pdo->prepare("DELETE FROM cms_subscribers WHERE id IN ({$marks})")->execute($ids);
        } else {
            $rows = array_values(array_filter($rows, static fn (array $row): bool => (int)$row['confirmed'] === 0));
            if ($action === 'confirm' && $rows) {
                $pdo->prepare("UPDATE cms_subscribers SET confirmed = 1 WHERE confirmed = 0 AND id IN ({$marks})")->execute($ids);
            }
        }
        $pdo->commit();
        return $rows;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

/** @param array<string,mixed> $subscriber */
function newsletterSubscriberUnchanged(PDO $pdo, array $subscriber): bool
{
    $stmt = $pdo->prepare('SELECT id, email, confirmed, token FROM cms_subscribers WHERE id = ?');
    $stmt->execute([(int)$subscriber['id']]);
    $current = $stmt->fetch(PDO::FETCH_ASSOC);
    return $current && hash_equals(newsletterSubscriberReview($subscriber), newsletterSubscriberReview($current));
}

function newsletterSubscriberStatusLabel(bool $confirmed): string
{
    return $confirmed ? 'Potvrzeno' : 'Čeká na potvrzení';
}

/**
 * @return array{confirmed:int, pending:int}
 */
function newsletterSubscriberCounts(PDO $pdo): array
{
    $counts = [
        'confirmed' => 0,
        'pending' => 0,
    ];

    try {
        $rows = $pdo->query(
            "SELECT confirmed, COUNT(*) AS cnt
             FROM cms_subscribers
             GROUP BY confirmed"
        )->fetchAll();
        foreach ($rows as $row) {
            $bucket = ((int)($row['confirmed'] ?? 0) === 1) ? 'confirmed' : 'pending';
            $counts[$bucket] = (int)($row['cnt'] ?? 0);
        }
    } catch (\PDOException $e) {
        return $counts;
    }

    return $counts;
}

const CONTACT_INBOX_PAGE_SIZE = 20;

/** @return array<int,int> Message ID to displayed revision, in lock order. */
function contactInboxSelection(mixed $ids, mixed $revisions): array
{
    return inboxRevisionSelection($ids, $revisions, CONTACT_INBOX_PAGE_SIZE);
}

/** @return array<int,int> */
function inboxRevisionSelection(mixed $ids, mixed $revisions, int $limit): array
{
    if (!is_array($ids) || !is_array($revisions) || count($ids) > $limit) {
        return [];
    }
    $positive = static function (mixed $value): int {
        if ((!is_string($value) && !is_int($value)) || !ctype_digit((string)$value)) {
            return 0;
        }
        return (int)filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    };
    $selection = [];
    foreach ($ids as $raw) {
        $id = $positive($raw);
        $revision = $positive($revisions[$id] ?? null);
        if (!$id || !$revision || isset($selection[$id])) {
            return [];
        }
        $selection[$id] = $revision;
    }
    ksort($selection, SORT_NUMERIC);
    return $selection;
}

/**
 * A stale selection must never delete or change just the remaining messages.
 * @param array<int,int> $selection
 * @return int|null Number changed, or null if the whole operation was refused.
 */
function applyContactInboxAction(PDO $pdo, array $selection, string $action): ?int
{
    if (!$selection || count($selection) > CONTACT_INBOX_PAGE_SIZE
        || ($action !== 'delete' && !isset(messageStatusDefinitions()[$action]))) {
        return null;
    }
    $ids = array_keys($selection);
    $marks = implode(',', array_fill(0, count($ids), '?'));
    try {
        $pdo->beginTransaction();
        $check = $pdo->prepare("SELECT id, inbox_revision, status FROM cms_contact WHERE id IN ({$marks}) ORDER BY id FOR UPDATE");
        $check->execute($ids);
        $rows = $check->fetchAll(PDO::FETCH_ASSOC);
        if (count($rows) !== count($selection)) {
            $pdo->rollBack();
            return null;
        }
        $changed = [];
        foreach ($rows as $row) {
            $id = (int)$row['id'];
            if (($selection[$id] ?? null) !== (int)$row['inbox_revision']) {
                $pdo->rollBack();
                return null;
            }
            if ($action !== $row['status']) {
                $changed[] = $id;
            }
        }
        if ($changed !== []) {
            $marks = implode(',', array_fill(0, count($changed), '?'));
            if ($action === 'delete') {
                $write = $pdo->prepare("DELETE FROM cms_contact WHERE id IN ({$marks})");
                $write->execute($changed);
            } else {
                $write = $pdo->prepare("UPDATE cms_contact SET status = ?, is_read = ?, inbox_revision = inbox_revision + 1
                    WHERE id IN ({$marks})");
                $write->execute([$action, messageStatusReadValue($action), ...$changed]);
            }
            if ($write->rowCount() !== count($changed)) {
                $pdo->rollBack();
                return null;
            }
        }
        $pdo->commit();
        return count($changed);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        koraLog('warning', 'contact inbox update failed', ['action' => $action, 'code' => $e->getCode()]);
        return null;
    }
}

/** @return array{reply_subject?:string,reply_message?:string} */
function contactReplyErrors(string $subject, string $body): array
{
    return inboxReplyErrors($subject, $body);
}

/** @return array{reply_subject?:string,reply_message?:string} */
function inboxReplyErrors(string $subject, string $body): array
{
    $errors = [];
    if ($subject === '') {
        $errors['reply_subject'] = 'Zadejte předmět odpovědi, aby příjemce poznal, k jaké zprávě se vracíte.';
    } elseif (mb_strlen($subject) > 255 || preg_match('/[\r\n\x00]/', $subject)) {
        $errors['reply_subject'] = 'Zadejte předmět na jednom řádku, nejvýše 255 znaků.';
    }
    if ($body === '') {
        $errors['reply_message'] = 'Doplňte text odpovědi. Nestačí prázdná zpráva.';
    } elseif (strlen($body) > 65535) {
        $errors['reply_message'] = 'Odpověď je příliš dlouhá. Zkraťte ji nebo rozdělte do více zpráv.';
    }
    return $errors;
}

const FORM_INBOX_PAGE_SIZE = 25;

/** Counts and last IDs distinguish replacement rows even when the totals stay the same. */
function formDeleteImpactSql(): string
{
    return "(SELECT COUNT(*) FROM cms_form_fields WHERE form_id = f.id) AS field_count,
            (SELECT MAX(id) FROM cms_form_fields WHERE form_id = f.id) AS last_field,
            (SELECT COUNT(*) FROM cms_form_submissions WHERE form_id = f.id) AS submission_count,
            (SELECT MAX(id) FROM cms_form_submissions WHERE form_id = f.id) AS last_submission,
            (SELECT COUNT(*) FROM cms_form_submission_history h INNER JOIN cms_form_submissions s ON s.id = h.submission_id
             WHERE s.form_id = f.id) AS history_count,
            (SELECT MAX(h.id) FROM cms_form_submission_history h INNER JOIN cms_form_submissions s ON s.id = h.submission_id
             WHERE s.form_id = f.id) AS last_history";
}

/** @param array<string,mixed> $form */
function formDeleteReview(array $form): string
{
    $snapshot = [];
    foreach (['id', 'slug', 'title', 'updated_at', 'field_count', 'last_field', 'submission_count', 'last_submission', 'history_count', 'last_history'] as $key) {
        $snapshot[] = (string)($form[$key] ?? '');
    }
    return hash('sha256', serialize($snapshot));
}

/**
 * Include the last history entry: even two replies within one second are distinct.
 * @param array<string,mixed> $form
 * @param array<string,mixed> $row
 */
function formInboxReview(array $form, array $row, ?string $recipient = null): string
{
    $event = $recipient === null ? 'workflow_updated' : 'reply_sent';
    $snapshot = [(int)$form['id'], $event, $recipient, githubIssueWebhookReview($form, $event, (int)$row['id'])];
    foreach (['id', 'history_revision', 'reference_code', 'data', 'status', 'priority', 'labels', 'assigned_user_id', 'internal_note', 'github_issue_url', 'updated_at'] as $key) {
        $snapshot[] = (string)($row[$key] ?? '');
    }
    return hash('sha256', serialize($snapshot));
}

/** @return array<int,string> */
function formInboxSelection(mixed $ids, mixed $reviews): array
{
    return reviewedInboxSelection($ids, $reviews, FORM_INBOX_PAGE_SIZE);
}

/** @return array<int,string> */
function reviewedInboxSelection(mixed $ids, mixed $reviews, int $limit): array
{
    if (!is_array($ids) || !is_array($reviews) || count($ids) > $limit) {
        return [];
    }
    $selection = [];
    foreach ($ids as $raw) {
        if (!is_int($raw) && !is_string($raw)) {
            return [];
        }
        $id = (int)$raw;
        if ($id < 1 || (string)$id !== (string)$raw || isset($selection[$id])
            || !is_string($reviews[$id] ?? null) || !preg_match('/^[a-f0-9]{64}$/D', $reviews[$id])) {
            return [];
        }
        $selection[$id] = $reviews[$id];
    }
    return $selection;
}

/**
 * Lock the parent first, then verify the entire selection before any side effects.
 * @param array<int,string> $selection
 * @return array{form:array<string,mixed>,rows:array<int,array<string,mixed>>,fields:array<string,array<string,mixed>>,recipient:string}|null
 */
function lockFormInbox(PDO $pdo, int $formId, array $selection, bool $reply = false): ?array
{
    if (!$pdo->inTransaction() || $formId < 1 || !$selection || ($reply && count($selection) !== 1)) {
        return null;
    }
    $stmt = $pdo->prepare('SELECT * FROM cms_forms WHERE id = ? FOR UPDATE');
    $stmt->execute([$formId]);
    $form = $stmt->fetch();
    if (!$form) {
        return null;
    }
    $marks = implode(',', array_fill(0, count($selection), '?'));
    $stmt = $pdo->prepare(
        "SELECT s.*, (SELECT COALESCE(MAX(h.id),0) FROM cms_form_submission_history h WHERE h.submission_id = s.id) AS history_revision
         FROM cms_form_submissions s WHERE s.form_id = ? AND s.id IN ($marks) ORDER BY s.id FOR UPDATE"
    );
    $stmt->execute([$formId, ...array_keys($selection)]);
    $rows = [];
    foreach ($stmt->fetchAll() as $row) {
        $rows[(int)$row['id']] = $row;
    }
    if (count($rows) !== count($selection)) {
        return null;
    }
    $fields = [];
    $stmt = $pdo->prepare('SELECT * FROM cms_form_fields WHERE form_id = ? ORDER BY sort_order, id FOR UPDATE');
    $stmt->execute([$formId]);
    foreach ($stmt->fetchAll() as $field) {
        $fields[trim((string)$field['name'])] = $field;
    }
    $recipient = '';
    foreach ($rows as $id => $row) {
        if ($reply) {
            $data = json_decode((string)$row['data'], true);
            $address = formSubmissionRecipient($form, $fields, is_array($data) ? $data : []);
            $recipient = (string)($address['email'] ?? '');
            if ($recipient === '') {
                return null;
            }
        }
        if (!hash_equals(formInboxReview($form, $row, $reply ? $recipient : null), $selection[$id])) {
            return null;
        }
    }
    return ['form' => $form, 'rows' => $rows, 'fields' => $fields, 'recipient' => $recipient];
}

/**
 * @param array<string,mixed> $form
 * @param array<string,mixed> $row
 * @param array<string,array<string,mixed>> $fields
 * @param array<string,mixed> $context
 */
function formInboxNotify(array $form, string $event, array $row, array $fields, array $context): void
{
    if (githubIssueWebhookReview($form, $event, (int)$row['id']) === '') {
        return;
    }
    $data = json_decode((string)$row['data'], true);
    try {
        if (dispatchFormWebhook($form, $event, $row, $fields, is_array($data) ? $data : [], $context)) {
            return;
        }
    } catch (Throwable $e) {
        error_log('Form webhook failed for submission ' . (int)$row['id']);
    }
    $_SESSION['admin_content_error'] = 'Akce proběhla, ale doručení webhooku se nepodařilo ověřit. Akci neopakujte, zkontrolujte externí službu.';
}

function contactTopicSlug(string $value): string
{
    return slugify($value);
}

/** @param array<string,mixed> $topic */
function messageTopicRevision(array $topic): string
{
    // DATETIME alone does not distinguish two edits in the same second.
    return hash('sha256', serialize([
        (int)$topic['id'], (string)$topic['name'], (string)$topic['slug'],
        (string)($topic['description'] ?? ''), (string)($topic['recipient_email'] ?? ''),
        (int)$topic['is_active'], (int)$topic['sort_order'], (string)$topic['updated_at'],
    ]));
}

function messageTopicMatchesReview(PDO $pdo, bool $contact, int $id, string $revision): bool
{
    if (!$pdo->inTransaction()) {
        throw new LogicException('Kontrola tématu vyžaduje transakci.');
    }
    $sql = $contact ? 'SELECT * FROM cms_contact_topics WHERE id = ?' : 'SELECT * FROM cms_chat_topics WHERE id = ?';
    $stmt = $pdo->prepare($sql . ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : ''));
    $stmt->execute([$id]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    return is_array($row) && hash_equals(messageTopicRevision($row), $revision);
}

/** @param array<string,string> $fields */
function saveMessageTopic(PDO $pdo, bool $contact, ?int $id, string $revision, array $fields, string $slug): string
{
    $pdo->beginTransaction();
    try {
        if ($id !== null && !messageTopicMatchesReview($pdo, $contact, $id, $revision)) {
            $pdo->rollBack();
            return 'conflict';
        }
        $values = [$fields['name'], $slug, $fields['description'], (int)$fields['is_active'], (int)$fields['sort_order']];
        if ($contact) {
            $values[] = $fields['recipient_email'];
        }
        if ($id === null) {
            $sql = $contact
                ? 'INSERT INTO cms_contact_topics (name, slug, description, is_active, sort_order, recipient_email) VALUES (?,?,?,?,?,?)'
                : 'INSERT INTO cms_chat_topics (name, slug, description, is_active, sort_order) VALUES (?,?,?,?,?)';
        } else {
            $sql = $contact
                ? 'UPDATE cms_contact_topics SET name=?, slug=?, description=?, is_active=?, sort_order=?, recipient_email=? WHERE id=?'
                : 'UPDATE cms_chat_topics SET name=?, slug=?, description=?, is_active=?, sort_order=? WHERE id=?';
            $values[] = $id;
        }
        $pdo->prepare($sql)->execute($values);
        $pdo->commit();
        return 'saved';
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if ($e instanceof PDOException && (int)($e->errorInfo[1] ?? 0) === 1062) {
            return 'duplicate';
        }
        koraLog('warning', 'message topic save failed', ['id' => $id, 'code' => $e->getCode()]);
        return 'failed';
    }
}

function uniqueMessageTopicSlug(PDO $pdo, bool $contact, string $candidate, ?int $excludeId): string
{
    $base = rtrim(substr(slugify($candidate), 0, 150), '-');
    if ($base === '') {
        $base = 'tema';
    }
    $stmt = $pdo->prepare($contact
        ? 'SELECT id FROM cms_contact_topics WHERE slug = ? AND id != ?'
        : 'SELECT id FROM cms_chat_topics WHERE slug = ? AND id != ?');
    $slug = $base;
    for ($i = 2; ; $i++) {
        $stmt->execute([$slug, $excludeId ?? 0]);
        if (!$stmt->fetch()) {
            return $slug;
        }
        $suffix = '-' . $i;
        $slug = rtrim(substr($base, 0, 150 - strlen($suffix)), '-') . $suffix;
    }
}

/**
 * @param array<string,mixed> $post
 * @param array<string,string> $errors
 * @return array<string,string>
 */
function messageTopicFormValues(array $post, bool $contact, array &$errors): array
{
    $fields = ['name', 'slug', 'description', 'sort_order'];
    if ($contact) {
        $fields[] = 'recipient_email';
    }
    $values = [];
    foreach ($fields as $field) {
        $value = $post[$field] ?? null;
        if (!is_string($value) || str_contains($value, "\0")) {
            $errors[$field] = 'Údaj nebyl správně odeslán. Zkontrolujte pole a zkuste to znovu.';
            $value = '';
        }
        $values[$field] = trim($value);
    }
    $values['is_active'] = isset($post['is_active']) ? '1' : '0';
    if (isset($post['is_active']) && $post['is_active'] !== '1') {
        $errors['is_active'] = 'Zkontrolujte, zda má být téma aktivní.';
    }
    if (mb_strlen($values['name']) > 255) {
        $errors['name'] = 'Zkraťte název tématu na nejvýše 255 znaků.';
    }
    if (mb_strlen($values['slug']) > 150 || strlen(slugify($values['slug'])) > 150) {
        $errors['slug'] = 'Zkraťte slug na nejvýše 150 znaků, nebo jej nechte vytvořit z názvu.';
    }
    if (strlen($values['description']) > 65535) {
        $errors['description'] = 'Zkraťte popis tématu na nejvýše 65 535 bajtů.';
    }
    if (filter_var($values['sort_order'], FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 0, 'max_range' => 2147483647],
    ]) === false) {
        $errors['sort_order'] = 'Zadejte celé číslo od 0 do 2 147 483 647.';
    }
    return $values;
}

function uniqueContactTopicSlug(PDO $pdo, string $candidate, ?int $excludeId = null): string
{
    return uniqueMessageTopicSlug($pdo, true, $candidate, $excludeId);
}

/** @return list<array<string,mixed>>|null Null distinguishes a failed read from a site without topics. */
function loadContactTopics(PDO $pdo, bool $activeOnly = false): ?array
{
    $where = $activeOnly ? 'WHERE is_active = 1' : '';
    try {
        return $pdo->query(
            "SELECT id, name, slug, description, recipient_email, is_active, sort_order, created_at, updated_at
             FROM cms_contact_topics
             {$where}
             ORDER BY sort_order, name, id"
        )->fetchAll(PDO::FETCH_ASSOC);
    } catch (\PDOException $e) {
        koraLog('warning', 'contact topics unavailable', ['code' => $e->getCode()]);
        return null;
    }
}

/** @return list<array<string,mixed>> */
function contactTopics(PDO $pdo, bool $activeOnly = false): array
{
    return loadContactTopics($pdo, $activeOnly) ?? [];
}

/**
 * @return array<string,mixed>|null
 */
function contactTopicById(PDO $pdo, int $topicId, bool $activeOnly = true): ?array
{
    if ($topicId <= 0) {
        return null;
    }

    $where = $activeOnly ? ' AND is_active = 1' : '';
    try {
        $stmt = $pdo->prepare(
            "SELECT id, name, slug, description, recipient_email, is_active, sort_order, created_at, updated_at
             FROM cms_contact_topics
             WHERE id = ?{$where}
             LIMIT 1"
        );
        $stmt->execute([$topicId]);
        $row = $stmt->fetch();
    } catch (\PDOException $e) {
        return null;
    }

    return is_array($row) ? $row : null;
}

function contactTopicsRequireSelection(PDO $pdo): bool
{
    return contactTopics($pdo, true) !== [];
}

/** @param list<array<string,mixed>> $topics */
function contactTopicSelectionError(array $topics, ?int $topicId, bool $submitted): string
{
    if ($topics === []) {
        return $submitted ? 'Zvolené téma už není dostupné. Zprávu jsme neodeslali. Můžete ji znovu odeslat bez tématu.' : '';
    }
    if ($topicId === null) {
        return 'Vyberte téma dotazu.';
    }
    foreach ($topics as $topic) {
        if ((int)$topic['id'] === $topicId) {
            return '';
        }
    }
    return 'Zvolené téma už není dostupné. Vyberte jiné téma.';
}

/**
 * @param array<string,mixed>|null $topic
 */
function contactNotificationRecipient(string $fallbackEmail, ?array $topic): string
{
    $topicEmail = trim((string)($topic['recipient_email'] ?? ''));
    if ($topicEmail !== '' && filter_var($topicEmail, FILTER_VALIDATE_EMAIL)) {
        return $topicEmail;
    }

    $fallbackEmail = trim($fallbackEmail);
    return filter_var($fallbackEmail, FILTER_VALIDATE_EMAIL) ? $fallbackEmail : '';
}

function contactReferenceCode(?DateTimeInterface $date = null, ?string $suffix = null): string
{
    $date ??= new DateTimeImmutable();
    $normalizedSuffix = strtoupper((string)preg_replace('/[^A-Z0-9]/i', '', (string)($suffix ?? '')));
    if ($normalizedSuffix === '') {
        $normalizedSuffix = strtoupper(bin2hex(random_bytes(2)));
    }
    $normalizedSuffix = substr(str_pad($normalizedSuffix, 4, '0'), 0, 4);

    return 'KNT-' . $date->format('Ymd') . '-' . $normalizedSuffix;
}

function uniqueContactReferenceCode(PDO $pdo): string
{
    $stmt = $pdo->prepare("SELECT id FROM cms_contact WHERE reference_code = ? LIMIT 1");

    do {
        $code = contactReferenceCode();
        $stmt->execute([$code]);
    } while ($stmt->fetch());

    return $code;
}

/** @return array<int,int> */
function chatThreadSelection(mixed $ids, mixed $revisions): array
{
    return inboxRevisionSelection($ids, $revisions, chatAdminMessagesPerPage());
}

/**
 * Lock parents before replies/history. A stale selection must refuse the entire batch.
 * @param array<int,int> $selection
 * @return array<int,array<string,mixed>>
 */
function lockChatThreads(PDO $pdo, array $selection): array
{
    if (!$pdo->inTransaction() || !$selection || count($selection) > chatAdminMessagesPerPage()) {
        return [];
    }
    $marks = implode(',', array_fill(0, count($selection), '?'));
    $stmt = $pdo->prepare(
        "SELECT id, thread_revision, name, email, status, conversation_type, reference_code, public_visibility,
                is_pinned, pinned_until, pinned_at, pinned_by_user_id, internal_note, topic_id, topic_label,
                approved_at, approved_by_user_id
         FROM cms_chat WHERE id IN ({$marks}) ORDER BY id FOR UPDATE"
    );
    $stmt->execute(array_keys($selection));
    $rows = [];
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $id = (int)$row['id'];
        if (($selection[$id] ?? null) !== (int)$row['thread_revision']) {
            return [];
        }
        $rows[$id] = $row;
    }
    return count($rows) === count($selection) ? $rows : [];
}

/** @param array<string,mixed> $thread */
function chatActionAllowed(array $thread, string $action): bool
{
    if (isset(messageStatusDefinitions()[$action]) || $action === 'delete') {
        return true;
    }
    if (!chatThreadIsPublicType($thread)) {
        return false;
    }
    return in_array($action, ['approve', 'hide'], true)
        || ($thread['public_visibility'] === 'approved' && in_array($action, ['pin', 'unpin'], true));
}

/** @param array<int,int> $selection */
function applyChatInboxAction(PDO $pdo, array $selection, string $action, ?int $actor): ?int
{
    try {
        $pdo->beginTransaction();
        $threads = lockChatThreads($pdo, $selection);
        if (!$threads) {
            $pdo->rollBack();
            return null;
        }
        foreach ($threads as $thread) {
            if (!chatActionAllowed($thread, $action)) {
                $pdo->rollBack();
                return null;
            }
        }
        $changed = 0;
        foreach ($threads as $id => $thread) {
            if ($action === 'delete') {
                if (!deleteChatMessage($pdo, $id)) {
                    throw new RuntimeException('Chat thread not deleted.');
                }
                $changed++;
                continue;
            }
            $clearPin = 'is_pinned = 0, pinned_until = NULL, pinned_at = NULL, pinned_by_user_id = NULL';
            $params = [];
            if (isset(messageStatusDefinitions()[$action])) {
                if ($thread['status'] === $action) {
                    continue;
                }
                $set = 'status = ?';
                $params[] = $action;
                $event = 'workflow';
                $text = 'Stav zprávy byl změněn na „' . messageStatusLabel($action) . '“.';
            } elseif ($action === 'approve' || $action === 'hide') {
                $approve = $action === 'approve';
                if ($thread['public_visibility'] === ($approve ? 'approved' : 'hidden')) {
                    continue;
                }
                $set = $approve
                    ? "public_visibility = 'approved', approved_at = NOW(), approved_by_user_id = ?"
                    : "public_visibility = 'hidden', approved_at = NULL, approved_by_user_id = NULL, " . $clearPin;
                if ($approve) {
                    $params[] = $actor;
                }
                $event = 'visibility';
                $text = $approve ? 'Zpráva byla schválena pro veřejný chat.' : 'Zpráva byla skryta z veřejného chatu.';
            } else {
                $pin = $action === 'pin';
                if ($pin === chatMessageIsPinned($thread)) {
                    continue;
                }
                $set = $pin ? 'is_pinned = 1, pinned_at = NOW(), pinned_by_user_id = ?, pinned_until = NULL' : $clearPin;
                if ($pin) {
                    $params[] = $actor;
                }
                $event = 'pin';
                $text = $pin ? 'Zpráva byla připnuta ve veřejném chatu.' : 'Zpráva byla odepnuta z veřejného chatu.';
            }
            $pdo->prepare("UPDATE cms_chat SET {$set}, updated_at = NOW(), thread_revision = thread_revision + 1 WHERE id = ?")
                ->execute([...$params, $id]);
            chatHistoryCreate($pdo, $id, $actor, $event, $text);
            $changed++;
        }
        $pdo->commit();
        return $changed;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        koraLog('warning', 'chat moderation failed', ['code' => $e->getCode()]);
        return null;
    }
}

function chatTopicSlug(string $value): string
{
    return slugify($value);
}

function uniqueChatTopicSlug(PDO $pdo, string $candidate, ?int $excludeId = null): string
{
    return uniqueMessageTopicSlug($pdo, false, $candidate, $excludeId);
}

/**
 * @return list<array<string,mixed>>
 */
function chatTopics(PDO $pdo, bool $activeOnly = false): array
{
    $where = $activeOnly ? 'WHERE is_active = 1' : '';
    try {
        return $pdo->query(
            "SELECT id, name, slug, description, is_active, sort_order, created_at, updated_at
             FROM cms_chat_topics
             {$where}
             ORDER BY sort_order, name"
        )->fetchAll();
    } catch (\PDOException $e) {
        return [];
    }
}

/**
 * @return array<string,mixed>|null
 */
function chatTopicById(PDO $pdo, int $topicId, bool $activeOnly = true): ?array
{
    if ($topicId <= 0) {
        return null;
    }

    $where = $activeOnly ? ' AND is_active = 1' : '';
    try {
        $stmt = $pdo->prepare(
            "SELECT id, name, slug, description, is_active, sort_order, created_at, updated_at
             FROM cms_chat_topics
             WHERE id = ?{$where}
             LIMIT 1"
        );
        $stmt->execute([$topicId]);
        $row = $stmt->fetch();
    } catch (\PDOException $e) {
        return null;
    }

    return is_array($row) ? $row : null;
}

/**
 * @return array<string,mixed>|null
 */
function chatTopicBySlug(PDO $pdo, string $slug, bool $activeOnly = true): ?array
{
    $normalizedSlug = chatTopicSlug($slug);
    if ($normalizedSlug === '') {
        return null;
    }

    $where = $activeOnly ? ' AND is_active = 1' : '';
    try {
        $stmt = $pdo->prepare(
            "SELECT id, name, slug, description, is_active, sort_order, created_at, updated_at
             FROM cms_chat_topics
             WHERE slug = ?{$where}
             LIMIT 1"
        );
        $stmt->execute([$normalizedSlug]);
        $row = $stmt->fetch();
    } catch (\PDOException $e) {
        return null;
    }

    return is_array($row) ? $row : null;
}

/**
 * @param array<string,mixed> $topic
 */
function chatTopicPath(array $topic): string
{
    return BASE_URL . '/chat/tema/' . rawurlencode((string)($topic['slug'] ?? ''));
}

/**
 * @param array<string,mixed> $message
 */
function chatMessagePath(array $message): string
{
    return BASE_URL . '/chat/zprava/' . (int)($message['id'] ?? 0);
}

/**
 * @return array<string, array{label:string}>
 */
function chatConversationTypeDefinitions(): array
{
    return [
        'public' => ['label' => 'Veřejná zpráva'],
        'support' => ['label' => 'Soukromý dotaz'],
    ];
}

function normalizeChatConversationType(string $conversationType): string
{
    $normalized = trim($conversationType);
    return array_key_exists($normalized, chatConversationTypeDefinitions()) ? $normalized : 'public';
}

/** @param array<string,mixed> $row */
function chatThreadIsPublicType(array $row): bool
{
    // Soukromá reference má přednost i při rozporném příznaku ve starých datech.
    return ($row['conversation_type'] ?? null) === 'public' && ($row['reference_code'] ?? '') === '';
}

/** @param array<string,mixed> $row */
function chatImportedType(array $row): string
{
    return chatThreadIsPublicType($row + ['conversation_type' => 'public']) ? 'public' : 'support';
}

function chatConversationTypeLabel(string $conversationType): string
{
    $normalized = normalizeChatConversationType($conversationType);
    return chatConversationTypeDefinitions()[$normalized]['label'] ?? 'Veřejná zpráva';
}

function chatReferenceCode(?DateTimeInterface $date = null, ?string $suffix = null): string
{
    $date ??= new DateTimeImmutable();
    $normalizedSuffix = strtoupper((string)preg_replace('/[^A-Z0-9]/i', '', (string)($suffix ?? '')));
    if ($normalizedSuffix === '') {
        $normalizedSuffix = strtoupper(bin2hex(random_bytes(2)));
    }
    $normalizedSuffix = substr(str_pad($normalizedSuffix, 4, '0'), 0, 4);

    return 'CHT-' . $date->format('Ymd') . '-' . $normalizedSuffix;
}

function uniqueChatReferenceCode(PDO $pdo): string
{
    $stmt = $pdo->prepare("SELECT id FROM cms_chat WHERE reference_code = ? LIMIT 1");

    do {
        $code = chatReferenceCode();
        $stmt->execute([$code]);
    } while ($stmt->fetch());

    return $code;
}

/** @return array{id:int, reference_code:string} */
function chatCreateSubmission(
    PDO $pdo,
    ?int $topicId,
    string $topicLabel,
    string $conversationType,
    string $name,
    string $email,
    string $body
): array {
    $conversationType = normalizeChatConversationType($conversationType);
    $pdo->beginTransaction();
    try {
        if ($topicId !== null) {
            $lock = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
            $topic = $pdo->prepare('SELECT name FROM cms_chat_topics WHERE id = ? AND is_active = 1' . $lock);
            $topic->execute([$topicId]);
            $currentLabel = $topic->fetchColumn();
            if ($currentLabel === false) {
                throw new \DomainException('Chat topic unavailable');
            }
            $topicLabel = (string)$currentLabel;
        }
        $referenceCode = $conversationType === 'support' ? uniqueChatReferenceCode($pdo) : '';
        $pdo->prepare(
            "INSERT INTO cms_chat
             (topic_id, topic_label, conversation_type, reference_code, name, email, web, message, status, public_visibility)
             VALUES (?, ?, ?, ?, ?, ?, '', ?, 'new', ?)"
        )->execute([
            $topicId, $topicLabel, $conversationType, $referenceCode, $name, $email, $body,
            $conversationType === 'support' ? 'hidden' : 'pending',
        ]);
        $messageId = (int)$pdo->lastInsertId();
        chatHistoryCreate(
            $pdo,
            $messageId,
            null,
            'submitted',
            $conversationType === 'support'
                ? 'Soukromý dotaz byl přijat do podpůrného inboxu.'
                : 'Zpráva byla přijata a čeká na schválení.'
        );
        $pdo->commit();
        return ['id' => $messageId, 'reference_code' => $referenceCode];
    } catch (\Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

function chatCreatePublicReply(PDO $pdo, int $chatId, string $name, string $email, string $body): bool
{
    $pdo->beginTransaction();
    try {
        $lock = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
        $parent = $pdo->prepare(
            "SELECT id FROM cms_chat
             WHERE id = ? AND conversation_type = 'public' AND public_visibility = 'approved' AND LENGTH(reference_code) = 0" . $lock
        );
        $parent->execute([$chatId]);
        if ($parent->fetchColumn() === false) {
            $pdo->commit();
            return false;
        }
        $pdo->prepare(
            "INSERT INTO cms_chat_replies (chat_id, name, email, message, status)
             VALUES (?, ?, ?, ?, 'pending')"
        )->execute([$chatId, $name, $email, $body]);
        chatHistoryCreate($pdo, $chatId, null, 'reply_submitted', 'Veřejná odpověď byla přijata a čeká na schválení.');
        $pdo->prepare('UPDATE cms_chat SET updated_at = CURRENT_TIMESTAMP, thread_revision = thread_revision + 1 WHERE id = ?')->execute([$chatId]);
        $pdo->commit();
        return true;
    } catch (\Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

/**
 * @param array<string,mixed> $message
 */
function chatMessageIsPinned(array $message, ?DateTimeInterface $now = null): bool
{
    if ((int)($message['is_pinned'] ?? 0) !== 1) {
        return false;
    }

    $pinnedUntil = trim((string)($message['pinned_until'] ?? ''));
    if ($pinnedUntil === '') {
        return true;
    }

    $timestamp = strtotime($pinnedUntil);
    if ($timestamp === false) {
        return false;
    }

    $nowTimestamp = $now instanceof DateTimeInterface ? $now->getTimestamp() : time();
    return $timestamp >= $nowTimestamp;
}

/**
 * @return array<string, array{label:string}>
 */
function chatReplyStatusDefinitions(): array
{
    return [
        'pending' => ['label' => 'Ke schválení'],
        'approved' => ['label' => 'Zveřejněno'],
        'hidden' => ['label' => 'Skryto'],
    ];
}

function normalizeChatReplyStatus(string $status): string
{
    $normalized = trim($status);
    return array_key_exists($normalized, chatReplyStatusDefinitions()) ? $normalized : 'pending';
}

function chatReplyStatusLabel(string $status): string
{
    $normalized = normalizeChatReplyStatus($status);
    return chatReplyStatusDefinitions()[$normalized]['label'] ?? 'Ke schválení';
}

/**
 * @return list<array<string,mixed>>
 */
function chatPublicReplies(PDO $pdo, int $chatId): array
{
    if ($chatId <= 0) {
        return [];
    }

    $stmt = $pdo->prepare(
        "SELECT id, chat_id, name, message, created_at
         FROM cms_chat_replies
         WHERE chat_id = ? AND status = 'approved'
         ORDER BY created_at ASC, id ASC"
    );
    $stmt->execute([$chatId]);
    return $stmt->fetchAll();
}

/**
 * @return list<array<string,mixed>>
 */
function chatAdminReplies(PDO $pdo, int $chatId): array
{
    if ($chatId <= 0) {
        return [];
    }

    $stmt = $pdo->prepare(
        "SELECT id, chat_id, name, email, message, status, approved_at, approved_by_user_id, created_at, updated_at
         FROM cms_chat_replies
         WHERE chat_id = ?
         ORDER BY FIELD(status, 'pending', 'approved', 'hidden'), created_at ASC, id ASC"
    );
    $stmt->execute([$chatId]);
    return $stmt->fetchAll();
}

/**
 * @return array<string, int>
 */
function chatReplyStatusCounts(PDO $pdo): array
{
    $counts = array_fill_keys(array_keys(chatReplyStatusDefinitions()), 0);

    try {
        $rows = $pdo->query(
            "SELECT status, COUNT(*) AS cnt
             FROM cms_chat_replies
             GROUP BY status"
        )->fetchAll();
        foreach ($rows as $row) {
            $statusKey = normalizeChatReplyStatus((string)($row['status'] ?? 'pending'));
            $counts[$statusKey] = (int)($row['cnt'] ?? 0);
        }
    } catch (\PDOException $e) {
        return $counts;
    }

    return $counts;
}

/**
 * @return array<string, array{label:string}>
 */
function chatPublicVisibilityDefinitions(): array
{
    return [
        'pending' => ['label' => 'Ke schválení'],
        'approved' => ['label' => 'Zveřejněno'],
        'hidden' => ['label' => 'Skryto'],
    ];
}

function normalizeChatPublicVisibility(string $visibility): string
{
    $normalized = trim($visibility);
    return array_key_exists($normalized, chatPublicVisibilityDefinitions()) ? $normalized : 'pending';
}

function chatPublicVisibilityLabel(string $visibility): string
{
    $normalized = normalizeChatPublicVisibility($visibility);
    return chatPublicVisibilityDefinitions()[$normalized]['label'] ?? 'Ke schválení';
}

/**
 * @return array<string, int>
 */
function chatPublicVisibilityCounts(PDO $pdo): array
{
    $counts = array_fill_keys(array_keys(chatPublicVisibilityDefinitions()), 0);

    try {
        $rows = $pdo->query(
            "SELECT CASE WHEN conversation_type = 'public' AND LENGTH(reference_code) = 0
                         THEN public_visibility ELSE 'hidden' END AS public_visibility, COUNT(*) AS cnt
             FROM cms_chat
             GROUP BY 1"
        )->fetchAll();
        foreach ($rows as $row) {
            $visibilityKey = normalizeChatPublicVisibility((string)($row['public_visibility'] ?? 'pending'));
            $counts[$visibilityKey] = (int)($row['cnt'] ?? 0);
        }
    } catch (\PDOException $e) {
        return $counts;
    }

    return $counts;
}

function chatWebsiteUrl(string $value): string
{
    $url = trim($value);
    if (!preg_match('~^https?://~i', $url) || !filter_var($url, FILTER_VALIDATE_URL) || parse_url($url, PHP_URL_USER) !== null) {
        return '';
    }
    return $url;
}

function chatPinUntil(string $raw, ?DateTimeImmutable $now = null): ?string
{
    $now ??= new DateTimeImmutable();
    $date = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $raw, $now->getTimezone());
    if (!$date || $date->format('Y-m-d\TH:i') !== $raw || $date <= $now) {
        return null;
    }
    return $date->format('Y-m-d H:i:s');
}

function chatEmailHistory(string $subject, string $body): string
{
    return "Odeslána odpověď.\nPředmět: {$subject}\n\n{$body}";
}

function chatMessageContainsUrl(string $message): bool
{
    return preg_match('~(?:https?://|www\.)\S+~iu', $message) === 1;
}

function chatPublicMessagesPerPage(): int
{
    return 20;
}

function chatAdminMessagesPerPage(): int
{
    return 25;
}

function chatSearchQuery(mixed $value): string
{
    return is_string($value) ? mb_substr(trim($value), 0, 150) : '';
}

/** @return array<string,int|string> */
function chatListingParams(string $search, string $sort, int $page = 1): array
{
    $params = [];
    if ($search !== '') {
        $params['q'] = $search;
    }
    if ($sort === 'oldest') {
        $params['razeni'] = 'oldest';
    }
    if ($page > 1) {
        $params['strana'] = $page;
    }
    return $params;
}

function normalizeChatSort(string $sort): string
{
    return in_array($sort, ['newest', 'oldest'], true) ? $sort : 'newest';
}

function chatSortLabel(string $sort): string
{
    return normalizeChatSort($sort) === 'oldest' ? 'Nejstarší první' : 'Nejnovější první';
}

function chatRetentionDays(): int
{
    return max(0, min(3650, (int)getSetting('chat_retention_days', '0')));
}

function chatHistoryCreate(PDO $pdo, int $chatId, ?int $actorUserId, string $eventType, string $message): void
{
    $pdo->prepare(
        "INSERT INTO cms_chat_history (chat_id, actor_user_id, event_type, message)
         VALUES (?, ?, ?, ?)"
    )->execute([
        $chatId,
        $actorUserId,
        trim($eventType) !== '' ? trim($eventType) : 'workflow',
        trim($message),
    ]);
}

/**
 * @return list<array<string, mixed>>
 */
function chatHistoryEntries(PDO $pdo, int $chatId): array
{
    $stmt = $pdo->prepare(
        "SELECT h.*,
                u.email AS actor_email,
                u.first_name AS actor_first_name,
                u.last_name AS actor_last_name,
                u.nickname AS actor_nickname,
                u.role AS actor_role,
                u.is_superadmin AS actor_is_superadmin
         FROM cms_chat_history h
         LEFT JOIN cms_users u ON u.id = h.actor_user_id
         WHERE h.chat_id = ?
         ORDER BY h.created_at DESC, h.id DESC"
    );
    $stmt->execute([$chatId]);
    return $stmt->fetchAll();
}

/**
 * @param array<string, mixed> $entry
 */
function chatHistoryActorLabel(array $entry): string
{
    $firstName = trim((string)($entry['actor_first_name'] ?? ''));
    $lastName = trim((string)($entry['actor_last_name'] ?? ''));
    $nickname = trim((string)($entry['actor_nickname'] ?? ''));
    $email = trim((string)($entry['actor_email'] ?? ''));
    $fullName = trim($firstName . ' ' . $lastName);

    if ($fullName !== '') {
        return $fullName;
    }
    if ($nickname !== '') {
        return $nickname;
    }
    if ($email !== '') {
        return $email;
    }

    return 'Systém';
}

function deleteChatMessage(PDO $pdo, int $messageId, ?string $retentionCutoff = null): bool
{
    $startedTransaction = !$pdo->inTransaction();
    if ($startedTransaction) {
        $pdo->beginTransaction();
    }

    try {
        // Public replies and cleanup must lock the parent before touching its children.
        $lock = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
        $eligibility = $retentionCutoff !== null ? " AND status = 'handled' AND updated_at < ?" : '';
        $parent = $pdo->prepare('SELECT id FROM cms_chat WHERE id = ?' . $eligibility . $lock);
        $parent->execute($retentionCutoff !== null ? [$messageId, $retentionCutoff] : [$messageId]);
        if ($parent->fetchColumn() === false) {
            if ($startedTransaction) {
                $pdo->commit();
            }
            return false;
        }
        $pdo->prepare("DELETE FROM cms_chat_replies WHERE chat_id = ?")->execute([$messageId]);
        $pdo->prepare("DELETE FROM cms_chat_history WHERE chat_id = ?")->execute([$messageId]);
        $deleteStmt = $pdo->prepare("DELETE FROM cms_chat WHERE id = ?");
        $deleteStmt->execute([$messageId]);
        $deleted = $deleteStmt->rowCount() > 0;
        if (!$deleted) {
            throw new RuntimeException('Zamčenou chat zprávu se nepodařilo odstranit.');
        }

        if ($startedTransaction) {
            $pdo->commit();
        }

        return $deleted;
    } catch (\Throwable $e) {
        if ($startedTransaction && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

/** Extra conditions shared by the queue and the final approval UPDATE. */
function pendingContentParentSql(string $key): string
{
    return match ($key) {
        'articles' => ' AND EXISTS (SELECT 1 FROM cms_blogs b WHERE b.id = item.blog_id)',
        'pages' => isModuleEnabled('blog')
            ? ' AND (item.blog_id IS NULL OR EXISTS (SELECT 1 FROM cms_blogs b WHERE b.id = item.blog_id))'
            : ' AND item.blog_id IS NULL',
        'gallery_photos' => ' AND EXISTS (SELECT 1 FROM cms_gallery_albums a WHERE a.id = item.album_id AND a.deleted_at IS NULL)',
        'podcasts' => ' AND EXISTS (SELECT 1 FROM cms_podcast_shows s WHERE s.id = item.show_id AND s.deleted_at IS NULL)',
        default => '',
    };
}

/**
 * SQL fragments and destinations are internal constants, never supplied by a filter.
 * @return array<string,array{label:string,category:string,from:string,details:string,edit:string,manage:string,fields:string}>
 */
function pendingReviewSources(): array
{
    $author = "CONCAT('Autor: ', COALESCE(NULLIF(u.nickname,''), NULLIF(TRIM(CONCAT(u.first_name,' ',u.last_name)),'')))";
    $userJoin = ' LEFT JOIN cms_users u ON u.id = item.author_id';
    $blogJoin = ' LEFT JOIN cms_blogs b ON b.id = item.blog_id';
    $content = [
        'articles' => ['Články blogu', 'cms_articles', 'blog_form.php', 'blog.php',
            "item.title, CONCAT_WS(' · ', b.name, {$author}) AS meta", $userJoin . $blogJoin],
        'news' => ['Novinky', 'cms_news', 'news_form.php', 'news.php',
            "item.title, COALESCE({$author}, item.slug) AS meta, LEFT(item.content, 500) AS excerpt", $userJoin],
        'pages' => ['Stránky', 'cms_pages', 'page_form.php', 'pages.php',
            "item.title, CONCAT_WS(' · ', COALESCE(b.name, 'Globální stránka'), item.slug) AS meta", $blogJoin],
        'faq' => ['FAQ', 'cms_faqs', 'faq_form.php', 'faq.php',
            'item.*, item.question AS title, c.name AS meta',
            ' LEFT JOIN cms_faq_categories c ON c.id = item.category_id'],
        'board' => [boardModulePublicLabel(), 'cms_board', 'board_form.php', 'board.php',
            "item.title, CONCAT_WS(' · ', item.posted_date, {$author}) AS meta", $userJoin],
        'downloads' => ['Ke stažení', 'cms_downloads', 'download_form.php', 'downloads.php',
            "item.title, COALESCE(NULLIF(item.original_name,''), {$author}) AS meta", $userJoin],
        'events' => ['Události', 'cms_events', 'event_form.php', 'events.php',
            "item.title, CONCAT_WS(' · ', item.event_date, NULLIF(item.location,'')) AS meta", ''],
        'places' => ['Zajímavá místa', 'cms_places', 'place_form.php', 'places.php', 'item.name AS title, item.category AS meta', ''],
        'podcast_shows' => ['Pořady podcastů', 'cms_podcast_shows', 'podcast_show_form.php', 'podcast_shows.php',
            'item.title, item.slug AS meta', ''],
        'podcasts' => ['Epizody podcastů', 'cms_podcasts', 'podcast_form.php', 'podcast.php',
            'item.title, s.title AS meta, item.show_id', ' JOIN cms_podcast_shows s ON s.id = item.show_id'],
        'gallery_albums' => ['Alba galerie', 'cms_gallery_albums', 'gallery_album_form.php', 'gallery_albums.php',
            'item.name AS title, item.slug AS meta', ''],
        'gallery_photos' => ['Fotografie', 'cms_gallery_photos', 'gallery_photo_form.php', 'gallery_photos.php',
            "COALESCE(NULLIF(TRIM(item.title),''), NULLIF(TRIM(item.caption),''), item.slug) AS title, a.name AS meta, item.album_id",
            ' JOIN cms_gallery_albums a ON a.id = item.album_id'],
        'food' => ['Jídelní lístky', 'cms_food_cards', 'food_form.php', 'food.php',
            "item.title, CONCAT_WS(' · ', IF(item.type = 'beverage', 'Nápojový lístek', 'Jídelní lístek'), item.valid_from, {$author}) AS meta", $userJoin],
        'recipes' => ['Recepty', 'cms_recipes', 'recipe_form.php', 'recipes.php',
            'item.title, c.name AS meta', ' LEFT JOIN cms_recipe_categories c ON c.id = item.category_id'],
    ];
    $sources = [];
    foreach ($content as $key => [$label, $table, $edit, $manage, $fields, $join]) {
        $module = adminContentModuleKey($key);
        if (!currentUserHasCapability(adminContentApprovalCapability($key)) || ($module !== null && !isModuleEnabled($module))) {
            continue;
        }
        $where = " WHERE item.status = 'pending' AND item.deleted_at IS NULL" . pendingContentParentSql($key);
        $from = "FROM {$table} item" . $where;
        $details = "FROM {$table} item" . $join . $where;
        $sources[$key] = compact('label', 'from', 'details', 'edit', 'manage', 'fields') + ['category' => 'content'];
    }
    if (isModuleEnabled('blog') && currentUserHasCapability('comments_manage')) {
        $sources['comments'] = [
            'label' => 'Komentáře', 'category' => 'comments', 'edit' => '', 'manage' => 'comments.php?filter=pending',
            'fields' => 'item.author_name, item.content, item.article_id, a.title AS article_title, a.slug AS article_slug, a.blog_id, b.slug AS blog_slug',
            'from' => pendingCommentFromSql(),
            'details' => pendingCommentFromSql(),
        ];
    }
    if (isModuleEnabled('reservations') && currentUserHasCapability('bookings_manage')) {
        require_once __DIR__ . '/reservation_booking_validation.php';
        $notEnded = reservationNotEndedSql('item');
        $sources['reservations'] = [
            'label' => 'Rezervace', 'category' => 'reservations', 'edit' => '', 'manage' => 'res_bookings.php?status=pending',
            'fields' => "item.booking_date, item.start_time, item.end_time, item.party_size, r.name AS resource_name,
                         COALESCE(NULLIF(TRIM(CONCAT(u.first_name,' ',u.last_name)),''), NULLIF(item.guest_name,''), u.email, item.guest_email) AS customer_name",
            'from' => "FROM cms_res_bookings item WHERE item.status = 'pending' AND {$notEnded}",
            'details' => "FROM cms_res_bookings item LEFT JOIN cms_res_resources r ON r.id = item.resource_id
                          LEFT JOIN cms_users u ON u.id = item.user_id WHERE item.status = 'pending' AND {$notEnded}",
        ];
    }

    return $sources;
}

/**
 * @return list<array{key:string, label:string, category:string, count:int, url:string}>
 */
function pendingReviewSummary(PDO $pdo): array
{
    $sources = pendingReviewSources();
    if ($sources === []) {
        return [];
    }
    $queries = [];
    foreach ($sources as $key => $source) {
        $queries[$key] = "SELECT '{$key}', COUNT(*) " . $source['from'];
    }
    try {
        $counts = $pdo->query(implode(' UNION ALL ', $queries))->fetchAll(PDO::FETCH_KEY_PAIR);
    } catch (PDOException $e) {
        // Keep working modules available during partial upgrades.
        $counts = [];
        foreach ($queries as $key => $query) {
            try {
                $counts[$key] = $pdo->query($query)->fetchColumn(1);
            } catch (PDOException $unavailable) {
                continue;
            }
        }
    }
    $summary = [];
    foreach ($sources as $key => $source) {
        $count = (int)($counts[$key] ?? 0);
        if ($count > 0) {
            $category = $source['category'];
            $summary[] = [
                'key' => $key, 'label' => $source['label'], 'category' => $category, 'count' => $count,
                'url' => BASE_URL . '/admin/review_queue.php?scope=' . $category . ($category === 'content' ? '&type=' . $key : ''),
            ];
        }
    }

    return $summary;
}

/**
 * Page only IDs and dates across modules; fetch text for this page only.
 * @param list<string> $nonEmptyKeys
 * @return list<array<string,mixed>>
 */
function pendingReviewRows(PDO $pdo, string $category, array $nonEmptyKeys, int $offset, int $limit): array
{
    $sources = pendingReviewSources();
    $queries = [];
    $offset = max(0, $offset);
    $limit = max(1, min(100, $limit));
    foreach ($sources as $key => $source) {
        if ($category !== $source['category'] || !in_array($key, $nonEmptyKeys, true)) {
            continue;
        }
        if ($category !== 'content') {
            $order = $key === 'reservations' ? 'item.booking_date, item.start_time, item.id' : 'item.created_at DESC, item.id DESC';
            return $pdo->query("SELECT item.id, item.created_at, {$source['fields']} {$source['details']}
                ORDER BY {$order} LIMIT {$limit} OFFSET {$offset}")->fetchAll(PDO::FETCH_ASSOC);
        }
        $queries[] = "SELECT '{$key}' AS source_key, item.id, item.created_at {$source['from']}";
    }
    if ($queries === []) {
        return [];
    }

    $page = $pdo->query(implode(' UNION ALL ', $queries)
        . " ORDER BY created_at DESC, source_key, id DESC LIMIT {$limit} OFFSET {$offset}")->fetchAll(PDO::FETCH_ASSOC);
    $ids = [];
    foreach ($page as $entry) {
        $ids[$entry['source_key']][] = (int)$entry['id'];
    }
    $rows = [];
    foreach ($ids as $key => $selected) {
        $source = $sources[$key];
        $marks = implode(',', array_fill(0, count($selected), '?'));
        $stmt = $pdo->prepare("SELECT item.id, item.created_at, {$source['fields']} {$source['details']} AND item.id IN ({$marks})");
        $stmt->execute($selected);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $id = (int)$row['id'];
            $params = array_intersect_key($row, ['album_id' => true, 'show_id' => true]);
            $title = $key === 'news' ? newsTitleCandidate((string)$row['title'], (string)$row['excerpt']) : trim((string)$row['title']);
            $meta = trim((string)$row['meta']);
            $rows[$key][$id] = [
                'id' => $id, 'module_label' => $source['label'], 'approval_module' => $key,
                'faq_review' => $key === 'faq' ? faqEditorReview($row) : '',
                'title' => $title !== '' ? $title : 'Bez názvu č. ' . $id,
                'date' => $row['created_at'], 'meta' => $key === 'faq' && $meta === '' ? faqExcerpt($row, 80) : $meta,
                'edit_url' => appendUrlQuery($source['edit'], ['id' => $id] + $params),
                'manage_url' => appendUrlQuery($source['manage'], $params),
            ];
        }
    }

    $result = [];
    foreach ($page as $entry) {
        $item = $rows[$entry['source_key']][$entry['id']] ?? null;
        if ($item !== null) {
            $result[] = $item;
        }
    }

    return $result;
}

function pendingReviewTotalCount(PDO $pdo): int
{
    return array_sum(array_column(pendingReviewSummary($pdo), 'count'));
}
