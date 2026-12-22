<?php

require_once __DIR__ . '/db.php';
sendNoStoreNoIndexHeaders();
$method = requireHttpMethods(['GET', 'POST']);
checkMaintenanceMode();

$path = BASE_URL . '/confirm_email.php';
$result = emailActionRequest('account', $path, $method);
renderEmailActionPage($path, $result, [
    'kicker' => 'Ověření účtu',
    'title' => 'Potvrzení e-mailu',
    'button' => 'Potvrdit e-mail',
    'help' => 'Tlačítkem ověříte svůj e-mail a aktivujete účet. Pokud jste o účet nežádali, stránku zavřete.',
    'success' => 'Váš e-mail byl úspěšně ověřen. Nyní se můžete přihlásit.',
    'invalid' => 'Neplatný nebo již použitý potvrzovací odkaz.',
    'back' => '/index.php',
    'back_label' => 'Zpět na úvod',
    'body_class' => 'page-confirm-email',
]);
