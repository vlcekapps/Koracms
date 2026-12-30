<?php

require_once __DIR__ . '/db.php';
sendNoStoreNoIndexHeaders();
$method = requireHttpMethods(['GET', 'POST']);
checkMaintenanceMode();

// A recipient can opt out of an earlier mailing even while newsletters are paused.
$path = BASE_URL . '/unsubscribe.php';
if ($method === 'POST' && !csrfTokenMatchesSession($_POST['csrf_token'] ?? null)) {
    prepareEmailActionPage($path);
    http_response_code(403);
    $result = ['state' => 'invalid', 'review' => ''];
} else {
    $result = emailActionRequest('unsubscribe', $path, $method);
}
renderEmailActionPage($path, $result, [
    'kicker' => 'Newsletter',
    'title' => match ($result['state']) {
        'review' => 'Odhlášení z odběru novinek',
        'done' => 'Odběr novinek byl zrušen',
        default => 'Odběr novinek se nepodařilo zrušit',
    },
    'button' => 'Odhlásit odběr novinek',
    'help' => 'Otevřením odkazu se odběr ještě nezrušil. Tlačítkem „Odhlásit odběr novinek“ ukončíte odběr e-mailem. Pokud chcete novinky dostávat dál, stránku zavřete. Formulář platí 30 minut, potom otevřete odkaz z e-mailu znovu.',
    'success' => 'Váš e-mail byl úspěšně odhlášen z odběru novinek.',
    'invalid' => $method === 'POST'
        ? 'Potvrzení formuláře není platné. Pro nový pokus použijte odkaz na konci poslední zprávy s novinkami.'
        : 'Odběr nelze tímto odkazem zrušit. Odkaz je neplatný nebo už odběr neexistuje. Pokud vám novinky stále chodí, použijte odkaz na konci poslední zprávy s novinkami.',
    'back' => '/index.php',
    'back_label' => 'Zpět na úvod',
    'body_class' => 'page-unsubscribe',
]);
