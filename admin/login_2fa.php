<?php
require_once __DIR__ . '/../db.php';

// Musí mít pending 2FA session
if (empty($_SESSION['2fa_pending_user_id'])) {
    header('Location: ' . BASE_URL . '/admin/login.php');
    exit;
}

$error = '';
$userId = (int)$_SESSION['2fa_pending_user_id'];
$redirect = adminLoginRedirectTarget((string)($_SESSION['2fa_pending_redirect'] ?? ''), BASE_URL . '/admin/index.php');
$backToLoginUrl = BASE_URL . '/admin/login.php?cancel_2fa=1&redirect=' . urlencode($redirect);

$pdo = db_connect();
$stmt = $pdo->prepare('SELECT * FROM cms_users WHERE id = ?');
$stmt->execute([$userId]);
$account = $stmt->fetch(PDO::FETCH_ASSOC);
if (!pendingTwoFactorSessionIsValid($_SESSION, $account ?: null, time())) {
    clearPendingTwoFactorSession();
    $_SESSION['auth_session_notice'] = 'Platnost dvoufázového přihlášení skončila nebo se změnilo zabezpečení účtu. Přihlaste se prosím znovu.';
    header('Location: ' . $backToLoginUrl);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    rateLimit('login_2fa', 5, 300);
    verifyCsrf();
    rateLimitSubject('login_2fa_user', (string)$userId, 5, 300);

    $code = trim($_POST['totp_code'] ?? '');
    $secret = (string)$account['totp_secret'];

    if ($secret && totpVerify($secret, $code)) {
        loginUser(
            $userId,
            (string)$account['email'],
            (bool)$account['is_superadmin'],
            userSessionDisplayName($account),
            userSessionAccountRole($account),
            userSessionFingerprint($account)
        );
        header('Location: ' . $redirect);
        exit;
    }

    $error = 'Nesprávný ověřovací kód. Zkuste to znovu.';
}
?>
<!DOCTYPE html>
<html lang="cs">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Dvoufázové ověření – Administrace</title>
<?= adminLoginStylesheetTag() ?>
</head>
<body>
<a href="#obsah" class="skip-link">Přeskočit na obsah</a>
<main id="obsah" tabindex="-1">
  <h1>Dvoufázové ověření</h1>
  <p>Zadejte 6místný kód z vaší autentizační aplikace (FreeOTP, Authy, Google Authenticator).</p>

  <?php if ($error !== ''): ?>
    <div id="admin-login-2fa-errors" class="error" role="alert" aria-atomic="true" aria-labelledby="admin-login-2fa-errors-heading">
      <p id="admin-login-2fa-errors-heading"><?= h($error) ?></p>
    </div>
  <?php endif; ?>

  <form method="post" novalidate<?php if ($error !== ''): ?> aria-describedby="admin-login-2fa-errors"<?php endif; ?>>
    <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
    <fieldset>
      <legend>Ověřovací kód</legend>

      <label for="totp_code">Kód <span aria-hidden="true">*</span></label>
      <input type="text" id="totp_code" name="totp_code" required aria-required="true"
             autocomplete="one-time-code" inputmode="numeric" pattern="[0-9]{6}"
             maxlength="6" placeholder="000000" class="totp-code-input">

      <button type="submit">Ověřit</button>
    </fieldset>
  </form>

  <p class="login-secondary-action"><a href="<?= h($backToLoginUrl) ?>">Zpět na přihlášení do administrace</a></p>
</main>
</body>
</html>
