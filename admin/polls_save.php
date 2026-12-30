<?php

require_once __DIR__ . '/layout.php';
requireCapability('content_manage_shared', 'Přístup odepřen. Pro správu anket nemáte potřebné oprávnění.');
requireModuleEnabled('polls');
requireHttpMethods(['POST']);
verifyCsrf();

$pdo = db_connect();
$id = inputInt('post', 'id');
$defaultRedirect = BASE_URL . '/admin/polls.php';
$redirectTarget = internalRedirectTarget(is_string($_POST['redirect'] ?? null) ? trim($_POST['redirect']) : '', $defaultRedirect);
$submittedReview = is_string($_POST['poll_review'] ?? null) ? $_POST['poll_review'] : '';
if ($id === null && (($_POST['id'] ?? '') !== '' || isset($_POST['poll_review']))) {
    $_SESSION['admin_content_error'] = 'Anketu se nepodařilo určit. Zopakujte výběr.';
    header('Location: ' . $defaultRedirect);
    exit;
}

$redirectToForm = static function (?int $pollId, string $errorCode, string $backUrl) use ($defaultRedirect, $pdo, $submittedReview) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    adminEditorFormFlashStore('poll', $pollId, $_POST);
    $submittedOptions = [];
    $texts = is_array($_POST['options'] ?? null) ? $_POST['options'] : [];
    $ids = is_array($_POST['option_ids'] ?? null) ? $_POST['option_ids'] : [];
    foreach (array_slice($texts, 0, 10, true) as $index => $text) {
        if (is_scalar($text)) {
            $submittedOptions[] = ['id' => is_scalar($ids[$index] ?? null) ? (int)$ids[$index] : 0,
                'option_text' => (string)$text];
        }
    }
    $_SESSION['cms_poll_options_flash'][$pollId ?? 'new'] = ['review' => $submittedReview, 'options' => $submittedOptions];
    $params = ['err' => $errorCode];
    if ($pollId !== null) {
        $params['id'] = (string)$pollId;
    }
    if ($backUrl !== '' && $backUrl !== $defaultRedirect) {
        $params['redirect'] = $backUrl;
    }

    header('Location: ' . BASE_URL . appendUrlQuery('/admin/polls_form.php', $params));
    exit;
};

foreach (['question', 'slug', 'description', 'vote_mode', 'max_choices', 'status', 'results_visibility',
    'start_date', 'start_time', 'end_date', 'end_time', 'meta_title', 'meta_description'] as $name) {
    if (!is_string($_POST[$name] ?? null) || str_contains($_POST[$name], "\0")) {
        $redirectToForm($id, 'incomplete', $redirectTarget);
    }
}
foreach (['status' => ['active', 'closed'], 'vote_mode' => array_keys(pollVoteModeOptions()),
    'results_visibility' => array_keys(pollResultsVisibilityOptions())] as $setting => $permitted) {
    if (!in_array($_POST[$setting], $permitted, true)) {
        $redirectToForm($id, $setting, $redirectTarget);
    }
}
$question = trim((string)$_POST['question']);
$submittedSlug = trim((string)($_POST['slug'] ?? ''));
$description = trim((string)($_POST['description'] ?? ''));
$status = $_POST['status'];
$metaTitle = trim($_POST['meta_title']);
$metaDescription = trim((string)($_POST['meta_description'] ?? ''));
$voteMode = pollVoteMode((string)($_POST['vote_mode'] ?? 'single'));
$resultsVisibility = pollResultsVisibility((string)($_POST['results_visibility'] ?? 'after_vote'));
$rawMaxChoices = trim((string)($_POST['max_choices'] ?? ''));
foreach (['question' => [$question, 500], 'slug' => [$submittedSlug, 255], 'meta_title' => [$metaTitle, 160],
    'meta_description' => [$metaDescription, 320]] as $name => [$value, $limit]) {
    if (mb_strlen($value) > $limit) {
        $redirectToForm($id, $name, $redirectTarget);
    }
}
if (($_POST['start_date'] === '' && $_POST['start_time'] !== '') || ($_POST['end_date'] === '' && $_POST['end_time'] !== '')) {
    $redirectToForm($id, 'dates', $redirectTarget);
}
$isValidDate = static function (string $value): bool {
    $dateTime = DateTime::createFromFormat('Y-m-d', $value);
    $errors = DateTime::getLastErrors();
    $hasErrors = is_array($errors)
        && ($errors['warning_count'] > 0 || $errors['error_count'] > 0);

    return $dateTime !== false && !$hasErrors && $dateTime->format('Y-m-d') === $value;
};
$isValidTime = static function (string $value): bool {
    $dateTime = DateTime::createFromFormat('H:i', $value);
    $errors = DateTime::getLastErrors();
    $hasErrors = is_array($errors)
        && ($errors['warning_count'] > 0 || $errors['error_count'] > 0);

    return $dateTime !== false && !$hasErrors && $dateTime->format('H:i') === $value;
};
$composeDateTime = static function (string $date, string $time): ?string {
    $dateTime = DateTime::createFromFormat('Y-m-d H:i', $date . ' ' . $time);
    $errors = DateTime::getLastErrors();
    $hasErrors = is_array($errors)
        && ($errors['warning_count'] > 0 || $errors['error_count'] > 0);

    if ($dateTime === false || $hasErrors || $dateTime->format('Y-m-d H:i') !== ($date . ' ' . $time)) {
        return null;
    }

    return $dateTime->format('Y-m-d H:i:s');
};

