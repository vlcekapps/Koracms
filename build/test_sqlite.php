<?php

declare(strict_types=1);

// Prefer the driver's API on PHP 8.4+. PDO's SQLite-specific method is deprecated from 8.5.
if (class_exists(\Pdo\Sqlite::class)) {
    class KoraTestSqlite extends \Pdo\Sqlite
    {
    }
} else {
    class KoraTestSqlite extends PDO
    {
        public function createFunction(string $name, callable $callback, int $arguments = -1, int $flags = 0): bool
        {
            return $this->sqliteCreateFunction($name, $callback, $arguments, $flags);
        }
    }
}
