<?php

require_once __DIR__ . '/layout.php';
requireCapability('content_manage_shared', 'Přístup odepřen. Pro správu událostí nemáte potřebné oprávnění.');
requireModuleEnabled('events');
verifyCsrf();

$pdo = db_connect();
$id = inputInt('post', 'id');
$redirectBase = BASE_URL . '/admin/event_form.php';
$redirectToForm = static function (string $errorCode) use ($redirectBase, $id) {
    $formInput = $_POST;
    unset($formInput['event_image_delete'], $formInput['confirm_event_image_delete']);
    adminEditorFormFlashStore('event', $id, $formInput);
    $query = $id !== null
        ? '?id=' . $id . '&err=' . rawurlencode($errorCode)
        : '?err=' . rawurlencode($errorCode);
    header('Location: ' . internalRedirectTarget($redirectBase . $query, BASE_URL . '/admin/events.php'));
    exit;
};

$existingEvent = null;
if (array_key_exists('event_image_delete', $_POST)
    || (array_key_exists('confirm_event_image_delete', $_POST) && $_POST['confirm_event_image_delete'] !== '1')) {
    $redirectToForm('image_confirm');
}
if (isset($_POST['id']) && $_POST['id'] !== '' && $id === null) {
    $redirectToForm('save');
}
foreach ($_POST as $value) {
    if (!is_scalar($value)) {
        $redirectToForm('save');
    }
}
$title = trim((string)($_POST['title'] ?? ''));
$submittedSlug = trim((string)($_POST['slug'] ?? ''));
$eventTypeId = inputInt('post', 'event_type_id');
$placeId = inputInt('post', 'place_id');
$eventKind = 'general';
$excerpt = trim((string)($_POST['excerpt'] ?? ''));
$description = (string)($_POST['description'] ?? '');
$programNote = (string)($_POST['program_note'] ?? '');
$location = trim((string)($_POST['location'] ?? ''));
$organizerName = trim((string)($_POST['organizer_name'] ?? ''));
$organizerEmailInput = trim((string)($_POST['organizer_email'] ?? ''));
$registrationUrlInput = trim((string)($_POST['registration_url'] ?? ''));
$priceNote = trim((string)($_POST['price_note'] ?? ''));
$accessibilityNote = trim((string)($_POST['accessibility_note'] ?? ''));
$isPublished = isset($_POST['is_published']) ? 1 : 0;
$adminNote = trim((string)($_POST['admin_note'] ?? ''));
$deleteImage = ($_POST['confirm_event_image_delete'] ?? '') === '1';

if ($id !== null) {
    $existingStmt = $pdo->prepare("SELECT * FROM cms_events WHERE id = ? AND deleted_at IS NULL");
    $existingStmt->execute([$id]);
    $existingEvent = $existingStmt->fetch() ?: null;
    if (!$existingEvent) {
        header('Location: ' . BASE_URL . '/admin/events.php');
        exit;
    }
}

if (($_POST['event_type_id'] ?? '') !== '' && $eventTypeId === null) {
    $redirectToForm('event_type');
}
if (($_POST['place_id'] ?? '') !== '' && $placeId === null) {
    $redirectToForm('place');
}
$placesEnabled = isModuleEnabled('places');
if (!$placesEnabled && $placeId !== null && $placeId !== (int)($existingEvent['place_id'] ?? 0)) {
    $redirectToForm('place');
}
$recurrenceFrequency = 'none';
$recurrenceInterval = 1;
$recurrenceCount = 1;
if ($id === null) {
    $recurrenceFrequency = normalizeEventRecurrenceFrequency((string)($_POST['recurrence_frequency'] ?? 'none'));
    $recurrenceInterval = (int)filter_var($_POST['recurrence_interval'] ?? 1, FILTER_VALIDATE_INT);
    $recurrenceCount = (int)filter_var($_POST['recurrence_count'] ?? 1, FILTER_VALIDATE_INT);
    if ($recurrenceFrequency !== ($_POST['recurrence_frequency'] ?? 'none')
        || ($recurrenceFrequency !== 'none' && ($recurrenceInterval < 1 || $recurrenceInterval > 12 || $recurrenceCount < 2 || $recurrenceCount > 52))) {
        $redirectToForm('recurrence');
    }
}

