<?php

require_once __DIR__ . '/../db.php';
checkMaintenanceMode();

if (!isModuleEnabled('appmarket')) {
    header('Location: ' . BASE_URL . '/index.php');
    exit;
}

$slug = appmarketCatalogSlug($_GET['slug'] ?? null);
$versionCode = appmarketCatalogVersionCode($_GET['version_code'] ?? null);
$pdo = db_connect();
$app = appmarketFindPublicAppBySlug($pdo, $slug);
$release = $app !== null && $versionCode !== null
    ? appmarketFindPublicRelease($pdo, (int)$app['id'], $versionCode)
    : null;
if ($app === null || $release === null || !appmarketPrivateStorageIsSafe() || !appmarketCatalogFileAvailable($release)) {
    renderPublicNotFoundPage([
        'title' => 'Vydání nenalezeno',
        'meta' => [
            'url' => $versionCode !== null
                ? appmarketReleaseUrl($slug, $versionCode)
                : appmarketAppUrl($slug),
        ],
        'body_class' => 'page-appmarket-release-not-found',
    ]);
}

$latestStmt = $pdo->prepare(
    "SELECT r.*
     FROM cms_appmarket_releases r
     WHERE r.app_id = ?
       AND r.release_channel = ?
       AND r.platform = ?
       AND r.version_code > ?
       AND " . appmarketReleasePublicVisibilitySql('r') . "
     ORDER BY r.version_code DESC, r.id DESC"
);
$latestStmt->execute([(int)$app['id'], $release['release_channel'], $release['platform'], $release['version_code']]);
$latestRelease = $release;
while ($candidateRelease = $latestStmt->fetch()) {
    $candidateRelease = appmarketCatalogRelease($candidateRelease);
    if ($candidateRelease !== null && appmarketCatalogFileAvailable($candidateRelease)) {
        $latestRelease = $candidateRelease;
        break;
    }
}
if (!isset($_SESSION['cms_user_id'])) {
    trackPageView('appmarket_release', (int)$release['id']);
}
$siteName = getSetting('site_name', 'Kora CMS');
renderPublicPage([
    'title' => (string)$app['name'] . ' ' . (string)$release['version_name']
        . ' (' . (string)$release['platform_label'] . ') - ' . $siteName,
    'meta' => [
        'title' => (string)$app['name'] . ' ' . (string)$release['version_name']
            . ' (' . (string)$release['platform_label'] . ') - ' . $siteName,
        'description' => 'Vydání aplikace ' . (string)$app['name'] . ' pro ' . (string)$release['platform_label']
            . ': systémové požadavky, SHA-256 souboru a seznam změn.',
        'url' => appmarketReleaseUrl($app, (int)$release['version_code']),
        'type' => 'article',
    ],
    'view' => 'modules/appmarket-release',
    'view_data' => [
        'app' => $app,
        'release' => $release,
        'latestRelease' => $latestRelease,
    ],
    'current_nav' => 'appmarket',
    'body_class' => 'page-appmarket-release',
    'page_kind' => 'detail',
    'admin_edit_url' => BASE_URL . '/admin/appmarket.php?app_id=' . (int)$app['id'],
]);
