<?php

require_once __DIR__ . '/db.php';
sendNoStoreNoIndexHeaders();
$method = requireHttpMethods(['GET', 'POST']);
checkMaintenanceMode();

if (!isModuleEnabled('newsletter')) {
    header('Location: ' . BASE_URL . '/index.php');
    exit;
}

$path = BASE_URL . '/subscribe_confirm.php';
$result = emailActionRequest('subscribe_confirm', $path, $method);
renderEmailActionPage($path, $result, [
    'kicker' => 'Newsletter',
    'title' => 'Potvrzení odběru novinek',
    'button' => 'Potvrdit odběr novinek',
    'help' => 'Tlačítkem se přihlásíte k odběru novinek e-mailem. Pokud jste o odběr nežádali, stránku zavřete.',
    'success' => 'Váš odběr novinek byl úspěšně potvrzen. Děkujeme!',
    'invalid' => 'Odkaz pro potvrzení je neplatný nebo již byl použit.',
    'back' => '/index.php',
    'back_label' => 'Zpět na úvod',
    'body_class' => 'page-subscribe-confirm',
]);
