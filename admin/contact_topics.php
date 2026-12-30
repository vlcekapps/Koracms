<?php
require_once __DIR__ . '/layout.php';
requireCapability('messages_manage', 'Přístup odepřen. Pro správu témat kontaktu nemáte potřebné oprávnění.');
requireModuleEnabled('contact');

$pdo = db_connect();
$success = '';
$topicReview = '';
$conflict = false;
$isPost = $_SERVER['REQUEST_METHOD'] === 'POST';
$error = '';
$fieldErrors = [];
$editId = inputInt('get', 'edit');
$formState = [
    'name' => '',
    'slug' => '',
    'description' => '',
    'recipient_email' => '',
    'is_active' => '1',
    'sort_order' => '0',
];
$contactTopicRecipientEmailErrorMessage = 'Zadejte úplný cílový e-mail ve tvaru jmeno@example.cz, nebo pole nechte prázdné.';

if ($isPost) {
    verifyCsrf();
    $action = $_POST['action'] ?? 'save';
    $topicReview = is_string($_POST['topic_review'] ?? null) ? $_POST['topic_review'] : '';
    $updateId = inputInt('post', 'update_id');

    if ($action === 'delete') {
        $deleteId = inputInt('post', 'id');
        if ($deleteId !== null) {
            $confirmFieldName = 'confirm_contact_topic_delete_' . $deleteId;
            $deleteConfirmed = ($_POST[$confirmFieldName] ?? null) === '1';
            if (!$deleteConfirmed) {
                header('Location: ' . BASE_URL . '/admin/contact_topics.php?error=delete_confirm_required&delete_error_id=' . $deleteId);
                exit;
            }

            try {
                $pdo->beginTransaction();
                if (!messageTopicMatchesReview($pdo, true, $deleteId, $topicReview)) {
                    $pdo->rollBack();
                    $_SESSION['admin_content_error'] = 'Téma se mezitím změnilo nebo bylo smazáno. Zkontrolujte aktuální seznam. Nic jsme nesmazali.';
                    header('Location: ' . BASE_URL . '/admin/contact_topics.php');
                    exit;
                }
                $delete = $pdo->prepare("DELETE FROM cms_contact_topics WHERE id = ?");
                $delete->execute([$deleteId]);
                if ($delete->rowCount() !== 1) {
                    $pdo->rollBack();
                    $_SESSION['admin_content_error'] = 'Téma už není dostupné. Zkontrolujte aktuální seznam.';
                    header('Location: ' . BASE_URL . '/admin/contact_topics.php');
                    exit;
                }
                $pdo->prepare("UPDATE cms_contact SET topic_id = NULL, inbox_revision = inbox_revision + 1 WHERE topic_id = ?")
                    ->execute([$deleteId]);
                $pdo->commit();
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                koraLog('warning', 'contact topic delete failed', ['id' => $deleteId, 'code' => $e->getCode()]);
                $_SESSION['admin_content_error'] = 'Smazání tématu se nepodařilo potvrdit. Zkontrolujte aktuální seznam.';
                header('Location: ' . BASE_URL . '/admin/contact_topics.php');
                exit;
            }
            logAction('contact_topic_delete', 'id=' . $deleteId);
            header('Location: ' . BASE_URL . '/admin/contact_topics.php?ok=delete');
            exit;
        }
        $error = 'Téma se nepodařilo najít.';
    } elseif (!in_array($action, ['save', 'update'], true)
        || ($action === 'update' && $updateId === null)
        || (isset($_POST['update_id']) && $updateId === null)
        || ($updateId === null && isset($_POST['topic_review']))) {
        $error = 'Téma se nepodařilo určit. Znovu otevřete editor z přehledu témat.';
        $conflict = true;
    } else {
        $formState = messageTopicFormValues($_POST, true, $fieldErrors);
        $editId = $updateId;

        if ($formState['name'] === '') {
            $fieldErrors['name'] = 'Doplňte krátký název tématu, například Fakturace.';
        }
        if ($formState['recipient_email'] !== '' && !filter_var($formState['recipient_email'], FILTER_VALIDATE_EMAIL)) {
            $fieldErrors['recipient_email'] = $contactTopicRecipientEmailErrorMessage;
        }

        $submittedSlug = contactTopicSlug($formState['slug'] !== '' ? $formState['slug'] : $formState['name']);
        if ($submittedSlug === '') {
            $fieldErrors['slug'] = 'Použijte alespoň jedno písmeno nebo číslo. Vhodný slug může vypadat třeba fakturace.';
        }
        if ($fieldErrors === []) {
            $uniqueSlug = uniqueContactTopicSlug($pdo, $submittedSlug, $updateId);
            $result = $formState['slug'] !== '' && $uniqueSlug !== $submittedSlug
                ? 'duplicate'
                : saveMessageTopic($pdo, true, $updateId, $topicReview, $formState, $uniqueSlug);
            if ($result === 'saved') {
                logAction($updateId === null ? 'contact_topic_add' : 'contact_topic_edit', ($updateId === null ? '' : 'id=' . $updateId . ';') . 'slug=' . $uniqueSlug);
                header('Location: ' . BASE_URL . '/admin/contact_topics.php?ok=save');
                exit;
            }
            if ($result === 'duplicate') {
                $fieldErrors['slug'] = 'Zadejte jiný unikátní slug, nebo pole nechte prázdné a CMS ho vytvoří z názvu.';
            } elseif ($result === 'conflict') {
                $conflict = true;
                $error = 'Téma se mezitím změnilo nebo už neexistuje. Nic jsme nepřepsali. Rozepsané hodnoty zůstaly ve formuláři. Před další úpravou otevřete aktuální téma z přehledu.';
            } else {
                $error = 'Téma se nepodařilo uložit. Zadané hodnoty zůstaly ve formuláři.';
            }
        }
        if ($fieldErrors !== []) {
            $error = 'Téma kontaktu nejde uložit. U zvýrazněných polí je konkrétní nápověda.';
        }
    }
}

