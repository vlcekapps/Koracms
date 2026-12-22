<?php
require_once __DIR__ . '/layout.php';
requireLogin(BASE_URL . '/admin/login.php');
requireReadOnlyHttpMethod();

$entityType = is_string($_GET['type'] ?? null) ? trim($_GET['type']) : '';
$entityId = inputInt('get', 'id');
$revisionId = inputInt('get', 'revize');
$config = revisionEntityDefinitions()[$entityType] ?? null;

if ($entityId === null || $config === null) {
    header('Location: ' . BASE_URL . '/admin/index.php');
    exit;
}
requireCapability($config['capability']);
if ($config['module'] !== '') {
    requireModuleEnabled($config['module']);
}
$pdo = db_connect();
$accessFields = match ($entityType) {
    'article' => ', blog_id, author_id',
    'page' => ', blog_id',
    'news' => ', author_id',
    default => '',
};
$entityStmt = $pdo->prepare("SELECT {$config['title_col']} AS entity_title, deleted_at{$accessFields} FROM {$config['table']} WHERE id = ?");
$entityStmt->execute([$entityId]);
$entity = $entityStmt->fetch();
if (!$entity) {
    header('Location: ' . BASE_URL . '/admin/index.php');
    exit;
}
if (!canReadEntityRevisions($entityType, $entity)) {
    adminForbidden('Přístup odepřen. Pro historii tohoto obsahu nemáte potřebné oprávnění.');
}

$historyUrl = appendUrlQuery(BASE_URL . '/admin/revisions.php', ['type' => $entityType, 'id' => $entityId]);
$detail = isset($_GET['revize']);
$title = (string)$entity['entity_title'];
$heading = ($detail ? 'Porovnání změny' : 'Historie revizí') . ' – ' . mb_strimwidth($title, 0, 60, '…');
try {
    if ($detail) {
        $revision = $revisionId === null ? null : (loadRevisions($pdo, $entityType, $entityId, 1, revisionId: $revisionId)[0] ?? null);
        if ($revision === null) {
            http_response_code(404);
            adminHeader('Změna není dostupná');
            echo '<p>Tato změna nebyla v historii záznamu nalezena.</p><a href="' . h($historyUrl) . '">Zpět na historii revizí</a>';
            adminFooter();
            exit;
        }
    } else {
        $paging = paginate($pdo, 'SELECT COUNT(*) FROM cms_revisions r WHERE ' . revisionScopeSql(), [$entityType, $entityId], 20);
        $rows = loadRevisions($pdo, $entityType, $entityId, $paging['perPage'], $paging['offset'], preview: true);
        if ($paging['totalPages'] > 1) {
            $heading .= ' (strana ' . $paging['page'] . ' z ' . $paging['totalPages'] . ')';
        }
    }
} catch (PDOException $e) {
    revisionLogError('load', $entityType, $entityId, $e);
    http_response_code(503);
    adminHeader('Historii revizí nelze načíst');
    echo '<p class="error" role="alert">Načtení se nezdařilo. Zkuste to prosím znovu později.</p>';
    echo '<a href="' . h($historyUrl) . '">Zkusit načíst historii znovu</a>';
    adminFooter();
    exit;
}

adminHeader($heading);
?>
<div class="admin-stack-sm">
  <?php if ($detail): ?>
    <a href="<?= h(appendUrlQuery($historyUrl, ['strana' => inputInt('get', 'strana') ?? 1]) . '#revize-' . $revisionId) ?>">Zpět na přehled změn</a>
  <?php endif; ?>
  <?php if (empty($entity['deleted_at'])): ?>
    <a href="<?= h($config['back']) ?>?id=<?= $entityId ?>" class="btn">Zpět na editaci</a>
  <?php else: ?>
    <p>Původní záznam je v Koši.</p>
  <?php endif; ?>
</div>
<p class="revision-context"><strong><?= h($config['label']) ?>:</strong> <?= h($title) ?></p>

