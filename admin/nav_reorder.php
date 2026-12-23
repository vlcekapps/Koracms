<?php

require_once __DIR__ . '/../db.php';
requireCapability('settings_manage', 'Přístup odepřen. Pro správu hlavní navigace nemáte potřebné oprávnění.');
requireHttpMethods(['GET', 'HEAD', 'POST']);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
}

header('Location: ' . BASE_URL . '/admin/menu.php?module_positions=1', true, 303);
exit;