$topics = contactTopics($pdo, false);

if ($editId !== null && $_SERVER['REQUEST_METHOD'] !== 'POST') {
    $topic = contactTopicById($pdo, $editId, false);
    if ($topic !== null) {
        $topicReview = messageTopicRevision($topic);
        $formState = [
            'name' => (string)($topic['name'] ?? ''),
            'slug' => (string)($topic['slug'] ?? ''),
            'description' => (string)($topic['description'] ?? ''),
            'recipient_email' => (string)($topic['recipient_email'] ?? ''),
            'is_active' => (string)(int)($topic['is_active'] ?? 1),
            'sort_order' => (string)(int)($topic['sort_order'] ?? 0),
        ];
    } else {
        $editId = null;
        $error = 'Téma už není dostupné. Vyberte jiné téma z přehledu.';
    }
}

$success = match (!$isPost && $error === '' ? ($_GET['ok'] ?? '') : '') {
    'save' => 'Téma kontaktu bylo uloženo.',
    'delete' => 'Téma kontaktu bylo smazáno.',
    default => $success,
};
$deleteConfirmError = !$isPost && ($_GET['error'] ?? '') === 'delete_confirm_required';
$deleteErrorId = inputInt('get', 'delete_error_id');
if ($deleteConfirmError) {
    $error = 'Téma kontaktu nejde smazat bez potvrzení kontroly dopadu. U pole Potvrzení smazání je konkrétní nápověda.';
}
$saveFormHasError = $error !== '' && !$deleteConfirmError;

adminHeader('Témata kontaktu');
?>

<?php if ($success !== ''): ?><p class="success" role="status"><?= h($success) ?></p><?php endif; ?>
<?php if ($error !== ''): ?><p id="contact-topic-form-error" class="error" role="alert" aria-atomic="true"><?= h($error) ?></p><?php endif; ?>

<p class="button-row button-row--start">
  <a href="contact.php">Zpět na kontaktní zprávy</a>
</p>

