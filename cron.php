<?php

/**
 * Cron endpoint – plánované úlohy CMS.
 *
 * Spouštějte pravidelně (např. každých 5 minut) přes systémový cron:
 *   php /cesta/k/cron.php
 * nebo přes HTTP s tokenem:
 *   curl -X POST -H "X-Kora-Cron-Token: VAS_CRON_TOKEN" https://vas-web.cz/cron.php
 *
 * Token nastavte v config.php:
 *   define('CRON_TOKEN', 'nahodny-retezec');
 */
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/lib/integrity.php';

function cronTempDirectory(): string
{
    return __DIR__ . '/uploads/tmp/';
}

function cronBackupDirectory(): string
{
    return rtrim(koraStoragePath('backups'), DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
}

function cronLogDirectory(): string
{
    return rtrim(koraStoragePath('logs'), DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
}

/**
 * @param array<string,mixed> $context
 */
function cronLogFilesystemFailure(string $operation, string $path, array $context = []): void
{
    koraLog('warning', 'cron filesystem operation failed', array_merge([
        'operation' => $operation,
        'path_hash' => hash('sha256', str_replace('\\', '/', $path)),
        'file_extension' => strtolower((string)pathinfo($path, PATHINFO_EXTENSION)),
    ], $context));
}

/**
 * @param callable(): bool $operation
 */
function cronRunFilesystemOperation(callable $operation): bool
{
    set_error_handler(static fn (): bool => true);
    try {
        return (bool)$operation();
    } finally {
        restore_error_handler();
    }
}

function cronFileMtime(string $path, string $operation): ?int
{
    set_error_handler(static fn (): bool => true);
    try {
        $mtime = filemtime($path);
    } finally {
        restore_error_handler();
    }

    if ($mtime === false) {
        cronLogFilesystemFailure($operation, $path);
        return null;
    }

    return (int)$mtime;
}

function cronDeleteFile(string $path, string $operation): bool
{
    if ($path === '' || !is_file($path)) {
        return true;
    }

    if (cronRunFilesystemOperation(static fn (): bool => unlink($path))) {
        return true;
    }

    cronLogFilesystemFailure($operation, $path);
    return false;
}

/**
 * @param list<string> $patterns
 */
function cronDeleteOldFiles(string $directory, array $patterns, int $maxAgeSeconds): int
{
    if ($maxAgeSeconds <= 0 || !is_dir($directory)) {
        return 0;
    }

    $deletedFiles = 0;
    $cutoff = time() - $maxAgeSeconds;
    foreach ($patterns as $pattern) {
        foreach (glob($directory . $pattern) ?: [] as $filePath) {
            if (!is_file($filePath)) {
                continue;
            }
            $mtime = cronFileMtime($filePath, 'retention_mtime');
            if ($mtime === null || $mtime >= $cutoff) {
                continue;
            }
            if (cronDeleteFile($filePath, 'retention_delete')) {
                $deletedFiles++;
            }
        }
    }

    return $deletedFiles;
}

/** @return array{completed:int, cancelled:int} */
function cronCloseExpiredBookings(PDO $pdo): array
{
    $counts = ['completed' => 0, 'cancelled' => 0];
    if (!isModuleEnabled('reservations')) {
        return $counts;
    }

    // One cutoff for selection and compare-and-set, in the booking form's local time.
    $now = new DateTimeImmutable();
    $expiry = '(booking_date < ? OR (booking_date = ? AND end_time <= ?))';
    $cutoff = [$now->format('Y-m-d'), $now->format('Y-m-d'), $now->format('H:i:s')];
    $candidates = $pdo->prepare(
        "SELECT id, status FROM cms_res_bookings
         WHERE status IN ('pending', 'confirmed') AND {$expiry}
         ORDER BY booking_date, id LIMIT 250"
    );
    $candidates->execute($cutoff);
    $rows = $candidates->fetchAll(PDO::FETCH_ASSOC);
    if ($rows === []) {
        return $counts;
    }

    $complete = $pdo->prepare(
        "UPDATE cms_res_bookings SET status = 'completed', updated_at = NOW()
         WHERE id = ? AND status = 'confirmed' AND {$expiry}"
    );
    $cancel = $pdo->prepare(
        "UPDATE cms_res_bookings SET status = 'cancelled', updated_at = NOW(), cancelled_at = NOW(),
             admin_note = COALESCE(NULLIF(admin_note, ''), 'Automaticky zrušeno – termín vypršel bez schválení')
         WHERE id = ? AND status = 'pending' AND {$expiry}"
    );
    foreach (array_chunk($rows, 25) as $batch) {
        $pdo->beginTransaction();
        try {
            foreach ($batch as $row) {
                $id = (int)$row['id'];
                $confirmed = $row['status'] === 'confirmed';
                $update = $confirmed ? $complete : $cancel;
                $update->execute([$id, ...$cutoff]);
                if ($update->rowCount() !== 1) {
                    continue;
                }
                reservationRecordBookingEvent(
                    $pdo,
                    $id,
                    $confirmed ? 'auto_completed' : 'auto_cancelled',
                    $confirmed ? 'Rezervace byla automaticky dokončena po uplynutí termínu.'
                        : 'Rezervace byla automaticky zrušena, protože termín vypršel bez schválení.',
                    null,
                    [],
                    true
                );
                $counts[$confirmed ? 'completed' : 'cancelled']++;
            }
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    return $counts;
}

/**
 * @return array{sent:int, failed:int, missing_schema?:true}
 */
function cronProcessReservationReminders(PDO $pdo, ?int $onlyBookingId = null, ?DateTimeImmutable $now = null): array
{
    $result = ['sent' => 0, 'failed' => 0];
    if (!isModuleEnabled('reservations')) {
        return $result;
    }

    $missingBookingColumns = cronMissingColumns($pdo, 'cms_res_bookings', [
        'calendar_token',
        'reminder_sent_at',
        'reminder_last_error',
    ]);
    $missingResourceColumns = cronMissingColumns($pdo, 'cms_res_resources', [
        'reminders_enabled',
        'reminder_hours_before',
        'reminder_message',
        'calendar_invite_enabled',
    ]);
    $missingEventColumns = cronMissingColumns($pdo, 'cms_res_booking_events', [
        'booking_id',
        'event_type',
        'description',
        'created_at',
    ]);
    if ($missingBookingColumns !== [] || $missingResourceColumns !== [] || $missingEventColumns !== []) {
        return $result + ['missing_schema' => true];
    }

    // Match reservationReminderIsDue: integer hours, default 24, minimum 1.
    // Comparing seconds also avoids DATE_ADD overflow for large legacy values.
    $stmt = $pdo->prepare(
        "SELECT b.id
         FROM cms_res_bookings b
         JOIN cms_res_resources r ON r.id = b.resource_id
         WHERE b.status = 'confirmed'
           AND b.reminder_sent_at IS NULL
           AND COALESCE(b.reminder_last_error, '') = ''
           AND r.reminders_enabled = 1
           AND TIMESTAMP(b.booking_date, b.start_time) > ?
           AND TIMESTAMPDIFF(SECOND, ?, TIMESTAMP(b.booking_date, b.start_time))
               <= GREATEST(1, TRUNCATE(COALESCE(r.reminder_hours_before, 24), 0)) * 3600
           AND (? IS NULL OR b.id = ?)
         ORDER BY b.booking_date, b.start_time, b.id
         LIMIT 100"
    );
    $siteTime = ($now ?? new DateTimeImmutable())->format('Y-m-d H:i:s');
    $stmt->execute([$siteTime, $siteTime, $onlyBookingId, $onlyBookingId]);
    $bookingIds = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));

    foreach ($bookingIds as $bookingId) {
        $pdo->beginTransaction();
        try {
            $routing = $pdo->prepare('SELECT resource_id FROM cms_res_bookings WHERE id = ?');
            $routing->execute([$bookingId]);
            $resourceId = (int)$routing->fetchColumn();
            // Use the cancellation lock order: resource first, then current booking.
            $lock = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
            $resource = $pdo->prepare('SELECT id FROM cms_res_resources WHERE id = ?' . $lock);
            $resource->execute([$resourceId]);
            $booking = $resource->fetchColumn() === false ? null : reservationBookingForNotification($pdo, $bookingId, true);
            if ($booking === null || (int)$booking['resource_id'] !== $resourceId
                || trim((string)($booking['reminder_last_error'] ?? '')) !== ''
                || !reservationReminderIsDue($booking, $now)) {
                $pdo->commit();
                continue;
            }

            // Keep the locks through SMTP: a second worker or cancellation cannot pass the check.
            $sent = reservationSendMail(
                $booking,
                reservationReminderSubject($booking),
                reservationReminderBody($booking),
                'reservation_reminder',
                true
            );
            if ($sent) {
                $pdo->prepare(
                    "UPDATE cms_res_bookings
                     SET reminder_sent_at = NOW(), reminder_last_error = '', updated_at = NOW()
                     WHERE id = ?"
                )->execute([$bookingId]);
                reservationRecordBookingEvent($pdo, $bookingId, 'reminder_sent', 'E-mailová připomínka byla odeslána.');
            } else {
                $errorMessage = 'E-mailovou připomínku se nepodařilo odeslat.';
                $pdo->prepare(
                    "UPDATE cms_res_bookings
                     SET reminder_last_error = ?, updated_at = NOW()
                     WHERE id = ?"
                )->execute([$errorMessage, $bookingId]);
                reservationRecordBookingEvent($pdo, $bookingId, 'reminder_failed', $errorMessage);
            }
            $pdo->commit();
            $result[$sent ? 'sent' : 'failed']++;
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    return $result;
}

/**
 * @param list<string> $log
 */
function cronAppendLog(array &$log, string $message): void
{
    $message = trim($message);
    if ($message !== '') {
        $log[] = $message;
    }
}

/**
 * @param list<string> $requiredColumns
 * @return list<string>
 */
function cronMissingColumns(PDO $pdo, string $tableName, array $requiredColumns): array
{
    static $columnCache = [];

    if (!isset($columnCache[$tableName])) {
        try {
            $statement = $pdo->prepare(
                "SELECT COLUMN_NAME
                 FROM INFORMATION_SCHEMA.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE()
                   AND TABLE_NAME = ?"
            );
            $statement->execute([$tableName]);
            $columnCache[$tableName] = array_fill_keys(
                array_map('strval', $statement->fetchAll(PDO::FETCH_COLUMN)),
                true
            );
        } catch (\PDOException $e) {
            $columnCache[$tableName] = [];
        }
    }

    $missing = [];
    foreach ($requiredColumns as $columnName) {
        if (!isset($columnCache[$tableName][$columnName])) {
            $missing[] = (string)$columnName;
        }
    }

    return $missing;
}

/** Null odlišuje nedostupné schéma zapnuté vývěsky od nulového počtu publikací. */
function cronProcessScheduledBoardPublications(PDO $pdo): ?int
{
    if (!isModuleEnabled('board')) {
        return 0;
    }
    if (cronMissingColumns($pdo, 'cms_board', [
        'publish_at', 'unpublish_at', 'posted_date', 'deleted_at', 'status', 'is_published', 'created_at', 'slug',
    ]) !== [] || cronMissingColumns($pdo, 'cms_board_publication_events', [
        'board_id', 'event_type', 'event_date', 'actor_user_id', 'public_path',
        'attachment_name', 'attachment_size', 'attachment_checksum',
    ]) !== []) {
        return null;
    }

    // A past publish_at can also remain after board_save already announced an
    // immediately public item. Claim the row, then check that exact event type.
    $eligibleSql = "publish_at IS NOT NULL AND publish_at <= NOW()
        AND deleted_at IS NULL AND status = 'published' AND posted_date <= CURDATE()
        AND (unpublish_at IS NULL OR unpublish_at > NOW()) AND TRIM(slug) <> ''";
    $ids = $pdo->query("SELECT id FROM cms_board WHERE {$eligibleSql} ORDER BY publish_at, id LIMIT 100")
        ->fetchAll(PDO::FETCH_COLUMN);
    $published = 0;
    foreach ($ids as $boardId) {
        $pdo->beginTransaction();
        try {
            $statement = $pdo->prepare("SELECT * FROM cms_board WHERE id = ? AND {$eligibleSql} FOR UPDATE");
            $statement->execute([(int)$boardId]);
            $document = $statement->fetch();
            if (!is_array($document)) {
                $pdo->commit();
                continue;
            }
            $publicationStatement = $pdo->prepare(
                "SELECT id FROM cms_board_publication_events
                 WHERE board_id = ? AND event_type = 'published' AND event_date >= ?
                 LIMIT 1"
            );
            $publicationStatement->execute([(int)$boardId, (string)$document['publish_at']]);
            if ($publicationStatement->fetchColumn() !== false) {
                // Preserve the actual publication timestamp recorded by save.
                $pdo->prepare('UPDATE cms_board SET is_published = 1, publish_at = NULL WHERE id = ?')
                    ->execute([(int)$boardId]);
                $pdo->commit();
                continue;
            }
            $pdo->prepare("UPDATE cms_board SET is_published = 1, created_at = publish_at, publish_at = NULL WHERE id = ?")
                ->execute([(int)$boardId]);
            $document['is_published'] = 1;
            $document['created_at'] = $document['publish_at'];
            $document['publish_at'] = null;
            recordBoardPublicationEvent($pdo, $document, 'published');
            $pdo->commit();
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }
        $published++;
        $sentNotifications = notifyBoardSubscribers($pdo, $document);
        if ($sentNotifications > 0) {
            logAction('board_notify', 'id=' . (int)$boardId . ' sent=' . $sentNotifications);
        }
    }
    return $published;
}

/**
 * @param list<string> $log
 */
function cronProcessPublicationSchedules(PDO $pdo, array &$log): bool
{
    // Časové okno nikdy nenahrazuje schválení ani ruční volbu zveřejnění.
    $withVisibility = ['cms_pages', 'cms_events', 'cms_board'];
    $ok = true;
    $totalUnpublished = 0;
    foreach (['cms_articles', 'cms_news', ...$withVisibility] as $tableName) {
        $requiredColumns = ['publish_at', 'unpublish_at', 'status', 'deleted_at'];
        $hide = "status = 'draft'";
        if (in_array($tableName, $withVisibility, true)) {
            $requiredColumns[] = 'is_published';
            $hide = 'is_published = 0';
        }
        $missingColumns = cronMissingColumns($pdo, $tableName, $requiredColumns);
        if ($missingColumns !== []) {
            $ok = false;
            cronAppendLog(
                $log,
                "Přeskočeno zrušení publikace pro {$tableName}: chybí sloupce " . implode(', ', $missingColumns)
            );
            continue;
        }
        try {
            $statement = $pdo->prepare(
                "UPDATE {$tableName}
                 SET {$hide}, publish_at = NULL, unpublish_at = NULL
                 WHERE deleted_at IS NULL AND status = 'published'
                   AND unpublish_at IS NOT NULL AND unpublish_at <= NOW()"
            );
            $statement->execute();
            $totalUnpublished += $statement->rowCount();
        } catch (\PDOException $e) {
            $ok = false;
            cronAppendLog($log, 'Chyba zrušení publikace. Zkontrolujte provozní log.');
            koraLog('error', 'Chyba zrušení publikace', ['code' => $e->getCode()]);
        }
    }
    if ($totalUnpublished > 0) {
        cronAppendLog($log, "Zrušena publikace {$totalUnpublished} položek");
    }

    $totalPublished = 0;
    foreach (['cms_articles', 'cms_news', 'cms_podcasts', 'cms_pages', 'cms_events'] as $tableName) {
        $requiredColumns = ['publish_at', 'status', 'created_at', 'deleted_at'];
        $eligible = "deleted_at IS NULL AND status = 'published'";
        if ($tableName !== 'cms_podcasts') {
            $requiredColumns[] = 'unpublish_at';
            $eligible .= ' AND (unpublish_at IS NULL OR unpublish_at > NOW())';
        }
        if (in_array($tableName, $withVisibility, true)) {
            $requiredColumns[] = 'is_published';
            $eligible .= ' AND is_published = 1';
        }
        $missingColumns = cronMissingColumns($pdo, $tableName, $requiredColumns);
        if ($missingColumns !== []) {
            $ok = false;
            cronAppendLog(
                $log,
                "Přeskočeno plánované publikování pro {$tableName}: chybí sloupce " . implode(', ', $missingColumns)
            );
            continue;
        }
        try {
            // Zpracování plánu není redakční úprava. Potlačíme ON UPDATE i při zpoždění cronu.
            $keepUpdated = cronMissingColumns($pdo, $tableName, ['updated_at']) === [] ? ', updated_at = updated_at' : '';
            $statement = $pdo->prepare(
                "UPDATE {$tableName}
                 SET created_at = " . contentPublicationDateSql() . ",
                     publish_at = NULL{$keepUpdated}
                 WHERE publish_at IS NOT NULL AND publish_at <= NOW() AND {$eligible}"
            );
            $statement->execute();
            $totalPublished += $statement->rowCount();
        } catch (\PDOException $e) {
            $ok = false;
            cronAppendLog($log, 'Chyba plánovaného publikování. Zkontrolujte provozní log.');
            koraLog('error', 'Chyba plánovaného publikování', ['code' => $e->getCode()]);
        }
    }
    // Nástěnka potřebuje kromě změny stavu také publikační událost a oznámení.
    try {
        $boardPublished = cronProcessScheduledBoardPublications($pdo);
        if ($boardPublished === null) {
            $ok = false;
            cronAppendLog($log, 'Přeskočeno plánované publikování vývěsky. Ověřte migraci a přístup ke schématu databáze.');
        } else {
            $totalPublished += $boardPublished;
        }
    } catch (Throwable $e) {
        $ok = false;
        cronAppendLog($log, 'Chyba plánovaného publikování nástěnky. Zkontrolujte provozní log.');
        koraLog('error', 'Chyba plánovaného publikování nástěnky', ['code' => $e->getCode()]);
    }
    if ($totalPublished > 0) {
        cronAppendLog($log, "Publikováno {$totalPublished} naplánovaných položek");
    }
    return $ok;
}

/**
 * @param list<string> $log
 */
function cronDailyBackup(PDO $pdo, string $directory, array &$log): bool
{
    if (!koraEnsureDirectory($directory, 0700) || !koraDirectoryOutsideWebRoot($directory) || is_link(rtrim($directory, '/\\'))) {
        cronAppendLog($log, 'Chyba zálohy: zkontrolujte privátní adresář mimo veřejnou složku webu.');
        return false;
    }
    $directory = rtrim($directory, '/\\') . DIRECTORY_SEPARATOR;
    $today = $directory . 'kora_backup_' . date('Y-m-d') . '.sql';
    $lock = is_link($directory . '.kora-sql.lock') ? false : @fopen($directory . '.kora-sql.lock', 'cb');
    if (!$lock) {
        cronAppendLog($log, 'Chyba zálohy: nelze otevřít zámek pro zálohování');
        return false;
    }
    try {
        $busy = 0;
        if (!@flock($lock, LOCK_EX | LOCK_NB, $busy)) {
            if (!$busy) {
                cronAppendLog($log, 'Chyba zálohy: nelze zajistit výhradní zápis');
            }
            return (bool)$busy;
        }
        clearstatcache(true, $today);
        if (!koraDailyBackupComplete($today)) {
            if (is_link($today)) {
                throw new RuntimeException('Cílem zálohy nesmí být odkaz.');
            }
            $part = $today . '.part';
            if (is_link($part) || !cronDeleteFile($part, 'backup_incomplete_delete')) {
                throw new RuntimeException('Dočasný soubor není dostupný.');
            }
            $stream = @fopen($part, 'xb');
            if (!$stream) {
                throw new RuntimeException('Nelze vytvořit dočasnou zálohu.');
            }
            try {
                koraWriteDatabaseBackup($pdo, $stream, koraBackupTableNames($pdo), true);
                if (!@fclose($stream) || !koraBackupHasCompletionMarkers($part) || !@rename($part, $today)) {
                    throw new RuntimeException('Nelze dokončit zálohu.');
                }
            } finally {
                if (is_resource($stream)) {
                    fclose($stream);
                }
                cronDeleteFile($part, 'backup_incomplete_delete');
            }
            cronAppendLog($log, 'Záloha databáze vytvořena: ' . basename($today));
        }

        foreach (glob($directory . 'kora_backup_*.sql') ?: [] as $oldBackup) {
            if ($oldBackup === $today || !koraIsDailyBackupPath($oldBackup) || is_link($oldBackup) || !is_file($oldBackup)) {
                continue;
            }
            $backupMtime = cronFileMtime($oldBackup, 'backup_retention_mtime');
            if ($backupMtime !== null && $backupMtime < (time() - (7 * 86400))) {
                cronDeleteFile($oldBackup, 'backup_retention_delete');
            }
        }
    } catch (Throwable $e) {
        koraLog('error', 'cron database backup failed', ['exception' => get_class($e)]);
        cronAppendLog($log, 'Chyba zálohy: databázi se nepodařilo zálohovat. Zkontrolujte úložiště a přístup k databázi.');
        return false;
    } finally {
        fclose($lock);
    }
    return true;
}

/**
 * @param list<string> $log
 * @param list<string> $issues
 * @param array{processed:int, remaining:int}|null $statistics
 */
function cronRecordResult(PDO $pdo, array &$log, array $issues, ?array $statistics): void
{
    $pdo->beginTransaction();
    try {
        // Dva souběžné běhy nesmějí oznámit dokončení téže dávky dvakrát.
        $previous = $pdo->query("SELECT `key`, value FROM cms_settings
            WHERE `key` IN ('cron_last_result', 'cron_last_run_at') ORDER BY `key` FOR UPDATE")
            ->fetchAll(PDO::FETCH_KEY_PAIR);
        $last = json_decode((string)($previous['cron_last_result'] ?? ''), true, 4);
        $completed = date(DATE_ATOM);
        $result = ['at' => $completed, 'issues' => array_values(array_unique($issues))];
        $finished = false;
        if ($statistics !== null && $statistics['remaining'] > 0) {
            $result['statistics'] = $statistics;
        } elseif ($statistics !== null && is_string($last['at'] ?? null)
            && $last['at'] === ($previous['cron_last_run_at'] ?? null) && is_array($last['issues'] ?? null)) {
            // Starší vydání ukládala rozpracovanou dávku jako problém „statistics“.
            $finished = in_array('statistics', $last['issues'], true)
                || (is_int($last['statistics']['remaining'] ?? null) && $last['statistics']['remaining'] > 0);
        }
        $entries = $log;
        if ($finished) {
            cronAppendLog($entries, statsCleanupMessage($statistics));
        }
        if ($entries !== []) {
            $pdo->prepare("INSERT INTO cms_log (action, detail) VALUES ('cron', ?)")->execute([implode('; ', $entries)]);
        }
        $pdo->prepare("INSERT INTO cms_settings (`key`, value) VALUES ('cron_last_run_at', ?), ('cron_last_result', ?)
                       ON DUPLICATE KEY UPDATE value = VALUES(value)")->execute([$completed, json_encode($result, JSON_THROW_ON_ERROR)]);
        $pdo->commit();
        $log = $entries;
        clearSettingsCache();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

/**
 * @return list<string>
 */
function runKoraCron(PDO $pdo, ?string $backupDirectory = null): array
{
    $log = [];
    $issues = [];
    $publicationOk = cronProcessPublicationSchedules($pdo, $log);
    if (!$publicationOk) {
        $issues[] = 'publishing';
    }
    // 2. Čištění expirovaných rate-limit záznamů; neznámá expirace se zachová.
    try {
        $statement = $pdo->prepare(
            "DELETE FROM cms_rate_limit
             WHERE expires_at <= NOW()"
        );
        $statement->execute();
        $deletedCount = $statement->rowCount();
        if ($deletedCount > 0) {
            cronAppendLog($log, "Smazáno {$deletedCount} expirovaných rate-limit záznamů");
        }
    } catch (\PDOException $e) {
        $issues[] = 'cleanup';
        cronAppendLog($log, 'Chyba čištění rate-limit. Zkontrolujte provozní log.');
        koraLog('error', 'Chyba čištění rate-limit', ['code' => $e->getCode()]);
    }

    // 3. Čištění temp souborů starších než 24 hodin
    $tempDirectory = cronTempDirectory();
    if (is_dir($tempDirectory)) {
        $cleanedFiles = 0;
        foreach (glob($tempDirectory . '*') ?: [] as $tempFile) {
            if (!is_file($tempFile)) {
                continue;
            }
            $tempFileMtime = cronFileMtime($tempFile, 'temp_mtime');
            if ($tempFileMtime === null || $tempFileMtime >= (time() - 86400)) {
                continue;
            }
            if (cronDeleteFile($tempFile, 'temp_delete')) {
                $cleanedFiles++;
            }
        }
        if ($cleanedFiles > 0) {
            cronAppendLog($log, "Smazáno {$cleanedFiles} starých temp souborů");
        }
    }

    // 4. Čištění starých audit logů
    try {
        $statement = $pdo->prepare(
            "DELETE FROM cms_log
             WHERE created_at < DATE_SUB(NOW(), INTERVAL 90 DAY)"
        );
        $statement->execute();
        $deletedCount = $statement->rowCount();
        if ($deletedCount > 0) {
            cronAppendLog($log, "Smazáno {$deletedCount} starých audit log záznamů");
        }
    } catch (\PDOException $e) {
        $issues[] = 'cleanup';
        cronAppendLog($log, 'Chyba čištění logu. Zkontrolujte provozní log.');
        koraLog('error', 'Chyba čištění logu', ['code' => $e->getCode()]);
    }

    // 4b. Čištění starých CSP report logů v privátním úložišti
    $deletedCspReportFiles = cronDeleteOldFiles(cronLogDirectory(), ['csp_reports-*.jsonl'], 30 * 86400);
    if ($deletedCspReportFiles > 0) {
        cronAppendLog($log, "Smazáno {$deletedCspReportFiles} starých CSP report log souborů");
    }

    // 5. Čištění expirovaných zámků obsahu
    try {
        $statement = $pdo->prepare(
            "DELETE FROM cms_content_locks WHERE expires_at < NOW()"
        );
        $statement->execute();
        $deletedCount = $statement->rowCount();
        if ($deletedCount > 0) {
            cronAppendLog($log, "Smazáno {$deletedCount} expirovaných zámků obsahu");
        }
    } catch (\PDOException $e) {
        $issues[] = 'cleanup';
        cronAppendLog($log, 'Chyba čištění zámků obsahu. Zkontrolujte provozní log.');
        koraLog('error', 'Chyba čištění zámků obsahu', ['code' => $e->getCode()]);
    }

    try {
        $expiredBookings = cronCloseExpiredBookings($pdo);
        if (array_sum($expiredBookings) > 0) {
            cronAppendLog($log, 'Rezervace po termínu: dokončeno ' . $expiredBookings['completed']
                . ', zrušeno bez schválení ' . $expiredBookings['cancelled'] . '.');
        }
    } catch (Throwable $e) {
        $issues[] = 'booking_expiry';
        cronAppendLog($log, 'Chyba uzavírání rezervací po termínu. Ověřte migraci a provozní log.');
        koraLog('error', 'Chyba uzavírání rezervací po termínu', ['code' => $e->getCode()]);
    }

    try {
        $reservationReminders = cronProcessReservationReminders($pdo);
        if (isset($reservationReminders['missing_schema'])) {
            $issues[] = 'reservations';
            cronAppendLog($log, 'Přeskočeny připomínky rezervací. Ověřte migraci a přístup ke schématu databáze.');
        }
        if ($reservationReminders['sent'] > 0) {
            cronAppendLog($log, 'Odesláno ' . $reservationReminders['sent'] . ' připomínek rezervací');
        }
        if ($reservationReminders['failed'] > 0) {
            $issues[] = 'reservations';
            cronAppendLog($log, 'Nepodařilo se odeslat ' . $reservationReminders['failed'] . ' připomínek rezervací');
        }
    } catch (Throwable $e) {
        $issues[] = 'reservations';
        cronAppendLog($log, 'Chyba připomínek rezervací. Zkontrolujte provozní log.');
        koraLog('error', 'Chyba připomínek rezervací', ['code' => $e->getCode()]);
    }

    try {
        $shopIssues = shopCron($pdo);
        if ($shopIssues !== []) {
            $issues = array_merge($issues, $shopIssues);
            cronAppendLog($log, 'Digitální obchod: zkontrolujte párování plateb a odesílání objednávek.');
        }
    } catch (\Throwable $e) {
        $issues[] = 'shop';
        cronAppendLog($log, 'Digitální obchod: zpracování se nezdařilo; ověřte nastavení a stav objednávek.');
    }

    // Čištění vyřízených zpráv chatu
    $chatRetentionDays = chatRetentionDays();
    if ($chatRetentionDays > 0) {
        try {
            $chatRetentionCutoff = date('Y-m-d H:i:s', time() - ($chatRetentionDays * 86400));
            $expiredChatIdsStmt = $pdo->prepare(
                "SELECT id
                 FROM cms_chat
                 WHERE status = 'handled'
                   AND updated_at < ?"
            );
            $expiredChatIdsStmt->execute([$chatRetentionCutoff]);
            $expiredChatIds = array_map('intval', $expiredChatIdsStmt->fetchAll(PDO::FETCH_COLUMN));

            if ($expiredChatIds !== []) {
                $deletedChatCount = 0;
                foreach ($expiredChatIds as $expiredChatId) {
                    if (deleteChatMessage($pdo, $expiredChatId, $chatRetentionCutoff)) {
                        $deletedChatCount++;
                    }
                }
                cronAppendLog($log, 'Smazáno ' . $deletedChatCount . ' starých vyřízených chat zpráv');
            }
        } catch (\Throwable $e) {
            $issues[] = 'cleanup';
            cronAppendLog($log, 'Chyba čištění chat zpráv. Zkontrolujte provozní log.');
            koraLog('error', 'Chyba čištění chat zpráv', ['code' => $e->getCode()]);
        }
    }

    $statistics = statsCleanupReport();
    if ($statistics === null || $statistics['remaining'] > 0) {
        if ($statistics === null || $statistics['processed'] === 0) {
            $issues[] = 'statistics';
        }
        cronAppendLog($log, statsCleanupMessage($statistics));
    }

    if (!cronDailyBackup($pdo, $backupDirectory ?? cronBackupDirectory(), $log)) {
        $issues[] = 'backup';
    }

    try {
        $integrity = integrityMonitoringState(__DIR__, koraStoragePath('integrity/snapshot.json'), time(), true);
        if (in_array($integrity['status'], ['invalid', 'unreadable', 'failed'], true)) {
            $issues[] = 'integrity';
        }
    } catch (Throwable $exception) {
        $issues[] = 'integrity';
        koraLog('error', 'cron integrity check unavailable', ['exception' => get_class($exception)]);
    }

    try {
        cronRecordResult($pdo, $log, $issues, $statistics);
    } catch (\Throwable $e) {
        cronAppendLog($log, 'Chyba uložení výsledku cronu. Zkontrolujte provozní log.');
        koraLog('error', 'Chyba uložení výsledku cronu', ['code' => $e->getCode()]);
    }

    return $log;
}

$currentScript = realpath($_SERVER['SCRIPT_FILENAME'] ?? '') ?: '';
$isDirectRun = $currentScript === __FILE__;

if ($isDirectRun) {
    $isCli = PHP_SAPI === 'cli';

    if (!$isCli) {
        sendNoStoreNoIndexHeaders();
        sendContentTypeNoSniffHeaders('text/plain; charset=UTF-8');
        requireHttpMethods(['GET', 'POST']);
        $token = $_SERVER['HTTP_X_KORA_CRON_TOKEN'] ?? $_GET['token'] ?? '';
        $configToken = defined('CRON_TOKEN') ? trim((string)CRON_TOKEN) : '';
        if ($configToken === '' || !is_string($token) || !hash_equals($configToken, trim($token))) {
            http_response_code(403);
            echo 'Forbidden';
            exit;
        }
    }

    $pdo = db_connect();
    $log = runKoraCron($pdo);

    if ($log !== []) {
        if ($isCli) {
            foreach ($log as $line) {
                echo $line . PHP_EOL;
            }
        } else {
            echo implode("\n", $log) . "\n";
        }
    } else {
        if ($isCli) {
            echo "Žádné úlohy k provedení." . PHP_EOL;
        } else {
            echo "OK\n";
        }
    }
}
