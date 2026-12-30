<?php

require_once __DIR__ . '/../db.php';
checkMaintenanceMode();

if (!isModuleEnabled('faq')) {
    header('Location: ' . BASE_URL . '/index.php');
    exit;
}

requireReadOnlyHttpMethod();
$pdo = db_connect();
$siteName = getSetting('site_name', 'Kora CMS');
$filters = faqListingContext($_GET);
['query' => $searchValue, 'error' => $searchError] = siteSearchInput($_GET['q'] ?? '', true);
$q = $searchError === '' ? $searchValue : '';
$filterCatId = $filters['kat'] ?? null;
$categorySlug = publicRouteSlug($_GET['category_slug'] ?? null);
$viewMode = $filters['zobrazeni'] ?? 'cards';

$allCategories = $pdo->query(
    "SELECT id, name, slug, description, meta_title, meta_description, parent_id, sort_order
     FROM cms_faq_categories
     ORDER BY sort_order, name"
)->fetchAll();

$catById = [];
$catTree = [];
foreach ($allCategories as $cat) {
    $catById[(int)$cat['id']] = $cat;
    $parentId = $cat['parent_id'] !== null ? (int)$cat['parent_id'] : 0;
    $catTree[$parentId][] = $cat;
}

if (isset($_GET['category_slug'])) {
    $filterCatId = null;
    foreach ($allCategories as $categoryRow) {
        if ($categorySlug !== '' && faqCategorySlug((string)($categoryRow['slug'] ?? '')) === $categorySlug) {
            $filterCatId = (int)$categoryRow['id'];
            break;
        }
    }

    if ($filterCatId === null) {
        renderPublicNotFoundPage([
            'title' => 'Kategorie nenalezena',
            'meta' => [
                'url' => BASE_URL . '/faq/kategorie/' . rawurlencode($categorySlug),
            ],
            'body_class' => 'page-faq-category-not-found',
        ]);
    }
}

$categoryError = '';
if ($categorySlug === '' && ($_GET['kat'] ?? '') !== '' && !isset($catById[$filterCatId])) {
    $categoryError = 'Vyberte existující kategorii nebo možnost Všechny kategorie.';
    $filterCatId = null;
}
$filterError = $searchError !== '' || $categoryError !== '';

$filterCategory = $filterCatId !== null ? $catById[$filterCatId] : null;
$breadcrumbs = $filterCatId !== null ? faqCategoryBreadcrumbs($catById, $filterCatId) : [];
$faqSelect = "SELECT f.id, f.question, f.slug, f.excerpt, f.answer, f.category_id,
                     f.meta_title, f.meta_description, f.updated_at,
                     COALESCE(f.status,'published') AS status,
                     COALESCE(c.name, '') AS category_name,
                     COALESCE(c.slug, '') AS category_slug,
                     c.sort_order AS cat_sort";
$from = ' FROM cms_faqs f LEFT JOIN cms_faq_categories c ON c.id = f.category_id WHERE ' . faqPublicVisibilitySql('f');
$params = [];
if ($filterCatId !== null) {
    $params = faqCategoryDescendantIds($catTree, $filterCatId);
    $from .= ' AND f.category_id IN (' . implode(',', array_fill(0, count($params), '?')) . ')';
}
if (!$filterError && $q !== '') {
    rateLimit('faq_search', 30, 60);
}

