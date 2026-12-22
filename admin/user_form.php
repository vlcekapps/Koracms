<?php
require_once __DIR__ . '/layout.php';
require_once __DIR__ . '/content_reference_picker.php';
requireLogin(BASE_URL . '/admin/login.php');

require_once __DIR__ . '/../lib/admin_accounts.php';

$pdo = db_connect();
$filters = adminAccountFilters($_GET);
$listUrl = adminAccountListUrl($filters);
$accountId = inputInt('get', 'id');
if (isset($_GET['id']) && $accountId === null) {
    header('Location: ' . $listUrl);
    exit;
}
$account = null;
$publicRegistrationEnabled = publicRegistrationEnabled();

if ($accountId === null && !$publicRegistrationEnabled) {
    requireSuperAdmin();
}

if ($accountId !== null) {
    $stmt = $pdo->prepare("SELECT * FROM cms_users WHERE id = ? AND is_superadmin = 0");
    $stmt->execute([$accountId]);
    $account = $stmt->fetch();
    if (!$account) {
        header('Location: ' . $listUrl);
        exit;
    }
}

$flash = $_SESSION['account_edit_errors'][$accountId ?? 0] ?? [];
unset($_SESSION['account_edit_errors'][$accountId ?? 0]);
$review = $account === null ? '' : adminAccountReview($account);
if ($account !== null && isset($flash['review']) && !hash_equals($review, $flash['review'])) {
    $flash = ['errors' => ['Účet se mezitím změnil. Zkontrolujte aktuální údaje a změny zadejte znovu.']];
}
$formErrors = $flash['errors'] ?? [];
$formErrorFields = $flash['fields'] ?? [];
$formData = $flash['data'] ?? [];

$defaults = [
    'email' => '',
    'first_name' => '',
    'last_name' => '',
    'nickname' => '',
    'role' => 'author',
    'author_public_enabled' => 0,
    'author_slug' => '',
    'author_bio' => '',
    'author_avatar' => '',
    'author_website' => '',
];

if ($account === null) {
    $account = $defaults;
} else {
    $account = array_merge($defaults, $account);
}

$storedRole = normalizeUserRole((string)($account['role'] ?? 'author'));

if (!empty($formData)) {
    $account = array_merge($account, $formData);
}

$accountRole = normalizeUserRole((string)($account['role'] ?? 'author'));
$account['role'] = $accountRole;
$account = hydrateAuthorPresentation($account);
$authorFieldsetAvailable = $accountRole !== 'public';
$roleOptions = staffRoleOptions($storedRole);
$fieldErrorMessages = [
    'email' => 'Zadejte úplnou e-mailovou adresu ve tvaru jmeno@example.cz. Adresa musí být jedinečná, protože slouží k přihlášení.',
    'role' => 'Zkontrolujte aktuální a novou roli účtu a potvrďte, že chcete změnit oprávnění.',
    'new_pass' => $accountId !== null
        ? 'Zadejte alespoň 8 znaků do 72 bajtů, nebo obě pole ponechte prázdná.'
        : 'Zadejte heslo dlouhé alespoň 8 znaků, nejvýše 72 bajtů.',
    'new_pass2' => 'Zopakujte stejné heslo jako v poli Heslo.',
    'author_slug' => 'Použijte jedinečný slug z malých písmen, číslic a pomlček, nebo upravte jméno či přezdívku pro automatické vytvoření.',
    'author_website' => 'Zadejte veřejnou http/https adresu, například https://example.com, nebo doménu bez schématu.',
    'author_avatar' => 'Nahrajte avatar ve formátu JPEG, PNG, GIF nebo WebP; SVG a jiné formáty CMS nepřijímá. Pokud avatar nechcete měnit, nechte pole prázdné.',
];

adminHeader($accountId !== null ? 'Upravit uživatelský účet' : 'Nový uživatelský účet');
?>

<?php if (!empty($formErrors)): ?>
  <ul class="error" role="alert" id="user-form-errors" aria-atomic="true">
    <?php foreach ($formErrors as $error): ?><li><?= h($error) ?></li><?php endforeach; ?>
  </ul>
<?php endif; ?>

<p><a href="<?= h($listUrl) ?>"><span aria-hidden="true">←</span> Zpět na uživatele a role</a></p>