$canApproveEvent = currentUserHasCapability('content_approve_shared');
$publishAtInput = $canApproveEvent ? trim((string)($_POST['publish_at'] ?? '')) : '';
$publishAtSql = null;
if ($publishAtInput !== '') {
    $publishAtSql = validateDateTimeLocal($publishAtInput);
    if ($publishAtSql === null) {
        $redirectToForm('publish_at');
    }
}

$unpublishAtInput = $canApproveEvent ? trim((string)($_POST['unpublish_at'] ?? '')) : '';
$unpublishAtSql = null;
if ($unpublishAtInput !== '') {
    $unpublishAtSql = validateDateTimeLocal($unpublishAtInput);
    if ($unpublishAtSql === null) {
        $redirectToForm('unpublish_at');
    }
}

if ($publishAtSql !== null && $unpublishAtSql !== null && $publishAtSql >= $unpublishAtSql) {
    $redirectToForm('publish_range');
}

$eventDateInput = trim((string)($_POST['event_date'] ?? ''));
$eventTimeInput = trim((string)($_POST['event_time'] ?? '')) ?: '00:00';
$eventDateTime = null;
if ($eventDateInput !== '') {
    $eventDateTime = DateTimeImmutable::createFromFormat('Y-m-d H:i', $eventDateInput . ' ' . $eventTimeInput);
}

$eventEndInput = trim((string)($_POST['event_end_date'] ?? ''));
$eventEndTimeInput = trim((string)($_POST['event_end_time'] ?? '')) ?: '00:00';
$eventEndTime = null;
if ($eventEndInput !== '') {
    $eventEndTime = DateTimeImmutable::createFromFormat('Y-m-d H:i', $eventEndInput . ' ' . $eventEndTimeInput);
    if (!$eventEndTime || $eventEndTime->format('Y-m-d H:i') !== ($eventEndInput . ' ' . $eventEndTimeInput)) {
        $redirectToForm('dates');
    }
}

if ($title === '' || !$eventDateTime || $eventDateTime->format('Y-m-d H:i') !== ($eventDateInput . ' ' . $eventTimeInput)) {
    $redirectToForm('required');
}
if ((int)$eventDateTime->format('Y') < 1000 || ($eventEndTime && (int)$eventEndTime->format('Y') < 1000)) {
    $redirectToForm('dates');
}

$eventDate = $eventDateTime->format('Y-m-d H:i:s');
$eventEnd = null;
if ($eventEndTime) {
    $eventEnd = $eventEndTime->format('Y-m-d H:i:s');
    if ($eventEndTime < $eventDateTime) {
        $redirectToForm('dates');
    }
}

$organizerEmail = '';
if ($organizerEmailInput !== '') {
    $validatedEmail = filter_var($organizerEmailInput, FILTER_VALIDATE_EMAIL);
    if (!is_string($validatedEmail)) {
        $redirectToForm('organizer_email');
    }
    $organizerEmail = $validatedEmail;
}

$registrationUrl = normalizeDownloadExternalUrl($registrationUrlInput);
if ($registrationUrlInput !== '' && $registrationUrl === '') {
    $redirectToForm('registration_url');
}

$slug = eventSlug($submittedSlug !== '' ? $submittedSlug : $title);
if ($slug === '') {
    $redirectToForm('slug');
}

$oldImageFilename = (string)($existingEvent['image_file'] ?? '');
// Kopie a opakované termíny mohou sdílet soubor; upload nesmí smazat původní obrázek.
$imageUpload = uploadEventImage($_FILES['event_image'] ?? [], '');
if ($imageUpload['error'] !== '') {
    $redirectToForm('image');
}
$imageFilename = $imageUpload['uploaded'] ? $imageUpload['filename'] : $oldImageFilename;
if ($deleteImage) {
    $imageFilename = '';
}

