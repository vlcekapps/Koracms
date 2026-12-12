<?php

declare(strict_types=1);

/**
 * @param array{cookie:string} $adminSession
 * @return list<string>
 */
function rcMaintenanceHttpChecks(PDO $pdo, string $baseUrl, array $adminSession): array
{
    $root = $baseUrl . BASE_URL;
    $keys = ['maintenance_mode', 'maintenance_text', 'module_blog'];
    $original = $pdo->query("SELECT `key`, value FROM cms_settings
        WHERE `key` IN ('maintenance_mode', 'maintenance_text', 'module_blog')")->fetchAll(PDO::FETCH_KEY_PAIR);
    $issues = [];
    $check = static function (bool $ok, string $message) use (&$issues): void {
        if (!$ok) {
            $issues[] = $message;
        }
    };
    $temporary = static fn(array $response): bool => httpIntegrationStatusCode($response) === 503
        && httpIntegrationHeaderContains($response, 'Retry-After', '3600')
        && httpIntegrationHeaderContains($response, 'Cache-Control', 'no-store')
        && httpIntegrationHeaderContains($response, 'X-Robots-Tag', 'noindex')
        && httpIntegrationHeaderContains($response, 'X-Content-Type-Options', 'nosniff');
    $email = 'maintenance-' . bin2hex(random_bytes(7)) . '@example.invalid';
    $id = 0;
    try {
        $pdo->prepare("INSERT INTO cms_users (email, password, first_name, last_name, role, is_superadmin, is_confirmed)
            VALUES (?, ?, 'RC', 'Maintenance', 'public', 0, 1)")
            ->execute([$email, password_hash(bin2hex(random_bytes(24)), PASSWORD_DEFAULT)]);
        $id = (int)$pdo->lastInsertId();
        $account = koraPrimeTestSession(['cms_logged_in' => true, 'cms_user_id' => $id,
            'cms_user_role' => 'public', 'cms_superadmin' => false]);
        saveSetting('maintenance_mode', '0');
        $profile = fetchUrl($root . '/public_profile.php', $account['cookie'], 0);
        $check(httpIntegrationStatusCode($profile) === 200 && str_contains($profile['body'], $email),
            'testovací veřejný účet není přihlášen');
        saveSetting('maintenance_text', "Probíhá <test>\nDěkujeme.");
        saveSetting('maintenance_mode', '1');
        foreach (['návštěvník' => '', 'zákazník' => $account['cookie']] as $role => $cookie) {
            $page = fetchUrl($root . '/index.php', $cookie, 0);
            $check($temporary($page) && str_contains($page['body'], 'href="#obsah"')
                && str_contains($page['body'], 'id="obsah" class="maintenance-box" tabindex="-1"')
                && str_contains($page['body'], "Probíhá &lt;test&gt;\nDěkujeme."),
                $role . ': chybí přístupná stránka údržby nebo dočasné hlavičky');
        }
        saveSetting('maintenance_text', '  ');
        $fallback = fetchUrl($root . '/index.php', '', 0, 'facebookexternalhit/1.1');
        $check($temporary($fallback) && str_contains($fallback['body'], 'Zkuste to prosím později.'),
            'prázdná zpráva nebo hlavičky údržby pro sociální náhled');
        $settings = fetchUrl($root . '/admin/settings.php', $adminSession['cookie'], 0);
        foreach (['maintenance-mode-help', 'maintenance-text-help'] as $help) {
            $check(httpIntegrationStatusCode($settings) === 200
                && str_contains($settings['body'], 'aria-describedby="' . $help . '"')
                && substr_count($settings['body'], 'id="' . $help . '"') === 1,
                'chybí vazba na nápovědu ' . $help);
        }
        foreach (['/sitemap.php', '/feed.php', '/podcast/feed.php?slug=missing', '/appmarket/download.php'] as $path) {
            $response = fetchUrl($root . $path, '', 0);
            $check($temporary($response) && httpIntegrationHeaderContains($response, 'Content-Type', 'text/plain'),
                'údržba nepozastavila výstup ' . $path);
        }
        foreach (['appmarket/update', 'appmarket/update_v2', 'appmarket/update_v3', 'appmarket/publish', 'podcast/chapters'] as $service) {
            $url = $root . '/' . $service . '.php';
            $response = $service === 'appmarket/publish' ? postRawUrl($url, '{}') : fetchUrl($url, '', 0);
            $check($temporary($response) && httpIntegrationHeaderContains($response, 'Content-Type', 'application/json')
                && (json_decode($response['body'], true)['error'] ?? '') === 'maintenance',
                'neplatná JSON odpověď během údržby ' . $service);
        }
        $head = requestRawUrl('HEAD', $root . '/feed.php');
        $check($temporary($head) && $head['body'] === '', 'HEAD při údržbě');
        $check(httpIntegrationStatusCode(postRawUrl($root . '/feed.php', '')) === 405, 'RSS přijalo POST při údržbě');
        $preview = fetchUrl($root . '/sitemap.php', $adminSession['cookie'], 0);
        $check(httpIntegrationStatusCode($preview) === 200 && str_contains($preview['body'], '<urlset')
            && httpIntegrationHeaderContains($preview, 'Cache-Control', 'no-store')
            && httpIntegrationHeaderContains($preview, 'X-Robots-Tag', 'noindex'), 'neplatný redakční náhled při údržbě');
        saveSetting('maintenance_mode', '0');
        saveSetting('module_blog', '0');
        $blog = (string)$pdo->query('SELECT slug FROM cms_blogs ORDER BY id LIMIT 1')->fetchColumn();
        foreach (['blog=' . rawurlencode($blog), 'blog%5B%5D=bad', 'tag%5B%5D=bad', 'category%5B%5D=bad'] as $query) {
            $response = fetchUrl($root . '/feed.php?' . $query, '', 0);
            $check(httpIntegrationStatusCode($response) === 404
                && httpIntegrationHeaderContains($response, 'Cache-Control', 'no-store'), 'RSS neodmítlo filtr ' . $query);
        }
        $rss = fetchUrl($root . '/feed.php', '', 0);
        $check(httpIntegrationStatusCode($rss) === 200 && $rss['body'] !== ''
            && (new DOMDocument())->loadXML($rss['body'], LIBXML_NONET), 'neplatný obecný RSS kanál bez blogu');
    } finally {
        foreach ($keys as $key) {
            if (array_key_exists($key, $original)) {
                saveSetting($key, (string)$original[$key]);
            } else {
                $pdo->prepare('DELETE FROM cms_settings WHERE `key` = ?')->execute([$key]);
            }
        }
        clearSettingsCache();
        $pdo->prepare('DELETE FROM cms_users WHERE id = ? AND email = ?')->execute([$id, $email]);
    }
    return $issues;
}