<?php if ($accountId === null && !$publicRegistrationEnabled): ?>
  <p class="field-help">Veřejná registrace je vypnutá. Nový účet proto může ručně přidávat jen hlavní administrátor.</p>
<?php endif; ?>

<form method="post" action="user_save.php" enctype="multipart/form-data" novalidate<?= !empty($formErrors) ? ' aria-describedby="user-form-errors"' : '' ?>>
  <?php foreach (array_filter($filters, static fn ($value) => $value !== null && $value !== '') as $name => $value): ?>
    <input type="hidden" name="<?= h($name) ?>" value="<?= h((string)$value) ?>">
  <?php endforeach; ?>
  <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
  <?php if ($accountId !== null): ?>
    <input type="hidden" name="account_review" value="<?= h($review) ?>">
    <input type="hidden" name="id" value="<?= (int)$account['id'] ?>">
  <?php endif; ?>

  <fieldset>
    <legend>Údaje účtu</legend>

    <label for="email">E-mail (pro přihlášení) <span aria-hidden="true">*</span></label>
    <input type="email" id="email" name="email" maxlength="255" required aria-required="true"
           autocomplete="email" value="<?= h((string)$account['email']) ?>"<?= adminFieldAttributes('email', $formErrorFields) ?>>
    <?php adminRenderFieldError('email', $formErrorFields, [], $fieldErrorMessages['email']); ?>

    <label for="first_name">Jméno</label>
    <input type="text" id="first_name" name="first_name" maxlength="100"
           value="<?= h((string)$account['first_name']) ?>"<?= adminFieldAttributes('first_name', $formErrorFields) ?>>
    <?php adminRenderFieldError('first_name', $formErrorFields, [], 'Jméno může mít nejvýše 100 znaků.'); ?>

    <label for="last_name">Příjmení</label>
    <input type="text" id="last_name" name="last_name" maxlength="100"
           value="<?= h((string)$account['last_name']) ?>"<?= adminFieldAttributes('last_name', $formErrorFields) ?>>
    <?php adminRenderFieldError('last_name', $formErrorFields, [], 'Příjmení může mít nejvýše 100 znaků.'); ?>

    <label for="nickname">Přezdívka</label>
    <input type="text" id="nickname" name="nickname" maxlength="100"<?= adminFieldAttributes('nickname', $formErrorFields, [], ['nickname-help']) ?>
           value="<?= h((string)$account['nickname']) ?>">
    <?php adminRenderFieldError('nickname', $formErrorFields, [], 'Přezdívka může mít nejvýše 100 znaků.'); ?>
      <small id="nickname-help" class="field-help">Přezdívka nahradí jméno a příjmení ve veřejném podpisu. Přihlašovací e-mail se jako náhradní podpis nepoužije.</small>

    <label for="role">Role</label>
    <select id="role" name="role"<?= adminFieldAttributes('role', $formErrorFields, [], ['role-help']) ?>>
      <?php foreach ($roleOptions as $roleKey => $roleLabel): ?>
        <option value="<?= h($roleKey) ?>" <?= $accountRole === $roleKey ? 'selected' : '' ?>>
          <?= h($roleLabel) ?>
        </option>
      <?php endforeach; ?>
    </select>
    <small id="role-help" class="field-help">
      Autor pracuje s blogem a novinkami, editor navíc schvaluje obsah, moderátor řeší komentáře a zprávy,
      správce rezervací řeší rezervace a admin spravuje i nastavení a uživatele.
    </small>
    <?php adminRenderFieldError('role', $formErrorFields, [], $fieldErrorMessages['role']); ?>
  </fieldset>

  <?php if ($accountId !== null): ?>
    <fieldset class="admin-fieldset-card admin-fieldset-spaced" aria-describedby="permission-review-help">
      <legend>Kontrola změny oprávnění</legend>
      <p id="permission-review-help" class="field-help field-help--flush">
        Pokud měníte roli účtu, zkontrolujte dopad a potvrďte změnu. Bez potvrzení se role nezmění.
        Převod na veřejný účet zruší členství v týmech blogů, redakční zámky a přiřazení odpovědí formulářů.
      </p>
      <dl class="admin-definition-list admin-definition-list--compact">
        <div>
          <dt>Aktuální role</dt>
          <dd><?= h(userRoleLabel($storedRole)) ?></dd>
        </div>
        <div>
          <dt>Nová role</dt>
          <dd><span id="permission-new-role-preview"><?= h(userRoleLabel($accountRole)) ?></span></dd>
        </div>
      </dl>
      <label for="confirm_permission_change" class="admin-checkbox-label">
        <input type="checkbox" id="confirm_permission_change" name="confirm_permission_change" value="1"
               <?= adminFieldAttributes('confirm_permission_change', $formErrorFields, [], ['permission-review-help'], 'confirm-permission-change-error') ?>>
        Potvrzuji, že jsem zkontroloval(a) změnu role a související oprávnění tohoto účtu.
      </label>
      <?php adminRenderFieldError('confirm_permission_change', $formErrorFields, [], 'Při změně role zaškrtněte potvrzení po kontrole aktuální a nové role účtu.', 'confirm-permission-change-error'); ?>
    </fieldset>
  <?php endif; ?>

  <fieldset class="admin-fieldset-card admin-fieldset-spaced">
    <legend><?= $accountId !== null ? 'Změna hesla' : 'Heslo <span aria-hidden="true">*</span>' ?></legend>
    <small id="password-help" class="field-help field-help--flush">Alespoň 8 znaků, nejvýše 72 bajtů.<?php if ($accountId !== null): ?> Pokud heslo nechcete měnit, ponechte obě pole prázdná.<?php endif; ?></small>
    <label for="new_pass">Heslo (min. 8 znaků)</label>
    <input type="password" id="new_pass" name="new_pass" minlength="8"
           autocomplete="new-password"<?= adminFieldAttributes('new_pass', $formErrorFields, [], ['password-help']) ?> <?= $accountId !== null ? '' : 'required aria-required="true"' ?>>
    <?php adminRenderFieldError('new_pass', $formErrorFields, [], $fieldErrorMessages['new_pass']); ?>

    <label for="new_pass2">Heslo znovu</label>
    <input type="password" id="new_pass2" name="new_pass2" minlength="8"
           autocomplete="new-password"<?= adminFieldAttributes('new_pass2', $formErrorFields, [], ['password-help']) ?><?= $accountId === null ? ' required aria-required="true"' : '' ?>>
    <?php adminRenderFieldError('new_pass2', $formErrorFields, [], $fieldErrorMessages['new_pass2']); ?>
  </fieldset>

  <fieldset id="author-fieldset" class="admin-fieldset-card admin-fieldset-spaced">
    <legend>Veřejný autor</legend>

    <p id="author-role-note" class="admin-description admin-description--muted admin-field-row"<?= $authorFieldsetAvailable ? ' hidden' : '' ?>>
      Tento účet patří mezi veřejné uživatele, proto nemůže mít veřejný autorský profil.
    </p>

    <div id="author-role-fields">
      <div>
        <input type="checkbox" id="author_public_enabled" name="author_public_enabled" value="1"
               <?= (int)($account['author_public_enabled'] ?? 0) === 1 ? 'checked' : '' ?>>
        <label for="author_public_enabled" class="admin-checkbox-label">
          Zpřístupnit veřejný autorský profil
        </label>
      </div>

      <label for="author_slug">Slug veřejného autora</label>
      <input type="text" id="author_slug" name="author_slug" maxlength="255" pattern="[a-z0-9\-]+"
             value="<?= h((string)($account['author_slug'] ?? '')) ?>"<?= adminFieldAttributes('author_slug', $formErrorFields, [], ['author-slug-help']) ?>>
      <small id="author-slug-help" class="field-help">Součást veřejné adresy profilu. Použijte malá písmena, číslice a pomlčky. Prázdné pole se doplní z přezdívky, jména nebo slova „autor“. Změnou adresy přestanou fungovat původní odkazy.</small>
      <?php adminRenderFieldError('author_slug', $formErrorFields, [], $fieldErrorMessages['author_slug']); ?>

      <label for="author_bio">Krátké bio / medailonek</label>
      <textarea id="author_bio" name="author_bio" rows="6" aria-describedby="author-bio-help"><?= h((string)($account['author_bio'] ?? '')) ?></textarea>
      <small id="author-bio-help" class="field-help"><?= adminHtmlSnippetSupportMarkup() ?></small>
      <?php renderAdminContentReferencePicker('author_bio'); ?>

      <label for="author_website">Web autora</label>
      <input type="url" id="author_website" name="author_website" maxlength="255"
             value="<?= h((string)($account['author_website'] ?? '')) ?>"<?= adminFieldAttributes('author_website', $formErrorFields, [], ['author-website-help']) ?>>
      <small id="author-website-help" class="field-help">Nepovinné pole pro osobní web nebo profil autora.</small>
      <?php adminRenderFieldError('author_website', $formErrorFields, [], $fieldErrorMessages['author_website']); ?>

      <label for="author_avatar">Avatar autora</label>
      <input type="file" id="author_avatar" name="author_avatar" accept=".jpg,.jpeg,.png,.gif,.webp,image/jpeg,image/png,image/gif,image/webp"
             <?= adminFieldAttributes('author_avatar', $formErrorFields, [], !empty($account['author_avatar']) ? ['author-avatar-help', 'author-avatar-current'] : ['author-avatar-help']) ?>>
      <small id="author-avatar-help" class="field-help">Povolené formáty: JPEG, PNG, GIF nebo WebP.</small>
      <?php adminRenderFieldError('author_avatar', $formErrorFields, [], $fieldErrorMessages['author_avatar']); ?>
      <?php if (!empty($account['author_avatar'])): ?>
        <div id="author-avatar-current" class="field-help">
          Aktuální avatar:
          <img src="<?= BASE_URL ?>/uploads/authors/<?= rawurlencode((string)$account['author_avatar']) ?>"
               alt="Aktuální avatar autora" class="admin-avatar-preview">
        </div>
      <?php endif; ?>

      <?php if (!empty($account['author_avatar'])): ?>
        <div class="admin-field-row">
          <label for="author_avatar_delete" class="admin-checkbox-label">
            <input type="checkbox" id="author_avatar_delete" name="author_avatar_delete" value="1" data-autosave-confirmation>
            Smazat stávající avatar
          </label>
        </div>
      <?php endif; ?>

      <?php if ((int)($account['author_public_enabled'] ?? 0) === 1 && !empty($account['author_public_path'])): ?>
        <p class="admin-action-row">
          Veřejný profil:
          <a href="<?= h((string)$account['author_public_path']) ?>" target="_blank" rel="noopener noreferrer">
            <?= h((string)$account['author_public_path']) ?>
            <?= newWindowLinkSrOnlySuffix() ?>
          </a>
        </p>
      <?php endif; ?>
    </div>
  </fieldset>

  <div class="button-row admin-fieldset-spaced">
    <button type="submit" class="btn"><?= $accountId !== null ? 'Uložit změny' : 'Vytvořit účet' ?></button>
    <a href="<?= h($listUrl) ?>">Zrušit</a>
  </div>
