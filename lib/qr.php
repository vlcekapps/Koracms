<?php

declare(strict_types=1);

require_once __DIR__ . '/third-party/shop/QrCode.php';

function koraQrPng(string $text): string
{
    if ($text === '' || strlen($text) > 7089) {
        throw new DomainException('QR kód vyžaduje neprázdný řetězec v podporovaném rozsahu.');
    }
    $qr = \Kora\Shop\Qr\QrCode::encodeText($text);
    $scale = 6;
    $width = ($qr->size + 8) * $scale;
    $pixels = '';
    for ($y = -4; $y < $qr->size + 4; $y++) {
        $row = "\0";
        for ($x = -4; $x < $qr->size + 4; $x++) {
            $row .= str_repeat($qr->getModule($x, $y) ? "\0" : "\xFF", $scale);
        }
        $pixels .= str_repeat($row, $scale);
    }
    $chunk = static function (string $type, string $bytes): string {
        return pack('N', strlen($bytes)) . $type . $bytes . pack('N', crc32($type . $bytes));
    };
    return "\x89PNG\r\n\x1A\n" . $chunk('IHDR', pack('NNCCCCC', $width, $width, 8, 0, 0, 0, 0))
        . $chunk('IDAT', gzcompress($pixels, 9)) . $chunk('IEND', '');
}
