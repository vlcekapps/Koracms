<?php

// Sdílené helpery pro SQL zálohy.

function koraSqlIdentifierAllowed(string $identifier): bool
{
    return preg_match('/\A[A-Za-z0-9_]+\z/', $identifier) === 1;
}

function koraSqlQuoteIdentifier(string $identifier): string
{
    if (!koraSqlIdentifierAllowed($identifier)) {
        throw new InvalidArgumentException('Neplatný SQL identifikátor pro zálohu.');
    }

    return '`' . $identifier . '`';
}

/**
 * @param array<int, string> $identifiers
 */
function koraSqlQuoteIdentifierList(array $identifiers): string
{
    return implode(', ', array_map('koraSqlQuoteIdentifier', $identifiers));
}

/**
 * @return list<string>
 */
function koraBackupTableNames(PDO $pdo): array
{
    $tables = [];
    foreach ($pdo->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_COLUMN) as $tableName) {
        $tableName = (string)$tableName;
        if (!str_starts_with($tableName, 'cms_') || !koraSqlIdentifierAllowed($tableName)) {
            continue;
        }

        $tables[] = $tableName;
    }

    return $tables;
}

function koraSqlCreateTableStatement(PDO $pdo, string $tableName): string
{
    $quotedTableName = koraSqlQuoteIdentifier($tableName);
    $createTableStmt = $pdo->query("SHOW CREATE TABLE {$quotedTableName}");
    if (!$createTableStmt instanceof PDOStatement) {
        throw new RuntimeException('Nepodařilo se načíst definici tabulky pro zálohu.');
    }

    $createTable = $createTableStmt->fetch(PDO::FETCH_ASSOC);
    if (!is_array($createTable) || !isset($createTable['Create Table']) || !is_string($createTable['Create Table'])) {
        throw new RuntimeException('Nepodařilo se načíst definici tabulky pro zálohu.');
    }

    return $createTable['Create Table'];
}

function koraSqlQuoteValue(PDO $pdo, mixed $value): string
{
    if ($value === null) {
        return 'NULL';
    }

    $quotedValue = $pdo->quote((string)$value);
    if (!is_string($quotedValue)) {
        throw new RuntimeException('Nepodařilo se bezpečně escapovat hodnotu pro zálohu.');
    }

    return $quotedValue;
}

/**
 * @param callable(string): void $write
 */
function koraSqlWriteTableDump(PDO $pdo, string $tableName, callable $write): void
{
    $quotedTableName = koraSqlQuoteIdentifier($tableName);

    $write("DROP TABLE IF EXISTS {$quotedTableName};\n");
    $write(koraSqlCreateTableStatement($pdo, $tableName) . ";\n\n");

    // DEFAULT_GENERATED marks ordinary writable defaults, not computed columns.
    $columns = $pdo->query("SHOW FULL COLUMNS FROM {$quotedTableName}");
    $columnNames = [];
    foreach ($columns->fetchAll(PDO::FETCH_ASSOC) as $column) {
        if (preg_match('/\b(?:VIRTUAL|STORED|PERSISTENT)\s+GENERATED\b/i', $column['Extra']) !== 1) {
            $columnNames[] = $column['Field'];
        }
    }
    if ($columnNames === []) {
        throw new RuntimeException('Pro zálohu chybí zapisovatelné sloupce.');
    }
    $quotedColumnNames = koraSqlQuoteIdentifierList($columnNames);
    $rows = $pdo->query("SELECT {$quotedColumnNames} FROM {$quotedTableName}");
    try {
        while (($row = $rows->fetch(PDO::FETCH_NUM)) !== false) {
            $values = [];
            foreach ($row as $value) {
                $values[] = koraSqlQuoteValue($pdo, $value);
            }
            $write("INSERT INTO {$quotedTableName} ({$quotedColumnNames}) VALUES (" . implode(', ', $values) . ");\n");
        }
        $write("\n");
    } finally {
        $rows->closeCursor();
    }
}

const KORA_BACKUP_END = "SET FOREIGN_KEY_CHECKS = 1;\n";

/** @param resource $stream */
function koraBackupWrite($stream, string $sql): void
{
    while ($sql !== '') {
        $written = @fwrite($stream, $sql);
        if (!$written) {
            throw new RuntimeException('Nezdařil se zápis SQL zálohy.');
        }
        $sql = substr($sql, $written);
    }
}

function koraBackupBufferAttribute(): int
{
    // PDO driver-specific constants moved to Pdo\Mysql; keep PHP 8.0 compatibility.
    $name = 'Pdo\Mysql::ATTR_USE_BUFFERED_QUERY';
    return defined($name) ? constant($name) : PDO::MYSQL_ATTR_USE_BUFFERED_QUERY;
}

/**
 * @param resource $stream
 * @param list<string> $tables
 */
function koraWriteDatabaseBackup(PDO $pdo, $stream, array $tables, bool $automatic = false): void
{
    if ($tables === [] || $pdo->inTransaction()) {
        throw new RuntimeException('Zálohu databáze nelze zahájit.');
    }

    $write = static function (string $sql) use ($stream): void {
        koraBackupWrite($stream, $sql);
    };
    $prefix = $automatic ? "-- Kora CMS auto-backup " : "-- Kora CMS database backup\n-- Generated: ";
    $write($prefix . date('Y-m-d H:i:s') . "\nSET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS = 0;\n\n");

    // Stream InnoDB rows from one snapshot without retaining entire tables in memory.
    $attribute = koraBackupBufferAttribute();
    $buffered = $pdo->getAttribute($attribute);
    $pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
    $pdo->beginTransaction();
    try {
        $pdo->setAttribute($attribute, false);
        foreach ($tables as $tableName) {
            if (!str_starts_with($tableName, 'cms_')) {
                throw new InvalidArgumentException('Neplatná tabulka pro zálohu.');
            }
            koraSqlWriteTableDump($pdo, $tableName, $write);
        }
        $pdo->commit();
    } finally {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $pdo->setAttribute($attribute, $buffered);
    }

    $write(KORA_BACKUP_END);
    if (!@fflush($stream)) {
        throw new RuntimeException('Zálohu se nepodařilo dokončit.');
    }
}

function koraIsDailyBackupPath(string $path): bool
{
    return preg_match('/\Akora_backup_\d{4}-\d{2}-\d{2}\.sql\z/', basename($path)) === 1;
}

// A cheap completion check, not a substitute for testing restoration.
function koraDailyBackupComplete(string $path): bool
{
    return koraIsDailyBackupPath($path) && koraBackupHasCompletionMarkers($path);
}

function koraBackupHasCompletionMarkers(string $path): bool
{
    if (is_link($path) || !is_file($path)) {
        return false;
    }
    $stream = @fopen($path, 'rb');
    if (!$stream) {
        return false;
    }
    try {
        return str_starts_with((string)fgets($stream, 80), '-- Kora CMS auto-backup ')
            && fseek($stream, -strlen(KORA_BACKUP_END), SEEK_END) === 0
            && fread($stream, strlen(KORA_BACKUP_END)) === KORA_BACKUP_END;
    } finally {
        fclose($stream);
    }
}
