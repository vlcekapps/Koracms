<?php
require_once __DIR__ . '/layout.php';
requireLogin(BASE_URL . '/admin/login.php');
require_once __DIR__ . '/../lib/admin_accounts.php';
$filters = adminAccountFilters($_GET);

$pdo = db_connect();
$publicRegistrationEnabled = publicRegistrationEnabled();
$canCreateUsers = $publicRegistrationEnabled || isSuperAdmin();
$deleteStatus = $_GET['deleted'] ?? '';
$deleteError = $_GET['delete_error'] ?? '';
$deleteErrorUserId = inputInt('get', 'delete_error_id');
$deleteErrorMessage = match ($deleteError) {
    'confirm_required' => 'Uživatelský účet nejde smazat bez potvrzení kontroly dopadu. U pole Potvrzení smazání je konkrétní nápověda.',
    'self' => 'Vlastní účet nejde smazat z přehledu uživatelů.',
    'invalid' => 'Uživatelský účet nejde smazat, protože už není dostupný nebo jde o chráněný hlavní účet.',
    'bookings' => 'Účet má dnes nebo později čekající či potvrzenou rezervaci. Nejprve ji vyřešte v Rezervacích. Účet zůstal beze změny.',
    'changed' => 'Účet nebo členství v blogu se mezitím změnilo. Zkontrolujte aktuální údaje a smazání znovu potvrďte.',
    'failed' => 'Uživatelský účet se nepodařilo smazat. Zkontrolujte návazná data a zkuste akci znovu.',
    default => '',
};
$deleteSuccessMessage = $deleteStatus === '1' ? 'Uživatelský účet byl smazán.' : '';
$where = ' WHERE 1';
$params = [];
if ($filters['q'] !== '') {
    $where .= " AND (email LIKE ? ESCAPE '!' OR nickname LIKE ? ESCAPE '!' OR CONCAT_WS(' ', first_name, last_name) LIKE ? ESCAPE '!')";
    $params = array_fill(0, 3, '%' . strtr($filters['q'], ['!' => '!!', '%' => '!%', '_' => '!_']) . '%');
}
if ($filters['filter_role'] !== '') {
    $where .= ' AND role = ?';
    $params[] = $filters['filter_role'];
}
if ($filters['filter_status'] !== '') {
    $where .= ' AND is_confirmed = ?';
    $params[] = $filters['filter_status'] === 'active' ? 1 : 0;
}
$pagination = paginate($pdo, 'SELECT COUNT(*) FROM cms_users' . $where, $params, 25);
$filters['strana'] = $pagination['page'] > 1 ? $pagination['page'] : null;
$pagerBase = adminAccountListUrl(['strana' => null] + $filters);
$stmt = $pdo->prepare(
    "SELECT id, email, first_name, last_name, nickname, phone, role, is_superadmin, is_confirmed, password, totp_secret,
            author_public_enabled, author_slug, author_bio, author_avatar, author_website, created_at
     FROM cms_users {$where} ORDER BY is_superadmin DESC, created_at ASC, id ASC
     LIMIT {$pagination['perPage']} OFFSET {$pagination['offset']}"
);
$stmt->execute($params);
$accounts = $stmt->fetchAll();
$blogMembershipsByUser = [];
$membershipRoles = [];
if ($accounts !== []) {
    $marks = implode(',', array_fill(0, count($accounts), '?'));
    $members = $pdo->prepare(
        "SELECT bm.user_id, bm.member_role, bm.blog_id, b.name AS blog_name
         FROM cms_blog_members bm LEFT JOIN cms_blogs b ON b.id = bm.blog_id
         WHERE bm.user_id IN ({$marks}) ORDER BY b.name, bm.blog_id"
    );
    $members->execute(array_column($accounts, 'id'));
    foreach ($members as $membership) {
        $memberId = (int)$membership['user_id'];
        $membershipRoles[$memberId][(int)$membership['blog_id']] = (string)$membership['member_role'];
        if ($membership['blog_name'] !== null) {
            $blogMembershipsByUser[$memberId][] = $membership;
        }
    }
}
$blogRoleLabels = blogMembershipRoleDefinitions();
$linkTeams = isModuleEnabled('blog') && currentUserHasCapability('blog_taxonomies_manage');

adminHeader('Uživatelé a role');
?>

<?php if (isset($_SESSION['account_save_notice'])): ?>
  <p class="success" role="status"><?= h($_SESSION['account_save_notice']) ?></p>
  <?php unset($_SESSION['account_save_notice']); ?>
