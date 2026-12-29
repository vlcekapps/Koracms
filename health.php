<?php

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/lib/operational_health.php';

sendOperationalJsonHeaders();

$requestMethod = requireJsonHttpMethods(['GET', 'HEAD']);
$isHeadRequest = $requestMethod === 'HEAD';

$checkedAt = time();
$checks = koraOperationalHealthChecks(true, $checkedAt);

$overallStatus = 'ok';
foreach (['database', 'storage'] as $requiredCheck) {
    if ($checks[$requiredCheck]['status'] !== 'ok') {
        $overallStatus = 'fail';
    }
}

$statusCode = $overallStatus === 'ok' ? 200 : 503;
http_response_code($statusCode);
if ($isHeadRequest) {
    exit;
}
sendJsonResponse(
    [
        'status' => $overallStatus,
        'version' => KORA_VERSION,
        'time' => date(DATE_ATOM, $checkedAt),
        'checks' => $checks,
    ],
    $statusCode
);
