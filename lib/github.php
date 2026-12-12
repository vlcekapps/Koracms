<?php

// GitHub issue bridge helpery pro formuláře

/**
 * @param array<string, mixed> $values
 * @return array{repository:string,title:string,body:string,labels:string}
 */
function githubIssueDraftValues(array $values): array
{
    return [
        'repository' => is_string($values['repository'] ?? null) ? $values['repository'] : '',
        'title' => is_string($values['title'] ?? null) ? $values['title'] : '',
        'body' => is_string($values['body'] ?? null) ? $values['body'] : '',
        'labels' => is_string($values['labels'] ?? null) ? $values['labels'] : '',
    ];
}

/**
 * @param array{repository:string,title:string,body:string,labels:string} $draft
 * @return list<string>
 */
function githubIssueDraftErrorFields(array $draft, string $confirmField, mixed $confirmation): array
{
    return array_values(array_filter([
        normalizeGitHubRepository($draft['repository']) === '' ? 'github_issue_repository' : null,
        trim($draft['title']) === '' ? 'github_issue_title' : null,
        trim($draft['body']) === '' ? 'github_issue_body' : null,
        $confirmation !== '1' ? $confirmField : null,
    ]));
}

/**
 * @param array{repository:string,title:string,body:string,labels:string} $draft
 * @param list<string> $errorFields
 */
function githubIssueDraftStore(int $submissionId, array $draft, array $errorFields = []): void
{
    if ($submissionId <= 0) {
        return;
    }
    if (!is_array($_SESSION['github_issue_drafts'] ?? null)) {
        $_SESSION['github_issue_drafts'] = [];
    }
    $_SESSION['github_issue_drafts'][$submissionId] = [
        'draft' => githubIssueDraftValues($draft),
        'error_fields' => $errorFields,
    ];
}

/**
 * @return array{draft:array{repository:string,title:string,body:string,labels:string},error_fields:list<string>}|array{}
 */
function githubIssueDraftPull(int $submissionId): array
{
    if (!is_array($_SESSION['github_issue_drafts'] ?? null)) {
        unset($_SESSION['github_issue_drafts']);
        return [];
    }
    $flash = $_SESSION['github_issue_drafts'][$submissionId] ?? null;
    unset($_SESSION['github_issue_drafts'][$submissionId]);
    if ($_SESSION['github_issue_drafts'] === []) {
        unset($_SESSION['github_issue_drafts']);
    }
    if (!is_array($flash) || !is_array($flash['draft'] ?? null)) {
        return [];
    }
    return [
        'draft' => githubIssueDraftValues($flash['draft']),
        'error_fields' => is_array($flash['error_fields'] ?? null)
            ? array_values(array_filter($flash['error_fields'], 'is_string'))
            : [],
    ];
}

function githubIssueBridgeEnabled(): bool
{
    return getSetting('github_issues_enabled', '0') === '1';
}

function githubIssueBridgeToken(): string
{
    return defined('GITHUB_ISSUES_TOKEN') ? trim((string)GITHUB_ISSUES_TOKEN) : '';
}

function githubIssueBridgeHasToken(): bool
{
    return githubIssueBridgeToken() !== '';
}

function normalizeGitHubRepository(string $value): string
{
    $value = trim($value);
    if ($value === '') {
        return '';
    }

    $value = preg_replace('#^https?://github\.com/#i', '', $value);
    $value = trim((string)$value, " \t\n\r\0\x0B/");

    if (strlen($value) > 255 || !preg_match('/^[A-Za-z0-9_.-]+\/[A-Za-z0-9_.-]+$/D', $value)
        || array_intersect(explode('/', $value), ['.', '..']) !== []) {
        return '';
    }

    return $value;
}

function githubIssueBridgeRepository(): string
{
    return normalizeGitHubRepository(getSetting('github_issues_repository', ''));
}

function githubIssueBridgeReady(): bool
{
    return githubIssueBridgeEnabled()
        && githubIssueBridgeHasToken();
}

