<?php
require_once __DIR__ . '/layout.php';
require_once __DIR__ . '/content_reference_picker.php';
requireLogin(BASE_URL . '/admin/login.php');

$pdo = db_connect();
$accountId = currentUserId();
$success = false;
$newPass = '';
$errors = [];
$fieldErrors = [];
$enableTwoFactorRequested = false;
header('Cache-Control: no-store, private');

$stmt = $pdo->prepare("SELECT * FROM cms_users WHERE id = ?");
$stmt->execute([$accountId]);
$currentRow = $stmt->fetch();

if (!$currentRow) {
    $currentRow = [
        'id' => 0,
        'email' => $_SESSION['cms_user_email'] ?? '',
        'first_name' => '',
        'last_name' => '',
        'nickname' => '',
        'author_public_enabled' => 0,
        'author_slug' => '',
        'author_bio' => '',
        'author_avatar' => '',
        'author_website' => '',
        'is_superadmin' => isSuperAdmin() ? 1 : 0,
    ];
}

$currentRow = hydrateAuthorPresentation($currentRow);
$pendingSetup = $_SESSION['profile_totp_setup'] ?? null;
$totpSetupSecret = '';
if (empty($currentRow['totp_secret']) && ($pendingSetup['account_id'] ?? null) === $accountId
    && ($pendingSetup['expires'] ?? 0) > time()) {
    $totpSetupSecret = $pendingSetup['secret'];
} else {
    unset($_SESSION['profile_totp_setup']);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();

    $firstName = is_string($_POST['first_name'] ?? null) ? trim($_POST['first_name']) : '';
    $lastName = is_string($_POST['last_name'] ?? null) ? trim($_POST['last_name']) : '';
    $nickname = is_string($_POST['nickname'] ?? null) ? trim($_POST['nickname']) : '';
    $email = is_string($_POST['email'] ?? null) ? trim($_POST['email']) : '';
    $newPass = is_string($_POST['new_pass'] ?? null) ? $_POST['new_pass'] : '';
    $newPass2 = is_string($_POST['new_pass2'] ?? null) ? $_POST['new_pass2'] : '';
    $authorPublicEnabled = isset($_POST['author_public_enabled']) ? 1 : 0;
    $submittedAuthorSlug = is_string($_POST['author_slug'] ?? null) ? trim($_POST['author_slug']) : '';
    $authorBio = is_string($_POST['author_bio'] ?? null) ? trim($_POST['author_bio']) : '';
    $authorWebsiteInput = is_string($_POST['author_website'] ?? null) ? trim($_POST['author_website']) : '';
    $deleteAuthorAvatar = isset($_POST['author_avatar_delete']);
    $enableTwoFactorRequested = isset($_POST['enable_2fa']) && $_POST['enable_2fa'] === '1';

    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Profil nejde uložit bez úplné e-mailové adresy ve tvaru jmeno@example.cz.';
        $fieldErrors[] = 'email';
    }
    if ($newPass !== '' && mb_strlen($newPass, 'UTF-8') < 8) {
        $errors[] = 'Nové heslo není dostatečně dlouhé. U pole Nové heslo je konkrétní nápověda.';
        $fieldErrors[] = 'new_pass';
    }
    if (!is_string($_POST['new_pass'] ?? '') || !is_string($_POST['new_pass2'] ?? '')) {
        $errors[] = 'Zadejte heslo a jeho kontrolu jako text.';
        $fieldErrors[] = 'new_pass';
        $fieldErrors[] = 'new_pass2';
    } elseif (mb_strlen($newPass, 'UTF-8') >= 8 && accountPasswordError($newPass) !== '') {
        $errors[] = accountPasswordError($newPass);
        $fieldErrors[] = 'new_pass';
    }
    if ($newPass !== $newPass2) {
        $errors[] = 'Kontrolní heslo se neshoduje. U obou polí hesla je konkrétní nápověda.';
        $fieldErrors[] = 'new_pass';
        $fieldErrors[] = 'new_pass2';
    }

    if (empty($errors) && $accountId) {
        $duplicateStmt = $pdo->prepare("SELECT id FROM cms_users WHERE email = ? AND id != ?");
        $duplicateStmt->execute([$email, $accountId]);
        if ($duplicateStmt->fetch()) {
            $errors[] = 'Tento e-mail už používá jiný účet. U pole E-mail je konkrétní nápověda.';
            $fieldErrors[] = 'email';
        }
    }

    $authorWebsite = '';
    if ($authorWebsiteInput !== '') {
        $authorWebsite = normalizeAuthorWebsite($authorWebsiteInput);
        if ($authorWebsite === '') {
            $errors[] = 'Web autora není použitelný. U pole Web autora je konkrétní nápověda.';
            $fieldErrors[] = 'author_website';
        }
    }

    $authorSlugSource = $submittedAuthorSlug !== ''
        ? $submittedAuthorSlug
        : authorSlugCandidate([
            'nickname' => $nickname,
            'first_name' => $firstName,
            'last_name' => $lastName,
        ]);
    $authorSlug = authorSlug($authorSlugSource);
    if ($authorSlug === '') {
        $errors[] = 'Veřejný autorský profil potřebuje použitelný slug. U pole Slug veřejného autora je konkrétní nápověda.';
        $fieldErrors[] = 'author_slug';
    }

    if (empty($errors) && $accountId) {
        $uniqueAuthorSlug = uniqueAuthorSlug($pdo, $authorSlug, $accountId);
        if ($submittedAuthorSlug !== '' && $uniqueAuthorSlug !== $authorSlug) {
            $errors[] = 'Zvolený slug veřejného autora už používá jiný účet. U pole Slug veřejného autora je konkrétní nápověda.';
            $fieldErrors[] = 'author_slug';
        } else {
            $authorSlug = $uniqueAuthorSlug;
        }
    }

    $authorAvatarFilename = (string)($currentRow['author_avatar'] ?? '');

    if (empty($errors) && $accountId) {
        $setClauses = "first_name=?, last_name=?, nickname=?, email=?, author_public_enabled=?, author_slug=?, author_bio=?, author_avatar=?, author_website=?";
        $params = [
            $firstName,
            $lastName,
            $nickname,
            $email,
            $authorPublicEnabled,
            $authorSlug,
            $authorBio,
            $authorAvatarFilename,
            $authorWebsite,
        ];
        if ($newPass !== '') {
            $setClauses .= ", password=?";
            $params[] = password_hash($newPass, PASSWORD_BCRYPT);
        }

        if ($newPass !== '' || $email !== $currentRow['email']) {
            $setClauses .= ", reset_token='', reset_expires=NULL";
        }

        $updatedTotpSecret = (string)($currentRow['totp_secret'] ?? '');

        // 2FA TOTP
        if ($enableTwoFactorRequested) {
            $totpSecret = $totpSetupSecret;
            $totpVerifyCode = is_string($_POST['totp_verify'] ?? null) ? trim($_POST['totp_verify']) : '';
            if ($totpSecret !== '' && $totpVerifyCode !== '' && totpVerify($totpSecret, $totpVerifyCode)) {
                $setClauses .= ", totp_secret=?";
                $params[] = $totpSecret;
                $updatedTotpSecret = $totpSecret;
            } elseif ($totpSecret === '') {
                $errors[] = 'Nastavení již neplatí. Zkontrolujte stav ověření a pro novou aktivaci použijte nově zobrazený klíč.';
            } else {
                $errors[] = 'Ověřovací kód pro 2FA nesouhlasí. U pole Ověřovací kód je konkrétní nápověda.';
                $fieldErrors[] = 'totp_verify';
            }
        }
        if (!$enableTwoFactorRequested && $updatedTotpSecret !== '' && isset($_POST['disable_2fa']) && $_POST['disable_2fa'] === '1') {
            $setClauses .= ", totp_secret=NULL";
            $updatedTotpSecret = '';
        }

        if (empty($errors)) {
            $avatarUpload = storeUploadedAuthorAvatar(
                $_FILES['author_avatar'] ?? [],
                $authorAvatarFilename
            );
            if ($avatarUpload['error'] !== '') {
                $errors[] = 'Avatar autora se nepodařilo uložit. U pole Avatar autora je konkrétní nápověda.';
                $fieldErrors[] = 'author_avatar';
            } else {
                $authorAvatarFilename = (string)$avatarUpload['filename'];
                $params[7] = $authorAvatarFilename;
            }
        }

        if (empty($errors)) {
            if ($deleteAuthorAvatar && $authorAvatarFilename !== '' && empty($_FILES['author_avatar']['name'])) {
                deleteAuthorAvatarFile($authorAvatarFilename);
                $authorAvatarFilename = '';
                $params[7] = $authorAvatarFilename;
            }

            $params[] = $accountId;
            $pdo->prepare("UPDATE cms_users SET {$setClauses} WHERE id=?")->execute($params);

            $displayName = $nickname !== '' ? $nickname : trim($firstName . ' ' . $lastName);
            if ($displayName === '') {
                $displayName = $email;
            }
            $_SESSION['cms_user_name'] = $displayName;
            $_SESSION['cms_user_email'] = $email;

            logAction('profile_update');
            $success = true;
            $currentRow['totp_secret'] = $updatedTotpSecret;
            unset($_SESSION['profile_totp_setup']);
            $totpSetupSecret = '';
        }
    }

    $currentRow = array_merge($currentRow, [
        'first_name' => $firstName,
        'last_name' => $lastName,
        'nickname' => $nickname,
        'email' => $email,
        'author_public_enabled' => $authorPublicEnabled,
        'author_slug' => $authorSlug,
        'author_bio' => $authorBio,
        'author_avatar' => $authorAvatarFilename,
        'author_website' => $authorWebsite,
    ]);
    $currentRow = hydrateAuthorPresentation($currentRow);
}