<?php if (isset($revision)): ?>
  <?php $comparison = revisionComparisonHtml($revision['old_value'], $revision['new_value']); ?>
  <h2><?= h(revisionFieldLabel($entityType, $revision['field_name'])) ?>, změna č. <?= $revision['id'] ?></h2>
  <p><time datetime="<?= h(str_replace(' ', 'T', $revision['created_at'])) ?>"><?= h(formatCzechDate($revision['created_at'])) ?></time>,
    <?= h($revision['user_name']) ?></p>
  <?php if ($revision['old_value'] !== $revision['new_value']): ?>
    <p>Zvýrazněný úsek sahá od prvního do posledního rozdílu. Může obsahovat i nezměněný text.</p>
    <ul>
      <?php if ($comparison['hasDeletion']): ?>
        <li><a href="#revision-before">Přejít na rozdíl v původní hodnotě</a></li>
      <?php endif; ?>
      <?php if ($comparison['hasInsertion']): ?>
        <li><a href="#revision-after">Přejít na rozdíl v nové hodnotě</a></li>
      <?php endif; ?>
    </ul>
  <?php else: ?>
    <p>Obě uložené hodnoty jsou stejné.</p>
  <?php endif; ?>
  <?php foreach (['before' => 'Původní hodnota', 'after' => 'Nová hodnota'] as $side => $label): ?>
    <section aria-labelledby="revision-<?= $side ?>-heading">
      <h3 id="revision-<?= $side ?>-heading"><?= $label ?></h3>
      <div class="revision-diff"><?= $comparison[$side] !== '' ? $comparison[$side] : '<em>Bez hodnoty</em>' ?></div>
    </section>
  <?php endforeach; ?>
<?php elseif (isset($paging, $rows)): ?>
  <?php if (!$rows): ?>
    <p>Pro tuto položku zatím nebyly zaznamenány žádné revize.</p>
  <?php else: ?>
    <p>Celkem změn polí: <?= $paging['total'] ?>. Jedno uložení může změnit více polí. Nejnovější změny jsou první.</p>
    <ol class="revision-list" start="<?= $paging['offset'] + 1 ?>">
    <?php foreach ($rows as $rev): ?>
      <?php
        $field = revisionFieldLabel($entityType, $rev['field_name']);
        $long = $rev['old_length'] > REVISION_PREVIEW_LENGTH || $rev['new_length'] > REVISION_PREVIEW_LENGTH;
        $url = appendUrlQuery($historyUrl, ['revize' => $rev['id'], 'strana' => $paging['page']]);
        ?>
      <li>
        <h2 id="revize-<?= $rev['id'] ?>" tabindex="-1"><?= h($field) ?>, změna č. <?= $rev['id'] ?></h2>
        <p><time datetime="<?= h(str_replace(' ', 'T', $rev['created_at'])) ?>"><?= h(formatCzechDate($rev['created_at'])) ?></time>,
          <?= h($rev['user_name']) ?></p>
        <?php if ($long): ?>
          <p>Počet znaků před změnou: <?= $rev['old_length'] ?>, po změně: <?= $rev['new_length'] ?>.</p>
        <?php else: ?>
          <dl class="admin-summary-list">
            <dt>Původní hodnota</dt>
            <dd class="revision-diff"><?= $rev['old_value'] !== '' ? h($rev['old_value']) : '<em>Bez hodnoty</em>' ?></dd>
            <dt>Nová hodnota</dt>
            <dd class="revision-diff"><?= $rev['new_value'] !== '' ? h($rev['new_value']) : '<em>Bez hodnoty</em>' ?></dd>
          </dl>
        <?php endif; ?>
        <a href="<?= h($url) ?>">Porovnat celé hodnoty<span class="sr-only">: <?= h($field) ?>, změna č. <?= $rev['id'] ?></span></a>
      </li>
    <?php endforeach; ?>
    </ol>
    <?= renderPager($paging['page'], $paging['totalPages'], $historyUrl . '&', 'Stránkování historie revizí', 'Novější změny', 'Starší změny') ?>
  <?php endif; ?>
<?php endif; ?>
<?php adminFooter(); ?>
