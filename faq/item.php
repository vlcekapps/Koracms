<?php

require_once __DIR__ . '/../db.php';
checkMaintenanceMode();

if (!isModuleEnabled('faq')) {
    header('Location: ' . BASE_URL . '/index.php');
    exit;
}

$method = requireHttpMethods(['GET', 'HEAD', 'POST']);
$id = inputInt('get', 'id');
$slug = publicRouteSlug($_GET['slug'] ?? null);
$thanks = ($_GET['feedback'] ?? '') === 'thanks';
// The public answer is indexable, but its voting form contains a session-specific CSRF token.
if ($method === 'POST' || $thanks) {
    sendNoStoreNoIndexHeaders();
} else {
    header('Cache-Control: private, no-store');
}
if (isset($_GET['slug']) && $slug === '') {
    renderPublicNotFoundPage(['body_class' => 'page-faq-not-found']);
}
if ($id === null && $slug === '') {
    header('Location: ' . BASE_URL . '/faq/index.php');
    exit;
}

$listingQuery = faqListingContext($_GET);
$search = siteSearchInput($_GET['q'] ?? '', true);
if ($search['error'] !== '' || $search['query'] === '') {
    unset($listingQuery['q']);
} else {
    $listingQuery['q'] = $search['query'];
}

$pdo = db_connect();

if ($slug !== '') {
    $stmt = $pdo->prepare(
        "SELECT f.*, c.name AS category_name, c.slug AS category_slug
         FROM cms_faqs f
         LEFT JOIN cms_faq_categories c ON c.id = f.category_id
         WHERE f.slug = ? AND " . faqPublicVisibilitySql('f') . "
         LIMIT 1"
    );
    $stmt->execute([$slug]);
} else {
    $stmt = $pdo->prepare(
        "SELECT f.*, c.name AS category_name, c.slug AS category_slug
         FROM cms_faqs f
         LEFT JOIN cms_faq_categories c ON c.id = f.category_id
         WHERE f.id = ? AND " . faqPublicVisibilitySql('f') . "
         LIMIT 1"
    );
    $stmt->execute([$id]);
}

$faq = $stmt->fetch() ?: null;
if (!$faq) {
    $missingPath = $slug !== ''
        ? BASE_URL . '/faq/' . rawurlencode($slug)
        : BASE_URL . '/faq/item.php?id=' . urlencode((string)$id);

    renderPublicNotFoundPage([
        'title' => 'Položka nenalezena',
        'meta' => [
            'url' => $missingPath,
        ],
        'body_class' => 'page-faq-not-found',
    ]);
}

$feedbackVersion = faqAnswerVersion($faq);
$faq = hydrateFaqPresentation($faq);
$feedbackErrorField = '';
$faqId = (int)$faq['id'];
// Independent one-use confirmations for questions opened in different tabs.
$receipts = is_array($_SESSION['faq_feedback_thanks'] ?? null) ? $_SESSION['faq_feedback_thanks'] : [];
$feedbackSuccess = false;
if ($method === 'GET' && $thanks) {
    $feedbackSuccess = ($receipts[$faqId] ?? 0) > time();
    unset($receipts[$faqId]);
    $_SESSION['faq_feedback_thanks'] = $receipts;
}
$feedbackError = '';
$feedbackVote = '';
$feedbackNote = '';

// Breadcrumbs pro kategorii
$faqBreadcrumbs = [];
$catsById = [];
$faqCatId = (int)($faq['category_id'] ?? 0);
if ($faqCatId > 0 || isset($listingQuery['kat'])) {
    $allCats = $pdo->query("SELECT id, name, slug, parent_id FROM cms_faq_categories")->fetchAll();
    foreach ($allCats as $c) {
        $catsById[(int)$c['id']] = $c;
    }
    $faqBreadcrumbs = faqCategoryBreadcrumbs($catsById, $faqCatId);
}
if (isset($listingQuery['kat']) && !isset($catsById[$listingQuery['kat']])) {
    unset($listingQuery['kat']);
}

if ($slug === '' && $faq['slug'] !== '' && $method !== 'POST') {
    header('Location: ' . faqPublicPath($faq, $listingQuery));
    exit;
}

