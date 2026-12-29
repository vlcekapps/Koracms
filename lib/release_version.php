<?php

declare(strict_types=1);

const KORA_RELEASE_CORE = '(?:0|[1-9][0-9]{0,8})(?:\.(?:0|[1-9][0-9]{0,8})){2}';

/** @return array{core:string,pre:list<string>}|null */
function koraReleaseParts(string $version): ?array
{
    if ($version === '0.0.0' || strlen($version) > 128
        || !preg_match('/\A(' . KORA_RELEASE_CORE . ')(?:-([0-9A-Za-z-]+(?:\.[0-9A-Za-z-]+)*))?\z/', $version, $parts)
        || (isset($parts[2]) && preg_match('/(?:^|\.)0[0-9]+(?:\.|$)/', $parts[2]))) {
        return null;
    }
    return ['core' => $parts[1], 'pre' => isset($parts[2]) ? explode('.', $parts[2]) : []];
}

// Compare the prerelease identifiers as in release.ps1, not PHP's special dev/RC labels.
function koraReleaseCompare(string $left, string $right): ?int
{
    $a = koraReleaseParts($left);
    $b = koraReleaseParts($right);
    if ($a === null || $b === null) {
        return null;
    }
    $core = version_compare($a['core'], $b['core']);
    if ($core !== 0) {
        return $core;
    }
    if (!$a['pre'] || !$b['pre']) {
        return (int)empty($a['pre']) <=> (int)empty($b['pre']);
    }
    foreach ($a['pre'] as $i => $identifier) {
        if (!isset($b['pre'][$i])) {
            return 1;
        }
        $other = $b['pre'][$i];
        if ($identifier === $other) {
            continue;
        }
        $numeric = ctype_digit($identifier);
        if ($numeric !== ctype_digit($other)) {
            return $numeric ? -1 : 1;
        }
        if ($numeric && strlen($identifier) !== strlen($other)) {
            return strlen($identifier) <=> strlen($other);
        }
        return strcmp($identifier, $other) <=> 0;
    }
    return count($a['pre']) <=> count($b['pre']);
}
