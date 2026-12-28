<?php

require_once __DIR__ . '/layout.php';
requireCapability('appmarket_manage', 'Přístup odepřen. Pro správu Appmarketu nemáte potřebné oprávnění.');
requireModuleEnabled('appmarket');
requireHttpMethods(['POST']);
verifyCsrf();

$pdo = db_connect();
$id = inputInt('post', 'id');
if (array_key_exists('id', $_POST) && $id === null) {
    $_SESSION['appmarket_notice_error'] = 'Neplatné číslo aplikace. Nic se neuložilo. Otevřete editor z přehledu.';
    header('Location: appmarket.php');
    exit;
}
$existing = $id !== null ? appmarketFindApp($pdo, $id) : null;
if ($id !== null && $existing === null) {
    $_SESSION['appmarket_notice_error'] = 'Aplikace již neexistuje. Nic se neuložilo.';
    header('Location: appmarket.php');
    exit;
}

$formTarget = internalRedirectTarget(
    BASE_URL . '/admin/appmarket_form.php' . ($id !== null ? '?id=' . $id : ''),
    BASE_URL . '/admin/appmarket_form.php'
);

$errors = [];
$addError = static function (string $field, string $message) use (&$errors): void {
    $errors[$field] ??= ['field' => $field, 'message' => $message];
};
$submittedForm = [];
$form = [];
foreach ([
    'name', 'slug', 'package_id', 'short_description', 'description', 'website_url',
    'support_url', 'privacy_url', 'license_label', 'sort_order', 'icon_media_id',
] as $fieldName) {
    $raw = $_POST[$fieldName] ?? '';
    if (!is_string($raw) || !mb_check_encoding($raw, 'UTF-8') || str_contains($raw, "\0")) {
        $addError($fieldName, 'Neplatný formát hodnoty. Zkontrolujte pole a zadejte údaj znovu.');
        $raw = (string)($existing[$fieldName] ?? '');
    }
    $submittedForm[$fieldName] = $raw;
    $form[$fieldName] = $fieldName === 'description' ? $raw : trim($raw);
}
$form['short_description'] = str_replace(["\r\n", "\r"], "\n", $form['short_description']);
if ($form['name'] === '') {
    $addError('name', 'Doplňte název aplikace.');
} elseif (mb_strlen($form['name']) > 255) {
    $addError('name', 'Zkraťte název aplikace na nejvýše 255 znaků.');
}
$automaticSlug = $form['slug'] === '';
if ($automaticSlug) {
    $form['slug'] = rtrim(substr(appmarketAppSlug($form['name']), 0, 150), '-');
}
if ((!$automaticSlug || $form['name'] !== '') && !preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $form['slug'])) {
    $addError('slug', 'Použijte malá písmena bez diakritiky a číslice. Slova oddělte jednou pomlčkou.');
} elseif (strlen($form['slug']) > 150) {
    $addError('slug', 'Zkraťte slug na nejvýše 150 znaků.');
}
$packageId = appmarketNormalizePackageId($form['package_id']);
if ($form['package_id'] !== '' && $packageId === '') {
    $addError('package_id', 'Zadejte platné Android applicationId, například cz.example.aplikace, nebo ponechte pole prázdné.');
}
$form['package_id'] = $packageId !== '' ? $packageId : null;
if ($form['short_description'] === '') {
    $addError('short_description', 'Doplňte krátký popis aplikace.');
} elseif (mb_strlen($form['short_description']) > 500) {
    $addError('short_description', 'Zkraťte krátký popis na nejvýše 500 znaků.');
}
if (mb_strlen($form['license_label']) > 100) {
    $addError('license_label', 'Zkraťte označení licence na nejvýše 100 znaků.');
}
if (strlen($form['description']) > 16777215) {
    $addError('description', 'Zkraťte podrobný popis na méně než 16 MiB.');
}
foreach (['website_url', 'support_url', 'privacy_url'] as $urlField) {
    $submitted = $form[$urlField];
    if (mb_strlen($submitted) > 500) {
        $addError($urlField, 'Zkraťte adresu na nejvýše 500 znaků.');
    } elseif ($submitted !== '' && (appmarketNormalizeHttpUrl($submitted) === ''
        || preg_match('/[\s\p{Cc}\\\\]/u', $submitted))) {
        $addError($urlField, 'Použijte úplnou adresu začínající http:// nebo https:// bez mezer a přihlašovacích údajů.');
    }
}