$authorProfileUrl = (string)($currentRow['author_public_path'] ?? '');
$fieldErrors = array_values(array_unique($fieldErrors));
$fieldErrorMessages = [
    'email' => 'Zadejte úplnou e-mailovou adresu ve tvaru jmeno@example.cz. Adresa musí být jedinečná, protože slouží k přihlášení.',
    'new_pass' => 'Zadejte 8 nebo více znaků do 72 bajtů. Pokud heslo nechcete měnit, nechte pole prázdné.',
    'new_pass2' => 'Zopakujte stejné heslo jako v poli Nové heslo.',
    'author_slug' => 'Použijte jedinečný slug z malých písmen, číslic a pomlček, nebo upravte jméno či přezdívku pro automatické vytvoření.',
    'author_website' => 'Zadejte veřejnou http/https adresu, například https://example.com, nebo doménu bez schématu.',
    'author_avatar' => 'Nahrajte avatar ve formátu JPEG, PNG, GIF nebo WebP; SVG a jiné formáty CMS nepřijímá. Pokud avatar nechcete měnit, nechte pole prázdné.',
    'totp_verify' => 'Zadejte aktuální šestimístný kód z autentizační aplikace bez mezer.',
];

adminHeader('Můj profil');
?>

<?php if ($success): ?>
  <p class="success" role="status">Profil byl uložen.<?php if ($newPass !== '' || $enableTwoFactorRequested || isset($_POST['disable_2fa'])): ?> Pro další práci se znovu přihlaste.<?php endif; ?></p>