<form method="post" novalidate<?= $saveFormHasError ? ' aria-describedby="contact-topic-form-error"' : '' ?>>
  <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
  <?php if ($editId !== null): ?>
    <input type="hidden" name="action" value="update">
    <input type="hidden" name="update_id" value="<?= (int)$editId ?>">
    <input type="hidden" name="topic_review" value="<?= h($topicReview) ?>">
  <?php endif; ?>
  <fieldset>
    <legend><?= $editId !== null ? 'Upravit téma kontaktu' : 'Nové téma kontaktu' ?></legend>
    <p id="contact-topic-help" class="field-help field-help--flush">Aktivní témata se zobrazí ve veřejném kontaktním formuláři. Pokud má téma vlastní e-mail, oznámení půjde na něj.</p>

    <div class="form-grid">
      <div class="form-group">
        <label for="name">Název <span aria-hidden="true">*</span></label>
        <input type="text" id="name" name="name" required aria-required="true" maxlength="255"
               value="<?= h($formState['name']) ?>"<?= adminFieldAttributes('name', array_keys($fieldErrors), [], ['contact-topic-help']) ?>>
        <?php adminRenderFieldError('name', array_keys($fieldErrors), ['name' => ['name']], $fieldErrors['name'] ?? ''); ?>
      </div>

      <div class="form-group">
        <label for="slug">Slug</label>
        <input type="text" id="slug" name="slug" maxlength="150"
               value="<?= h($formState['slug']) ?>"<?= adminFieldAttributes('slug', array_keys($fieldErrors), [], ['contact-topic-slug-help']) ?>>
        <small id="contact-topic-slug-help" class="field-help">Volitelné. Pokud zůstane prázdný, vytvoří se automaticky z názvu.</small>
        <?php adminRenderFieldError('slug', array_keys($fieldErrors), ['slug' => ['slug']], $fieldErrors['slug'] ?? ''); ?>
      </div>

      <div class="form-group">
        <label for="recipient_email">Cílový e-mail</label>
        <input type="email" id="recipient_email" name="recipient_email" maxlength="255"
               value="<?= h($formState['recipient_email']) ?>"<?= adminFieldAttributes('recipient_email', array_keys($fieldErrors), [], ['contact-topic-recipient-email-help']) ?>>
        <small id="contact-topic-recipient-email-help" class="field-help">Volitelné. Pokud zůstane prázdný, použije se globální kontaktní e-mail.</small>
        <?php adminRenderFieldError('recipient_email', array_keys($fieldErrors), ['recipient_email' => ['recipient_email']], $fieldErrors['recipient_email'] ?? ''); ?>
      </div>

      <div class="form-group">
        <label for="sort_order">Pořadí</label>
        <input type="number" id="sort_order" name="sort_order" min="0" max="2147483647" value="<?= h($formState['sort_order']) ?>"
               <?= adminFieldAttributes('sort_order', array_keys($fieldErrors)) ?>>
        <?php adminRenderFieldError('sort_order', array_keys($fieldErrors), [], $fieldErrors['sort_order'] ?? ''); ?>
      </div>
    </div>

    <div class="form-group">
      <label for="description">Popis pro veřejný formulář</label>
      <textarea id="description" name="description" rows="4"<?= adminFieldAttributes('description', array_keys($fieldErrors), [], ['contact-topic-help']) ?>><?= h($formState['description']) ?></textarea>
      <?php adminRenderFieldError('description', array_keys($fieldErrors), [], $fieldErrors['description'] ?? ''); ?>
    </div>

    <label class="checkbox-label">
      <input type="checkbox" name="is_active" value="1"<?= $formState['is_active'] === '1' ? ' checked' : '' ?><?= adminFieldAttributes('is_active', array_keys($fieldErrors)) ?>>
      Aktivní téma zobrazit ve veřejném formuláři
    </label>
    <?php adminRenderFieldError('is_active', array_keys($fieldErrors), [], $fieldErrors['is_active'] ?? ''); ?>

    <div class="button-row button-row--start">
      <?php if ($conflict): ?>
        <a href="#topic-list">Přejít na aktuální přehled témat</a>
      <?php else: ?>
        <button type="submit" class="btn"><?= $editId !== null ? 'Uložit téma' : 'Přidat téma' ?></button>
      <?php endif; ?>
      <?php if ($editId !== null): ?><a href="contact_topics.php" class="btn">Zrušit úpravu</a><?php endif; ?>
    </div>
  </fieldset>
</form>

<h2 id="topic-list" tabindex="-1">Existující témata</h2>
<?php if ($topics === []): ?>
  <p>Zatím tu nejsou žádná témata. Bez témat funguje veřejný kontaktní formulář stejně jako dříve.</p>
