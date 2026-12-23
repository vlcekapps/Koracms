<?php

require_once __DIR__ . '/../db.php';
requireCapability('settings_manage', 'Přístup odepřen.');
require_once dirname(__DIR__) . '/lib/widget_admin.php';
requireHttpMethods(['POST']);
verifyCsrf();

$target = BASE_URL . '/admin/widgets.php';

$type = $_POST['widget_type'] ?? null;
$zone = $_POST['zone'] ?? null;
$available = availableWidgetTypes();
if (!is_string($type) || !is_string($zone) || !isset($available[$type], widgetZoneDefinitions()[$zone])) {
    header('Location: ' . $target . '?error=add');
    exit;
}

$pdo = db_connect();
try {
    $pdo->beginTransaction();
    $position = nextWidgetPosition($pdo, $zone);
    $pdo->prepare("INSERT INTO cms_widgets (zone, widget_type, title, settings, sort_order) VALUES (?, ?, ?, '{}', ?)")
        ->execute([$zone, $type, $available[$type]['default_title'], $position]);
    $added = (int)$pdo->lastInsertId();
    logAction('widget_add', "type={$type} zone={$zone} id={$added}");
    $pdo->commit();
    header('Location: ' . $target . '?zone=' . rawurlencode($zone) . '&added=' . $added . '#widget-item-' . $added);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    widgetLogError('add', $zone, $e, 0, $type);
    header('Location: ' . $target . '?error=add');
}
exit;