<?php endif; ?>

<?php if (!empty($errors)): ?>
  <ul class="error" role="alert" id="profile-form-errors" aria-atomic="true">
    <?php foreach ($errors as $error): ?><li><?= h($error) ?></li><?php endforeach; ?>
  </ul>
<?php endif; ?>

<?php if ($currentRow['is_superadmin']): ?>
  <p><strong>Hlavní administrátor</strong></p>
<?php else: ?>
  <p><strong>Role:</strong> <?= h(userRoleLabel((string)($currentRow['role'] ?? currentUserRole()))) ?></p>
<?php endif; ?>

<form method="post" enctype="multipart/form-data" novalidate<?= !empty($errors) ? ' aria-describedby="profile-form-errors"' : '' ?>>
  <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">

  <fieldset>
    <legend>Osobní údaje</legend>

    <label for="first_name">Jméno</label>
    <input type="text" id="first_name" name="first_name" maxlength="100"
           value="<?= h($currentRow['first_name']) ?>">

    <label for="last_name">Příjmení</label>
    <input type="text" id="last_name" name="last_name" maxlength="100"
           value="<?= h($currentRow['last_name']) ?>">

    <label for="nickname">Přezdívka</label>
    <input type="text" id="nickname" name="nickname" maxlength="100" aria-describedby="profile-nickname-help"
           value="<?= h($currentRow['nickname']) ?>">
    <small id="profile-nickname-help" class="field-help">Přezdívka nahradí jméno a příjmení ve veřejném podpisu. Přihlašovací e-mail se jako náhradní podpis nepoužije.</small>

    <label for="email">E-mail (pro přihlášení) <span aria-hidden="true">*</span></label>
    <input type="email" id="email" name="email" required aria-required="true"
           autocomplete="email" value="<?= h($currentRow['email']) ?>"<?= adminFieldAttributes('email', $fieldErrors) ?>>
    <?php adminRenderFieldError('email', $fieldErrors, [], $fieldErrorMessages['email']); ?>
  </fieldset>

  <fieldset class="admin-fieldset-card admin-fieldset-spaced">
    <legend>Změna hesla</legend>
    <small id="profile-password-help" class="field-help field-help--flush">Vyplňte jen při změně hesla. Nejméně 8 znaků, nejvýše 72 bajtů. Po změně se znovu přihlaste.</small>
    <label for="new_pass">Nové heslo (min. 8 znaků)</label>
    <input type="password" id="new_pass" name="new_pass" minlength="8" autocomplete="new-password"<?= adminFieldAttributes('new_pass', $fieldErrors, [], ['profile-password-help']) ?>>
    <?php adminRenderFieldError('new_pass', $fieldErrors, [], $fieldErrorMessages['new_pass']); ?>

    <label for="new_pass2">Nové heslo znovu</label>
    <input type="password" id="new_pass2" name="new_pass2" minlength="8" autocomplete="new-password"<?= adminFieldAttributes('new_pass2', $fieldErrors, [], ['profile-password-help']) ?>>
    <?php adminRenderFieldError('new_pass2', $fieldErrors, [], $fieldErrorMessages['new_pass2']); ?>
  </fieldset>

  <fieldset class="admin-fieldset-card admin-fieldset-spaced">
    <legend>Dvoufázové ověření (2FA)</legend>
    <?php $hasTOTP = !empty($currentRow['totp_secret']); ?>
    <?php if ($hasTOTP): ?>
      <p class="success"><strong>✓ TOTP ověření je aktivní.</strong></p>
      <p class="field-help">Při přihlášení budete vyzváni k zadání kódu z autentizační aplikace.</p>
      <label class="admin-checkbox-label">
        <input type="checkbox" name="disable_2fa" value="1" data-autosave-confirmation> Deaktivovat dvoufázové ověření
      </label>
    <?php else: ?>
      <p class="field-help">Zvyšte zabezpečení svého účtu. Použijte FreeOTP, Authy, Google Authenticator nebo jinou TOTP aplikaci.</p>
      <details id="totp-setup" class="admin-profile-totp-panel"<?= $enableTwoFactorRequested ? ' open' : '' ?>>
        <summary>Nastavení dvoufázového ověření</summary>
        <?php
        if ($totpSetupSecret === '') {
            $totpSetupSecret = totpGenerateSecret();
            $_SESSION['profile_totp_setup'] = [
                'account_id' => $accountId,
                'secret' => $totpSetupSecret,
                'expires' => time() + 900,
            ];
        }
        $totpUri = totpUri($totpSetupSecret, $currentRow['email'], getSetting('site_name', 'Kora CMS'));
        $qrUrl = totpQrUrl($totpUri);
        ?>
        <p>Klíč pro nastavení platí do <?= h(date('H:i:s', $_SESSION['profile_totp_setup']['expires'])) ?>. Nikomu ho nesdělujte.</p>
        <?php if ($qrUrl !== ''): ?>
          <p>V autentizační aplikaci naskenujte QR kód nebo zadejte klíč ručně.</p>
          <img src="<?= h($qrUrl) ?>" alt="QR kód pro TOTP nastavení" class="admin-totp-qr">
        <?php endif; ?>
        <p>Klíč pro ruční zadání: <code class="admin-code-break"><?= h($totpSetupSecret) ?></code></p>
        <p>Zadejte šestimístný kód z aplikace, zaškrtněte aktivaci a uložte profil.</p>
        <label for="totp_verify">Ověřovací kód pro aktivaci</label>
        <input type="text" id="totp_verify" name="totp_verify" inputmode="numeric" pattern="[0-9]{6}"
               maxlength="6" autocomplete="one-time-code"
               class="admin-totp-code-input"<?= adminFieldAttributes('totp_verify', $fieldErrors) ?>>
        <?php adminRenderFieldError('totp_verify', $fieldErrors, [], $fieldErrorMessages['totp_verify']); ?>
        <label class="admin-checkbox-label">
          <input type="checkbox" name="enable_2fa" value="1" data-autosave-confirmation> Aktivovat dvoufázové ověření
        </label>
      </details>
    <?php endif; ?>
  </fieldset>

  <fieldset class="admin-fieldset-card admin-fieldset-spaced">
    <legend>Veřejný autor</legend>

    <div>
      <input type="checkbox" id="author_public_enabled" name="author_public_enabled" value="1"
             <?= (int)($currentRow['author_public_enabled'] ?? 0) === 1 ? 'checked' : '' ?>>
      <label for="author_public_enabled" class="admin-checkbox-label">
        Zpřístupnit veřejný autorský profil
      </label>
    </div>

    <label for="author_slug">Slug veřejného autora</label>
    <input type="text" id="author_slug" name="author_slug" maxlength="255" pattern="[a-z0-9\-]+"
           value="<?= h((string)($currentRow['author_slug'] ?? '')) ?>"<?= adminFieldAttributes('author_slug', $fieldErrors, [], ['profile-author-slug-help']) ?>>
    <small id="profile-author-slug-help" class="field-help">Součást veřejné adresy profilu. Použijte malá písmena, číslice a pomlčky. Prázdné pole se doplní z přezdívky, jména nebo slova „autor“. Změnou adresy přestanou fungovat původní odkazy.</small>
    <?php adminRenderFieldError('author_slug', $fieldErrors, [], $fieldErrorMessages['author_slug']); ?>

    <label for="author_bio">Krátké bio / medailonek</label>
    <textarea id="author_bio" name="author_bio" rows="6" aria-describedby="profile-author-bio-help"><?= h((string)($currentRow['author_bio'] ?? '')) ?></textarea>
    <small id="profile-author-bio-help" class="field-help"><?= adminHtmlSnippetSupportMarkup() ?></small>
    <?php renderAdminContentReferencePicker('author_bio'); ?>

    <label for="author_website">Web autora</label>
    <input type="url" id="author_website" name="author_website" maxlength="255"
           value="<?= h((string)($currentRow['author_website'] ?? '')) ?>"<?= adminFieldAttributes('author_website', $fieldErrors, [], ['profile-author-website-help']) ?>>
    <small id="profile-author-website-help" class="field-help">Nepovinné pole pro osobní web nebo profil autora.</small>
    <?php adminRenderFieldError('author_website', $fieldErrors, [], $fieldErrorMessages['author_website']); ?>

    <label for="author_avatar">Avatar autora</label>
    <input type="file" id="author_avatar" name="author_avatar" accept=".jpg,.jpeg,.png,.gif,.webp,image/jpeg,image/png,image/gif,image/webp"
           <?= adminFieldAttributes('author_avatar', $fieldErrors, [], !empty($currentRow['author_avatar']) ? ['profile-author-avatar-help', 'profile-author-avatar-current'] : ['profile-author-avatar-help']) ?>>
    <small id="profile-author-avatar-help" class="field-help">Povolené formáty: JPEG, PNG, GIF nebo WebP.</small>
    <?php adminRenderFieldError('author_avatar', $fieldErrors, [], $fieldErrorMessages['author_avatar']); ?>
    <?php if (!empty($currentRow['author_avatar'])): ?>
      <div id="profile-author-avatar-current" class="field-help">
        Aktuální avatar:
        <img src="<?= BASE_URL ?>/uploads/authors/<?= rawurlencode($currentRow['author_avatar']) ?>"
             alt="Aktuální avatar autora" class="admin-avatar-preview">
      </div>
    <?php endif; ?>

    <?php if (!empty($currentRow['author_avatar'])): ?>
      <div class="admin-check-row">
        <label for="author_avatar_delete" class="admin-checkbox-label">
          <input type="checkbox" id="author_avatar_delete" name="author_avatar_delete" data-autosave-confirmation value="1">
          Smazat stávající avatar
        </label>
      </div>
    <?php endif; ?>

    <?php if ((int)($currentRow['author_public_enabled'] ?? 0) === 1 && $authorProfileUrl !== ''): ?>
      <p class="admin-action-row">
        Veřejný profil:
        <a href="<?= h($authorProfileUrl) ?>" target="_blank" rel="noopener noreferrer"><?= h($authorProfileUrl) ?><?= newWindowLinkSrOnlySuffix() ?></a>
      </p>
    <?php endif; ?>
  </fieldset>

  <div class="admin-action-row">
    <button type="submit">Uložit profil</button>
  </div>