</form>

<script nonce="<?= cspNonce() ?>">
(function () {
    const roleInput = document.getElementById('role');
    const rolePreview = document.getElementById('permission-new-role-preview');
    const authorFieldsWrap = document.getElementById('author-role-fields');
    const authorRoleNote = document.getElementById('author-role-note');
    const authorInputs = authorFieldsWrap
        ? authorFieldsWrap.querySelectorAll('input, textarea')
        : [];
    const nicknameInput = document.getElementById('nickname');
    const firstNameInput = document.getElementById('first_name');
    const lastNameInput = document.getElementById('last_name');
    const slugInput = document.getElementById('author_slug');
    let slugManual = <?= !empty($account['author_slug']) ? 'true' : 'false' ?>;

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

    const syncAuthorRole = () => {
        const isPublicRole = roleInput?.value === 'public';
        if (authorRoleNote) {
            authorRoleNote.hidden = !isPublicRole;
        }
        if (authorFieldsWrap) {
            authorFieldsWrap.hidden = isPublicRole;
        }
        authorInputs.forEach((input) => {
            input.disabled = isPublicRole;
        });
        if (rolePreview && roleInput) {
            rolePreview.textContent = roleInput.options[roleInput.selectedIndex]?.textContent.trim() ?? '';
        }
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

    roleInput?.addEventListener('change', () => {
        const confirmation = document.getElementById('confirm_permission_change');
        if (confirmation) confirmation.checked = false;
        syncAuthorRole();
    });
    syncAuthorRole();
})();
</script>

<?php adminFooter(); ?>
