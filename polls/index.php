<?php

require_once __DIR__ . '/../db.php';
checkMaintenanceMode();
requireHttpMethods(['GET', 'HEAD', 'POST']);
header('Cache-Control: private, no-store');

if (!isModuleEnabled('polls')) {
    header('Location: ' . BASE_URL . '/index.php');
    exit;
}

function pollIpHash(int $pollId): string
{
    return pollVoterHash((string)($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'), $pollId);
}

final class PollVoteLimitExceeded extends RuntimeException
{
    public static function reject(): void
    {
        // The shared limiter exits if its callback returns.
        throw new self();
    }
}

function pollVoteLimitReached(): bool
{
    try {
        rateLimit('poll_vote', 5, 60, [PollVoteLimitExceeded::class, 'reject']);
        return false;
    } catch (PollVoteLimitExceeded $e) {
        return true;
    }
}

/** @return array<string,string|int> */
function pollListingQuery(bool $archive, string $query, int $page): array
{
    return array_filter([
        'archiv' => $archive ? '1' : null,
        'q' => $query !== '' ? $query : null,
        'strana' => $page > 1 ? $page : null,
    ], static fn ($value): bool => $value !== null);
}

/**
 * @param array<string,mixed> $poll
 * @param array<string,string|int> $context
 */
function pollDetailRedirect(array $poll, array $context, bool $success): void
{
    $query = $success ? ['voted' => '1'] + $context : $context;
    header('Location: ' . internalRedirectTarget(pollPublicPath($poll, $query), BASE_URL . '/polls/index.php'));
}

/**
 * @param array<string,mixed> $poll
 * @return array{voted:bool, showForm:bool, resultsVisible:bool}
 */
function pollDetailInteractionState(array $poll, bool $hasVoted, bool $successRequested): array
{
    return [
        'voted' => $hasVoted && $successRequested,
        'showForm' => (string)($poll['state'] ?? '') === 'active' && !$hasVoted,
        'resultsVisible' => pollResultsAreVisible($poll, $hasVoted),
    ];
}

$pdo = db_connect();
$siteName = getSetting('site_name', 'Kora CMS');
$pollId = inputInt('get', 'id');
$pollSlugValue = publicRouteSlug($_GET['slug'] ?? null);
if ((isset($_GET['slug']) && $pollSlugValue === '') || ($pollSlugValue === '' && isset($_GET['id']) && $pollId === null)) {
    renderPublicNotFoundPage(['title' => 'Anketa nenalezena', 'body_class' => 'page-poll-not-found']);
}
$archiv = is_string($_GET['archiv'] ?? null);
$isEmbedded = ($pollId !== null || $pollSlugValue !== '') && ($_GET['embed'] ?? '') === '1';
['query' => $searchValue, 'error' => $searchError] = siteSearchInput($_GET['q'] ?? '', true);
$q = $searchError === '' ? $searchValue : '';
$pollContext = $isEmbedded ? ['embed' => '1'] : pollListingQuery($archiv, $q, inputInt('get', 'strana') ?? 1);

$fetchPoll = static function (string $scope = 'all') use ($pdo, $pollId, $pollSlugValue): ?array {
    if ($pollId === null && $pollSlugValue === '') {
        return null;
    }

    $whereSql = pollPublicVisibilitySql('p', $scope);
    $selectSql = "SELECT p.* FROM cms_polls p";
    if ($pollSlugValue !== '') {
        $stmt = $pdo->prepare(
            "{$selectSql}
             WHERE p.slug = ? AND {$whereSql}
             LIMIT 1"
        );
        $stmt->execute([$pollSlugValue]);
        return $stmt->fetch() ?: null;
    }

    $stmt = $pdo->prepare(
        "{$selectSql}
         WHERE p.id = ? AND {$whereSql}
         LIMIT 1"
    );
    $stmt->execute([$pollId]);
    return $stmt->fetch() ?: null;
};

$voteError = '';
$review = '';
$selectedOptionIds = [];
$voted = $_SERVER['REQUEST_METHOD'] === 'GET' && ($_GET['voted'] ?? null) === '1';
$poll = null;
$options = [];
$hasVoted = false;
$polls = [];
$totalPages = 1;
$page = 1;
$isActive = false;
$showForm = false;
$totalVotes = 0;
$voterCount = 0;
$resultsVisible = false;
$detailRequested = $pollId !== null || $pollSlugValue !== '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $detailRequested && isset($_POST['vote'])) {
    verifyCsrf();

    $votePoll = $fetchPoll('active');
    if ($votePoll !== null) {
        $votePoll = hydratePollPresentation($votePoll);
    }

    if (honeypotTriggered()) {
        if ($votePoll !== null) {
            pollDetailRedirect($votePoll, $pollContext, true);
        } else {
            header('Location: ' . BASE_URL . '/polls/index.php');
        }
        exit;
    }

    $review = is_string($_POST['ballot_review'] ?? null) ? $_POST['ballot_review'] : '';
    if (pollVoteLimitReached()) {
        http_response_code(429);
        header('Retry-After: 60');
        $voteError = 'too_many';
    }
    if ($votePoll === null) {
        $voteError = 'closed';
    } elseif ($voteError === '') {
        try {
            $pdo->beginTransaction();
            $result = pollStoreVote($pdo, (int)$votePoll['id'], $_POST['option_id'] ?? null, $_POST['option_ids'] ?? [], pollIpHash((int)$votePoll['id']), $review);
            $voteError = $result['error'];
            if ($voteError !== '') {
                $pdo->rollBack();
            } else {
                $pdo->commit();
                $_SESSION['poll_vote_success'][(int)$votePoll['id']] = time() + 120;
                pollDetailRedirect($result['poll'], $pollContext, true);
                exit;
            }
        } catch (\PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            koraLog('warning', 'poll vote save failed', ['poll_id' => (int)$votePoll['id'], 'exception' => $e]);
            $voteError = 'save';
        }
    }
}

$pageTitle = 'Ankety';
$pageMetaTitle = 'Ankety – ' . $siteName;
$metaDescription = '';

if ($detailRequested) {
    $poll = $fetchPoll('all');
    if ($poll === null) {
        $missingUrl = $pollSlugValue !== ''
            ? siteUrl('/polls/' . rawurlencode($pollSlugValue))
            : siteUrl('/polls/index.php?id=' . urlencode((string)$pollId));

        renderPublicNotFoundPage([
            'title' => 'Anketa nenalezena',
            'meta' => [
                'url' => $missingUrl,
            ],
            'body_class' => 'page-poll-not-found',
        ]);
    }

    $poll = hydratePollPresentation($poll);
    if ($pollSlugValue === '' && $poll['slug'] !== '' && $_SERVER['REQUEST_METHOD'] !== 'POST') {
        pollDetailRedirect($poll, $pollContext, $voted);
        exit;
    }

    $metaTitleBase = $poll['meta_title'] !== '' ? $poll['meta_title'] : (string)$poll['question'];
    $metaDescription = $poll['meta_description'] !== ''
        ? $poll['meta_description']
        : ($poll['excerpt'] !== '' ? (string)$poll['excerpt'] : 'Detail ankety ' . (string)$poll['question']);
    $pageTitle = $metaTitleBase;
    $pageMetaTitle = $metaTitleBase . ' – ' . $siteName;
    $pageUrl = pollPublicUrl($poll);

    $options = pollCountedOptions($pdo, (int)$poll['id']);

    $ipHash = pollIpHash((int)$poll['id']);
    $hasVotedStmt = $pdo->prepare("SELECT COUNT(*) FROM cms_poll_vote_sessions WHERE poll_id = ? AND voter_hash = ?");
    $hasVotedStmt->execute([(int)$poll['id'], $ipHash]);
    $hasVoted = (int)$hasVotedStmt->fetchColumn() > 0;
    if (!$hasVoted) {
        $hasVotedStmt = $pdo->prepare("SELECT COUNT(*) FROM cms_poll_votes WHERE poll_id = ? AND ip_hash = ?");
        $hasVotedStmt->execute([(int)$poll['id'], $ipHash]);
        $hasVoted = (int)$hasVotedStmt->fetchColumn() > 0;
    }

    foreach ($options as $option) {
        $totalVotes += (int)$option['vote_count'];
    }
    $voterCount = (int)($options[0]['voter_count'] ?? 0);

    $isActive = (string)($poll['state'] ?? '') === 'active';
    // A previous vote from the same IP does not confirm this browser's submission.
    if ($voted) {
        $voted = ($_SESSION['poll_vote_success'][(int)$poll['id']] ?? 0) >= time();
        unset($_SESSION['poll_vote_success'][(int)$poll['id']]);
    }
    if ($isActive && $hasVoted && $voteError !== '') {
        $voteError = 'already_voted';
    }
    $interactionState = pollDetailInteractionState($poll, $hasVoted, $voted);
    $voted = $interactionState['voted'];
    $showForm = $interactionState['showForm'];
    $resultsVisible = $interactionState['resultsVisible'];
    if ($showForm && in_array($voteError, ['invalid_option', 'too_many_options', 'save', 'too_many'], true)) {
        // The ballot may have changed between rollback and the new detail read.
        if (!hash_equals(pollBallotReview($poll, $options), $review)) {
            $voteError = 'changed';
        } else {
            $choices = pollAllowsMultipleChoices($poll) ? ($_POST['option_ids'] ?? []) : [$_POST['option_id'] ?? null];
            $selectedOptionIds = array_values(array_intersect(
                pollSelectedOptionIds(is_array($choices) ? $choices : []),
                array_column($options, 'id')
            ));
            if ($voteError === 'too_many_options' && count($selectedOptionIds) <= pollConfiguredMaxChoices($poll, count($options))) {
                $voteError = 'invalid_option';
            }
        }
    }
    if (!$resultsVisible) {
        $totalVotes = $voterCount = 0;
        foreach ($options as &$answer) {
            unset($answer['vote_count'], $answer['voter_count']);
        }
        unset($answer);
    }

    if (!isset($_SESSION['cms_user_id'])) {
        trackPageView('poll', (int)$poll['id']);
    }
} elseif ($searchError !== '') {
    $pageMetaTitle = 'Opravte hledání – ' . ($archiv ? 'Archiv anket' : 'Ankety') . ' – ' . $siteName;
    $pageUrl = siteUrl(appendUrlQuery('/polls/index.php', pollListingQuery($archiv, '', 1)));
} else {
    $perPage = 10;
    $whereParts = [pollPublicVisibilitySql('p', $archiv ? 'archive' : 'active')];
    $params = [];

    if ($q !== '') {
        $whereParts[] = "(p.question LIKE ? ESCAPE '!' OR p.description LIKE ? ESCAPE '!')";
        $params = array_fill(0, 2, siteSearchLikePattern($q));
    }

    $whereSql = 'WHERE ' . implode(' AND ', $whereParts);

    if ($archiv) {
        $pageTitle = $q !== '' ? 'Archiv anket – hledání' : 'Archiv anket';
        $pageMetaTitle = $pageTitle . ' – ' . $siteName;
    } elseif ($q !== '') {
        $pageTitle = 'Ankety – hledání';
        $pageMetaTitle = 'Ankety – hledání – ' . $siteName;
    }

    $pag = paginate(
        $pdo,
        "SELECT COUNT(*) FROM cms_polls p {$whereSql}",
        $params,
        $perPage
    );
    ['totalPages' => $totalPages, 'page' => $page, 'offset' => $offset] = $pag;
    if ($page > 1) {
        $pageMetaTitle = $pageTitle . ' – strana ' . $page . ' – ' . $siteName;
    }
    $pollContext = pollListingQuery($archiv, $q, $page);
    $pageUrl = siteUrl(appendUrlQuery('/polls/index.php', $pollContext));

    $listStmt = $pdo->prepare(
        "SELECT p.*,
                (SELECT COUNT(*) FROM cms_poll_votes WHERE poll_id = p.id) AS vote_count,
                (SELECT COUNT(DISTINCT ip_hash) FROM cms_poll_votes WHERE poll_id = p.id) AS voter_count
         FROM cms_polls p
         {$whereSql}
         ORDER BY COALESCE(p.start_date, p.created_at) DESC, p.id DESC
         LIMIT ? OFFSET ?"
    );
    $listStmt->execute(array_merge($params, [$perPage, $offset]));
    $polls = array_map(
        static fn (array $item): array => hydratePollPresentation($item),
        $listStmt->fetchAll()
    );

    if ($polls !== []) {
        $pollHashes = [];
        foreach ($polls as $listedPoll) {
            $pollHashes[(int)$listedPoll['id']] = pollIpHash((int)$listedPoll['id']);
        }

        $placeholders = implode(',', array_fill(0, count($pollHashes), '?'));
        $voteLookup = [];
        $voteLookupStmt = $pdo->prepare(
            "SELECT poll_id
             FROM cms_poll_vote_sessions
             WHERE voter_hash IN ({$placeholders})
             UNION SELECT poll_id FROM cms_poll_votes
             WHERE poll_id IN ({$placeholders}) AND ip_hash IN ({$placeholders})"
        );
        $voteLookupStmt->execute(array_merge(array_values($pollHashes), array_keys($pollHashes), array_values($pollHashes)));
        foreach ($voteLookupStmt->fetchAll(PDO::FETCH_COLUMN) as $votedPollId) {
            $voteLookup[(int)$votedPollId] = true;
        }

        foreach ($polls as &$listPoll) {
            $listPoll = pollPublicSummary($listPoll, isset($voteLookup[(int)$listPoll['id']]));
        }
        unset($listPoll);
    }
}

$voteErrorMessage = match ($voteError) {
    'too_many' => 'Příliš mnoho pokusů. Hlas nebyl uložen. Zkuste ho odeslat znovu za minutu.',
    'closed' => 'Tato anketa už není aktivní.',
    'changed' => 'Anketa se mezitím změnila. Hlas nebyl uložen. Přečtěte si aktuální zadání a podmínky hlasování a vyberte odpověď znovu.',
    'no_option' => pollAllowsMultipleChoices($poll) ? 'Vyberte prosím alespoň jednu možnost.' : 'Vyberte prosím jednu možnost.',
    'too_many_options' => 'Vybrali jste více možností, než tato anketa dovoluje. Snižte počet vybraných odpovědí na nejvýše ' . pollConfiguredMaxChoices($poll, count($options)) . '.',
    'invalid_option' => 'Hlas nebyl uložen. Některá volba není platná. Zkontrolujte výběr a hlasujte znovu.',
    'already_voted' => 'Z této IP adresy už bylo hlasováno.',
    'save' => 'Hlas se nepodařilo uložit. Zkuste to prosím znovu.',
    default => '',
};

$listingMetaDescription = $archiv
    ? 'Archiv uzavřených anket na webu ' . $siteName
    : 'Přehled aktivních anket na webu ' . $siteName;
if ($q !== '') {
    $listingMetaDescription = 'Výsledky hledání v anketách pro dotaz „' . $q . '“ na webu ' . $siteName;
}

$pageData = [
    'title' => $pageMetaTitle,
    'meta' => [
        'title' => $pageMetaTitle,
        'description' => $poll !== null
            ? $metaDescription
            : $listingMetaDescription,
        'url' => $pageUrl,
        'type' => $poll !== null ? 'article' : 'website',
    ],
    'view' => 'modules/polls-index',
    'view_data' => [
        'poll' => $poll,
        'options' => $options,
        'hasVoted' => $hasVoted,
        'voted' => $voted,
        'voteErrorMessage' => $voteErrorMessage,
        'choiceError' => in_array($voteError, ['no_option', 'too_many_options', 'invalid_option'], true),
        'selectedOptionIds' => $selectedOptionIds,
        'polls' => $polls,
        'totalPages' => $totalPages,
        'page' => $page,
        'archiv' => $archiv,
        'isActive' => $isActive,
        'showForm' => $showForm,
        'resultsVisible' => $resultsVisible,
        'totalVotes' => $totalVotes,
        'voterCount' => $voterCount,
        'isEmbedded' => $isEmbedded,
        'pollContext' => $pollContext,
        'q' => $q,
        'searchValue' => $searchValue,
        'searchError' => $searchError,
        'resultCount' => $pag['total'] ?? 0,
    ],
    'current_nav' => 'polls',
    'body_class' => 'page-polls',
    'page_kind' => $poll !== null ? 'detail' : 'listing',
    'admin_edit_url' => $poll !== null
        ? BASE_URL . '/admin/polls_form.php?id=' . (int)$poll['id']
        : BASE_URL . '/admin/polls.php',
];

if ($isEmbedded) {
    renderPublicEmbedPage($pageData);
    exit;
}

renderPublicPage($pageData);
