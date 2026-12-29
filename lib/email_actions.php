<?php

/**
 * No external analytics or custom embeds on a page opened from a private link.
 * Only request-local settings change; the original address stays out of the layout.
 */
function prepareEmailActionPage(string $path): void
{
    global $_CMS_SETTINGS;
    $_CMS_SETTINGS = array_replace(getSettings(), [
        'visitor_tracking_enabled' => '0',
        'ga4_measurement_id' => '',
        'custom_head_code' => '',
        'custom_footer_code' => '',
        'cookie_consent_enabled' => '0',
    ]);
    $_SERVER['REQUEST_URI'] = $path;
    unset($_GET['token']);
    header("Content-Security-Policy: default-src 'self'; script-src 'self' 'nonce-" . cspNonce() . "'; connect-src 'self'; frame-src 'none'; object-src 'none'; img-src 'self' data:; style-src 'self' 'nonce-" . cspNonce() . "'; base-uri 'self'; form-action 'self'", false);
}

/** @return array<string,string> */
function publicContactErrors(string $firstName, string $lastName, ?string $phone, bool $phoneRequired): array
{
    $errors = [];
    foreach (['first_name' => [$firstName, 'Jméno', 100], 'last_name' => [$lastName, 'Příjmení', 100]] as $key => [$value, $label, $limit]) {
        if ($value === '' || mb_strlen($value, 'UTF-8') > $limit) {
            $errors[$key] = $label . ': vyplňte 1 až ' . $limit . ' znaků.';
        }
    }
    if ($phone === null || mb_strlen($phone, 'UTF-8') > 20 || ($phoneRequired && $phone === '')) {
        $errors['phone'] = $phoneRequired ? 'Telefon: vyplňte 1 až 20 znaků.' : 'Telefon zadejte jako text do 20 znaků, nebo jej ponechte prázdný.';
    }
    return $errors;
}

function accountPasswordError(string $password): string
{
    if (mb_strlen($password, 'UTF-8') < 8) {
        return 'Heslo musí mít alespoň 8 znaků.';
    }
    if (strlen($password) > 72 || str_contains($password, "\0")) {
        return 'Zvolte heslo do 72 bajtů bez nulového znaku. Znaky s diakritikou zabírají více bajtů.';
    }
    return '';
}

/** @return array<string,string> */
function publicPasswordErrors(string $password, string $confirmation): array
{
    $errors = [];
    $message = accountPasswordError($password);
    if ($message !== '') {
        $errors['new_pass'] = $message;
    }
    if ($confirmation === '' || $confirmation !== $password) {
        $errors['new_pass2'] = 'Zopakujte stejné heslo.';
    }
    return $errors;
}

/**
 * Concurrent requests reuse one valid link. Never extend its lifetime on retry.
 * @return array{id:int,email:string,token:string,expires:int}|null
 */