<?php endif; ?>
<?php if (($_GET['edit_error'] ?? '') === 'invalid'): ?>
  <p class="error" role="alert">Účet není dostupný nebo jej nelze upravit. Vyberte účet z přehledu.</p>
<?php endif; ?>

<?php if ($deleteSuccessMessage !== ''): ?>
  <p class="success" role="status"><?= h($deleteSuccessMessage) ?></p>
<?php endif; ?>

<?php if ($deleteErrorMessage !== ''): ?>
  <p id="user-delete-error" class="error" role="alert" aria-atomic="true"><?= h($deleteErrorMessage) ?></p>
<?php endif; ?>

<?php if (!$publicRegistrationEnabled): ?>
  <p class="notice" role="status">Veřejná registrace je vypnutá. Nové účty může ručně přidávat jen hlavní administrátor.</p>
<?php endif; ?>

<?php if ($canCreateUsers): ?>
  <p><a href="<?= h(adminAccountFormUrl(null, $filters)) ?>" class="btn">+ Přidat uživatele</a></p>
<?php endif; ?>

<form method="get" action="users.php" class="admin-filter-form" role="search" aria-labelledby="accounts-search-title">
  <fieldset>
    <legend id="accounts-search-title">Hledat uživatele</legend>
    <label for="account-q">Jméno, přezdívka nebo e-mail</label>
    <input type="search" id="account-q" name="q" maxlength="255" value="<?= h($filters['q']) ?>">
    <label for="account-role">Role</label>
    <select id="account-role" name="filter_role">
      <option value="">Všechny role</option>
      <?php foreach (roleDefinitions() as $key => $definition): ?>
        <option value="<?= h($key) ?>"<?= $filters['filter_role'] === $key ? ' selected' : '' ?>><?= h($definition['label']) ?></option>
      <?php endforeach; ?>
    </select>
    <label for="account-status">Stav účtu</label>
    <select id="account-status" name="filter_status">
      <option value="">Všechny stavy</option>
      <option value="active"<?= $filters['filter_status'] === 'active' ? ' selected' : '' ?>>Aktivní</option>
      <option value="pending"<?= $filters['filter_status'] === 'pending' ? ' selected' : '' ?>>Nepotvrzený</option>
    </select>
    <button type="submit" class="btn">Vyhledat</button>
    <a href="users.php">Zrušit filtry</a>
  </fieldset>
</form>

<?php if ($accounts === []): ?>
  <p role="status">Žádný účet neodpovídá zadaným filtrům. Změňte výběr nebo zrušte filtry.</p>
