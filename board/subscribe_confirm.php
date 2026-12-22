<?php

require_once __DIR__ . '/../db.php';
sendNoStoreNoIndexHeaders();
$method = requireHttpMethods(['GET', 'POST']);
checkMaintenanceMode();

if (!isModuleEnabled('board')) {
    header('Location: ' . BASE_URL . '/index.php');
    exit;
}

$path = BASE_URL . '/board/subscribe_confirm.php';
$result = emailActionRequest('board_subscribe_confirm', $path, $method);
renderEmailActionPage($path, $result, [
    'kicker' => boardModulePublicLabel(),
    'title' => 'Potvrzení odběru vývěsky',
    'button' => 'Potvrdit odběr vývěsky',
    'help' => 'Tlačítkem potvrdíte zasílání nových položek vývěsky e-mailem. Pokud jste o odběr nežádali, stránku zavřete.',
    'success' => 'Odběr nových položek vývěsky byl úspěšně potvrzen.',
    'invalid' => 'Odkaz pro potvrzení je neplatný nebo již byl použit.',
    'back' => '/board/index.php',
    'back_label' => 'Zpět na vývěsku',
    'body_class' => 'page-board-subscribe-confirm',
]);
