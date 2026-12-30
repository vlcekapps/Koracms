<?php
require_once __DIR__ . '/layout.php';
requireCapability('content_manage_shared', 'Přístup odepřen. Pro správu statických stránek nemáte potřebné oprávnění.');

$pdo = db_connect();
$q = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
$blogEnabled = isModuleEnabled('blog');
$stateSql = pagePublicationStateSql($blogEnabled);
$statusFilter = in_array($_GET['status'] ?? '', ['all', 'draft', 'pending', 'published', 'hidden', 'scheduled', 'expired', 'disabled'], true)
    ? (string)$_GET['status']
    : 'all';

$where = ['p.deleted_at IS NULL'];
$params = [];

if ($q !== '') {
    $where[] = "(p.title LIKE ? ESCAPE '!' OR p.slug LIKE ? ESCAPE '!' OR p.content LIKE ? ESCAPE '!')";
    $params = array_fill(0, 3, siteSearchLikePattern($q));
}

if ($statusFilter !== 'all') {
    $where[] = "({$stateSql}) = ?";
    $params[] = $statusFilter;
}

$whereSql = 'WHERE ' . implode(' AND ', $where);

$stmt = $pdo->prepare(
    "SELECT p.id, p.title, p.slug, p.blog_id, p.blog_nav_order, p.is_published, p.show_in_nav, p.nav_order,
            COALESCE(p.status,'published') AS status, p.created_at, p.publish_at, p.unpublish_at,
            {$stateSql} AS publication_state,
            b.name AS blog_name, b.slug AS blog_slug
     FROM cms_pages p
     LEFT JOIN cms_blogs b ON b.id = p.blog_id
     {$whereSql}
     ORDER BY p.title, p.id"
);
$stmt->execute($params);
$pages = $stmt->fetchAll();

// A search or publication filter must not renumber the entries in Navigace webu.
$navigationKeys = [];
foreach (array_keys(navModuleDefaults()) as $moduleKey) {
    if ($moduleKey === 'blog') {
        foreach (getAllBlogs() as $blogEntry) {
            $navigationKeys[] = 'blog:' . (int)$blogEntry['id'];
        }
    } else {
        $navigationKeys[] = 'module:' . $moduleKey;
    }
}
foreach ($pdo->query('SELECT id FROM cms_pages WHERE blog_id IS NULL AND deleted_at IS NULL ORDER BY nav_order, title, id') as $row) {
    $navigationKeys[] = 'page:' . (int)$row['id'];
}
foreach ($pdo->query('SELECT id FROM cms_forms ORDER BY title, id') as $row) {
    $navigationKeys[] = 'form:' . (int)$row['id'];
}
foreach (loadNavigationLinks($pdo) as $row) {
    $navigationKeys[] = 'link:' . (int)$row['id'];
}
$pageNavigationPositions = [];
foreach (siteNavigationOrder($navigationKeys, getSetting('nav_order_unified', ''), navModuleOrder()) as $index => $key) {
    if (str_starts_with($key, 'page:')) {
        $pageNavigationPositions[(int)substr($key, 5)] = $index + 1;
    }
}

usort($pages, static function (array $left, array $right) use ($pageNavigationPositions): int {
    $leftBlogId = !empty($left['blog_id']) ? (int)$left['blog_id'] : null;
    $rightBlogId = !empty($right['blog_id']) ? (int)$right['blog_id'] : null;

    if ($leftBlogId === null && $rightBlogId !== null) {
        return -1;
    }
    if ($leftBlogId !== null && $rightBlogId === null) {
        return 1;
    }

    if ($leftBlogId === null && $rightBlogId === null) {
        $leftPosition = $pageNavigationPositions[(int)$left['id']] ?? PHP_INT_MAX;
        $rightPosition = $pageNavigationPositions[(int)$right['id']] ?? PHP_INT_MAX;
        if ($leftPosition !== $rightPosition) {
            return $leftPosition <=> $rightPosition;
        }
    } else {
        $blogNameComparison = strcasecmp((string)($left['blog_name'] ?? ''), (string)($right['blog_name'] ?? ''));
        if ($blogNameComparison !== 0) {
            return $blogNameComparison;
        }
        $leftBlogOrder = (int)($left['blog_nav_order'] ?? 0);
        $rightBlogOrder = (int)($right['blog_nav_order'] ?? 0);
        if ($leftBlogOrder !== $rightBlogOrder) {
            return $leftBlogOrder <=> $rightBlogOrder;
        }
    }

    $titleComparison = strcasecmp((string)$left['title'], (string)$right['title']);
    if ($titleComparison !== 0) {
        return $titleComparison;
    }

    return ((int)$left['id']) <=> ((int)$right['id']);
});