if ($method === 'POST') {
    rateLimit('faq_feedback', 10, 60);

    if (honeypotTriggered()) {
        header('Location: ' . faqPublicPath($faq, $listingQuery + ['feedback' => 'thanks']));
        exit;
    }

    verifyCsrf();
    $feedbackVote = is_string($_POST['vote'] ?? null) ? trim($_POST['vote']) : '';
    $feedbackNote = is_string($_POST['note'] ?? null) ? trim($_POST['note']) : '';
    $answerChanged = ($_POST['feedback_version'] ?? null) !== $feedbackVersion;
    if (!in_array($feedbackVote, ['helpful', 'not_helpful'], true)) {
        $feedbackErrorField = 'vote';
        $feedbackError = 'Vyberte prosím, zda vám odpověď pomohla.';
    } elseif (!is_string($_POST['note'] ?? '') || mb_strlen($feedbackNote) > 1000) {
        $feedbackErrorField = 'note';
        $feedbackError = 'Poznámka může mít nejvýše 1 000 znaků.';
        if ($answerChanged) {
            $feedbackVote = '';
            $feedbackError .= ' Odpověď se změnila. Přečtěte si ji a vyberte hodnocení znovu.';
        }
    } elseif ($answerChanged) {
        $feedbackVote = '';
        $feedbackErrorField = 'vote';
        $feedbackError = 'Odpověď se změnila. Přečtěte si ji a vyberte hodnocení znovu.';
    } else {
        $visitorHash = faqFeedbackVisitorHash((int)$faq['id']);
        try {
            $pdo->beginTransaction();
            $check = $pdo->prepare('SELECT id, question, excerpt, answer FROM cms_faqs WHERE id = ? AND '
                . faqPublicVisibilitySql() . ' FOR UPDATE');
            $check->execute([(int)$faq['id']]);
            $current = $check->fetch(PDO::FETCH_ASSOC);
            if (!$current || faqAnswerVersion($current) !== $feedbackVersion) {
                $pdo->rollBack();
                $feedbackVote = '';
                $feedbackError = 'Odpověď se mezitím změnila. Obnovte prosím stránku a zkontrolujte její obsah.';
            } else {
                $pdo->prepare(
                    "INSERT INTO cms_faq_feedback (faq_id, vote, note, visitor_hash, created_at)
                     VALUES (?, ?, ?, ?, NOW())
                     ON DUPLICATE KEY UPDATE vote = VALUES(vote), note = VALUES(note), created_at = NOW()"
                )->execute([(int)$faq['id'], $feedbackVote, $feedbackNote, $visitorHash]);
                $pdo->commit();
                unset($receipts[$faqId]);
                $receipts[$faqId] = time() + 600;
                $_SESSION['faq_feedback_thanks'] = array_slice($receipts, -10, null, true);
                header('Location: ' . faqPublicPath($faq, $listingQuery + ['feedback' => 'thanks']));
                exit;
            }
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            koraLog('warning', 'FAQ feedback save failed', ['faq_id' => (int)$faq['id'], 'code' => $e->getCode()]);
            $feedbackError = 'Hodnocení se nepodařilo uložit. Zkuste to prosím znovu.';
        }
    }
}

if ($method === 'GET' && !$thanks && !isset($_SESSION['cms_user_id'])) {
    trackPageView('faq', (int)$faq['id']);
}

$siteName = getSetting('site_name', 'Kora CMS');
$metaTitle = trim((string)($faq['meta_title'] ?? ''));
$metaDescription = trim((string)($faq['meta_description'] ?? ''));
if ($metaDescription === '') {
    $metaDescription = faqExcerpt($faq, 180);
}
if ($metaDescription === '') {
    $metaDescription = 'Odpověď na otázku ' . (string)$faq['question'];
}
$pageTitle = $metaTitle !== '' ? $metaTitle : (string)$faq['question'];
if ($feedbackError !== '') {
    $pageTitle = 'Hodnocení se nepodařilo odeslat – ' . $pageTitle;
} elseif ($feedbackSuccess) {
    $pageTitle = 'Hodnocení uloženo – ' . $pageTitle;
}

$relatedFaqs = [];
$relatedParams = [(int)$faq['id']];
$relatedWhere = ['f.id <> ?', faqPublicVisibilitySql('f')];

if (!empty($faq['category_id'])) {
    $relatedWhere[] = 'f.category_id = ?';
    $relatedParams[] = (int)$faq['category_id'];
}

$relatedStmt = $pdo->prepare(
    "SELECT f.id, f.question, f.slug, f.excerpt, f.answer, f.category_id, f.updated_at,
            f.meta_title, f.meta_description, COALESCE(c.name, '') AS category_name, COALESCE(c.slug, '') AS category_slug
     FROM cms_faqs f
     LEFT JOIN cms_faq_categories c ON c.id = f.category_id
     WHERE " . implode(' AND ', $relatedWhere) . "
     ORDER BY COALESCE(f.updated_at, f.created_at) DESC, f.id DESC
     LIMIT 4"
);
$relatedStmt->execute($relatedParams);
$relatedFaqs = array_map(
    static fn (array $relatedFaq): array => hydrateFaqPresentation($relatedFaq),
    $relatedStmt->fetchAll()
);

$backUrl = BASE_URL . appendUrlQuery('/faq/index.php', $listingQuery);
$returnCategoryId = $listingQuery['kat'] ?? 0;
if (isset($catsById[$returnCategoryId])) {
    $backUrl = faqCategoryPath($catsById[$returnCategoryId], array_diff_key($listingQuery, ['kat' => true]));
}
$extraHeadHtml = faqStructuredData([$faq], faqPublicUrl($faq));

renderPublicPage([
    'title' => $pageTitle . ' – ' . $siteName,
    'meta' => [
        'title' => $pageTitle . ' – ' . $siteName,
        'description' => $metaDescription,
        'url' => faqPublicUrl($faq),
        'type' => 'article',
    ],
    'view' => 'modules/faq-article',
    'view_data' => [
        'faq' => $faq,
        'breadcrumbs' => $faqBreadcrumbs,
        'relatedFaqs' => $relatedFaqs,
        'backUrl' => $backUrl,
        'listingQuery' => $listingQuery,
        'feedbackSuccess' => $feedbackSuccess,
        'feedbackErrorField' => $feedbackErrorField,
        'feedbackVersion' => $feedbackVersion,
        'feedbackError' => $feedbackError,
        'feedbackVote' => $feedbackVote,
        'feedbackNote' => $feedbackNote,
    ],
    'current_nav' => 'faq',
    'body_class' => 'page-faq-article',
    'page_kind' => 'detail',
    'admin_edit_url' => BASE_URL . '/admin/faq_form.php?id=' . (int)$faq['id'],
    'extra_head_html' => $extraHeadHtml,
]);
