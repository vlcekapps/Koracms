<?php

require_once __DIR__ . '/../db.php';
sendNoStoreNoIndexHeaders();
$method = requireHttpMethods(['GET', 'POST']);
checkMaintenanceMode();

if (!isModuleEnabled('board')) {
    header('Location: ' . BASE_URL . '/index.php');
    exit;
}

$path = BASE_URL . '/board/unsubscribe.php';
$result = emailActionRequest('board_unsubscribe', $path, $method);
renderEmailActionPage($path, $result, [
    'kicker' => boardModulePublicLabel(),
    'title' => 'Odhlášení odběru vývěsky',
    'button' => 'Odhlásit odběr vývěsky',
    'help' => 'Tlačítkem zrušíte zasílání všech svých upozornění z vývěsky. Pokud je chcete dostávat dál, stránku zavřete.',
    'success' => 'Váš e-mail byl úspěšně odhlášen z odběru vývěsky.',
    'invalid' => 'Odkaz pro odhlášení je neplatný nebo odběr již neexistuje.',
    'back' => '/board/index.php',
    'back_label' => 'Zpět na vývěsku',
    'body_class' => 'page-board-unsubscribe',
]);