$currentRedirect = BASE_URL . '/admin/pages.php';
$queryArgs = array_filter([
    'q' => $q,
    'status' => $statusFilter !== 'all' ? $statusFilter : null,
], static fn ($value): bool => $value !== null && $value !== '');
if ($queryArgs !== []) {
    $currentRedirect .= '?' . http_build_query($queryArgs);
}

adminHeader('Statické stránky');
?>

<p class="button-row button-row--start">
  <a href="<?= BASE_URL ?>/admin/page_form.php" class="btn">+ Nová stránka</a>
  <a href="<?= BASE_URL ?>/admin/menu.php" class="btn">Navigace webu</a>
</p>

<p class="field-help field-help--flush">Globální statické stránky se řadí v <a href="<?= BASE_URL ?>/admin/menu.php">Navigaci webu</a>. Blogové stránky mají vlastní pořadí jen uvnitř konkrétního blogu.</p>

<form method="get">
  <fieldset class="admin-filter-fieldset button-row button-row--baseline admin-stack-sm">
    <legend class="sr-only">Filtrování statických stránek</legend>
  <div>
    <label for="q">Hledat</label>
    <input type="search" id="q" name="q" value="<?= h($q) ?>" placeholder="Název, slug nebo obsah stránky" class="admin-search-input">
  </div>
  <div>
    <label for="status">Stav</label>
    <select id="status" name="status" class="admin-input-auto">
      <option value="all"<?= $statusFilter === 'all' ? ' selected' : '' ?>>Vše</option>
      <option value="published"<?= $statusFilter === 'published' ? ' selected' : '' ?>>Publikováno</option>
      <option value="scheduled"<?= $statusFilter === 'scheduled' ? ' selected' : '' ?>>Naplánováno</option>
      <option value="expired"<?= $statusFilter === 'expired' ? ' selected' : '' ?>>Publikace skončila</option>
      <?php if (!$blogEnabled): ?>
        <option value="disabled"<?= $statusFilter === 'disabled' ? ' selected' : '' ?>>Blog je vypnutý</option>
      <?php endif; ?>
      <option value="draft"<?= $statusFilter === 'draft' ? ' selected' : '' ?>>Koncepty</option>
      <option value="pending"<?= $statusFilter === 'pending' ? ' selected' : '' ?>>Čekající</option>
      <option value="hidden"<?= $statusFilter === 'hidden' ? ' selected' : '' ?>>Skryté</option>
    </select>
  </div>
  <button type="submit" class="btn">Použít filtr</button>
  <?php if ($q !== '' || $statusFilter !== 'all'): ?>
    <a href="<?= BASE_URL ?>/admin/pages.php" class="btn">Zrušit filtr</a>
  <?php endif; ?>
  </fieldset>
</form>

<?php if ($pages === []): ?>
  <p>
    <?php if ($q !== '' || $statusFilter !== 'all'): ?>
      Pro zvolený filtr tu teď nejsou žádné statické stránky.
    <?php else: ?>
      Zatím tu nejsou žádné statické stránky. <a href="<?= BASE_URL ?>/admin/page_form.php">Přidat první stránku</a>.
    <?php endif; ?>
  </p>
