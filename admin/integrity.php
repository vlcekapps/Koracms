<?php
require_once __DIR__ . '/layout.php';
requireCapability('settings_manage', 'Přístup odepřen.');
require_once dirname(__DIR__) . '/lib/integrity.php';

$canWriteSnapshot = isSuperAdmin() || currentUserRoleIs('admin');
$isPost = $_SERVER['REQUEST_METHOD'] === 'POST';
$generate = $isPost && ($_POST['action'] ?? null) === 'generate';
$check = !$isPost && ($_GET['action'] ?? null) === 'check';
if ($generate) {
    if (!$canWriteSnapshot) {
        adminForbidden('Snapshot může uložit pouze administrátor.');
    }
    verifyCsrf();
}

$baseDir = dirname(__DIR__);
$snapshotFile = koraStoragePath('integrity/snapshot.json');
$legacySnapshotFile = $baseDir . '/.integrity_snapshot.json';
$stored = integrityReadSnapshot($snapshotFile);
$snapshot = $stored['snapshot'];
$version = $stored['version'];
$integrityConfirmField = 'confirm_integrity_snapshot';
$integrityFieldErrors = [];
$integrityError = '';
$scanFailed = false;
$currentHashes = [];
$review = null;
$changes = null;
$log = [];

if (($check || $generate) && $version !== null && ($canWriteSnapshot || $snapshot !== null)) {
    try {
        $currentHashes = scanPhpFiles($baseDir);
        if ($snapshot !== null) {
            $changes = integrityChanges($snapshot['files'], $currentHashes);
        }
        if ($currentHashes === []) {
            $integrityError = 'Nebyl nalezen žádný sledovaný soubor. Prázdný snapshot nelze uložit. Prověřte instalaci.';
        } else {
            // Potvrzení platí pouze pro zobrazenou dvojici snapshotu a aktuálních souborů.
            $review = hash('sha256', $version . ':' . json_encode($currentHashes, JSON_THROW_ON_ERROR));
        }
    } catch (Throwable $exception) {
        $scanFailed = true;
        koraLog('error', 'integrity scan failed');
    }
}

if ($generate && $review !== null) {
    $integrityConfirmed = ($_POST[$integrityConfirmField] ?? null) === '1';
    if (!$integrityConfirmed) {
        $integrityFieldErrors[] = $integrityConfirmField;
        $integrityError = 'Před uložením potvrďte kontrolu aktuálního stavu souborů.';
    } elseif (($_POST['integrity_review'] ?? null) !== $review) {
        $integrityError = 'Potvrzení neodpovídá aktuálním souborům nebo snapshotu. Zkontrolujte nový výsledek a potvrďte jej znovu.';
    } else {
        $newSnapshot = [
            'generated_at' => date('Y-m-d H:i:s'),
            'file_count' => count($currentHashes),
            'files' => $currentHashes,
        ];
        $review = null;
        $changes = null;
        if (!writeIntegritySnapshotFile($snapshotFile, $newSnapshot, $version)) {
            $integrityError = 'Zápis se nezdařil nebo snapshot mezitím změnil jiný správce. Zkontrolujte oprávnění privátního úložiště a opakujte kontrolu.';
            koraLog('error', 'integrity snapshot write failed', [
                'snapshot_path_hash' => hash('sha256', $snapshotFile),
            ]);
        } else {
            $snapshot = $newSnapshot;
            $log[] = 'Snapshot byl uložen. Počet souborů: ' . count($currentHashes) . '.';
            if (@is_file($legacySnapshotFile) && !@unlink($legacySnapshotFile)) {
                $log[] = 'Starý snapshot v kořeni webu se nepodařilo odstranit. Požádejte správce serveru o jeho odstranění.';
                koraLog('warning', 'legacy integrity snapshot cleanup failed', [
                    'snapshot_path_hash' => hash('sha256', $legacySnapshotFile),
                ]);
            }
            logAction('integrity_snapshot', 'files=' . count($currentHashes));
        }
    }
}

adminHeader('Kontrola integrity souborů');
?>

<?php if (!empty($log)): ?>
  <div class="integrity-panel integrity-panel--success" role="status" aria-atomic="true" aria-labelledby="integrity-status-heading">
    <h2 id="integrity-status-heading" class="sr-only">Výsledek uložení snapshotu</h2>
    <?php foreach ($log as $line): ?><p class="integrity-copy--flush"><?= h($line) ?></p><?php endforeach; ?>
  </div>
<?php endif; ?>

<?php if ($integrityError !== ''): ?>
  <div id="integrity-form-error" class="integrity-panel integrity-panel--danger" role="alert" aria-atomic="true" aria-labelledby="integrity-error-heading">
    <h2 id="integrity-error-heading" class="integrity-heading--flush">Snapshot nebyl uložen</h2>
    <p class="integrity-copy--footer"><?= h($integrityError) ?></p>
    <?php if ($integrityFieldErrors !== []): ?>
      <a href="#confirm_integrity_snapshot">Přejít k potvrzení</a>
    <?php endif; ?>
  </div>
