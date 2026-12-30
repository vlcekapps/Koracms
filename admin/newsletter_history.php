<?php
require_once __DIR__ . '/layout.php';
requireCapability('newsletter_manage', 'Přístup odepřen. Pro správu historie newsletteru nemáte potřebné oprávnění.');

$pdo = db_connect();
$historyId = inputInt('get', 'id');
$redirect = internalRedirectTarget(is_string($_GET['redirect'] ?? null) ? $_GET['redirect'] : '', BASE_URL . '/admin/newsletter.php');

if ($historyId === null) {
    header('Location: ' . $redirect);
    exit;
}

$stmt = $pdo->prepare(
    "SELECT id, subject, body, recipient_count, sent_at, created_at
     FROM cms_newsletters
     WHERE id = ?"
);
$stmt->execute([$historyId]);
$newsletter = $stmt->fetch();

if (!$newsletter) {
    header('Location: ' . $redirect);
    exit;
}

$delivery = $_SESSION['newsletter_delivery'] ?? null;
if (($delivery['id'] ?? null) === $historyId) {
    unset($_SESSION['newsletter_delivery']);
} else {
    $delivery = null;
}
adminHeader('Detail rozesílky');
?>

<?php if ($delivery !== null): ?>
  <?php if ($delivery['failed'] || $delivery['skipped']): ?>
    <p class="error" role="alert">
      <?= $delivery['sent'] ? 'Rozesílka proběhla jen částečně.' : 'Nepodařilo se odeslat žádnou zprávu.' ?>
      Předáno k odeslání: <?= $delivery['sent'] ?>. Chyby: <?= $delivery['failed'] ?>.
      Přeskočeno po změně odběru: <?= $delivery['skipped'] ?>.
      <?php if ($delivery['sent']): ?>Neopakujte celou rozesílku, část příjemců by zprávu mohla dostat dvakrát.<?php endif; ?>
    </p>
  <?php else: ?>
    <p class="success" role="status">Rozesílka dokončena. Předáno k odeslání: <?= $delivery['sent'] ?>.</p>
  <?php endif; ?>
<?php endif; ?>

<p><a href="<?= h($redirect) ?>">&larr; Zpět na přehled newsletteru</a></p>

<div class="table-responsive" role="region" tabindex="0" aria-labelledby="newsletter-history-table-caption">
<table>
  <caption id="newsletter-history-table-caption" class="sr-only">Detail newsletteru</caption>
  <tbody>
    <tr>
      <th scope="row">Předmět</th>
      <td><?= h((string)$newsletter['subject']) ?></td>
    </tr>
    <tr>
      <th scope="row">Dokončeno</th>
      <td>
        <?php if (!empty($newsletter['sent_at'])): ?>
          <time datetime="<?= h(str_replace(' ', 'T', (string)$newsletter['sent_at'])) ?>">
            <?= formatCzechDate((string)$newsletter['sent_at']) ?>
          </time>
        <?php else: ?>
          <em>Bez záznamu o dokončení</em>
        <?php endif; ?>
      </td>
    </tr>
    <tr>
      <th scope="row">Příjemců (předáno k odeslání)</th>
      <td><?= (int)$newsletter['recipient_count'] ?></td>
    </tr>
    <tr>
      <th scope="row">Vytvořeno</th>
      <td>
        <time datetime="<?= h(str_replace(' ', 'T', (string)$newsletter['created_at'])) ?>">
          <?= formatCzechDate((string)$newsletter['created_at']) ?>
        </time>
      </td>
    </tr>
    <tr>
      <th scope="row">Obsah</th>
      <td class="table-cell--prewrap"><?= h((string)$newsletter['body']) ?></td>
    </tr>
  </tbody>
</table>
</div>

<?php adminFooter(); ?>
