<?php

require_once __DIR__ . '/layout.php';
require_once __DIR__ . '/settings_shared.php';

requireCapability('settings_manage', 'Přístup odepřen. Pro správu nastavení webu nemáte potřebné oprávnění.');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . BASE_URL . '/admin/settings.php');
    exit;
}

verifyCsrf();

$siteProfiles = siteProfileDefinitions();
$formState = settingsDefaultFormState();
$errors = [];
$fieldErrors = [];
$fieldErrorMessages = [];
$successMessage = 'Nastavení bylo uloženo.';

$rejectStale = static function (): void {
    settingsFlashSet(['errors' => [settingsRevisionError()]]);
    header('Location: ' . BASE_URL . '/admin/settings.php');
    exit;
};
$submittedRevision = is_string($_POST['settings_revision'] ?? null) ? $_POST['settings_revision'] : '';
if (!hash_equals(settingsFormRevision(false), $submittedRevision)) {
    $rejectStale();
}

$checkboxes = settingsCheckboxKeys();
foreach (array_keys($formState) as $key) {
    if (!settingsFieldVisible($key)) {
        continue;
    }
    $checkbox = in_array($key, $checkboxes, true);
    $raw = $_POST[$key] ?? ($checkbox ? '0' : null);
    if (!is_string($raw) || ($checkbox && isset($_POST[$key]) && $raw !== '1')) {
        $rejectStale();
    }
    $formState[$key] = match ($key) {
        'custom_head_code', 'custom_footer_code' => $raw,
        'comment_blocked_emails', 'comment_spam_words' => trim(str_replace("\r", '', $raw)),
        default => trim($raw),
    };
}
if (!isset($siteProfiles[$formState['site_profile']])
    || !in_array($formState['content_editor'], ['html', 'wysiwyg'], true)
    || (isModuleEnabled('blog') && !in_array($formState['comment_moderation_mode'], ['always', 'known', 'none'], true))) {
    $rejectStale();
}

$normalizedRepository = normalizeGitHubRepository($formState['github_issues_repository']);
if ($formState['github_issues_repository'] !== '' && $normalizedRepository === '') {
    $errors[] = 'Výchozí repozitář pro GitHub issue bridge není použitelný. U pole Výchozí repozitář je konkrétní nápověda.';
    $fieldErrors[] = 'github_issues_repository';
    $fieldErrorMessages['github_issues_repository'] = 'Zadejte repozitář ve formátu owner/repo, například vlcekapps/Koracms, nebo pole nechte prázdné.';
} else {
    $formState['github_issues_repository'] = $normalizedRepository;
}

if ($formState['board_public_label'] === '') {
    $formState['board_public_label'] = defaultBoardPublicLabelForProfile($formState['site_profile']);
}

if ($formState['site_name'] === '') {
    $errors[] = 'Nastavení webu nejde uložit bez názvu webu. U pole Název webu je konkrétní nápověda.';
    $fieldErrors[] = 'site_name';
    $fieldErrorMessages['site_name'] = 'Doplňte krátký název webu, například název organizace nebo projektu.';
}

if (mb_strlen($formState['board_public_label'], 'UTF-8') > 60) {
    $errors[] = 'Veřejný název sekce vývěsky je příliš dlouhý. U pole Veřejný název sekce vývěsky je konkrétní nápověda.';
    $fieldErrors[] = 'board_public_label';
    $fieldErrorMessages['board_public_label'] = 'Zkraťte veřejný název sekce vývěsky na nejvýše 60 znaků, například Úřední deska.';
}

if ($formState['contact_email'] !== '' && !filter_var($formState['contact_email'], FILTER_VALIDATE_EMAIL)) {
    $errors[] = 'Kontaktní e-mail musí být úplná adresa ve tvaru jmeno@example.cz, nebo pole nechte prázdné.';
    $fieldErrors[] = 'contact_email';
    $fieldErrorMessages['contact_email'] = 'Zadejte úplnou kontaktní e-mailovou adresu ve tvaru jmeno@example.cz, nebo pole nechte prázdné.';
}