<?php endif; ?>

<p>Kontrola porovná obsah souborů s uloženým snímkem (snapshotem) pomocí otisků SHA-256. Nemění ani neobnovuje samotné soubory.</p>

<?php if ($snapshot !== null): ?>
  <p>
    <strong>Poslední snapshot:</strong> <?= h($snapshot['generated_at']) ?> ·
    <strong>Sledovaných souborů:</strong> <?= $snapshot['file_count'] ?>
  </p>
<?php elseif ($stored['state'] === 'missing'): ?>
  <section class="integrity-panel integrity-panel--warning" aria-labelledby="integrity-missing-heading">
    <h2 id="integrity-missing-heading" class="integrity-heading--flush">Snapshot zatím neexistuje</h2>
    <p class="integrity-copy--footer">Pro první porovnání je třeba uložit výchozí stav ověřené instalace.</p>
  </section>
<?php else: ?>
  <div class="integrity-panel integrity-panel--danger" role="alert" aria-atomic="true" aria-labelledby="integrity-read-error-heading">
    <h2 id="integrity-read-error-heading" class="integrity-heading--flush">Snapshot nelze použít k porovnání</h2>
    <?php if ($version === null): ?>
      <p class="integrity-copy--footer">Snapshot nelze přečíst. Požádejte správce serveru o kontrolu privátního úložiště a oprávnění. Poté <a href="integrity.php">opakujte načtení</a>.</p>
    <?php else: ?>
      <p class="integrity-copy--footer">Snapshot je poškozený nebo neúplný. Přednostně jej obnovte ze zálohy. Pokud zálohu nemáte, ověřte instalaci nezávisle před nahrazením snapshotu.</p>
    <?php endif; ?>
  </div>
<?php endif; ?>

<?php if (@is_file($legacySnapshotFile) && $log === []): ?>
  <section class="integrity-panel integrity-panel--warning" aria-labelledby="integrity-legacy-heading">
    <h2 id="integrity-legacy-heading" class="integrity-heading--flush">Starý snapshot v kořeni webu</h2>
    <p class="integrity-copy--footer">Tento soubor se k porovnání nepoužívá. Po úspěšném uložení nového snapshotu se jej systém pokusí odstranit.</p>
  </section>
<?php endif; ?>

<?php if (!$canWriteSnapshot): ?>
  <p>Máte přístup pouze pro čtení. Snapshot může vytvořit nebo nahradit administrátor.</p>
<?php endif; ?>
<?php if ($version !== null && ($canWriteSnapshot || $snapshot !== null)): ?>
  <div class="button-row integrity-actions">
    <a href="integrity.php?action=check#check-result-heading" class="btn btn-primary"><?= $snapshot !== null ? 'Zkontrolovat integritu' : 'Prověřit rozsah nového snapshotu' ?></a>
  </div>
<?php endif; ?>

<?php if ($scanFailed): ?>
  <div class="integrity-panel integrity-panel--danger" role="alert" aria-atomic="true" aria-labelledby="check-result-heading">
    <h2 id="check-result-heading" tabindex="-1" class="integrity-heading--flush">Kontrolu se nepodařilo dokončit</h2>
    <p class="integrity-copy--footer">Nelze zpracovat všechny soubory. Zkontrolujte názvy a oprávnění ke čtení souborů i adresářů a opakujte kontrolu. Snapshot se nezměnil.</p>
  </div>
<?php elseif ($changes !== null): ?>
  <section aria-labelledby="check-result-heading" class="integrity-result">
    <?php if (!array_filter($changes)): ?>
      <div class="integrity-panel integrity-panel--success" role="status" aria-atomic="true">
        <h2 id="check-result-heading" tabindex="-1" class="integrity-heading--flush">Sledované soubory odpovídají snapshotu</h2>
        <p class="integrity-copy--footer">Kontrola nezjistila žádný rozdíl. Snapshot není nutné nahrazovat.</p>
      </div>
    <?php else: ?>
      <div class="integrity-panel integrity-panel--warning" role="status" aria-atomic="true">
        <h2 id="check-result-heading" tabindex="-1" class="integrity-heading--flush">Zjištěny změny</h2>
        <p>Nové: <?= count($changes['new']) ?>. Změněné: <?= count($changes['modified']) ?>. Smazané: <?= count($changes['deleted']) ?>.</p>
        <p class="integrity-copy--footer">Porovnejte seznam s plánovanými změnami nasazení. Neočekávané rozdíly nejdříve prověřte.</p>
      </div>
      <?php foreach (['new' => 'Nové soubory', 'modified' => 'Změněné soubory', 'deleted' => 'Smazané soubory'] as $kind => $label): ?>
        <?php if ($changes[$kind] !== []): ?>
          <h3><?= h($label) ?> (<?= count($changes[$kind]) ?>)</h3>
          <ul>
            <?php foreach ($changes[$kind] as $path): ?>
              <li><code><?= h($path) ?></code></li>
            <?php endforeach; ?>
          </ul>
        <?php endif; ?>
      <?php endforeach; ?>
    <?php endif; ?>
  </section>
