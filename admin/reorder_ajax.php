<?php

/**
 * Staré otevřené editory nesmějí obejít kontrolu aktuálního pořadí.
 */
require_once __DIR__ . '/../db.php';
requireLogin(BASE_URL . '/admin/login.php');

sendAdminJsonHeaders();

/**
 * @param array<string,mixed> $payload
 */
function reorderJsonResponse(array $payload, int $statusCode = 200): void
{
    sendJsonResponse($payload, $statusCode);
}

requireJsonHttpMethods(['POST'], ['ok' => false]);

reorderJsonResponse(['ok' => false, 'error' => 'Obnovte stránku a použijte Uložit pořadí.'], 409);