if (
    isModuleEnabled('blog')
    && $formState['comment_notify_email'] !== ''
    && !filter_var($formState['comment_notify_email'], FILTER_VALIDATE_EMAIL)
) {
    $errors[] = 'E-mail pro upozornění na komentáře musí být úplná adresa ve tvaru jmeno@example.cz, nebo pole nechte prázdné.';
    $fieldErrors[] = 'comment_notify_email';
    $fieldErrorMessages['comment_notify_email'] = 'Zadejte úplnou e-mailovou adresu pro upozornění ve tvaru jmeno@example.cz, nebo pole nechte prázdné.';
}

foreach (settingsNumberLimits() as $key => [$min, $max, $label]) {
    if (!settingsFieldVisible($key)) {
        continue;
    }
    $number = filter_var($formState[$key], FILTER_VALIDATE_INT, ['options' => ['min_range' => $min, 'max_range' => $max]]);
    if ($number === false) {
        $message = "Zadejte celé číslo od $min do $max.";
        $errors[] = $label . ': ' . $message;
        $fieldErrors[] = $key;
        $fieldErrorMessages[$key] = $message;
    } else {
        $formState[$key] = (string)$number;
    }
}

$faviconUpload = null;
$logoUpload = null;
$siteFaviconMaxBytes = 256 * 1024;
$siteLogoMaxBytes = 2 * 1024 * 1024;
$siteDir = __DIR__ . '/../uploads/site/';

$validateUpload = static function (
    array $fileData,
    array $allowedMimeTypes,
    int $maxBytes,
    string $fieldName,
    string $emptyTempMessage,
    string $sizeMessage,
    string $typeMessage
) use (&$errors, &$fieldErrors, &$fieldErrorMessages): ?array {
    if (array_filter($fileData, 'is_array') !== []) {
        $errors[] = $emptyTempMessage;
        $fieldErrors[] = $fieldName;
        $fieldErrorMessages[$fieldName] = $emptyTempMessage;
        return null;
    }
    if (!koraUploadHasFile($fileData)) {
        return null;
    }

    $upload = koraInspectUploadedFile($fileData, [
        'upload_error' => $fieldName === 'site_favicon' ? 'Favicon se nepodařilo nahrát.' : 'Logo se nepodařilo nahrát.',
        'invalid_upload_error' => $emptyTempMessage,
        'empty_file_error' => $emptyTempMessage,
        'allowed_mime_map' => $allowedMimeTypes,
        'unsupported_type_error' => $typeMessage,
        'max_bytes' => $maxBytes,
        'too_large_error' => $sizeMessage,
    ]);
    if (!empty($upload['ok']) && $upload['extension'] !== 'ico') {
        $image = @getimagesize($fileData['tmp_name']);
        if (!$image || min($image[0], $image[1]) < 1 || $image['mime'] !== $upload['mime_type']) {
            $upload = ['ok' => false, 'error' => $typeMessage];
        }
    }
    if (empty($upload['ok'])) {
        $message = (string)($upload['error'] ?? $emptyTempMessage);
        $errors[] = $message;
        $fieldErrors[] = $fieldName;
        $fieldErrorMessages[$fieldName] = $message;
        return null;
    }

    return $upload;
};

$faviconUpload = $validateUpload(
    $_FILES['site_favicon'] ?? [],
    [
        'image/x-icon' => 'ico',
        'image/vnd.microsoft.icon' => 'ico',
        'image/png' => 'png',
    ],
    $siteFaviconMaxBytes,
    'site_favicon',
    'Favicon se nepodařilo zpracovat.',
    'Favicon může mít nejvýše 256 KB.',
    'Favicon má nepodporovaný formát. Nahrajte ICO nebo PNG, případně pole nechte prázdné.'
);

$logoUpload = $validateUpload(
    $_FILES['site_logo'] ?? [],
    [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/gif' => 'gif',
        'image/webp' => 'webp',
    ],
    $siteLogoMaxBytes,
    'site_logo',
    'Logo se nepodařilo zpracovat.',
    'Logo může mít nejvýše 2 MB.',
    'Logo má nepodporovaný formát. Nahrajte JPEG, PNG, GIF nebo WebP, případně pole nechte prázdné.'
);