$startDate = null;
if ($_POST['start_date'] !== '') {
    $startDateInput = trim((string)$_POST['start_date']);
    $startTimeInput = $_POST['start_time'] === '' ? '00:00' : trim($_POST['start_time']);
    if (!$isValidDate($startDateInput) || !$isValidTime($startTimeInput)) {
        $redirectToForm($id, 'dates', $redirectTarget);
    }
    $startDate = $composeDateTime($startDateInput, $startTimeInput);
    if ($startDate === null) {
        $redirectToForm($id, 'dates', $redirectTarget);
    }
}
$endDate = null;
if ($_POST['end_date'] !== '') {
    $endDateInput = trim((string)$_POST['end_date']);
    $endTimeInput = $_POST['end_time'] === '' ? '00:00' : trim($_POST['end_time']);
    if (!$isValidDate($endDateInput) || !$isValidTime($endTimeInput)) {
        $redirectToForm($id, 'dates', $redirectTarget);
    }
    $endDate = $composeDateTime($endDateInput, $endTimeInput);
    if ($endDate === null) {
        $redirectToForm($id, 'dates', $redirectTarget);
    }
}
if ($startDate !== null && $endDate !== null && $endDate <= $startDate) {
    $redirectToForm($id, 'range', $redirectTarget);
}

