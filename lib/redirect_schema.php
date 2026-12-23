<?php

declare(strict_types=1);

function upgradeRedirectIndex(PDO $pdo): bool
{
    // Replace the prefix index in one ALTER, never leave a window without uniqueness.
    $redirectIndex = $pdo->query("SHOW INDEX FROM cms_redirects WHERE Key_name = 'uq_redirects_old_path'")->fetch(PDO::FETCH_ASSOC);
    $redirectColumn = $pdo->query("SHOW FULL COLUMNS FROM cms_redirects LIKE 'old_path'")->fetch(PDO::FETCH_ASSOC);
    if (!$redirectIndex || $redirectIndex['Sub_part'] !== null || (int)$redirectIndex['Non_unique'] !== 0
        || ($redirectColumn['Collation'] ?? '') !== 'utf8mb4_bin') {
        $dropRedirectIndex = $redirectIndex ? 'DROP INDEX uq_redirects_old_path, ' : '';
        $pdo->exec("ALTER TABLE cms_redirects ROW_FORMAT=DYNAMIC, {$dropRedirectIndex}
            MODIFY COLUMN old_path VARCHAR(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
            ADD UNIQUE KEY uq_redirects_old_path (old_path)");
        return true;
    }
    return false;
}
