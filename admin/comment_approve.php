<?php

require_once __DIR__ . '/../db.php';
requireLogin(BASE_URL . '/admin/login.php');

// Keep the legacy address, not a second implementation of moderation.
$_POST['action'] = 'approve';
// Legacy forms omitted the state. Never replace a conflicting snapshot with "pending".
$_POST['expected_status'] = ($_POST['expected_status'] ?? 'pending') === 'pending' ? 'pending' : null;
require __DIR__ . '/comment_action.php';
