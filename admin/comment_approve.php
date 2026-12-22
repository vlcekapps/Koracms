<?php

require_once __DIR__ . '/../db.php';
requireLogin(BASE_URL . '/admin/login.php');

// Keep the legacy address, not a second implementation of moderation.
$_POST['action'] = 'approve';
$_POST['expected_status'] = 'pending';
require __DIR__ . '/comment_action.php';