function githubIssueAbsoluteUrl(string $path): string
{
    $normalizedPath = trim($path);
    if ($normalizedPath === '') {
        return '';
    }

    if (preg_match('#^https?://#i', $normalizedPath)) {
        return $normalizedPath;
    }

    $base = BASE_URL;
    if ($base === '' || !preg_match('#^https?://#i', $base)) {
        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
        $base = $scheme . '://' . $host . $base;
    }

    return rtrim($base, '/') . '/' . ltrim($normalizedPath, '/');
}

/**
 * @param array<string, mixed> $submission
 * @return list<string>
 */
function githubIssueLabelsFromSubmission(array $submission): array
{
    $labels = [];
    $normalized = formSubmissionNormalizeLabels((string)($submission['labels'] ?? ''));
    if ($normalized !== '') {
        foreach (explode(',', $normalized) as $label) {
            $label = trim($label);
            if ($label !== '') {
                $labels[] = $label;
            }
        }
    }

    $priority = normalizeFormSubmissionPriority((string)($submission['priority'] ?? 'medium'));
    $labels[] = 'priority:' . $priority;

    return array_values(array_unique($labels));
}

/**
 * @param array<int|string, string> $labels
 */
function githubIssueLabelsCsv(array $labels): string
{
    return implode(', ', array_values(array_filter(array_map('trim', $labels), static fn (string $item): bool => $item !== '')));
}

/**
 * @param array<string, array<string, mixed>> $fieldsByName
 * @param array<string, mixed> $submissionData
 */
function githubIssueTitleCandidate(array $fieldsByName, array $submissionData): string
{
    $preferredNames = [
        'strucne_shrnuti',
        'nazev_navrhu',
        'nazev_problemu',
        'tema',
        'summary',
        'title',
        'subject',
    ];

    foreach ($preferredNames as $fieldName) {
        if (!isset($fieldsByName[$fieldName])) {
            continue;
        }

        $displayValue = trim(formSubmissionDisplayValueForField($fieldsByName[$fieldName], $submissionData[$fieldName] ?? ''));
        if ($displayValue !== '') {
            return $displayValue;
        }
    }

    foreach ($fieldsByName as $fieldName => $field) {
        $fieldType = normalizeFormFieldType((string)($field['field_type'] ?? 'text'));
        if (!formFieldStoresSubmissionValue($field) || in_array($fieldType, ['hidden', 'consent', 'file', 'checkbox', 'checkbox_group'], true)) {
            continue;
        }

        $displayValue = trim(formSubmissionDisplayValueForField($field, $submissionData[$fieldName] ?? ''));
        if ($displayValue !== '') {
            return $displayValue;
        }
    }

    return '';
}

/**
 * @param array<string, mixed> $form
 * @param array<string, mixed> $submission
 * @param array<string, array<string, mixed>> $fieldsByName
 * @param array<string, mixed> $submissionData
 */
function githubIssueDefaultTitle(array $form, array $submission, array $fieldsByName, array $submissionData): string
{
    $reference = formSubmissionReference($form, $submission);
    $candidate = githubIssueTitleCandidate($fieldsByName, $submissionData);
    if ($candidate === '') {
        $candidate = trim((string)($form['title'] ?? 'Hlášení z formuláře'));
    }

    $title = '[' . $reference . '] ' . $candidate;
    return trim(mb_strimwidth($title, 0, 180, '…', 'UTF-8'));
}

/**
 * @return list<string>
 */
function githubIssueMarkdownFileList(int $submissionId, string $fieldName, mixed $value): array
{
    $items = formSubmissionFileItems($value);
    $fieldName = trim($fieldName);
    if ($submissionId <= 0 || $fieldName === '') {
        return [];
    }

    $links = [];
    foreach ($items as $index => $item) {
        $originalName = trim((string)($item['original_name'] ?? ''));
        $storedName = formSubmissionStoredFileName($item);
        $url = $storedName !== ''
            ? githubIssueAbsoluteUrl(formSubmissionFileDownloadPath($submissionId, $fieldName, (int)$index))
            : '';
        if ($originalName === '' || $url === '') {
            continue;
        }

        $links[] = '- [' . $originalName . '](' . $url . ')';
    }

    return $links;
}

