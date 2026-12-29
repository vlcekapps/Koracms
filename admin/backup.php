<?php
/**
 * Záloha databáze – export všech tabulek jako SQL ke stažení.
 * Generuje INSERT příkazy přes PDO (bez závislosti na mysqldump).
 */
require_once __DIR__ . '/../db.php';
requireCapability('import_export_manage', 'Přístup odepřen.');
require_once __DIR__ . '/../lib/backup_files.php';

function renderBackupFileCheck(): void
{
    $requested = ($_POST['backup_action'] ?? null) === 'check_files';
    $choice = $requested ? ($_POST['file_group'] ?? null) : 'media';
    $group = is_string($choice) && isset(BACKUP_FILE_GROUPS[$choice]) ? $choice : '';
    $cursor = $_POST['after_id'] ?? '0';
    $after = is_string($cursor) ? filter_var($cursor, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]) : false;
    $result = null;
    $error = '';
    if ($requested) {
        if ($group === '') {
            $error = 'Vyberte oblast ze seznamu.';
        } elseif ($after === false) {
            $error = 'Neplatná pozice. Spusťte kontrolu oblasti od začátku.';
        } else {
            try {
                $result = backupFileCheck(db_connect(), $group, $after);
            } catch (Throwable $e) {
                koraLog('error', 'backup file check failed', ['group' => $group, 'exception' => $e]);
                $error = 'Kontrolu nelze dokončit. Ověřte dokončení migrace databáze a přístup k úložišti.';
            }
        }
    }
    ?>
    <section class="admin-section-spaced" aria-labelledby="backup-files-heading">
      <h2 id="backup-files-heading">Kontrola souborů po obnově</h2>
      <p>Kontrola nic nenahrává ani nemaže. Porovná odkazy v této databázi se soubory na tomto serveru, včetně konceptů a Koše. Nečte záložní SQL ani externí odkazy.</p>
      <?php if ($error !== ''): ?>
        <p id="backup-files-result" tabindex="-1" class="error" role="alert"><?= h($error) ?></p>
      <?php elseif ($result !== null): ?>
        <h3 id="backup-files-result" tabindex="-1">Výsledek dávky: <?= h(BACKUP_FILE_GROUPS[$group][0]) ?></h3>
        <?php if ($result['records'] === 0): ?>
          <p>V této části nejsou žádné další záznamy.</p>
        <?php else: ?>
          <p>Záznamů: <?= $result['records'] ?>. Odkazů na soubory: <?= $result['files'] ?>. Ověřených součtů SHA-256: <?= $result['verified'] ?>. Poslední číslo záznamu: <?= $result['last'] ?>.</p>
          <?php if ($result['issues'] !== []): ?>
            <h4>Vyžaduje kontrolu</h4>
            <ul>
              <?php foreach ($result['issues'] as $issue): ?>
                <li><?= h($issue) ?></li>
              <?php endforeach; ?>
            </ul>
            <p>Porovnejte záznamy s původní zálohou složek uploads a soukromého úložiště. Soukromé soubory neumisťujte na veřejný web.</p>
          <?php elseif ($result['files'] === 0): ?>
            <p>V této dávce nejsou odkazy na místní soubory.</p>
          <?php else: ?>
            <p>U kontrolovaných souborů v této dávce nebyla zjištěna nesrovnalost.</p>
          <?php endif; ?>
          <?php if ($result['more']): ?>
            <form method="post" action="backup.php#backup-files-result">
              <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
              <input type="hidden" name="backup_action" value="check_files">
              <input type="hidden" name="file_group" value="<?= h($group) ?>">
              <input type="hidden" name="after_id" value="<?= $result['last'] ?>">
              <fieldset class="admin-inline-fieldset">
                <legend class="sr-only">Pokračovat v kontrole souborů</legend>
                <button type="submit" class="btn">Zkontrolovat další dávku: <?= h(BACKUP_FILE_GROUPS[$group][0]) ?></button>
              </fieldset>
            </form>
          <?php else: ?>
            <p>Konec vybrané oblasti. Předchozí dávky se do výsledku nezapočítávají.</p>
          <?php endif; ?>
        <?php endif; ?>
      <?php endif; ?>
      <form method="post" action="backup.php#backup-files-result">
        <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
        <input type="hidden" name="backup_action" value="check_files">
        <fieldset class="admin-fieldset-card">
          <legend>Nová kontrola</legend>
          <label for="backup-file-group">Oblast kontroly</label>
          <select id="backup-file-group" name="file_group" required aria-describedby="backup-file-help<?= $group === '' ? ' backup-files-result' : '' ?>"<?= $group === '' ? ' aria-invalid="true"' : '' ?>>
            <?php foreach (BACKUP_FILE_GROUPS as $key => [$label]): ?>
              <option value="<?= h($key) ?>"<?= $key === $group ? ' selected' : '' ?>><?= h($label) ?></option>
            <?php endforeach; ?>
          </select>
          <p id="backup-file-help" class="field-help">Nejvýše <?= BACKUP_FILE_BATCH ?> záznamů v jedné dávce. Kontroluje se dostupnost, uložená velikost a tam, kde existuje, SHA-256 do celkem 32 MiB. Kontrola nenahrazuje zkoušku obnovy.</p>
          <button type="submit" class="btn">Zkontrolovat od začátku</button>
        </fieldset>
      </form>
    </section>
    <?php
}