$loadFaqPage = static function (bool $fulltext) use ($pdo, $faqSelect, $from, $params, $q, $filters): array {
    $order = 'c.sort_order, c.name, COALESCE(f.updated_at, f.created_at) DESC, f.id DESC';
    if ($q !== '') {
        // Keep category and substring matches even when another question matches the full-text index.
        $like = siteSearchLikePattern($q);
        $from .= " AND (f.question LIKE ? ESCAPE '!' OR f.excerpt LIKE ? ESCAPE '!'
                     OR f.answer LIKE ? ESCAPE '!' OR c.name LIKE ? ESCAPE '!'";
        array_push($params, $like, $like, $like, $like);
        if ($fulltext) {
            $match = 'MATCH(f.question, f.excerpt, f.answer) AGAINST(? IN NATURAL LANGUAGE MODE)';
            $from .= ' OR ' . $match;
            $params[] = $q;
            $order = $match . ' DESC, ' . $order;
        }
        $from .= ')';
    }
    $count = $pdo->prepare('SELECT COUNT(*)' . $from);
    $count->execute($params);
    $pagination = paginateArray((int)$count->fetchColumn(), 12, $filters['strana'] ?? 1);
    if ($fulltext) {
        $params[] = $q;
    }
    $stmt = $pdo->prepare($faqSelect . $from . ' ORDER BY ' . $order . ' LIMIT ? OFFSET ?');
    $stmt->execute([...$params, $pagination['perPage'], $pagination['offset']]);
    return [$pagination, $stmt->fetchAll()];
};
if ($filterError) {
    $pagination = paginateArray(0, 12, 1);
    $faqRows = [];
} else {
    try {
        [$pagination, $faqRows] = $loadFaqPage(mb_strlen($q) >= 3);
    } catch (PDOException $e) {
        if ((int)($e->errorInfo[1] ?? 0) !== 1191) {
            throw $e;
        }
        [$pagination, $faqRows] = $loadFaqPage(false);
    }
}
['total' => $totalItems, 'totalPages' => $pages, 'page' => $page] = $pagination;
$pageFaqs = array_map('hydrateFaqPresentation', $faqRows);

$buildFaqIndexUrl = static function (array $overrides = []) use ($q, $filterCatId, $viewMode, $catById): string {
    $params = [
        'q' => $q !== '' ? $q : null,
        'kat' => $filterCatId !== null ? (string)$filterCatId : null,
        'zobrazeni' => $viewMode !== 'cards' ? $viewMode : null,
        'strana' => null,
    ];

    foreach ($overrides as $key => $value) {
        $params[$key] = $value;
    }

    $targetCategoryId = isset($params['kat']) && $params['kat'] !== ''
        ? (int)$params['kat']
        : null;
    if ($targetCategoryId !== null && isset($catById[$targetCategoryId])) {
        $categoryQuery = [
            'q' => $params['q'],
            'zobrazeni' => $params['zobrazeni'],
            'strana' => $params['strana'],
        ];

        return faqCategoryPath($catById[$targetCategoryId], $categoryQuery);
    }

    return BASE_URL . appendUrlQuery('/faq/index.php', $params);
};

$categoryLabels = faqCategoryLabels($allCategories);
$grouped = [];
foreach ($pageFaqs as $faq) {
    $grouped[$categoryLabels[(int)($faq['category_id'] ?? 0)] ?? 'Ostatní'][] = $faq;
}

$hasActiveFilters = $filterError || $q !== '' || $filterCategory !== null || $viewMode !== 'cards';
$filterSummary = [];
if ($q !== '') {
    $filterSummary[] = 'Hledání: ' . $q;
}
if ($filterCategory !== null) {
    $filterSummary[] = 'Kategorie: ' . $categoryLabels[(int)$filterCategory['id']];
}
if ($viewMode === 'inline') {
    $filterSummary[] = 'Zobrazení: rozbalené odpovědi';
}

$resultCountLabel = faqCountLabel($totalItems);
if ($totalItems > 0 && $pages > 1) {
    $resultCountLabel .= ' · strana ' . $page . ' z ' . $pages;
}

$pageTitle = 'Znalostní báze';
$pageHeading = 'Znalostní báze';
$pageIntro = '';
if ($filterCategory !== null) {
    $categoryMetaTitle = trim((string)($filterCategory['meta_title'] ?? ''));
    $pageTitle = $categoryMetaTitle !== '' ? $categoryMetaTitle : (string)$filterCategory['name'] . ' – Znalostní báze';
    $pageHeading = (string)$filterCategory['name'];
    $pageIntro = trim((string)($filterCategory['description'] ?? ''));
}
if ($q !== '') {
    $pageTitle = 'Hledání „' . $q . '“ – ' . $pageTitle;
}
if ($filterError) {
    $pageTitle = 'Opravte filtr – ' . $pageTitle;
} elseif ($page > 1) {
    $pageTitle .= ' – strana ' . $page;
}