/**
 * @param array<string, mixed> $form
 * @param array<string, mixed> $submission
 * @param array<string, array<string, mixed>> $fieldsByName
 * @param array<string, mixed> $submissionData
 */
function githubIssueDefaultBody(array $form, array $submission, array $fieldsByName, array $submissionData): string
{
    $reference = formSubmissionReference($form, $submission);
    $lines = [
        '## Kontext hlášení',
        '- Formulář: ' . trim((string)($form['title'] ?? '')),
        '- Reference: ' . $reference,
        '- Přijato: ' . formatCzechDate((string)($submission['created_at'] ?? '')),
        '- Priorita: ' . formSubmissionPriorityLabel((string)($submission['priority'] ?? 'medium')),
    ];

    $labels = formSubmissionNormalizeLabels((string)($submission['labels'] ?? ''));
    if ($labels !== '') {
        $lines[] = '- Štítky formuláře: ' . $labels;
    }

    $recipient = formSubmissionRecipient($form, $fieldsByName, $submissionData);
    if ($recipient !== []) {
        $lines[] = '- Kontakt na odesílatele: ' . (string)$recipient['email'];
    }

    $summary = formSubmissionSummary($fieldsByName, $submissionData, 3);
    if ($summary !== '') {
        $lines[] = '- Rychlé shrnutí: ' . str_replace(' · ', '; ', $summary);
    }

    $lines[] = '';
    $lines[] = '## Odeslaná data';

    foreach ($fieldsByName as $fieldName => $field) {
        $fieldType = normalizeFormFieldType((string)($field['field_type'] ?? 'text'));
        if (!formFieldStoresSubmissionValue($field) || in_array($fieldType, ['hidden', 'consent'], true)) {
            continue;
        }

        $label = trim((string)($field['label'] ?? $fieldName));
        if ($fieldType === 'file') {
            $fileLinks = githubIssueMarkdownFileList((int)($submission['id'] ?? 0), $fieldName, $submissionData[$fieldName] ?? []);
            if ($fileLinks === []) {
                continue;
            }

            $lines[] = '### ' . $label;
            foreach ($fileLinks as $fileLink) {
                $lines[] = $fileLink;
            }
            $lines[] = '';
            continue;
        }

        $displayValue = trim(formSubmissionDisplayValueForField($field, $submissionData[$fieldName] ?? ''));
        if ($displayValue === '') {
            continue;
        }

        $lines[] = '### ' . $label;
        $lines[] = $displayValue;
        $lines[] = '';
    }

    return trim(implode("\n", $lines));
}

/**
 * @param list<string> $labels
 */
function githubIssueComposeUrl(string $repository, string $title, string $body, array $labels = []): string
{
    $normalizedRepository = normalizeGitHubRepository($repository);
    if ($normalizedRepository === '') {
        return '';
    }

    return 'https://github.com/' . $normalizedRepository . '/issues/new?' . http_build_query([
        'title' => trim($title),
        'body' => trim($body),
        'labels' => githubIssueLabelsCsv($labels),
    ]);
}

/**
 * @return array{repository:string, number:int, url:string}|null
 */
function githubIssueParseUrl(string $url): ?array
{
    $normalizedUrl = trim($url);
    if ($normalizedUrl === '') {
        return null;
    }

    if (strlen($normalizedUrl) > 2048
        || !preg_match('~^https://github\.com/([A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+)/issues/([0-9]+)/?(?:[?#][^\r\n]*)?$~iD', $normalizedUrl, $matches)) {
        return null;
    }
    $repository = normalizeGitHubRepository($matches[1]);
    $number = filter_var(ltrim($matches[2], '0'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 2147483647]]);
    if ($repository === '' || $number === false) {
        return null;
    }

    return [
        'repository' => $repository,
        'number' => (int)$number,
        'url' => 'https://github.com/' . $repository . '/issues/' . $number,
    ];
}

