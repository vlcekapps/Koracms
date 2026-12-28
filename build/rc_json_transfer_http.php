<?php

declare(strict_types=1);

require_once __DIR__ . '/../lib/json_transfer.php';

/**
 * @param array{cookie:string,csrf:string} $adminSession
 * @return list<string>
 */
function rcJsonTransferHttpChecks(PDO $pdo, string $baseUrl, array $adminSession): array
{
    $issues = [];
    $temporaryFiles = [];
    $admin = $baseUrl . BASE_URL . '/admin/';
    $key = 'rc_transfer_' . bin2hex(random_bytes(6));
    $email = $key . '@example.test';
    $pending = $key . '-pending@example.test';
    $tables = ['subscribers' => 'cms_subscribers', 'board_subscribers' => 'cms_board_subscribers'];
    $fixture = ['site' => 'cms', 'version' => 11, 'shop_categories' => [], 'shop_products' => [],
        'settings' => [['key' => $key, 'value' => 'foreign']]];
    $tokens = [];
    $staffEmail = $key . '-staff@example.test';
    try {
        $pdo->prepare('INSERT INTO cms_settings (`key`, value) VALUES (?, ?)')->execute([$key, 'local']);
        foreach ($tables as $section => $table) {
            $insert = $pdo->prepare("INSERT INTO $table (email,token,confirmed) VALUES (?,?,?)");
            foreach ([$email => 1, $pending => 0] as $address => $confirmed) {
                $token = bin2hex(random_bytes(32));
                $insert->execute([$address, $token, $confirmed]);
                $tokens[] = $token;
                $fixture[$section][] = ['id' => (int)$pdo->lastInsertId(), 'email' => $address, 'token' => $token,
                    'confirmed' => $confirmed, 'all_categories' => 1];
            }
        }
        foreach ([false, true] as $optIn) {
            $fields = ['csrf_token' => $adminSession['csrf'], 'confirm_json_export' => '1'];
            if ($optIn) {
                $fields += ['confirm_export_subscriptions' => '1', 'confirm_export_shop' => '1'];
            }
            $response = postUrl($admin . 'export.php', $fields, $adminSession['cookie'], 0);
            $result = json_decode($response['body'], true);
            if (!is_array($result) || ($result['version'] ?? 0) !== 12 || !is_array($result['settings'] ?? null)
                || array_diff(array_column($result['settings'], 'key'), array_keys(jsonTransferSettingLimits()))
                || $optIn !== isset($result['shop_payment_methods'])
                || (!$optIn && ($result['board_subscriber_categories'] ?? null) !== [])) {
                $issues[] = 'Export neoddělil přenositelná nastavení, vazby a katalog obchodu.';
                continue;
            }
            foreach (array_keys($tables) as $section) {
                $rows = $result[$section] ?? null;
                if (!is_array($rows) || (!$optIn && $rows !== []) || array_column($rows, 'token') !== []
                    || in_array($pending, array_column($rows, 'email'), true)
                    || $optIn !== in_array($email, array_column($rows, 'email'), true)) {
                    $issues[] = 'Export má přenášet jen vyžádané potvrzené adresy bez tokenů: ' . $section;
                }
            }
        }
        foreach ($tables as $table) {
            $pdo->prepare("DELETE FROM $table WHERE email IN (?,?)")->execute([$email, $pending]);
        }
        $path = httpIntegrationCreateTempFile('rc-transfer-', json_encode($fixture, JSON_THROW_ON_ERROR), $temporaryFiles);
        $pdo->prepare("INSERT INTO cms_users (email,password,first_name,last_name,role,is_superadmin,is_confirmed)
            VALUES (?,?,'RC','Transfer','collaborator',0,1)")
            ->execute([$staffEmail, password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT)]);
        $staff = koraPrimeTestSession(['cms_logged_in' => true, 'cms_user_id' => (int)$pdo->lastInsertId(),
            'cms_user_role' => 'collaborator', 'cms_superadmin' => false]);
        $restrictedExport = postUrl($admin . 'export.php', ['csrf_token' => $staff['csrf'],
            'confirm_json_export' => '1', 'confirm_export_shop' => '1'], $staff['cookie'], 0);
        $restricted = json_decode($restrictedExport['body'], true);
        if (($restricted['site'] ?? null) !== 'cms' || array_intersect(['shop_categories', 'shop_products',
            'shop_tax_rules', 'shop_payment_methods', 'appmarket_apps', 'appmarket_releases',
            'appmarket_certificates', 'appmarket_screenshots'], array_keys($restricted))) {
            $issues[] = 'Správce obsahu nesmí získat katalog obchodu nebo Appmarketu.';
        }
        // A restricted section must be dropped before even validating or writing rows.
        $restrictedPath = httpIntegrationCreateTempFile('rc-scope-', json_encode([
            'site' => 'cms', 'shop_categories' => 'invalid', 'appmarket_apps' => 'invalid',
        ], JSON_THROW_ON_ERROR), $temporaryFiles);
        $skipped = postMultipartUrl($admin . 'import.php', ['csrf_token' => $staff['csrf'],
            'confirm_json_import' => '1', 'confirm_import_shop' => '1'], [
                'import_file' => ['path' => $restrictedPath, 'filename' => 'scope.json', 'type' => 'application/json'],
            ], $staff['cookie'], 0);
        if (httpIntegrationStatusCode($skipped) !== 200 || !str_contains($skipped['body'], 'id="import-result-title"')
            || !str_contains($skipped['body'], 'Obchod: vynecháno') || !str_contains($skipped['body'], 'Appmarket: vynecháno')
            || str_contains($skipped['body'], 'name="confirm_import_shop"')) {
            $issues[] = 'Přenos nesmí zpracovat nepovolené sekce ani po vynucení volby ve formuláři.';
        }
        $local = [];
        foreach ([false, true, true] as $optIn) {
            $fields = ['csrf_token' => $adminSession['csrf'], 'confirm_json_import' => '1'];
            if ($optIn) {
                $fields += ['confirm_import_settings' => '1', 'confirm_import_subscriptions' => '1', 'confirm_import_shop' => '1'];
            }
            $response = postMultipartUrl($admin . 'import.php', $fields, [
                'import_file' => ['path' => $path, 'filename' => 'old.json', 'type' => 'application/json'],
            ], $adminSession['cookie'], 0);
            if (httpIntegrationStatusCode($response) !== 200 || !str_contains($response['body'], 'id="import-result-title"')
                || httpIntegrationSettingValue($pdo, $key) !== 'local') {
                $issues[] = 'Přenos ze staršího JSON změnil místní nastavení nebo neoznámil výsledek.';
            }
            foreach ($tables as $table) {
                $query = $pdo->prepare("SELECT email,token FROM $table WHERE email IN (?,?)");
                $query->execute([$email, $pending]);
                $rows = $query->fetchAll(PDO::FETCH_KEY_PAIR);
                if (!$optIn && $rows !== []) {
                    $issues[] = 'Import přenesl adresy bez souhlasu.';
                }
                if ($optIn) {
                    $token = $rows[$email] ?? '';
                    if (count($rows) !== 1 || strlen($token) !== 64 || in_array($token, $tokens, true)
                        || (isset($local[$table]) && $local[$table] !== $token)) {
                        $issues[] = 'Přenos musí vytvořit nový místní token jen jednou a přeskočit nepotvrzený odběr: ' . $table;
                    }
                    $local[$table] = $token;
                }
            }
        }
    } finally {
        $pdo->prepare("DELETE FROM cms_users WHERE email=? AND role='collaborator' AND is_superadmin=0")->execute([$staffEmail]);
        foreach ($tables as $table) {
            $pdo->prepare("DELETE FROM $table WHERE email IN (?,?)")->execute([$email, $pending]);
        }
        $pdo->prepare('DELETE FROM cms_settings WHERE `key`=?')->execute([$key]);
        foreach ($temporaryFiles as $path) {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }
    return $issues;
}