if ($errors !== []) {
    settingsFlashSet([
        'errors' => $errors,
        'field_errors' => array_values(array_unique($fieldErrors)),
        'field_error_messages' => $fieldErrorMessages,
        'form' => $formState,
        'revision' => $submittedRevision,
    ]);
    header('Location: ' . BASE_URL . '/admin/settings.php');
    exit;
}

$settingsToPersist = array_filter(
    array_keys($formState),
    static fn (string $key): bool => $key !== 'apply_site_profile' && settingsFieldVisible($key)
);

$pdo = db_connect();
$movedFiles = [];

try {
    $pdo->beginTransaction();
    if (!hash_equals(settingsFormRevision(false, $pdo), $submittedRevision)) {
        $pdo->rollBack();
        $rejectStale();
    }

    foreach ($settingsToPersist as $settingKey) {
        saveSetting($settingKey, (string)$formState[$settingKey]);
    }

    if ($faviconUpload !== null) {
        $faviconExtension = (string)($faviconUpload['extension'] ?? '');
        $faviconFilename = 'favicon-' . bin2hex(random_bytes(16)) . '.' . $faviconExtension;
        $storedFavicon = koraStoreInspectedUpload($faviconUpload, $siteDir, $faviconFilename, [
            'mkdir_error' => 'Adresář pro soubory webu se nepodařilo připravit.',
            'move_error' => 'Favicon se nepodařilo uložit.',
        ]);
        if (empty($storedFavicon['ok'])) {
            throw new RuntimeException((string)($storedFavicon['error'] ?? 'Favicon se nepodařilo uložit.'));
        }
        $faviconPath = (string)$storedFavicon['path'];
        $movedFiles[] = $faviconPath;
        saveSetting('site_favicon', $faviconFilename);
    }

    if ($logoUpload !== null) {
        $logoExtension = (string)($logoUpload['extension'] ?? '');
        $logoFilename = 'logo-' . bin2hex(random_bytes(16)) . '.' . $logoExtension;
        $storedLogo = koraStoreInspectedUpload($logoUpload, $siteDir, $logoFilename, [
            'mkdir_error' => 'Adresář pro soubory webu se nepodařilo připravit.',
            'move_error' => 'Logo se nepodařilo uložit.',
        ]);
        if (empty($storedLogo['ok'])) {
            throw new RuntimeException((string)($storedLogo['error'] ?? 'Logo se nepodařilo uložit.'));
        }
        $logoPath = (string)$storedLogo['path'];
        $movedFiles[] = $logoPath;
        saveSetting('site_logo', $logoFilename);
    }

    if ($formState['apply_site_profile'] === '1') {
        applySiteProfilePreset($formState['site_profile']);
        if (siteProfileSupportsPreset($formState['site_profile'])) {
            $successMessage = 'Nastavení bylo uloženo a doporučené přednastavení profilu bylo použito.';
        } else {
            $successMessage = 'Nastavení bylo uloženo. Vlastní profil zůstal bez zásahu do stávajících modulů a vzhledu.';
        }
    }

    logAction('settings_save');
    $pdo->commit();
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    clearSettingsCache();
    koraLog('error', 'settings_save_failed', ['code' => $exception->getCode()]);
    foreach ($movedFiles as $movedPath) {
        @unlink($movedPath);
    }

    settingsFlashSet([
        'errors' => ['Nastavení se nepodařilo uložit. Zkuste to prosím znovu. Případné soubory vyberte znovu.'],
        'field_errors' => array_values(array_unique($fieldErrors)),
        'form' => $formState,
        'revision' => $submittedRevision,
    ]);
    header('Location: ' . BASE_URL . '/admin/settings.php');
    exit;
}

settingsFlashSet([
    'success' => $successMessage,
]);

header('Location: ' . BASE_URL . '/admin/settings.php');
exit;