/**
 * Use configured intent for review even if DNS is temporarily unavailable.
 * The dispatcher still validates the destination immediately before sending.
 * @param array<string,mixed> $form
 */
function githubIssueWebhookReview(array $form, string $event, int $submissionId): string
{
    $url = trim((string)($form['webhook_url'] ?? ''));
    if ((int)($form['webhook_enabled'] ?? 0) !== 1 || $url === ''
        || !in_array($event, formWebhookEventList($form['webhook_events'] ?? ''), true)) {
        return '';
    }
    return hash('sha256', $submissionId . ':' . $event . ':' . $url);
}

function githubIssueLinkDraftStore(int $submissionId, string $url): void
{
    $_SESSION['github_issue_links'][$submissionId] = mb_substr($url, 0, 2048, 'UTF-8');
}

function githubIssueLinkDraftPull(int $submissionId): string
{
    $value = $_SESSION['github_issue_links'][$submissionId] ?? '';
    unset($_SESSION['github_issue_links'][$submissionId]);
    if (empty($_SESSION['github_issue_links'])) {
        unset($_SESSION['github_issue_links']);
    }
    return is_string($value) ? $value : '';
}

// Serialize both actions on one submission, without a transaction during the remote call.
function githubIssueSubmissionLock(PDO $pdo, int $submissionId, bool $acquire): bool
{
    $key = "SHA2(CONCAT(DATABASE(), ':kora:issue:', ?), 256)";
    $stmt = $pdo->prepare($acquire ? "SELECT GET_LOCK($key, 0)" : "SELECT RELEASE_LOCK($key)");
    $stmt->execute([$submissionId]);
    return (int)$stmt->fetchColumn() === 1;
}

/**
 * @param array{repository:string,number:int,url:string} $issue
 */
