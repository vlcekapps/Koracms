<?php

require_once __DIR__ . '/../db.php';
requireCapability('newsletter_manage', 'Přístup odepřen. Pro správu odběratelů newsletteru nemáte potřebné oprávnění.');
requireModuleEnabled('newsletter');

// Keep the legacy route delete-only and reuse the same checks as the detail form.
$_POST['action'] = 'delete';
require __DIR__ . '/newsletter_subscriber_action.php';
