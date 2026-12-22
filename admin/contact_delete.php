<?php

require_once __DIR__ . '/../db.php';
requireCapability('messages_manage', 'Přístup odepřen. Pro správu kontaktních zpráv nemáte potřebné oprávnění.');

// The legacy URL shares the confirmation and revision checks with the inbox.
$_POST['action'] = 'delete';
require __DIR__ . '/contact_action.php';