function githubIssueSaveLink(PDO $pdo, int $submissionId, array $issue, bool $created): bool
{
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare(
            "UPDATE cms_form_submissions
             SET github_issue_repository = ?, github_issue_number = ?, github_issue_url = ?, updated_at = NOW()
             WHERE id = ? AND github_issue_url = '' AND github_issue_repository = '' AND github_issue_number IS NULL"
        );
        $stmt->execute([$issue['repository'], $issue['number'], $issue['url'], $submissionId]);
        if ($stmt->rowCount() !== 1) {
            $pdo->rollBack();
            return false;
        }
        formSubmissionHistoryCreate(
            $pdo,
            $submissionId,
            currentUserId(),
            $created ? 'github_issue_create' : 'github_issue_link',
            ($created ? 'Bylo vytvořeno GitHub issue ' : 'K hlášení bylo připojeno existující GitHub issue ')
                . $issue['repository'] . '#' . $issue['number'] . '.'
        );
        $pdo->commit();
        return true;
    } catch (\Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

/**
 * @param array<string, mixed> $submission
 */
function formSubmissionHasGitHubIssueData(array $submission): bool
{
    return ($submission['github_issue_url'] ?? '') !== ''
        || isset($submission['github_issue_number'])
        || ($submission['github_issue_repository'] ?? '') !== '';
}

/**
 * @param array<string, mixed> $submission
 * @return array{repository:string,number:int,url:string,label:string}|null
 */
function formSubmissionGitHubIssue(array $submission): ?array
{
    $issue = githubIssueParseUrl((string)($submission['github_issue_url'] ?? ''));
    if ($issue === null || (string)$issue['number'] !== (string)($submission['github_issue_number'] ?? '')
        || strcasecmp($issue['repository'], normalizeGitHubRepository((string)($submission['github_issue_repository'] ?? ''))) !== 0) {
        return null;
    }
    return $issue + ['label' => $issue['repository'] . '#' . $issue['number']];
}

/** @param array<string, mixed> $submission */
function formSubmissionHasGitHubIssue(array $submission): bool
{
    return formSubmissionGitHubIssue($submission) !== null;
}

/** @param array<string, mixed> $submission */
function formSubmissionGitHubIssueLabel(array $submission): string
{
    return formSubmissionGitHubIssue($submission)['label'] ?? 'Nepřipojeno';
}

/**
 * @param list<string> $headers
 */
function githubApiResponseStatus(array $headers): int
{
    foreach ($headers as $header) {
        if (preg_match('#^HTTP/\S+\s+([0-9]{3})#', $header, $matches)) {
            return (int)$matches[1];
        }
    }

    return 0;
}

/** @return array{repository:string,number:int,url:string}|null */
function githubIssueFromCreateResponse(int $status, string $repository, mixed $data): ?array
{
    if ($status !== 201 || !is_array($data) || !is_string($data['html_url'] ?? null)) {
        return null;
    }
    $issue = githubIssueParseUrl($data['html_url']);
    if ($issue === null || strcasecmp($issue['repository'], $repository) !== 0
        || $issue['number'] !== ($data['number'] ?? null)) {
        return null;
    }
    return $issue;
}

/**
 * @param list<string> $labels
 * @return array{ok:false,status:int,error:string}|array{ok:true,status:int,repository:string,number:int,url:string}
 */
function githubIssueCreate(string $repository, string $title, string $body, array $labels = []): array
{
    $normalizedRepository = normalizeGitHubRepository($repository);
    $normalizedTitle = trim($title);
    $normalizedBody = trim($body);
    if ($normalizedRepository === '' || $normalizedTitle === '' || $normalizedBody === '') {
        return [
            'ok' => false,
            'status' => 0,
            'error' => 'Repository, název i text issue jsou povinné.',
        ];
    }

    $token = githubIssueBridgeToken();
    if ($token === '') {
        return [
            'ok' => false,
            'status' => 0,
            'error' => 'Chybí přístupový token pro GitHub issue bridge.',
        ];
    }

    $payload = json_encode([
        'title' => $normalizedTitle,
        'body' => $normalizedBody,
        'labels' => array_values(array_filter(array_map('trim', $labels), static fn (string $label): bool => $label !== '')),
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    $context = stream_context_create([
        'http' => [
            'method' => 'POST',
            'header' => implode("\r\n", [
                'User-Agent: KoraCMS/' . KORA_VERSION,
                'Accept: application/vnd.github+json',
                'Authorization: Bearer ' . $token,
                'X-GitHub-Api-Version: 2022-11-28',
                'Content-Type: application/json',
            ]),
            'content' => $payload,
            'ignore_errors' => true,
            'follow_location' => 0,
            'max_redirects' => 0,
            'timeout' => 10,
        ],
    ]);

    $http_response_header = [];
    $response = @file_get_contents('https://api.github.com/repos/' . rawurlencode(explode('/', $normalizedRepository)[0]) . '/' . rawurlencode(explode('/', $normalizedRepository)[1]) . '/issues', false, $context);
    $headers = $http_response_header;
    $status = githubApiResponseStatus($headers);
    $data = is_string($response) && $response !== '' ? json_decode($response, true) : [];

    $issue = githubIssueFromCreateResponse($status, $normalizedRepository, $data);
    if ($issue === null) {
        $error = '';
        if (is_array($data) && isset($data['message']) && is_string($data['message'])) {
            $error = trim($data['message']);
        }
        if ($error === '') {
            $error = 'GitHub API nevrátila platnou odpověď.';
        }

        return [
            'ok' => false,
            'status' => $status,
            'error' => $error,
        ];
    }

    return [
        'ok' => true,
        'status' => $status,
        'repository' => $issue['repository'],
        'number' => $issue['number'],
        'url' => $issue['url'],
    ];
}