<?php elseif ($review !== null): ?>
  <div class="integrity-panel integrity-panel--info" role="status" aria-atomic="true">
    <h2 id="check-result-heading" tabindex="-1" class="integrity-heading--flush">Soubory načteny bez porovnání</h2>
    <p class="integrity-copy--footer">Chybí použitelný snapshot. Seznam neříká, zda byly soubory změněny.</p>
  </div>
  <details>
    <summary>Soubory pro nový snapshot (<?= count($currentHashes) ?>)</summary>
    <ul>
      <?php foreach ($currentHashes as $path => $hash): ?>
        <li><code><?= h($path) ?></code></li>
      <?php endforeach; ?>
    </ul>
  </details>
<?php endif; ?>

<?php if ($canWriteSnapshot && $review !== null): ?>
<form method="post" action="integrity.php" id="integrity-baseline-form" class="integrity-baseline-form" aria-labelledby="integrity-legend" novalidate<?= $integrityError !== '' ? ' aria-describedby="integrity-form-error"' : '' ?>>
  <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
  <input type="hidden" name="action" value="generate">
  <input type="hidden" name="integrity_review" value="<?= h($review) ?>">
  <fieldset class="admin-fieldset-card">
    <legend><span id="integrity-legend"><?= $snapshot !== null ? 'Obnova výchozího stavu' : ($stored['state'] === 'invalid' ? 'Nahrazení poškozeného snapshotu' : 'Vytvoření prvního snapshotu') ?></span></legend>
    <p id="integrity-baseline-review" class="field-help field-help--flush">
      Nový snapshot označí aktuální soubory za důvěryhodné. Počet souborů: <?= count($currentHashes) ?>.
      <?php if ($snapshot !== null): ?>
        Přepíšete dosavadní snapshot. Zjištěné rozdíly už nebude možné vůči němu porovnat.
      <?php elseif ($stored['state'] === 'invalid'): ?>
        Přepíšete poškozený snapshot bez porovnání. Původní snapshot pak nebude možné použít k obnově.
      <?php endif; ?>
    </p>
    <div class="admin-field-row">
      <label for="confirm_integrity_snapshot" class="checkbox-label">
        <input type="checkbox" id="confirm_integrity_snapshot" name="confirm_integrity_snapshot" value="1"
               required aria-required="true" autocomplete="off"
               <?= adminFieldAttributes(
                   $integrityConfirmField,
                   $integrityFieldErrors,
                   [],
                   ['integrity-baseline-review', 'integrity-baseline-help'],
                   'confirm-integrity-snapshot-error'
               ) ?>>
        Potvrzuji, že jsem ověřil(a) aktuální stav souborů a chci jej uložit jako důvěryhodný snapshot.
      </label>
      <small id="integrity-baseline-help" class="field-help">Potvrďte pouze po ověření nasazení. Při změně souborů nebo snapshotu bude nutné výsledek znovu zkontrolovat.</small>
      <?php adminRenderFieldError(
          $integrityConfirmField,
          $integrityFieldErrors,
          [],
          'Před uložením potvrďte kontrolu aktuálního stavu souborů.',
          'confirm-integrity-snapshot-error'
      ); ?>
    </div>
    <div class="button-row">
      <button type="submit" class="btn">
        <?= $snapshot !== null ? 'Nahradit snapshot' : ($stored['state'] === 'invalid' ? 'Nahradit poškozený snapshot' : 'Vytvořit první snapshot') ?>
      </button>
    </div>
  </fieldset>
</form>
<?php endif; ?>

<section class="integrity-panel integrity-panel--info integrity-panel--spaced" aria-labelledby="integrity-info-heading">
  <h2 id="integrity-info-heading" class="integrity-heading--flush">Rozsah kontroly</h2>
  <p>Sledují se soubory s příponou <code>.php</code> a <code>.htaccess</code> včetně souborů v <code>themes/</code> a <code>uploads/</code>.</p>
  <p>Kontrola vynechává symbolické odkazy a tyto adresáře v kořeni instalace: <code>vendor/</code>, <code>node_modules/</code>, <code>.git/</code> a <code>.claude/</code>.</p>
  <p class="integrity-copy--footer">Shoda dokládá stejný obsah sledovaných souborů, nikoli správnost instalace. Snapshot neobsahuje jejich kopie.</p>
</section>

<?php adminFooter(); ?>
