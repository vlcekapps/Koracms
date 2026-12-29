<?php

require_once __DIR__ . '/layout.php';
requireSuperAdmin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . BASE_URL . '/admin/themes.php');
    exit;
}

verifyCsrf();

$previewAction = is_string($_POST['preview_action'] ?? null) ? trim($_POST['preview_action']) : '';
$redirectTarget = internalRedirectTarget(
    is_string($_POST['redirect_target'] ?? null) ? $_POST['redirect_target'] : '',
    BASE_URL . '/admin/themes.php'
);

if ($previewAction === 'clear') {
    $preview = themePreviewData();
    if ($preview === [] || ($_POST['preview_id'] ?? null) !== $preview['id']) {
        $_SESSION['theme_admin_flash'] = ['Tento náhled už skončil. Novější náhled se nezměnil.', true];
        header('Location: ' . BASE_URL . '/admin/themes.php', true, 303);
        exit;
    }
    clearThemePreview();
    logAction('theme_preview_stop');
}

header('Location: ' . $redirectTarget);
exit;