$form['icon_media_id'] = inputInt('post', 'icon_media_id');
if ($submittedForm['icon_media_id'] !== '' && $form['icon_media_id'] === null) {
    $addError('icon_media_id', 'Vyberte platnou ikonu nebo možnost Bez ikony.');
    $submittedForm['icon_media_id'] = $existing['icon_media_id'] ?? null;
}
if ($form['sort_order'] !== '' && (!ctype_digit($form['sort_order']) || (int)$form['sort_order'] > 100000)) {
    $addError('sort_order', 'Pořadí musí být celé číslo od 0 do 100000.');
}
$form['sort_order'] = (int)$form['sort_order'];
$form['is_featured'] = ($_POST['is_featured'] ?? '') === '1' ? 1 : 0;
if (isset($_POST['is_featured']) && $_POST['is_featured'] !== '1') {
    $addError('is_featured', 'Zkontrolujte volbu Doporučená aplikace.');
    $form['is_featured'] = (int)($existing['is_featured'] ?? 0);
}
$submittedForm['is_featured'] = $form['is_featured'];

if ($form['slug'] !== '' && !isset($errors['slug'])) {
    $slugStmt = $pdo->prepare(
        'SELECT id FROM cms_appmarket_apps WHERE slug = ?' . ($id !== null ? ' AND id <> ?' : '') . ' LIMIT 1'
    );
    $slugStmt->execute($id !== null ? [$form['slug'], $id] : [$form['slug']]);
    if ($slugStmt->fetch()) {
        $addError('slug', 'Tento slug už používá jiná aplikace. Zadejte jiný slug.');
    }
}
if ($packageId !== '') {
    $packageStmt = $pdo->prepare(
        'SELECT id FROM cms_appmarket_apps WHERE package_id = ?' . ($id !== null ? ' AND id <> ?' : '') . ' LIMIT 1'
    );
    $packageParams = [$packageId];
    if ($id !== null) {
        $packageParams[] = $id;
    }
    $packageStmt->execute($packageParams);
    if ($packageStmt->fetch()) {
        $addError('package_id', 'Toto applicationId už používá jiná aplikace.');
    }
}
$screenshotIds = [];
$rawScreenshots = $_POST['screenshot_ids'] ?? [];
if (!is_array($rawScreenshots)) {
    $addError('screenshots', 'Neplatný seznam snímků. Zkontrolujte výběr.');
    $rawScreenshots = [];
}
foreach ($rawScreenshots as $rawScreenshotId) {
    $screenshotId = filter_var($rawScreenshotId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($screenshotId === false) {
        $addError('screenshots', 'Neplatné číslo snímku. Zkontrolujte výběr.');
    } else {
        $screenshotIds[$screenshotId] = $screenshotId;
    }
}
$screenshotIds = array_values($screenshotIds);
if (count($screenshotIds) > 12) {
    $addError('screenshots', 'Vyberte nejvýše 12 snímků obrazovky.');
}

$requestedStatus = null;
if (array_key_exists('status', $_POST)) {
    if ($id === null || !isSuperAdmin()) {
        $addError('form', 'Stav může změnit pouze superadmin u již uložené aplikace.');
    } elseif (!is_string($_POST['status']) || !isset(appmarketAppStatusDefinitions()[$_POST['status']])) {
        $addError('status', 'Vyberte platný stav aplikace ze seznamu.');
    } else {
        $requestedStatus = $_POST['status'];
        $submittedForm['status'] = $requestedStatus;
    }
}

try {
    $pdo->beginTransaction();
    $savedAppId = $id;
    if ($id !== null) {
        $lockStmt = $pdo->prepare('SELECT package_id, status FROM cms_appmarket_apps WHERE id = ? FOR UPDATE');
        $lockStmt->execute([$id]);
        $lockedApp = $lockStmt->fetch();
        if (!$lockedApp) {
            throw new RuntimeException('Aplikace již neexistuje.');
        }
        if ($packageId !== (string)$lockedApp['package_id']) {
            $legacyStmt = $pdo->prepare(
                "SELECT id FROM cms_appmarket_releases
                 WHERE app_id = ? AND COALESCE(metadata_source, '') <> 'manual' LIMIT 1 FOR UPDATE"
            );
            $legacyStmt->execute([$id]);
            if ($legacyStmt->fetch()) {
                $addError('package_id', 'ApplicationId nelze změnit ani odstranit, protože aplikace má původní Android vydání.');
            }
        }
        $form['status'] = $requestedStatus ?? (string)$lockedApp['status'];
        if ($requestedStatus === 'published') {
            $publishedStmt = $pdo->prepare(
                'SELECT r.id FROM cms_appmarket_releases r WHERE r.app_id = ? AND '
                . appmarketReleasePublicVisibilitySql('r') . ' LIMIT 1 FOR UPDATE'
            );
            $publishedStmt->execute([$id]);
            if (!$publishedStmt->fetch()) {
                $addError('status', 'Nejdříve zveřejněte alespoň jedno vydání splňující podmínky katalogu, nebo vyberte neveřejný stav.');
            }
        }
    }

    // Lock both retained and new media until all references have been written.
    $mediaIds = count($screenshotIds) <= 12 ? $screenshotIds : [];
    if ($form['icon_media_id'] !== null) {
        $mediaIds[] = $form['icon_media_id'];
    }
    if ($mediaIds !== []) {
        $placeholders = implode(',', array_fill(0, count($mediaIds), '?'));
        $mediaStmt = $pdo->prepare(
            "SELECT id, alt_text FROM cms_media
             WHERE id IN ({$placeholders}) AND visibility = 'public' AND mime_type LIKE 'image/%'
             ORDER BY id FOR UPDATE"
        );
        $mediaStmt->execute($mediaIds);
        $publicImages = $mediaStmt->fetchAll(PDO::FETCH_KEY_PAIR);
        if ($form['icon_media_id'] !== null && !array_key_exists($form['icon_media_id'], $publicImages)) {
            $addError('icon_media_id', 'Vybraná ikona není veřejný obrázek z knihovny médií.');
        }
        foreach ($screenshotIds as $screenshotId) {
            if (!array_key_exists($screenshotId, $publicImages)) {
                $addError('screenshots', 'Jeden nebo více snímků není veřejný obrázek. Zrušte výběr nedostupných snímků.');
            } elseif (trim((string)$publicImages[$screenshotId]) === '') {
                $addError('screenshots', 'Každý vybraný snímek musí mít v knihovně médií výstižný alt text.');
            }
        }
    }
    if ($errors !== []) {
        throw new DomainException('Neplatné údaje aplikace.');
    }
    if ($id === null) {
        $pdo->prepare(
            "INSERT INTO cms_appmarket_apps
             (name, slug, package_id, short_description, description, icon_media_id,
              website_url, support_url, privacy_url, license_label, status, is_featured,
              sort_order, created_by_user_id)
             VALUES (?,?,?,?,?,?,?,?,?,?,'draft',?,?,?)"
        )->execute([
            $form['name'],
            $form['slug'],
            $form['package_id'],
            $form['short_description'],
            $form['description'],
            $form['icon_media_id'],
            $form['website_url'],
            $form['support_url'],
            $form['privacy_url'],
            $form['license_label'],
            $form['is_featured'],
            $form['sort_order'],
            currentUserId(),
        ]);
        $savedAppId = (int)$pdo->lastInsertId();
    } else {
        $pdo->prepare(
            "UPDATE cms_appmarket_apps
             SET name = ?, slug = ?, package_id = ?, short_description = ?, description = ?,
                 icon_media_id = ?, website_url = ?, support_url = ?, privacy_url = ?,
                 license_label = ?, status = ?, is_featured = ?, sort_order = ?,
                 published_at = CASE WHEN ? = 'published' THEN COALESCE(published_at, NOW()) ELSE published_at END
             WHERE id = ?"
        )->execute([
            $form['name'],
            $form['slug'],
            $form['package_id'],
            $form['short_description'],
            $form['description'],
            $form['icon_media_id'],
            $form['website_url'],
            $form['support_url'],
            $form['privacy_url'],
            $form['license_label'],
            $form['status'],
            $form['is_featured'],
            $form['sort_order'],
            $form['status'],
            $id,
        ]);
    }

    // Retained screenshots keep their existing descriptions and captions.
    $screenshotStmt = $pdo->prepare('SELECT media_id FROM cms_appmarket_screenshots WHERE app_id = ? FOR UPDATE');
    $screenshotStmt->execute([$savedAppId]);
    $existingScreenshotIds = array_map('intval', $screenshotStmt->fetchAll(PDO::FETCH_COLUMN));
    $deleteScreenshotStmt = $pdo->prepare('DELETE FROM cms_appmarket_screenshots WHERE app_id = ? AND media_id = ?');
    foreach (array_diff($existingScreenshotIds, $screenshotIds) as $screenshotId) {
        $deleteScreenshotStmt->execute([$savedAppId, $screenshotId]);
    }
    $updateScreenshotStmt = $pdo->prepare(
        'UPDATE cms_appmarket_screenshots SET sort_order = ? WHERE app_id = ? AND media_id = ?'
    );
    $insertScreenshotStmt = $pdo->prepare(
        "INSERT INTO cms_appmarket_screenshots (app_id, media_id, alt_text, caption, sort_order)
         SELECT ?, id, alt_text, caption, ?
         FROM cms_media
         WHERE id = ?
           AND visibility = 'public'
           AND mime_type LIKE 'image/%'"
    );
    foreach ($screenshotIds as $sortOrder => $screenshotId) {
        if (in_array($screenshotId, $existingScreenshotIds, true)) {
            $updateScreenshotStmt->execute([$sortOrder, $savedAppId, $screenshotId]);
        } else {
            $insertScreenshotStmt->execute([$savedAppId, $sortOrder, $screenshotId]);
            if ($insertScreenshotStmt->rowCount() !== 1) {
                throw new RuntimeException('Vybraný snímek již není dostupný.');
            }
        }
    }
    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    if (!$e instanceof DomainException || $errors === []) {
        koraLog('error', 'appmarket app save failed', ['app_id' => $id, 'exception' => $e]);
        $addError('form', 'Zadané údaje zůstaly ve formuláři. Zkuste uložení znovu.');
    }
    $_SESSION['appmarket_form_flash'] = [
        'app_id' => $id,
        'form' => $submittedForm,
        'errors' => array_values($errors),
        'field_errors' => array_keys($errors),
        'screenshots' => is_array($_POST['screenshot_ids'] ?? []) ? $screenshotIds : null,
    ];
    header('Location: ' . $formTarget);
    exit;
}

$_SESSION['appmarket_notice'] = $id === null
    ? 'Aplikace byla uložena jako koncept. První vydání přidáte přes Aktualizovat verzi.'
    : 'Aplikace byla uložena.';
header('Location: ' . internalRedirectTarget(
    BASE_URL . '/admin/appmarket.php?app_id=' . $savedAppId,
    BASE_URL . '/admin/appmarket.php'
));
exit;
