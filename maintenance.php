<?php
/**
 * Stránka údržby – zobrazí se návštěvníkům, pokud je zapnut maintenance_mode.
 * Může být includována přes checkMaintenanceMode() nebo otevřena přímo.
 */
if (!function_exists('getSetting')) {
    require_once __DIR__ . '/db.php';
}

$_siteName = getSetting('site_name', 'Kora CMS');
$_msg = trim(getSetting('maintenance_text', ''));
if ($_msg === '') {
    $_msg = 'Zkuste to prosím později. Děkujeme za trpělivost.';
}

if (!headers_sent()) {
    sendMaintenanceHeaders();
    header('Content-Type: text/html; charset=UTF-8');
}
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'HEAD') {
    exit;
}
?><!DOCTYPE html>
<html lang="cs">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Údržba – <?= h($_siteName) ?></title>
<?= standaloneStylesheetTag() ?>
</head>
<body class="standalone-page standalone-page--maintenance">
<a href="#obsah" class="skip-link">Přeskočit na obsah</a>
<main id="obsah" class="maintenance-box" tabindex="-1">
  <h1>Probíhá údržba</h1>
  <p><?= h($_msg) ?></p>
</main>
</body>
</html>
