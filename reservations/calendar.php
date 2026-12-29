<?php

require_once __DIR__ . '/../db.php';
checkMaintenanceMode();
sendNoStoreNoIndexHeaders();

$requestMethod = requireHttpMethods(['GET', 'HEAD']);

if (!isModuleEnabled('reservations')) {
    sendReadOnlyNotFoundResponse('Kalendářová pozvánka nebyla nalezena.', $requestMethod === 'HEAD');
}

$token = $_GET['token'] ?? '';
if (!is_string($token) || strlen($token) !== 32 || preg_match('/^[a-f0-9]{32}$/', $token) !== 1) {
    sendReadOnlyNotFoundResponse('Kalendářová pozvánka nebyla nalezena.', $requestMethod === 'HEAD');
}

$booking = reservationBookingForCalendarToken(db_connect(), $token);
if ($booking === null) {
    sendReadOnlyNotFoundResponse('Kalendářová pozvánka nebyla nalezena.', $requestMethod === 'HEAD');
}

$attachment = reservationBookingIcsAttachment($booking);
if ($attachment === null) {
    sendReadOnlyNotFoundResponse('Kalendářová pozvánka nebyla nalezena.', $requestMethod === 'HEAD');
}
$ics = $attachment['content'];
$downloadName = safeDownloadName($attachment['filename'], 'rezervace.ics');

sendContentTypeNoSniffHeaders(
    $attachment['content_type'],
    storedFileContentDisposition('attachment', $downloadName),
    'noindex, nofollow, noarchive'
);
header('Content-Length: ' . strlen($ics));

if ($requestMethod !== 'HEAD') {
    echo $ics;
}
