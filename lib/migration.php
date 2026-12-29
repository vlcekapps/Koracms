<?php

require_once __DIR__ . '/release_version.php';

/**
 * Legacy installations may have neither key. Never treat a failed read as a
 * legacy installation, nor a started same-version migration as a success.
 * @return array{version:string,attempt:string}
 */
function migrationReadState(PDO $pdo): array
{
    $values = $pdo->query("SELECT `key`, value FROM cms_settings WHERE `key` IN ('migration_version', 'migration_attempt')")
        ->fetchAll(PDO::FETCH_KEY_PAIR);
    return ['version' => (string)($values['migration_version'] ?? ''), 'attempt' => (string)($values['migration_attempt'] ?? '')];
}

/**
 * @param array{version:string,attempt:string}|null $state
 * @return array{can_run:bool,attention:bool,message:string}
 */
function migrationAssessment(string $target, ?array $state): array
{
    $blocked = static fn(string $message): array => ['can_run' => false, 'attention' => true, 'message' => $message];
    if (koraReleaseParts($target) === null) {
        return $blocked('Verzi systému nelze ověřit. Nahrajte celý balíček Kora CMS včetně souboru VERSION.');
    }
    if ($state === null) {
        return $blocked('Nelze přečíst stav migrace. Ověřte připojení, oprávnění a nastavení databáze.');
    }
    $version = $state['version'];
    $attempt = $state['attempt'];
    $pending = false;
    if ($attempt !== '') {
        $parts = explode(':', $attempt);
        if (count($parts) !== 3 || !in_array($parts[0], ['started', 'done'], true)
            || koraReleaseParts($parts[1]) === null || !preg_match('/\A[a-f0-9]{32}\z/', $parts[2])) {
            return $blocked('Záznam posledního pokusu o migraci je neplatný. Porovnejte databázi se zálohou.');
        }
        if (koraReleaseCompare($parts[1], $target) === 1) {
            return $blocked('Poslední migrace používala novější soubory. Nahrajte odpovídající verzi nebo obnovte celou zálohu.');
        }
        $pending = $parts[0] === 'started';
    }
    if ($version !== '' && koraReleaseParts($version) === null) {
        return $blocked('Záznam verze databáze je neplatný. Zkontrolujte databázi a její zálohu.');
    }
    if ($version !== '' && koraReleaseCompare($version, $target) === 1) {
        return $blocked('Databáze je novější než soubory. Nahrajte odpovídající verzi nebo obnovte celou zálohu.');
    }
    if ($pending) {
        $message = 'Migrace běží nebo nebyla dokončena. Počkejte na výsledek. Po přerušení nejprve ověřte log a zálohu.';
    } elseif ($version === '') {
        $message = 'Chybí záznam verze databáze. U starší instalace ověřte zálohu a spusťte migraci.';
    } elseif ($version !== $target) {
        $message = 'Soubory jsou novější než databáze. Ověřte zálohu a dokončete migraci.';
    } else {
        return ['can_run' => true, 'attention' => false, 'message' => 'Zaznamenaná verze databáze odpovídá souborům. Nejde o kontrolu všech tabulek ani souborů.'];
    }
    return ['can_run' => true, 'attention' => true, 'message' => $message];
}

/** @param array{version:string,attempt:string} $state */
function migrationReview(string $target, array $state): string
{
    return hash('sha256', serialize([$target, $state['version'], $state['attempt']]));
}

/**
 * @param array{version:string,attempt:string} $state
 * @param array<string,mixed> $post
 */
function migrationReviewStatus(string $target, array $state, array $post): int
{
    $review = $post['migration_review'] ?? null;
    if (!is_string($review) || !hash_equals(migrationReview($target, $state), $review)) {
        return 409;
    }
    return ($post['confirm_migration_backup'] ?? null) === '1' ? 200 : 422;
}

function migrationAcquireLock(PDO $pdo): bool
{
    // One lock per installation database, including runs started from the CLI.
    // The nonpersistent connection releases the lock even after a fatal error.
    $key = "CONCAT('kora:migrate:', LEFT(SHA2(DATABASE(), 256), 48))";
    if ((int)$pdo->query("SELECT GET_LOCK($key, 0)")->fetchColumn() !== 1) {
        return false;
    }
    register_shutdown_function(static function () use ($pdo, $key): void {
        try {
            $pdo->query("SELECT RELEASE_LOCK($key)");
        } catch (Throwable) {
            // A disconnected session has already lost its advisory lock.
        }
    });
    return true;
}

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