<?php else: ?>
  <div class="table-responsive" role="region" tabindex="0" aria-labelledby="contact-topics-table-caption">
  <table>
    <caption id="contact-topics-table-caption">Témata kontaktního formuláře</caption>
    <thead>
      <tr>
        <th scope="col">Název</th>
        <th scope="col">Slug</th>
        <th scope="col">Cílový e-mail</th>
        <th scope="col">Stav</th>
        <th scope="col">Pořadí</th>
        <th scope="col">Akce</th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($topics as $topic): ?>
        <?php
          $topicId = (int)$topic['id'];
          $deleteConfirmField = 'confirm_contact_topic_delete_' . $topicId;
          $deleteConfirmId = 'confirm-contact-topic-delete-' . $topicId;
          $deleteReviewId = 'contact-topic-delete-review-' . $topicId;
          $deleteFieldErrorId = 'confirm-contact-topic-delete-' . $topicId . '-error';
          $deleteHasError = $deleteConfirmError && $deleteErrorId === $topicId;
          $deleteErrorFields = $deleteHasError ? [$deleteConfirmField] : [];
          ?>
        <tr>
          <td>
            <strong><?= h((string)$topic['name']) ?></strong>
            <?php if (trim((string)($topic['description'] ?? '')) !== ''): ?>
              <br><small class="table-meta"><?= h(mb_strimwidth(normalizePlainText((string)$topic['description']), 0, 120, '…', 'UTF-8')) ?></small>
            <?php endif; ?>
          </td>
          <td><code><?= h((string)$topic['slug']) ?></code></td>
          <td><?= trim((string)$topic['recipient_email']) !== '' ? h((string)$topic['recipient_email']) : 'Globální kontaktní e-mail' ?></td>
          <td><?= (int)$topic['is_active'] === 1 ? 'Aktivní' : 'Vypnuté' ?></td>
          <td><?= (int)$topic['sort_order'] ?></td>
          <td class="actions">
            <a href="contact_topics.php?edit=<?= $topicId ?>" class="btn">Upravit<span class="sr-only"> téma <?= h((string)$topic['name']) ?></span></a>
            <form method="post" action="<?= BASE_URL ?>/admin/contact_topics.php"
                  class="admin-inline-form"
                  novalidate<?= $deleteHasError ? ' aria-describedby="contact-topic-form-error"' : '' ?>
                  data-confirm="Smazat toto téma kontaktu? Existující zprávy si ponechají uložený název tématu.">
              <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
              <input type="hidden" name="action" value="delete">
              <input type="hidden" name="id" value="<?= $topicId ?>">
              <input type="hidden" name="topic_review" value="<?= h(messageTopicRevision($topic)) ?>">
              <fieldset class="admin-inline-fieldset">
                <legend class="sr-only">Smazání tématu kontaktu <?= h((string)$topic['name']) ?></legend>
                <p id="<?= h($deleteReviewId) ?>" class="field-help field-help--flush">
                  Smazání odebere téma z veřejného kontaktního formuláře a z existujících kontaktních zpráv odstraní vazbu na toto téma. Zprávy zůstanou zachované.
                </p>
                <label for="<?= h($deleteConfirmId) ?>" class="admin-checkbox-label">
                  <input
                    type="checkbox"
                    id="<?= h($deleteConfirmId) ?>"
                    name="<?= h($deleteConfirmField) ?>"
                    value="1"
                    required
                    aria-required="true"<?= adminFieldAttributes($deleteConfirmField, $deleteErrorFields, [], [$deleteReviewId], $deleteFieldErrorId) ?>>
                  Potvrzuji smazání tohoto tématu kontaktu.
                </label>
                <?php adminRenderFieldError($deleteConfirmField, $deleteErrorFields, [], 'Před smazáním tématu potvrďte, že jste zkontrolovali dopad na veřejný formulář a existující zprávy.', $deleteFieldErrorId); ?>
                <button type="submit" class="btn btn-danger">Smazat<span class="sr-only"> téma <?= h((string)$topic['name']) ?></span></button>
              </fieldset>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
  </div>
<?php endif; ?>

<?php adminFooter(); ?>
