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
$canRetry = $result['state'] === 'invalid';
renderEmailActionPage($path, $result, [
    'kicker' => 'Newsletter',
    'title' => 'Potvrzení odběru novinek',
    'button' => 'Potvrdit odběr novinek',
    'help' => 'Otevřením odkazu se odběr ještě nepotvrdil. Tlačítkem „Potvrdit odběr novinek“ začnete odebírat novinky e-mailem. Pokud jste o odběr nežádali, stránku zavřete.',
    'success' => 'Váš odběr novinek byl úspěšně potvrzen. Odkaz pro odhlášení najdete na konci každé zprávy s novinkami.',
    'invalid' => 'Odběr nelze tímto odkazem potvrdit. Odkaz je neplatný nebo už byl použit. Pokud jste odběr už potvrdili, nemusíte nic dělat.',
    'back' => $canRetry ? '/subscribe.php' : '/index.php',
    'back_label' => $canRetry ? 'Znovu požádat o odběr novinek' : 'Zpět na úvod',
    'body_class' => 'page-subscribe-confirm',
]);