$metaDescription = 'Přehled častých dotazů a odpovědí.';
if ($filterCategory !== null) {
    $categoryMetaDescription = trim((string)($filterCategory['meta_description'] ?? ''));
    $metaDescription = $categoryMetaDescription !== ''
        ? $categoryMetaDescription
        : ($pageIntro !== '' ? normalizePlainText($pageIntro) : 'Otázky a odpovědi z kategorie ' . (string)$filterCategory['name'] . '.');
}
if ($q !== '') {
    $metaDescription = 'Výsledky hledání „' . $q . '“ ve znalostní bázi.';
}

$displayModeLinks = [
    [
        'label' => 'Přehled karet',
        'url' => $buildFaqIndexUrl(['zobrazeni' => null, 'strana' => $page > 1 ? $page : null]),
        'active' => $viewMode === 'cards',
    ],
    [
        'label' => 'Rozbalené odpovědi',
        'url' => $buildFaqIndexUrl(['zobrazeni' => 'inline', 'strana' => $page > 1 ? $page : null]),
        'active' => $viewMode === 'inline',
    ],
];

$detailQuery = [
    'q' => $q !== '' ? $q : null,
    'kat' => $filterCategory !== null ? (string)$filterCatId : null,
    'zobrazeni' => $viewMode !== 'cards' ? $viewMode : null,
    'strana' => $page > 1 ? (string)$page : null,
];
$pagerBase = $buildFaqIndexUrl(['strana' => null]);
$pagerBase .= str_contains($pagerBase, '?') ? '&' : '?';
$canonicalUrl = siteUrl(substr($buildFaqIndexUrl(['strana' => $page > 1 ? (string)$page : null]), strlen(BASE_URL)));
$extraHeadHtml = faqStructuredData($pageFaqs, $canonicalUrl);

renderPublicPage([
    'title' => $pageTitle . ' – ' . $siteName,
    'meta' => [
        'title' => $pageTitle . ' – ' . $siteName,
        'description' => $metaDescription,
        'url' => $canonicalUrl,
        'type' => 'website',
    ],
    'view' => 'modules/faq-index',
    'view_data' => [
        'faqs' => $pageFaqs,
        'grouped' => $grouped,
        'multipleCategories' => count($grouped) > 1,
        'catTree' => $catTree,
        'catById' => $catById,
        'filterCatId' => $filterCatId,
        'filterCategory' => $filterCategory,
        'breadcrumbs' => $breadcrumbs,
        'searchQuery' => $searchValue,
        'searchError' => $searchError,
        'categoryError' => $categoryError,
        'displayMode' => $viewMode,
        'displayModeLinks' => $displayModeLinks,
        'resultCountLabel' => $resultCountLabel,
        'filterSummary' => $filterSummary,
        'hasActiveFilters' => $hasActiveFilters,
        'pageHeading' => $pageHeading,
        'pageIntro' => $pageIntro,
        'clearUrl' => BASE_URL . '/faq/index.php',
        'pagerHtml' => renderPager($page, $pages, $pagerBase, 'Stránkování znalostní báze', 'Předchozí stránka', 'Další stránka', 'faq-results'),
        'categories' => $allCategories,
        'categoryLabels' => $categoryLabels,
        'categoryRootUrl' => $buildFaqIndexUrl(['kat' => null, 'strana' => null]),
        'detailQuery' => $detailQuery,
        'buildFaqIndexUrl' => $buildFaqIndexUrl,
    ],
    'current_nav' => 'faq',
    'body_class' => 'page-faq-index',
    'page_kind' => 'listing',
    'admin_edit_url' => BASE_URL . '/admin/faq.php',
    'extra_head_html' => $extraHeadHtml,
]);
