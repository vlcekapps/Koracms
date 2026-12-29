<?php

require_once __DIR__ . '/../db.php';
sendNoStoreNoIndexHeaders();

handleAccountLogout(requireHttpMethods(['GET', 'POST']), true);