function publicPasswordResetRequest(PDO $pdo, string $email): ?array
{
    $stmt = $pdo->prepare("SELECT id, email, password FROM cms_users
        WHERE email = ? AND role = 'public' AND is_superadmin = 0 AND is_confirmed = 1");
    $stmt->execute([$email]);
    $account = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$account) {
        return null;
    }
    $identity = "id = ? AND BINARY email = ? AND BINARY password = ? AND role = 'public' AND is_superadmin = 0 AND is_confirmed = 1";
    $params = [$account['id'], $account['email'], $account['password']];
    $pdo->prepare("UPDATE cms_users SET reset_token = ?, reset_expires = DATE_ADD(NOW(), INTERVAL 1 HOUR)
        WHERE {$identity} AND (reset_token = '' OR reset_expires IS NULL OR reset_expires <= NOW())")
        ->execute([bin2hex(random_bytes(32)), ...$params]);
    $stmt = $pdo->prepare("SELECT reset_token, UNIX_TIMESTAMP(reset_expires) AS expires_at FROM cms_users
        WHERE {$identity} AND reset_token <> '' AND reset_expires > NOW()");
    $stmt->execute($params);
    $link = $stmt->fetch(PDO::FETCH_ASSOC);
    return $link ? [
        'id' => (int)$account['id'], 'email' => (string)$account['email'],
        'token' => (string)$link['reset_token'], 'expires' => (int)$link['expires_at'],
    ] : null;
}

/** @return array<string,mixed>|null */
function publicPasswordResetRow(PDO $pdo, string $token, ?int $id = null): ?array
{
    if ($id === null && !preg_match('/^[a-f0-9]{64}$/D', $token)) {
        return null;
    }
    $lookup = $id === null ? 'reset_token = ?' : 'id = ?';
    $stmt = $pdo->prepare("SELECT id, email, password, reset_token AS token, is_confirmed AS confirmed, reset_expires
        FROM cms_users WHERE {$lookup} AND reset_token <> '' AND reset_expires > NOW()
        AND role = 'public' AND is_superadmin = 0 AND is_confirmed = 1 LIMIT 1");
    $stmt->execute([$id ?? $token]);
    $account = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$account || ($id === null && !hash_equals((string)$account['token'], $token))) {
        return null;
    }
    return $account;
}

/**
 * Recheck the credentials and (for recovery) consume the live link in the same write.
 * @param array<string,mixed> $account
 */
function changePublicPassword(PDO $pdo, array $account, string $newPassword, bool $recovery): bool
{
    $sql = "UPDATE cms_users SET password = ?, reset_token = '', reset_expires = NULL
        WHERE id = ? AND BINARY email = ? AND BINARY password = ?
        AND role = 'public' AND is_superadmin = 0 AND is_confirmed = 1";
    $params = [password_hash($newPassword, PASSWORD_BCRYPT), (int)$account['id'], $account['email'], $account['password']];
    if ($recovery) {
        $sql .= " AND reset_token <> '' AND BINARY reset_token = ? AND reset_expires = ? AND reset_expires > NOW()";
        $params[] = $account['token'];
        $params[] = $account['reset_expires'];
    }
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->rowCount() === 1;
}

/**
 * Reuse a pending registration, including the original credentials and delivery address.
 * A mail failure must never invalidate a link that still works.
 * @param array{email:string,first_name:string,last_name:string,phone:string} $data
 * @return array{email:string,token:string,repeat:bool}|null
 */
function preparePublicRegistration(PDO $pdo, array $data, string $password): ?array
{
    $lookup = $pdo->prepare("SELECT id, email, role, is_confirmed, confirmation_token,
        confirmation_expires <= NOW() AS expired FROM cms_users WHERE email = ? LIMIT 1");
    $lookup->execute([$data['email']]);
    $existing = $lookup->fetch(PDO::FETCH_ASSOC);
    if (!$existing) {
        $token = bin2hex(random_bytes(32));
        try {
            $pdo->prepare("INSERT INTO cms_users
                (email, password, first_name, last_name, phone, role, is_superadmin, is_confirmed, confirmation_token, confirmation_expires, created_at)
                VALUES (?, ?, ?, ?, ?, 'public', 0, 0, ?, DATE_ADD(NOW(), INTERVAL 24 HOUR), NOW())")
                ->execute([$data['email'], password_hash($password, PASSWORD_BCRYPT), $data['first_name'], $data['last_name'], $data['phone'], $token]);
            return ['email' => $data['email'], 'token' => $token, 'repeat' => false];
        } catch (PDOException $e) {
            if ($e->getCode() !== '23000') {
                throw $e;
            }
            $lookup->execute([$data['email']]);
            $existing = $lookup->fetch(PDO::FETCH_ASSOC);
            if (!$existing) {
                throw $e;
            }
        }
    }
    if ($existing['role'] !== 'public' || $existing['is_confirmed'] || !$existing['confirmation_token']) {
        return null;
    }
    $token = (string)$existing['confirmation_token'];
    if ($existing['expired']) {
        $token = bin2hex(random_bytes(32));
        $refresh = $pdo->prepare("UPDATE cms_users SET confirmation_token = ?, confirmation_expires = DATE_ADD(NOW(), INTERVAL 24 HOUR)
            WHERE id = ? AND role = 'public' AND is_confirmed = 0 AND BINARY email = ? AND BINARY confirmation_token = ?
            AND confirmation_expires <= NOW()");
        $refresh->execute([$token, $existing['id'], $existing['email'], $existing['confirmation_token']]);
        if ($refresh->rowCount() !== 1) {
            throw new RuntimeException('Pending registration changed.');
        }
    }
    return ['email' => (string)$existing['email'], 'token' => $token, 'repeat' => true];
}

/** @param array<string,mixed> $row */
function emailActionSnapshot(array $row): string
{
    return hash('sha256', serialize([
        (int)$row['id'], (string)$row['email'], (string)$row['token'], (int)$row['confirmed'],
        $row['password'] ?? '', $row['reset_expires'] ?? '',
    ]));
}

/** @param array<string,mixed> $row */
function issueEmailActionReview(string $path, array $row): string
{
    $key = bin2hex(random_bytes(16));
    $_SESSION['email_action_reviews'][$key] = [
        'path' => $path, 'id' => (int)$row['id'], 'snapshot' => emailActionSnapshot($row), 'expires' => time() + 1800,
    ];
    $_SESSION['email_action_reviews'] = array_slice($_SESSION['email_action_reviews'], -12, null, true);
    return $key;
}

/** @return array{id:int,snapshot:string}|null */
function takeEmailActionReview(string $path, mixed $key): ?array
{
    if (!is_string($key)) {
        return null;
    }
    $review = $_SESSION['email_action_reviews'][$key] ?? null;
    if (!$review || $review['path'] !== $path) {
        return null;
    }
    unset($_SESSION['email_action_reviews'][$key]);
    if ($review['expires'] <= time()) {
        return null;
    }
    return ['id' => $review['id'], 'snapshot' => $review['snapshot']];
}

/**
 * The endpoint selects the action. Neither the table nor the operation comes from the request.
 * @return array<string,mixed>|null
 */
function emailActionRow(PDO $pdo, string $action, string $token, ?int $id = null): ?array
{
    $account = $action === 'account';
    $table = match ($action) {
        'account' => 'cms_users',
        'subscribe_confirm', 'unsubscribe' => 'cms_subscribers',
        'board_subscribe_confirm', 'board_unsubscribe' => 'cms_board_subscribers',
        default => throw new InvalidArgumentException('Unknown email action.'),
    };
    $tokenColumn = $account ? 'confirmation_token' : 'token';
    $confirmed = $account ? 'is_confirmed' : 'confirmed';
    $where = $id === null ? "{$tokenColumn} = ?" : 'id = ?';
    if ($account) {
        $where .= " AND role = 'public' AND is_confirmed = 0 AND (confirmation_expires IS NULL OR confirmation_expires > NOW())";
    } elseif (str_ends_with($action, 'subscribe_confirm')) {
        $where .= ' AND confirmed = 0';
    }
    $stmt = $pdo->prepare("SELECT id, email, {$tokenColumn} AS token, {$confirmed} AS confirmed FROM {$table} WHERE {$where} LIMIT 1");
    $stmt->execute([$id ?? $token]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$row || $row['token'] === '' || ($id === null && !hash_equals((string)$row['token'], $token))) {
        return null;
    }
    return $row;
}

/** @param array<string,mixed> $row */
function applyEmailAction(PDO $pdo, string $action, array $row): bool
{
    if ($action === 'board_unsubscribe') {
        return removeBoardSubscription($pdo, (string)$row['token'], $row);
    }
    $sql = match ($action) {
        'account' => "UPDATE cms_users SET is_confirmed = 1, confirmation_token = '', confirmation_expires = NULL
            WHERE role = 'public' AND is_confirmed = 0 AND (confirmation_expires IS NULL OR confirmation_expires > NOW())
            AND id = ? AND BINARY email = ? AND BINARY confirmation_token = ?",
        'subscribe_confirm' => 'UPDATE cms_subscribers SET confirmed = 1 WHERE confirmed = 0
            AND id = ? AND BINARY email = ? AND BINARY token = ?',
        'board_subscribe_confirm' => 'UPDATE cms_board_subscribers SET confirmed = 1, confirmed_at = NOW() WHERE confirmed = 0
            AND id = ? AND BINARY email = ? AND BINARY token = ?',
        'unsubscribe' => 'DELETE FROM cms_subscribers WHERE id = ? AND BINARY email = ? AND BINARY token = ? AND confirmed = ?',
        default => throw new InvalidArgumentException('Unknown email action.'),
    };
    $params = [(int)$row['id'], $row['email'], $row['token']];
    if ($action === 'unsubscribe') {
        $params[] = (int)$row['confirmed'];
    }
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->rowCount() === 1;
}

/**
 * GET reviews a link. Only an explicit POST in the same session can change state.
 * @return array{state:string,review:string}
 */
function emailActionRequest(string $action, string $path, string $method): array
{
    $token = is_string($_GET['token'] ?? null) ? trim($_GET['token']) : '';
    $hasToken = array_key_exists('token', $_GET);
    prepareEmailActionPage($path);
    if ($method === 'POST') {
        verifyCsrf();
    }
    $invalid = ['state' => 'invalid', 'review' => ''];
    try {
        if ($method === 'GET') {
            if (!$hasToken && isset($_SESSION['email_action_done'][$path])) {
                $expires = $_SESSION['email_action_done'][$path];
                unset($_SESSION['email_action_done'][$path]);
                if ($expires > time()) {
                    return ['state' => 'done', 'review' => ''];
                }
            }
            if ($token === '' || strlen($token) > 64) {
                return $invalid;
            }
            rateLimit($action . '_review', 30, 300);
            $row = emailActionRow(db_connect(), $action, $token);
            if (!$row) {
                return $invalid;
            }
            return ['state' => 'review', 'review' => issueEmailActionReview($path, $row)];
        }
        if ($method !== 'POST' || $hasToken || ($_POST['confirm_email_action'] ?? null) !== '1') {
            return $invalid;
        }
        $review = takeEmailActionReview($path, $_POST['email_review'] ?? null);
        if (!$review) {
            return $invalid;
        }
        rateLimit($action, 5, 300);
        $pdo = db_connect();
        $row = emailActionRow($pdo, $action, '', $review['id']);
        if (!$row || !hash_equals($review['snapshot'], emailActionSnapshot($row)) || !applyEmailAction($pdo, $action, $row)) {
            return $invalid;
        }
        $_SESSION['email_action_done'][$path] = time() + 120;
        header('Location: ' . $path, true, 303);
        exit;
    } catch (Throwable $e) {
        koraLog('warning', 'email action failed', ['action' => $action, 'exception_class' => get_class($e)]);
        return ['state' => 'error', 'review' => ''];
    }
}

/**
 * @param array{state:string,review:string} $result
 * @param array{kicker:string,title:string,button:string,help:string,success:string,invalid:string,back:string,back_label:string,body_class:string} $labels
 */
function renderEmailActionPage(string $path, array $result, array $labels): void
{
    $state = $result['state'];
    $ready = $state === 'review';
    $success = $state === 'done';
    $title = $labels['title'];
    $message = match ($state) {
        'review' => $labels['help'],
        'done' => $labels['success'],
        'error' => 'Požadavek se nepodařilo dokončit. Otevřete odkaz z e-mailu znovu později.',
        default => $labels['invalid'] . ' Pokud jste měli stránku dlouho otevřenou, otevřete odkaz z e-mailu znovu.',
    };
    $actions = [['href' => BASE_URL . $labels['back'], 'label' => $labels['back_label'], 'class' => 'button-secondary']];
    if ($path === BASE_URL . '/confirm_email.php') {
        if ($success) {
            $actions = [['href' => BASE_URL . '/public_login.php', 'label' => 'Přihlášení pro návštěvníky', 'class' => 'button-primary']];
        } elseif (!$ready && publicRegistrationEnabled()) {
            $actions[] = ['href' => BASE_URL . '/register.php', 'label' => 'Zaregistrovat se znovu', 'class' => 'button-primary'];
        }
    }
    renderPublicPage([
        'title' => $title . ' – ' . getSetting('site_name', 'Kora CMS'),
        'meta' => ['title' => $title],
        'view' => $ready ? 'utility/email-action' : 'utility/status',
        'view_data' => [
            'title' => $title, 'kicker' => $labels['kicker'], 'messages' => [$message],
            'variant' => $success ? 'success' : 'warning', 'announceRole' => $success ? 'status' : 'alert',
            'actions' => $actions, 'review' => $result['review'], 'path' => $path, 'button' => $labels['button'],
        ],
        'current_nav' => str_starts_with($path, BASE_URL . '/board/') ? 'board' : '',
        'body_class' => 'page-status ' . $labels['body_class'],
        'page_kind' => 'utility',
    ]);
}
