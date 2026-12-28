<?php

require_once __DIR__ . '/db.php';
sendNoStoreNoIndexHeaders();
$method = requireHttpMethods(['GET', 'POST']);
checkMaintenanceMode();

// A recipient can opt out of an earlier mailing even while newsletters are paused.
$path = BASE_URL . '/unsubscribe.php';
$result = emailActionRequest('unsubscribe', $path, $method);
renderEmailActionPage($path, $result, [
    'kicker' => 'Newsletter',
    'title' => 'Odhlášení z odběru novinek',
    'button' => 'Odhlásit odběr novinek',
    'help' => 'Otevřením odkazu se odběr ještě nezrušil. Tlačítkem „Odhlásit odběr novinek“ ukončíte odběr e-mailem. Pokud chcete novinky dostávat dál, stránku zavřete.',
    'success' => 'Váš e-mail byl úspěšně odhlášen z odběru novinek.',
    'invalid' => 'Odběr nelze tímto odkazem zrušit. Odkaz je neplatný nebo už odběr neexistuje. Pokud vám novinky stále chodí, použijte odkaz na konci poslední zprávy s novinkami.',
    'back' => '/index.php',
    'back_label' => 'Zpět na úvod',
    'body_class' => 'page-unsubscribe',
]);