<?php else: ?>
  <?= bulkActions('pages', $currentRedirect, 'Hromadné akce se stránkami', 'stránka') ?>
  <div class="table-responsive" role="region" tabindex="0" aria-labelledby="pages-table-caption">
  <table>
    <caption id="pages-table-caption">Přehled statických stránek</caption>
    <thead>
      <tr>
        <th scope="col"><label for="check-all" class="sr-only">Vybrat vše</label><input type="checkbox" id="check-all"></th>
        <th scope="col">Název</th>
        <th scope="col">Umístění</th>
        <th scope="col">Stav</th>
        <th scope="col">V navigaci</th>
        <th scope="col">Pořadí</th>
        <th scope="col">Akce</th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($pages as $page): ?>
        <?php
        $pageId = (int)$page['id'];
          $isBlogPageRow = !empty($page['blog_id']);
          $state = (string)$page['publication_state'];
          $publicPath = $state === 'published' ? pagePublicPath($page) : '';
          $context = (string)$page['title'] . ($isBlogPageRow ? ', blog ' . (string)$page['blog_name'] : ', globální stránka');
          ?>
        <tr>
          <td><label for="page-select-<?= $pageId ?>" class="sr-only">Vybrat <?= h($context) ?></label><input type="checkbox" id="page-select-<?= $pageId ?>" name="ids[]" value="<?= $pageId ?>" form="bulk-form"></td>
          <td>
            <strong><?= h((string)$page['title']) ?></strong>
            <br><small><?= h((string)$page['slug']) ?></small>
            <?php if (!empty($page['created_at'])): ?>
              <br><small class="table-meta">Vytvořeno <?= h((string)$page['created_at']) ?></small>
            <?php endif; ?>
          </td>
          <td>
            <?php if ($isBlogPageRow): ?>
              <strong>Blogová stránka</strong>
              <br><small><a href="<?= BASE_URL ?>/admin/blog_pages.php?blog_id=<?= (int)$page['blog_id'] ?>"><?= h((string)$page['blog_name']) ?></a></small>
            <?php else: ?>
              <strong>Globální stránka</strong>
              <br><small>Spravuje se v hlavní navigaci webu</small>
            <?php endif; ?>
          </td>
          <td>
            <strong<?= $state === 'pending' ? ' class="status-badge status-badge--pending"' : '' ?>><?= h(pagePublicationLabel($state)) ?></strong>
            <?php if ($state === 'scheduled' || $state === 'expired'): ?>
              <br><small><?= h((string)$page[$state === 'scheduled' ? 'publish_at' : 'unpublish_at']) ?></small>
            <?php endif; ?>
          </td>
          <td><?= !$isBlogPageRow && (int)$page['show_in_nav'] === 1 ? 'Ano' : '–' ?></td>
          <td>
            <?php if ($isBlogPageRow): ?>
              <?= (int)($page['blog_nav_order'] ?? 0) ?>
            <?php else: ?>
              <?= (int)$page['show_in_nav'] === 1 ? (int)($pageNavigationPositions[$pageId] ?? 0) : '–' ?>
            <?php endif; ?>
          </td>
          <td class="actions">
            <a href="<?= BASE_URL ?>/admin/page_form.php?id=<?= $pageId ?>&amp;redirect=<?= rawurlencode($currentRedirect) ?>" class="btn">Upravit<span class="sr-only">: <?= h($context) ?></span></a>
            <?php if ($isBlogPageRow): ?>
              <a href="<?= BASE_URL ?>/admin/blog_pages.php?blog_id=<?= (int)$page['blog_id'] ?>" class="btn">Pořadí blogu<span class="sr-only"> <?= h((string)$page['blog_name']) ?></span></a>
            <?php endif; ?>
            <?php if ($page['status'] === 'pending' && currentUserHasCapability('content_approve_shared')): ?>
              <form action="<?= BASE_URL ?>/admin/approve.php" method="post">
                <fieldset class="admin-inline-fieldset">
                <legend class="sr-only">Schválení stránky</legend>
                <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
                <input type="hidden" name="module" value="pages">
                <input type="hidden" name="id" value="<?= $pageId ?>">
                <input type="hidden" name="redirect" value="<?= h($currentRedirect) ?>">
                <button type="submit" class="btn btn-success">Schválit<span class="sr-only">: <?= h($context) ?></span></button>
                </fieldset>
              </form>
            <?php endif; ?>
            <?php if ($publicPath !== ''): ?>
              <a href="<?= h($publicPath) ?>" target="_blank" rel="noopener noreferrer">Zobrazit na webu<span class="sr-only">: <?= h($context) ?></span><?= newWindowLinkSrOnlySuffix() ?></a>
            <?php endif; ?>
            <?php if ($blogEnabled && canCurrentUserWriteToBlog((int)($page['blog_id'] ?? getDefaultBlog()['id'] ?? 0))): ?>
            <form method="post" action="<?= BASE_URL ?>/admin/convert_content.php" class="admin-inline-form">
              <fieldset class="admin-inline-fieldset">
                <legend class="sr-only">Kontrola převodu stránky <?= h((string)$page['title']) ?> na článek</legend>
                <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
                <input type="hidden" name="direction" value="page_to_article">
                <input type="hidden" name="id" value="<?= $pageId ?>">
                <input type="hidden" name="stage" value="review">
                <input type="hidden" name="redirect" value="<?= h($currentRedirect) ?>">
                <button type="submit" class="btn"><span aria-hidden="true">→</span> Převést na článek<span class="sr-only">: <?= h($context) ?></span></button>
              </fieldset>
            </form>
            <?php endif; ?>
            <form action="<?= BASE_URL ?>/admin/page_clone.php" method="post">
              <fieldset class="admin-inline-fieldset">
              <legend class="sr-only">Kopie stránky</legend>
              <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
              <input type="hidden" name="id" value="<?= $pageId ?>">
              <input type="hidden" name="redirect" value="<?= h($currentRedirect) ?>">
              <button type="submit" class="btn" data-confirm="Vytvořit kopii stránky?">Duplikovat<span class="sr-only">: <?= h($context) ?></span></button>
              </fieldset>
            </form>
            <?php adminRenderTrashForm('page', $pageId, (string)$page['title'], $currentRedirect); ?>
          </td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
  </div>
  <?= bulkCheckboxJs() ?>
<?php endif; ?>

<?php adminFooter(); ?>