function renderDatabaseBackupForm(bool $confirmBackupError = false, bool $creationFailed = false): void
{
    require_once __DIR__ . '/layout.php';

    $backupErrorFields = $confirmBackupError ? ['confirm_database_backup'] : [];
    $backupConfirmErrorMessage = 'SQL zálohu nejde stáhnout bez potvrzení kontroly dopadu. U pole Potvrzení stažení je konkrétní nápověda.';

    adminHeader('Záloha databáze');
    ?>
    <p class="admin-description">Stáhne kompletní zálohu databáze jako SQL soubor. Záloha obsahuje strukturu i data všech tabulek CMS.</p>

    <p>Nahrané soubory a konfiguraci webu zálohujte zvlášť. Před nasazením ověřte obnovu do prázdné testovací databáze.</p>

    <?php if ($creationFailed): ?>
      <p id="database-backup-form-error" class="error" role="alert" aria-atomic="true">Zálohu se nepodařilo dokončit. Soubor nebyl odeslán. Zkontrolujte volné místo a oprávnění k zápisu do dočasné složky serveru a zkuste to znovu.</p>
    <?php elseif ($confirmBackupError): ?>
      <p id="database-backup-form-error" class="error" role="alert" aria-atomic="true"><?= h($backupConfirmErrorMessage) ?></p>
    <?php endif; ?>

    <form method="post" novalidate<?= ($confirmBackupError || $creationFailed) ? ' aria-describedby="database-backup-form-error"' : '' ?>>
      <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
      <fieldset class="admin-fieldset-card">
        <legend>Záloha databáze</legend>
        <p id="database-backup-review-help" class="field-help field-help--flush">
          SQL záloha obsahuje kompletní strukturu a data CMS včetně účtů, e-mailů, zpráv, objednávek, odběrů a dalších provozních údajů.
          Stahujte ji jen pro oprávněnou údržbu, bezpečné uložení nebo řízenou obnovu.
        </p>
        <label for="confirm_database_backup" class="admin-checkbox-label">
          <input type="checkbox" id="confirm_database_backup" name="confirm_database_backup" value="1" required aria-required="true"<?= adminFieldAttributes('confirm_database_backup', $backupErrorFields, [], ['database-backup-review-help'], 'confirm-database-backup-error') ?>>
          Potvrzuji, že jsem zkontroloval(a) citlivost SQL zálohy a mám oprávnění ji stáhnout.
        </label>
        <?php adminRenderFieldError('confirm_database_backup', $backupErrorFields, [], 'Před stažením SQL zálohy potvrďte, že rozumíte citlivosti exportovaných dat a máte oprávnění zálohu stáhnout.', 'confirm-database-backup-error'); ?>
        <div class="admin-field-row">
          <button type="submit" class="btn" data-confirm="Stáhnout kompletní SQL zálohu databáze? Soubor může obsahovat osobní a provozní údaje.">Stáhnout zálohu</button>
        </div>
      </fieldset>
    </form>

    <?php renderBackupFileCheck(); ?>

    <p><a href="index.php"><span aria-hidden="true">←</span> Zpět do administrace</a></p>
    <?php
    adminFooter();
}

if (requireHttpMethods(['GET', 'HEAD', 'POST']) !== 'POST') {
    renderDatabaseBackupForm();
    exit;
}

verifyCsrf();
if (array_key_exists('backup_action', $_POST)) {
    if ($_POST['backup_action'] !== 'check_files') {
        koraErrorResponse(400, 'Neplatná akce', 'Otevřete stránku zálohy znovu a vyberte požadovanou akci.', 'invalid_action', true);
        exit;
    }
    renderDatabaseBackupForm();
    exit;
}
$confirmDatabaseBackup = isset($_POST['confirm_database_backup'])
    && $_POST['confirm_database_backup'] === '1';
if (!$confirmDatabaseBackup) {
    renderDatabaseBackupForm(true);
    exit;
}
if (function_exists('set_time_limit')) {
    @set_time_limit(300);
}

$stream = @tmpfile();
try {
    if (!$stream) {
        throw new RuntimeException('Dočasný soubor není dostupný.');
    }
    $pdo = db_connect();
    koraWriteDatabaseBackup($pdo, $stream, koraBackupTableNames($pdo));
    $size = ftell($stream);
    if (!$size || !rewind($stream)) {
        throw new RuntimeException('Soubor nelze načíst.');
    }
} catch (Throwable $e) {
    if (is_resource($stream)) {
        fclose($stream);
    }
    koraLog('error', 'database backup failed', ['exception' => get_class($e)]);
    http_response_code(500);
    renderDatabaseBackupForm(false, true);
    exit;
}

$filename = 'kora_backup_' . date('Y-m-d_His') . '.sql';
sendAdminAttachmentHeaders('application/sql; charset=utf-8', $filename, $size);
if (fpassthru($stream) === $size) {
    logAction('database_backup');
}
fclose($stream);
exit;
