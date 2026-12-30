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
if ($method === 'POST' && !csrfTokenMatchesSession($_POST['csrf_token'] ?? null)) {
    prepareEmailActionPage($path);
    http_response_code(403);
    $result = ['state' => 'invalid', 'review' => ''];
} else {
    $result = emailActionRequest('subscribe_confirm', $path, $method);
}
$canRetry = $result['state'] === 'invalid';
renderEmailActionPage($path, $result, [
    'kicker' => 'Newsletter',
    'title' => match ($result['state']) {
        'review' => 'Potvrzení odběru novinek',
        'done' => 'Odběr novinek byl potvrzen',
        default => 'Odběr novinek se nepodařilo potvrdit',
    },
    'button' => 'Potvrdit odběr novinek',
    'help' => 'Otevřením odkazu se odběr ještě nepotvrdil. Tlačítkem „Potvrdit odběr novinek“ začnete odebírat novinky e-mailem. Pokud jste o odběr nežádali, stránku zavřete. Formulář platí 30 minut, potom otevřete odkaz z e-mailu znovu.',
    'success' => 'Váš odběr novinek byl úspěšně potvrzen. Odkaz pro odhlášení najdete na konci každé zprávy s novinkami.',
    'invalid' => $method === 'POST'
        ? 'Potvrzení formuláře není platné. Pro nový pokus použijte původní potvrzovací e-mail. Pokud jste odběr už potvrdili, nemusíte nic dělat.'
        : 'Odběr nelze tímto odkazem potvrdit. Odkaz je neplatný nebo už byl použit. Pokud jste odběr už potvrdili, nemusíte nic dělat.',
    'back' => $canRetry ? '/subscribe.php' : '/index.php',
    'back_label' => $canRetry ? 'Znovu požádat o odběr novinek' : 'Zpět na úvod',
    'body_class' => 'page-subscribe-confirm',
]);
