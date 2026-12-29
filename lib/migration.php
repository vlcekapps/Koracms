<?php

/**
 * Never replace an existing private file or discard a different legacy copy.
 * A retry after interruption can reuse a byte-identical destination.
 */
function migratePrivateFiles(string $legacy, string $private): int
{
    if (is_link($legacy) || is_link($private)) {
        throw new RuntimeException('Nepoužívejte symbolické odkazy na složky.');
    }
    if (!file_exists($legacy)) {
        return 0;
    }
    $entries = @scandir($legacy);
    if ($entries === false || !koraEnsureDirectory($private, 0700) || !koraDirectoryOutsideWebRoot($private)) {
        throw new RuntimeException('Zkontrolujte přístup ke složkám a privátní úložiště mimo web.');
    }

    $moved = 0;
    foreach ($entries as $name) {
        if (str_starts_with($name, '.')) {
            continue;
        }
        $origin = $legacy . DIRECTORY_SEPARATOR . $name;
        $destination = $private . DIRECTORY_SEPARATOR . $name;
        if (is_link($origin) || is_link($destination)) {
            throw new RuntimeException('Zkontrolujte symbolické odkazy v obou složkách.');
        }
        if (!is_file($origin)) {
            continue;
        }

        $digest = @hash_file('sha256', $origin);
        if ($digest === false) {
            throw new RuntimeException('Původní soubor nelze přečíst.');
        }
        if (!file_exists($destination)) {
            $input = @fopen($origin, 'rb');
            if (!$input) {
                throw new RuntimeException('Původní soubor nelze otevřít.');
            }
            try {
                $output = @fopen($destination, 'xb');
                if (!$output) {
                    throw new RuntimeException('Soubor nelze vytvořit v privátním úložišti.');
                }
                $complete = false;
                try {
                    $complete = @stream_copy_to_stream($input, $output) !== false && @fflush($output);
                } finally {
                    if (!@fclose($output) || !$complete) {
                        @unlink($destination);
                        throw new RuntimeException('Kopie se nezdařila. Zkontrolujte místo v úložišti.');
                    }
                }
            } finally {
                fclose($input);
            }
        }

        if (!is_file($destination) || @hash_file('sha256', $destination) !== $digest
            || @hash_file('sha256', $origin) !== $digest) {
            throw new RuntimeException('Soubory stejného jména se liší nebo je nelze ověřit. Porovnejte obě kopie, původní soubor nebyl odstraněn.');
        }
        if (!@unlink($origin)) {
            throw new RuntimeException('Kopie byla ověřena, ale původní soubor nelze odstranit.');
        }
        ++$moved;
    }
    return $moved;
}
