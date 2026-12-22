<?php

require_once __DIR__ . '/../db.php';
requireCapability('messages_manage', 'Přístup odepřen. Pro správu chat zpráv nemáte potřebné oprávnění.');
requireModuleEnabled('chat');

// Delegate POST, CSRF, revision and confirmation checks to the canonical action.
$_POST['action'] = 'delete';
require __DIR__ . '/chat_action.php';