try {
    $pdo->beginTransaction();
    $lock = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
    $eventType = null;
    if ($eventTypeId !== null) {
        $eventTypeStmt = $pdo->prepare("SELECT * FROM cms_event_types WHERE id = ?" . $lock);
        $eventTypeStmt->execute([$eventTypeId]);
        $eventType = $eventTypeStmt->fetch() ?: null;
        if (!$eventType) {
            throw new \DomainException('event_type');
        }
        $legacyKey = trim((string)($eventType['legacy_key'] ?? ''));
        $eventKind = $legacyKey !== ''
            ? normalizeEventKind($legacyKey)
            : substr(eventTypeSlug((string)($eventType['slug'] ?? $eventType['title'] ?? 'general')), 0, 50);
        if ($eventKind === '') {
            $eventKind = 'general';
        }
    } else {
        $eventKind = array_key_exists('event_type_id', $_POST) ? '' : normalizeEventKind((string)($_POST['event_kind'] ?? 'general'));
    }

    if ($placesEnabled && $placeId !== null) {
        $placeStmt = $pdo->prepare("SELECT id, deleted_at FROM cms_places WHERE id = ?" . $lock);
        $placeStmt->execute([$placeId]);
        $selectedPlace = $placeStmt->fetch() ?: null;
        $keepsCurrentTrashedPlace = $selectedPlace !== null
            && ($selectedPlace['deleted_at'] ?? null) !== null
            && $existingEvent !== null
            && (int)($existingEvent['place_id'] ?? 0) === $placeId;
        if ($selectedPlace === null || (($selectedPlace['deleted_at'] ?? null) !== null && !$keepsCurrentTrashedPlace)) {
            throw new \DomainException('place');
        }
    }
    $uniqueSlug = uniqueEventSlug($pdo, $slug, $id);
    if ($submittedSlug !== '' && $uniqueSlug !== $slug) {
        throw new \DomainException('slug');
    }
    $slug = $uniqueSlug;
    if ($id !== null) {
        $currentStmt = $pdo->prepare('SELECT * FROM cms_events WHERE id = ? AND deleted_at IS NULL' . $lock);
        $currentStmt->execute([$id]);
        if ($currentStmt->fetch() !== $existingEvent) {
            throw new \DomainException('save');
        }
        if (!$placesEnabled || !array_key_exists('place_id', $_POST)) {
            $placeId = $existingEvent['place_id'];
        }
        if (($existingEvent['preview_token'] ?? '') === '') {
            $previewToken = bin2hex(random_bytes(16));
            $pdo->prepare("UPDATE cms_events SET preview_token = ? WHERE id = ?")->execute([$previewToken, $id]);
        }

        $oldSnapshot = eventRevisionSnapshot($existingEvent);
        $oldPath = eventPublicPath($existingEvent);

        // Zpracování stavu (article_status z formuláře)
        $requestedStatus = trim($_POST['article_status'] ?? '');
        if (!in_array($requestedStatus, ['draft', 'pending', 'published'], true)) {
            $requestedStatus = $existingEvent['status'] ?? 'published';
        }
        if (!$canApproveEvent) {
            $publishAtSql = $existingEvent['publish_at'];
            $unpublishAtSql = $existingEvent['unpublish_at'];
            if ($requestedStatus === 'published') {
                $requestedStatus = 'pending';
            }
            $isPublished = 0;
        }

        // Při první publikaci (status draft/pending → published) aktualizovat created_at
        $publishingNow = $requestedStatus === 'published' && ($existingEvent['status'] ?? '') !== 'published';
        $createdAtClause = $publishingNow ? ', created_at = NOW()' : '';

        $stmt = $pdo->prepare(
            "UPDATE cms_events
             SET title = ?, slug = ?, event_kind = ?, event_type_id = ?, place_id = ?, excerpt = ?, description = ?, program_note = ?,
                 location = ?, organizer_name = ?, organizer_email = ?, registration_url = ?, price_note = ?,
                 accessibility_note = ?, image_file = ?, event_date = ?, event_end = ?, is_published = ?,
                 publish_at = ?, unpublish_at = ?, admin_note = ?, status = ?, updated_at = NOW(){$createdAtClause}
             WHERE id = ?"
        );
        $stmt->execute([
            $title,
            $slug,
            $eventKind,
            $eventTypeId,
            $placeId,
            $excerpt,
            $description,
            $programNote,
            $location,
            $organizerName,
            $organizerEmail,
            $registrationUrl,
            $priceNote,
            $accessibilityNote,
            $imageFilename,
            $eventDate,
            $eventEnd,
            $isPublished,
            $publishAtSql,
            $unpublishAtSql,
            $adminNote,
            $requestedStatus,
            $id,
        ]);

        saveRevision($pdo, 'event', $id, $oldSnapshot, eventRevisionSnapshot([
            'title' => $title,
            'slug' => $slug,
            'event_kind' => $eventKind,
            'event_type_id' => $eventTypeId,
            'place_id' => $placeId,
            'excerpt' => $excerpt,
            'description' => $description,
            'program_note' => $programNote,
            'location' => $location,
            'event_date' => $eventDate,
            'event_end' => $eventEnd,
            'organizer_name' => $organizerName,
            'organizer_email' => $organizerEmail,
            'registration_url' => $registrationUrl,
            'price_note' => $priceNote,
            'accessibility_note' => $accessibilityNote,
            'publish_at' => $publishAtSql,
            'unpublish_at' => $unpublishAtSql,
            'admin_note' => $adminNote,
            'is_published' => $isPublished,
        ]));
        upsertPathRedirect($pdo, $oldPath, eventPublicPath(['id' => $id, 'slug' => $slug]));
        logAction('event_edit', "id={$id} title={$title} slug={$slug} kind={$eventKind}");
    } else {
        $requestedStatus = trim($_POST['article_status'] ?? '');
        if (!in_array($requestedStatus, ['draft', 'pending', 'published'], true)) {
            $requestedStatus = 'draft';
        }
        if ($requestedStatus === 'published' && !$canApproveEvent) {
            $requestedStatus = 'pending';
        }
        $status = $requestedStatus;
        $visible = $canApproveEvent ? $isPublished : 0;

        $previewToken = bin2hex(random_bytes(16));
        $recurrenceGroupId = $recurrenceFrequency !== 'none' ? eventRecurrenceGroupId() : '';
        $stmt = $pdo->prepare(
            "INSERT INTO cms_events (
                title, slug, event_kind, event_type_id, place_id, recurrence_group_id, excerpt, description, program_note, location,
                organizer_name, organizer_email, registration_url, price_note, accessibility_note,
                image_file, event_date, event_end, is_published, publish_at, unpublish_at, admin_note, status, preview_token
             ) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)"
        );
        $stmt->execute([
            $title,
            $slug,
            $eventKind,
            $eventTypeId,
            $placeId,
            $recurrenceGroupId,
            $excerpt,
            $description,
            $programNote,
            $location,
            $organizerName,
            $organizerEmail,
            $registrationUrl,
            $priceNote,
            $accessibilityNote,
            $imageFilename,
            $eventDate,
            $eventEnd,
            $visible,
            $publishAtSql,
            $unpublishAtSql,
            $adminNote,
            $status,
            $previewToken,
        ]);
        $id = (int)$pdo->lastInsertId();

        if ($recurrenceFrequency !== 'none') {
            $copyStmt = $pdo->prepare(
                "INSERT INTO cms_events (
                    title, slug, event_kind, event_type_id, place_id, recurrence_group_id, excerpt, description, program_note, location,
                    organizer_name, organizer_email, registration_url, price_note, accessibility_note,
                    image_file, event_date, event_end, is_published, publish_at, unpublish_at, admin_note, status, preview_token
                 ) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)"
            );

            $eventDuration = $eventEndTime instanceof DateTimeImmutable
                ? $eventDateTime->diff($eventEndTime)
                : null;
            for ($index = 1; $index < $recurrenceCount; $index++) {
                $offset = $recurrenceInterval * $index;
                $shiftedStart = eventRecurrenceShift($eventDateTime, $recurrenceFrequency, $offset);
                // Nezávislý posun konce po měsících může skončit před posunutým začátkem.
                $shiftedEnd = $eventDuration !== null
                    ? $shiftedStart->add($eventDuration)
                    : null;
                if ((int)$shiftedStart->format('Y') > 9999 || ($shiftedEnd && (int)$shiftedEnd->format('Y') > 9999)) {
                    throw new \DomainException('recurrence');
                }
                $copySlug = uniqueEventSlug($pdo, rtrim(substr($slug, 0, 244), '-') . '-' . $shiftedStart->format('Y-m-d'), null);

                $copyStmt->execute([
                    $title,
                    $copySlug,
                    $eventKind,
                    $eventTypeId,
                    $placeId,
                    $recurrenceGroupId,
                    $excerpt,
                    $description,
                    $programNote,
                    $location,
                    $organizerName,
                    $organizerEmail,
                    $registrationUrl,
                    $priceNote,
                    $accessibilityNote,
                    $imageFilename,
                    $shiftedStart->format('Y-m-d H:i:s'),
                    $shiftedEnd?->format('Y-m-d H:i:s'),
                    $visible,
                    $publishAtSql,
                    $unpublishAtSql,
                    $adminNote,
                    $status,
                    bin2hex(random_bytes(16)),
                ]);
            }
        }
        logAction('event_add', "id={$id} title={$title} slug={$slug} kind={$eventKind} status={$status}");
    }
    $pdo->commit();
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    if ($imageUpload['uploaded']) {
        deleteEventImageFile((string)$imageUpload['filename']);
    }
    if ($exception instanceof \DomainException) {
        $reason = $exception->getMessage();
        if ($reason === 'article_redirect_conflict') {
            $redirectToForm('slug');
        }
        if (in_array($reason, ['slug', 'event_type', 'place', 'recurrence', 'save'], true)) {
            $redirectToForm($reason);
        }
    }
    koraLog('error', 'event save failed', ['event_id' => $id, 'exception' => $exception]);
    $redirectToForm('save');
}