$optionTexts = is_array($_POST['options'] ?? null) ? $_POST['options'] : [];
$optionIds = is_array($_POST['option_ids'] ?? null) ? $_POST['option_ids'] : [];
if (array_keys($optionTexts) !== array_keys($optionIds)) {
    $redirectToForm($id, 'invalid_options', $redirectTarget);
}
$validOptions = [];
$seenOptionIds = [];
foreach ($optionTexts as $index => $text) {
    if (!is_string($text) || !is_string($optionIds[$index]) || str_contains($text, "\0")) {
        $redirectToForm($id, 'invalid_options', $redirectTarget);
    }
    $normalizedText = trim((string)$text);
    if (mb_strlen($normalizedText) > 500) {
        $redirectToForm($id, 'option_length', $redirectTarget);
    }

    $optionId = filter_var($optionIds[$index] ?? 0, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
    if ($optionId === false || ($optionId > 0 && isset($seenOptionIds[$optionId]))) {
        $redirectToForm($id, 'invalid_options', $redirectTarget);
    }
    if ($optionId > 0) {
        $seenOptionIds[$optionId] = true;
    }
    if ($normalizedText === '') {
        continue;
    }
    $validOptions[] = [
        'id' => $optionId,
        'text' => $normalizedText,
        'sort' => count($validOptions),
    ];
}

if ($question === '' || count($validOptions) < 2) {
    $redirectToForm($id, $question === '' ? (count($validOptions) < 2 ? 'required' : 'no_question') : 'few_options', $redirectTarget);
}
if (count($validOptions) > 10) {
    $redirectToForm($id, 'max_options', $redirectTarget);
}

$maxChoices = null;
if ($voteMode === 'multiple') {
    if ($rawMaxChoices === '') {
        $maxChoices = min(2, count($validOptions));
    } else {
        $parsedMaxChoices = filter_var($rawMaxChoices, FILTER_VALIDATE_INT, ['options' => ['min_range' => 2]]);
        if ($parsedMaxChoices === false || (int)$parsedMaxChoices > count($validOptions)) {
            $redirectToForm($id, 'max_choices', $redirectTarget);
        }
        $maxChoices = (int)$parsedMaxChoices;
    }
}

$slug = pollSlug($submittedSlug !== '' ? $submittedSlug : $question);
if ($slug === '') {
    $redirectToForm($id, 'slug', $redirectTarget);
}

$uniqueSlug = uniquePollSlug($pdo, $slug, $id);
if ($submittedSlug !== '' && $uniqueSlug !== $slug) {
    $redirectToForm($id, 'slug', $redirectTarget);
}
$slug = $uniqueSlug;

try {
    $pdo->beginTransaction();
    $existingPoll = null;
    $existingOptions = [];
    if ($id !== null) {
        $existingPoll = pollLockForWrite($pdo, $id);
        if ($existingPoll === null || !empty($existingPoll['deleted_at'])) {
            $pdo->rollBack();
            $_SESSION['admin_content_error'] = 'Anketa už není dostupná. Nic se nezměnilo.';
            header('Location: ' . $defaultRedirect);
            exit;
        }
        $existingOptions = pollLockedOptions($pdo, $id);
        if (!hash_equals(pollEditorReview($existingPoll, $existingOptions), $submittedReview)) {
            $redirectToForm($id, 'changed', $redirectTarget);
        }
        $candidate = ['id' => $id, 'question' => $question, 'vote_mode' => $voteMode, 'max_choices' => $maxChoices];
        if (pollBallotReview($existingPoll, $existingOptions, includeContext: false)
            !== pollBallotReview($candidate, $validOptions, includeContext: false)) {
            foreach ($existingOptions as $existingOption) {
                if (pollOptionHasVotes($pdo, $id, (int)$existingOption['id'])) {
                    $redirectToForm($id, 'has_votes', $redirectTarget);
                }
            }
        }
    }

    $allowedOptionIds = array_map(static fn (array $option): int => (int)$option['id'], $existingOptions);
    foreach ($validOptions as $option) {
        if ($option['id'] > 0 && !in_array($option['id'], $allowedOptionIds, true)) {
            $redirectToForm($id, 'invalid_options', $redirectTarget);
        }
    }

    if ($existingPoll !== null) {
        $pdo->prepare(
            "UPDATE cms_polls
             SET question = ?, slug = ?, description = ?, vote_mode = ?, max_choices = ?,
                 results_visibility = ?, status = ?, start_date = ?, end_date = ?,
                 meta_title = ?, meta_description = ?
             WHERE id = ?"
        )->execute([
            $question,
            $slug,
            $description !== '' ? $description : null,
            $voteMode,
            $maxChoices,
            $resultsVisibility,
            $status,
            $startDate,
            $endDate,
            $metaTitle,
            $metaDescription !== '' ? $metaDescription : null,
            $id,
        ]);

        $existingMap = [];
        foreach ($existingOptions as $existingOption) {
            $existingMap[(int)$existingOption['id']] = $existingOption;
        }

        $submittedExistingIds = [];
        foreach ($validOptions as $option) {
            if ($option['id'] > 0) {
                $submittedExistingIds[] = $option['id'];
            }
        }

        foreach ($existingMap as $existingOptionId => $existingOption) {
            if (!in_array($existingOptionId, $submittedExistingIds, true)) {
                $pdo->prepare("DELETE FROM cms_poll_options WHERE id = ? AND poll_id = ?")
                    ->execute([$existingOptionId, $id]);
            }
        }

        $updateOptionStmt = $pdo->prepare(
            "UPDATE cms_poll_options
             SET option_text = ?, sort_order = ?
             WHERE id = ? AND poll_id = ?"
        );
        $insertOptionStmt = $pdo->prepare(
            "INSERT INTO cms_poll_options (poll_id, option_text, sort_order)
             VALUES (?, ?, ?)"
        );

        foreach ($validOptions as $option) {
            if ($option['id'] > 0 && isset($existingMap[$option['id']])) {
                $updateOptionStmt->execute([$option['text'], $option['sort'], $option['id'], $id]);
            } else {
                $insertOptionStmt->execute([$id, $option['text'], $option['sort']]);
            }
        }

        saveRevision(
            $pdo,
            'poll',
            (int)$id,
            pollRevisionSnapshot($existingPoll, $existingOptions),
            pollRevisionSnapshot([
                'question' => $question,
                'slug' => $slug,
                'description' => $description,
                'vote_mode' => $voteMode,
                'max_choices' => $maxChoices,
                'results_visibility' => $resultsVisibility,
                'status' => $status,
                'start_date' => $startDate,
                'end_date' => $endDate,
                'meta_title' => $metaTitle,
                'meta_description' => $metaDescription,
            ], $validOptions),
            true
        );

        upsertPathRedirect($pdo, pollPublicPath($existingPoll), pollPublicPath(['id' => $id, 'slug' => $slug]), 301, true);
        $pdo->commit();
        logAction('poll_edit', "id={$id} question={$question} slug={$slug} status={$status}");
    } else {
        $pdo->prepare(
            "INSERT INTO cms_polls (
                question, slug, description, vote_mode, max_choices, results_visibility,
                status, start_date, end_date, meta_title, meta_description
             ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
        )->execute([
            $question,
            $slug,
            $description !== '' ? $description : null,
            $voteMode,
            $maxChoices,
            $resultsVisibility,
            $status,
            $startDate,
            $endDate,
            $metaTitle,
            $metaDescription !== '' ? $metaDescription : null,
        ]);

        $newId = (int)$pdo->lastInsertId();
        $insertOptionStmt = $pdo->prepare(
            "INSERT INTO cms_poll_options (poll_id, option_text, sort_order)
             VALUES (?, ?, ?)"
        );
        foreach ($validOptions as $option) {
            $insertOptionStmt->execute([$newId, $option['text'], $option['sort']]);
        }

        $pdo->commit();
        $id = $newId;
        logAction('poll_add', "id={$id} question={$question} slug={$slug} status={$status}");
    }
} catch (\Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    koraLog('warning', 'admin poll save failed', [
        'poll_id' => $id,
        'exception' => $e,
    ]);
    $redirectToForm($id, 'save', $redirectTarget);
}

header('Location: ' . $redirectTarget);
exit;
