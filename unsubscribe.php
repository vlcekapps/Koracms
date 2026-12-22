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
    'help' => 'Tlačítkem zrušíte odběr novinek. Pokud chcete novinky dostávat dál, stránku zavřete.',
    'success' => 'Váš e-mail byl úspěšně odhlášen z odběru novinek.',
    'invalid' => 'Odkaz pro odhlášení je neplatný nebo odběr již neexistuje.',
    'back' => '/index.php',
    'back_label' => 'Zpět na úvod',
    'body_class' => 'page-unsubscribe',
]);