$obsoleteImageFiles = [$oldImageFilename];
if ($imageUpload['uploaded']) {
    $obsoleteImageFiles[] = (string)$imageUpload['filename'];
}
foreach (array_unique($obsoleteImageFiles) as $obsoleteImageFile) {
    if ($obsoleteImageFile === '' || $obsoleteImageFile === $imageFilename) {
        continue;
    }
    try {
        // I položky v Koši vlastní obrázek, který potřebují při obnovení.
        $imageUsageStmt = $pdo->prepare('SELECT COUNT(*) FROM cms_events WHERE image_file = ?');
        $imageUsageStmt->execute([$obsoleteImageFile]);
        if ((int)$imageUsageStmt->fetchColumn() === 0) {
            deleteEventImageFile($obsoleteImageFile);
        }
    } catch (PDOException $exception) {
        koraLog('warning', 'event image cleanup failed', ['event_id' => $id, 'exception' => $exception]);
    }
}
if (($existingEvent['status'] ?? '') !== 'pending' && $requestedStatus === 'pending') {
    notifyPendingContent('Událost', $title, '/admin/events.php');
}

// Uvolnění zámku obsahu po úspěšném uložení
releaseContentLock('event', $id);

header('Location: ' . BASE_URL . '/admin/events.php');
exit;