</form>

<script nonce="<?= cspNonce() ?>">
(function () {
    const nicknameInput = document.getElementById('nickname');
    const firstNameInput = document.getElementById('first_name');
    const lastNameInput = document.getElementById('last_name');
    const slugInput = document.getElementById('author_slug');
    let slugManual = <?= !empty($currentRow['author_slug']) ? 'true' : 'false' ?>;

    const slugify = (value) => value
        .toLowerCase()
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .replace(/[^a-z0-9]+/g, '-')
        .replace(/^-+|-+$/g, '');

    const sourceValue = () => {
        const nickname = nicknameInput?.value.trim() ?? '';
        if (nickname !== '') {
            return nickname;
        }

        const firstName = firstNameInput?.value.trim() ?? '';
        const lastName = lastNameInput?.value.trim() ?? '';
        return [firstName, lastName].filter(Boolean).join(' ').trim();
    };

    slugInput?.addEventListener('input', function () {
        slugManual = this.value.trim() !== '';
    });

    [nicknameInput, firstNameInput, lastNameInput].forEach((input) => {
        input?.addEventListener('input', function () {
            if (slugManual || !slugInput) {
                return;
            }
            slugInput.value = slugify(sourceValue());
        });
    });
})();
</script>

<?php adminFooter(); ?>