<?php else: ?>
<p>Počet účtů: <?= $pagination['total'] ?>. Stránka <?= $pagination['page'] ?> z <?= $pagination['totalPages'] ?>.</p>
<div class="table-responsive" role="region" tabindex="0" aria-labelledby="users-table-caption">
<table>
  <caption id="users-table-caption">Přehled uživatelů</caption>
  <thead>
    <tr>
      <th scope="col">E-mail</th>
      <th scope="col">Jméno / Přezdívka</th>
      <th scope="col">Role</th>
      <th scope="col">Blogy</th>
      <th scope="col">Stav</th>
      <th scope="col">Přidán</th>
      <th scope="col">Akce</th>
    </tr>
  </thead>
  <tbody>
  <?php foreach ($accounts as $account): ?>
    <?php
    $accountId = (int)$account['id'];
      $displayName = $account['nickname'] !== '' ? $account['nickname'] : trim($account['first_name'] . ' ' . $account['last_name']);
      $assignedBlogs = $blogMembershipsByUser[$accountId] ?? [];
      $deleteConfirmField = 'confirm_user_delete_' . $accountId;
      $deleteConfirmId = 'confirm-user-delete-' . $accountId;
      $deleteReviewId = 'user-delete-review-' . $accountId;
      $deleteFieldErrorId = 'confirm-user-delete-' . $accountId . '-error';
      $deleteHasError = $deleteError === 'confirm_required' && $deleteErrorUserId === $accountId;
      $deleteErrorFields = $deleteHasError ? [$deleteConfirmField] : [];
      ?>
    <tr>
      <th scope="row"><?= h($account['email']) ?></th>
      <td>
        <?= $displayName !== '' ? h($displayName) : '<em>–</em>' ?>
        <?php if ($account['role'] !== 'public' && (int)($account['author_public_enabled'] ?? 0) === 1 && (string)($account['author_slug'] ?? '') !== ''): ?>
          <div>
            <small class="inline-badge inline-badge--info inline-badge--standalone">
              Veřejný autor
            </small>
          </div>
        <?php endif; ?>
      </td>
      <td>
        <?php if ($account['is_superadmin']): ?>
          <strong>Hlavní admin</strong>
        <?php else: ?>
          <?= h(userRoleLabel((string)$account['role'])) ?>
        <?php endif; ?>
      </td>
      <td>
        <?php if ($assignedBlogs === []): ?>
          <?php if ((string)$account['role'] === 'public'): ?>
            <small class="field-help">Veřejný účet</small>
          <?php else: ?>
            <small class="field-help">Bez přiřazení k blogům</small>
          <?php endif; ?>
        <?php else: ?>
          <ul class="table-list-compact">
            <?php foreach ($assignedBlogs as $assignedBlog): ?>
              <li>
                <?php if ($linkTeams): ?>
                  <a href="blog_members.php?blog_id=<?= (int)$assignedBlog['blog_id'] ?>"><span class="sr-only">Tým blogu </span><?= h((string)$assignedBlog['blog_name']) ?></a>
                <?php else: ?>
                  <?= h((string)$assignedBlog['blog_name']) ?>
                <?php endif; ?>
                <small class="field-help">(<?= h($blogRoleLabels[(string)$assignedBlog['member_role']] ?? 'Autor blogu') ?>)</small>
              </li>
            <?php endforeach; ?>
          </ul>
        <?php endif; ?>
      </td>
      <td><?= (int)$account['is_confirmed'] ? 'Aktivní' : '<em>Nepotvrzený</em>' ?></td>
      <td><?= h($account['created_at']) ?></td>
      <td class="actions">
        <?php if ($accountId === currentUserId()): ?>
          <a href="profile.php" class="btn">Můj profil</a>
        <?php elseif (!(int)$account['is_superadmin']): ?>
          <a href="<?= h(adminAccountFormUrl($accountId, $filters)) ?>" class="btn">Upravit<span class="sr-only"> účet <?= h($account['email']) ?></span></a>
          <form action="user_delete.php" method="post" class="admin-inline-form" novalidate<?= $deleteHasError ? ' aria-describedby="user-delete-error"' : '' ?>>
            <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
            <input type="hidden" name="id" value="<?= $accountId ?>">
            <input type="hidden" name="delete_review_<?= $accountId ?>" value="<?= h(adminAccountReview($account, $membershipRoles[$accountId] ?? [])) ?>">
            <?php foreach (array_filter($filters, static fn ($value) => $value !== null && $value !== '') as $name => $value): ?>
              <input type="hidden" name="<?= h($name) ?>" value="<?= h((string)$value) ?>">
            <?php endforeach; ?>
            <fieldset class="admin-inline-fieldset">
              <legend class="sr-only">Smazání uživatele <?= h((string)$account['email']) ?></legend>
              <p id="<?= h($deleteReviewId) ?>" class="field-help field-help--flush">
                Smazání odebere účet a osobní administrační zkratky. Zruší členství v blozích, redakční zámky a přiřazení odpovědí formulářů. Obsah, objednávky a historie rezervací zůstanou zachovány.
              </p>
              <label for="<?= h($deleteConfirmId) ?>" class="admin-checkbox-label">
                <input
                  type="checkbox"
                  id="<?= h($deleteConfirmId) ?>"
                  name="<?= h($deleteConfirmField) ?>"
                  value="1"
                  required
                  aria-required="true"<?= adminFieldAttributes($deleteConfirmField, $deleteErrorFields, [], [$deleteReviewId], $deleteFieldErrorId) ?>>
                Potvrzuji smazání účtu<span class="sr-only"> <?= h($account['email']) ?></span>.
              </label>
              <?php adminRenderFieldError($deleteConfirmField, $deleteErrorFields, [], 'Před smazáním účtu potvrďte, že jste zkontrolovali e-mail, roli a dopad na přístup uživatele.', $deleteFieldErrorId); ?>
              <button type="submit" class="btn btn-danger"
                      data-confirm="Smazat uživatele <?= h((string)$account['email']) ?>? Účet ztratí přístup do CMS.">
                Smazat<span class="sr-only"> účet <?= h($account['email']) ?></span>
              </button>
            </fieldset>
          </form>
        <?php else: ?>
          Chráněný účet
        <?php endif; ?>
      </td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
</div>
<?= renderPager($pagination['page'], $pagination['totalPages'], $pagerBase . (str_contains($pagerBase, '?') ? '&' : '?'), 'Stránkování uživatelů') ?>
<?php endif; ?>

<?php adminFooter(); ?>
