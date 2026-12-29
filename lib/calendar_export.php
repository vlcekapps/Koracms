<?php

// SQL stores local wall time in the same timezone used by the CMS views.
function calendarIcsUtc(string $value): ?string
{
    if (!preg_match('/^[1-9]\d{3}-\d{2}-\d{2} \d{2}:\d{2}(:\d{2})?$/D', $value)) {
        return null;
    }
    if (strlen($value) === 16) {
        $value .= ':00';
    }
    $local = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $value);
    // Reject normalization of invalid dates, 24:00 and skipped DST hours.
    if (!$local || $local->format('Y-m-d H:i:s') !== $value) {
        return null;
    }

    return $local->setTimezone(new DateTimeZone('UTC'))->format('Ymd\THis\Z');
}

/**
 * @param array<string,mixed> $event
 * @return array{start:string,end:?string}|null
 */
function calendarIcsEventTimes(array $event): ?array
{
    $rawStart = $event['event_date'] ?? '';
    $rawEnd = $event['event_end'] ?? '';
    if (!is_string($rawStart) || !is_string($rawEnd)) {
        return null;
    }
    $start = calendarIcsUtc($rawStart);
    $end = $rawEnd === '' ? null : calendarIcsUtc($rawEnd);
    if ($start === null || ($rawEnd !== '' && ($end === null || $end <= $start))) {
        return null;
    }

    return ['start' => $start, 'end' => $end];
}

/**
 * @param array<string,mixed> $booking
 * @return array{start:string,end:string}|null
 */
function calendarIcsBookingTimes(array $booking): ?array
{
    $date = $booking['booking_date'] ?? '';
    $from = $booking['start_time'] ?? '';
    $until = $booking['end_time'] ?? '';
    if (!is_string($date) || !is_string($from) || !is_string($until)) {
        return null;
    }
    $start = calendarIcsUtc($date . ' ' . $from);
    $end = calendarIcsUtc($date . ' ' . $until);
    if ($start === null || $end === null || $end <= $start) {
        return null;
    }

    return ['start' => $start, 'end' => $end];
}

function calendarIcsText(string $value): string
{
    $value = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $value);
    return strtr((string)$value, [
        "\\" => "\\\\", ';' => '\;', ',' => '\,',
        "\r\n" => '\n', "\r" => '\n', "\n" => '\n',
    ]);
}

// The continuation space counts towards the 75-octet limit (RFC 5545, 3.1).
function calendarIcsFoldLine(string $line): string
{
    $chunks = [];
    $limit = 75;
    while (strlen($line) > $limit) {
        $chunk = mb_strcut($line, 0, $limit, 'UTF-8');
        $chunks[] = $chunk;
        $line = substr($line, strlen($chunk));
        $limit = 74;
    }
    $chunks[] = $line;
    return implode("\r\n ", $chunks);
}

/** @param list<string> $lines */
function calendarIcsSerialize(array $lines): string
{
    foreach ($lines as $line) {
        if (!mb_check_encoding($line, 'UTF-8') || preg_match('/[\x00-\x08\x0A-\x1F\x7F]/', $line)) {
            return '';
        }
    }
    return implode("\r\n", array_map('calendarIcsFoldLine', $lines)) . "\r\n";
}

/** @param array<string, mixed> $event Public presentation, not a raw place join. */
function calendarIcsEventDocument(array $event, string $publicUrl, string $description): string
{
    $times = calendarIcsEventTimes($event);
    if ($times === null || (int)($event['id'] ?? 0) <= 0) {
        return '';
    }
    $siteHost = (string)(parse_url($publicUrl, PHP_URL_HOST) ?: 'localhost');
    $title = trim((string)($event['title'] ?? ''));
    $accessibility = trim((string)($event['accessibility_note'] ?? ''));
    if ($accessibility !== '') {
        $description = trim($description . "\nPřístupnost: " . $accessibility);
    }

    $lines = [
        'BEGIN:VCALENDAR',
        'VERSION:2.0',
        'PRODID:-//Kora CMS//Events//CS',
        'CALSCALE:GREGORIAN',
        'BEGIN:VEVENT',
        'UID:' . calendarIcsText('event-' . (int)$event['id'] . '@' . $siteHost),
        'DTSTAMP:' . gmdate('Ymd\THis\Z'),
        'DTSTART:' . $times['start'],
        'SUMMARY:' . calendarIcsText($title !== '' ? $title : 'Událost'),
        'DESCRIPTION:' . calendarIcsText($description),
        'URL:' . $publicUrl,
    ];

    if ($times['end'] !== null) {
        $lines[] = 'DTEND:' . $times['end'];
    }

    $location = trim((string)($event['location_display'] ?? ''));
    if ($location === '') {
        $location = trim((string)($event['location'] ?? ''));
    }
    // Only the hydrated place has passed both module and publication checks.
    if (!empty($event['place']['is_publicly_visible'])) {
        $address = trim((string)($event['place']['full_address'] ?? ''));
        if ($address !== '' && !str_contains($location, $address)) {
            $location = $location === '' ? $address : $location . ', ' . $address;
        }
    }
    if ($location !== '') {
        $lines[] = 'LOCATION:' . calendarIcsText($location);
    }

    $lines[] = 'END:VEVENT';
    $lines[] = 'END:VCALENDAR';

    return calendarIcsSerialize($lines);
}
