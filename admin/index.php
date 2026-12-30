<?php
require_once __DIR__ . '/layout.php';
requireLogin(BASE_URL . '/admin/login.php');
requireHttpMethods(['GET', 'HEAD']);
sendAdminNoStoreHeaders();

$pdo = db_connect();

$accountLabel = isSuperAdmin() ? 'Superadmin' : userRoleLabel(currentUserRole());
$accountName = trim(currentUserDisplayName()) !== '' ? currentUserDisplayName() : $accountLabel;

/**
 * @param array<string,mixed> $context
 */
function adminDashboardLogSectionError(string $section, \Throwable $e, array $context = []): void
{
    static $loggedKeys = [];

    $logKey = $section . ':' . (string)($context['sql_hash'] ?? '');
    if (isset($loggedKeys[$logKey])) {
        return;
    }
    $loggedKeys[$logKey] = true;

    koraLog('warning', 'admin dashboard section failed', [
        'section' => $section,
        'exception' => $e,
    ] + $context);
}

/**
 * @param array<int,mixed> $params
 */
$safeCount = static function (PDO $pdo, string $sql, array $params = []): ?int {
    try {
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return (int)$stmt->fetchColumn();
    } catch (\PDOException $e) {
        adminDashboardLogSectionError('count', $e, [
            'sql_hash' => substr(hash('sha256', $sql), 0, 16),
            'params_count' => count($params),
        ]);
        return null;
    }
};

$canManageBlog = currentUserHasCapability('blog_manage_own');
$canManageAllBlog = currentUserHasCapability('blog_manage_all');
$canApproveBlog = currentUserHasCapability('blog_approve');
$canManageNews = currentUserHasCapability('news_manage_own');
$canManageAllNews = currentUserHasCapability('news_manage_all');
$canApproveNews = currentUserHasCapability('news_approve');
$canManageSharedContent = currentUserHasCapability('content_manage_shared');
$canApproveSharedContent = currentUserHasCapability('content_approve_shared');
$canManageComments = currentUserHasCapability('comments_manage');
$canManageMessages = currentUserHasCapability('messages_manage');
$canManageBookings = currentUserHasCapability('bookings_manage');
$canManageNewsletter = currentUserHasCapability('newsletter_manage');
$canManageSettings = currentUserHasCapability('settings_manage');
$canManageUsers = currentUserHasCapability('users_manage');
$canViewStatistics = currentUserHasCapability('statistics_view');
$canManageImportExport = currentUserHasCapability('import_export_manage');

$dashboardMode = 'general';
if (
    $canManageBookings
    && !$canManageBlog
    && !$canManageNews
    && !$canManageSharedContent
    && !$canManageMessages
    && !$canManageNewsletter
    && !$canManageSettings
    && !$canManageUsers
) {
    $dashboardMode = 'bookings';
} elseif (
    $canManageMessages
    && !$canManageBlog
    && !$canManageNews
    && !$canManageSharedContent
    && !$canManageBookings
    && !$canManageNewsletter
    && !$canManageSettings
    && !$canManageUsers
) {
    $dashboardMode = 'moderation';
} elseif (
    ($canManageBlog || $canManageNews || $canManageSharedContent)
    && !$canManageMessages
    && !$canManageBookings
    && !$canManageNewsletter
    && !$canManageSettings
    && !$canManageUsers
) {
    $dashboardMode = 'content';
}

$overviewRows = [];

$showBlog = $canManageBlog && isModuleEnabled('blog');
$articleScope = adminEditableArticleScope();
$blogScopeSql = 'SELECT COUNT(*) FROM cms_articles a WHERE ' . $articleScope['sql'];
$blogScopeParams = $articleScope['params'];
$blogCount = null;
if ($showBlog) {
    $blogCount = $safeCount($pdo, $blogScopeSql, $blogScopeParams);
    if ($blogCount !== null) {
        $overviewRows[] = [
            'label' => $canManageAllBlog ? 'Články' : 'Vaše články',
            'count' => $blogCount,
            'url' => 'blog.php',
        ];
    }
}

if ($canManageNews && isModuleEnabled('news')) {
    $newsScopeSql = $canManageAllNews
        ? 'SELECT COUNT(*) FROM cms_news WHERE deleted_at IS NULL'
        : 'SELECT COUNT(*) FROM cms_news WHERE author_id = ? AND deleted_at IS NULL';
    $newsScopeParams = $canManageAllNews ? [] : [currentUserId()];
    $newsCount = $safeCount($pdo, $newsScopeSql, $newsScopeParams);
    if ($newsCount !== null) {
        $overviewRows[] = [
            'label' => $canManageAllNews ? 'Novinky' : 'Vaše novinky',
            'count' => $newsCount,
            'url' => 'news.php',
        ];
    }
}

if ($canManageSharedContent) {
    $sharedOverview = [
        ['module' => null, 'table' => 'cms_pages', 'label' => 'Stránky', 'url' => 'pages.php', 'where' => 'deleted_at IS NULL'],
        ['module' => 'events', 'table' => 'cms_events', 'label' => 'Události', 'url' => 'events.php', 'where' => 'deleted_at IS NULL'],
        ['module' => 'podcast', 'table' => 'cms_podcasts', 'label' => 'Podcasty', 'url' => 'podcast_shows.php', 'where' => 'deleted_at IS NULL'],
        ['module' => 'places', 'table' => 'cms_places', 'label' => 'Místa', 'url' => 'places.php', 'where' => 'deleted_at IS NULL'],
        ['module' => 'downloads', 'table' => 'cms_downloads', 'label' => 'Ke stažení', 'url' => 'downloads.php', 'where' => 'deleted_at IS NULL'],
        ['module' => 'food', 'table' => 'cms_food_cards', 'label' => 'Lístky', 'url' => 'food.php', 'where' => 'deleted_at IS NULL'],
        ['module' => 'faq', 'table' => 'cms_faqs', 'label' => 'Znalostní báze', 'url' => 'faq.php', 'where' => 'deleted_at IS NULL'],
        ['module' => 'forms', 'table' => 'cms_forms', 'label' => 'Formuláře', 'url' => 'forms.php'],
        ['module' => 'board', 'table' => 'cms_board', 'label' => 'Úřední deska', 'url' => 'board.php', 'where' => 'deleted_at IS NULL'],
        ['module' => 'gallery', 'table' => 'cms_gallery_albums', 'label' => 'Galerie', 'url' => 'gallery_albums.php', 'where' => 'deleted_at IS NULL'],
        ['module' => 'polls', 'table' => 'cms_polls', 'label' => 'Ankety', 'url' => 'polls.php', 'where' => 'deleted_at IS NULL'],
    ];

    foreach ($sharedOverview as $item) {
        if (!empty($item['module']) && !isModuleEnabled($item['module'])) {
            continue;
        }
        $whereSql = !empty($item['where']) ? ' WHERE ' . $item['where'] : '';
        $itemCount = $safeCount($pdo, "SELECT COUNT(*) FROM {$item['table']}{$whereSql}");
        if ($itemCount === null) {
            continue;
        }
        $overviewRows[] = [
            'label' => $item['label'],
            'count' => $itemCount,
            'url' => $item['url'],
        ];
    }
}

if ($canManageComments && isModuleEnabled('blog')) {
    $commentCount = $safeCount($pdo, 'SELECT COUNT(*) FROM cms_comments');
    if ($commentCount !== null) {
        $overviewRows[] = [
            'label' => 'Komentáře',
            'count' => $commentCount,
            'url' => 'comments.php',
        ];
    }
}

$newContactCount = 0;
$newChatCount = 0;
if ($canManageMessages) {
    $newContactCount = isModuleEnabled('contact') ? unreadContactCount() : 0;
    $newChatCount = isModuleEnabled('chat') ? unreadChatCount() : 0;
    if (isModuleEnabled('contact')) {
        $contactCount = $safeCount($pdo, 'SELECT COUNT(*) FROM cms_contact');
        if ($contactCount !== null) {
            $overviewRows[] = [
                'label' => 'Kontaktní zprávy',
                'count' => $contactCount,
                'url' => 'contact.php',
            ];
        }
    }
    if (isModuleEnabled('chat')) {
        $chatCount = $safeCount($pdo, 'SELECT COUNT(*) FROM cms_chat');
        if ($chatCount !== null) {
            $overviewRows[] = [
                'label' => 'Chat zprávy',
                'count' => $chatCount,
                'url' => 'chat.php',
            ];
        }
    }
}

if ($canManageBookings && isModuleEnabled('reservations')) {
    $bookingCount = $safeCount($pdo, 'SELECT COUNT(*) FROM cms_res_bookings');
    if ($bookingCount !== null) {
        $overviewRows[] = [
            'label' => 'Rezervace',
            'count' => $bookingCount,
            'url' => 'res_bookings.php',
        ];
    }
}

if ($canManageNewsletter && isModuleEnabled('newsletter')) {
    $newsletterCounts = newsletterSubscriberCounts($pdo);
    $subscriberCount = $newsletterCounts['confirmed'] + $newsletterCounts['pending'];
    if ($subscriberCount >= 0) {
        $overviewRows[] = [
            'label' => 'Odběratelé newsletteru',
            'count' => $subscriberCount,
            'url' => 'newsletter.php',
        ];
    }
}

if ($canManageUsers) {
    $userCount = $safeCount($pdo, 'SELECT COUNT(*) FROM cms_users');
    if ($userCount !== null) {
        $overviewRows[] = [
            'label' => 'Uživatelé',
            'count' => $userCount,
            'url' => 'users.php',
        ];
    }
}

$pendingReviewItems = canAccessReviewQueue() ? pendingReviewSummary($pdo) : [];
$pendingReviewTotal = array_sum(array_column($pendingReviewItems, 'count'));

$contentSummaries = [];
if ($showBlog) {
    $blogTotal = $blogCount;
    $blogPublished = $safeCount($pdo, $blogScopeSql . " AND a.status = 'published'", $blogScopeParams);
    $blogPending = $safeCount($pdo, $blogScopeSql . " AND a.status = 'pending'", $blogScopeParams);

    if ($blogTotal !== null && $blogPublished !== null && $blogPending !== null) {
        $contentSummaries[] = [
            'heading' => $canManageAllBlog ? 'Blog' : 'Vaše články',
            'items' => [
                'Celkem' => $blogTotal,
                'Publikováno' => $blogPublished,
                'Čeká na schválení' => $blogPending,
            ],
            'url' => 'blog.php',
        ];
    }
}

if ($canManageNews && isModuleEnabled('news')) {
    $newsTotal = $canManageAllNews
    ? $safeCount($pdo, 'SELECT COUNT(*) FROM cms_news WHERE deleted_at IS NULL')
    : $safeCount($pdo, 'SELECT COUNT(*) FROM cms_news WHERE author_id = ? AND deleted_at IS NULL', [currentUserId()]);
    $newsPublished = $canManageAllNews
    ? $safeCount($pdo, "SELECT COUNT(*) FROM cms_news WHERE status = 'published' AND deleted_at IS NULL")
    : $safeCount($pdo, "SELECT COUNT(*) FROM cms_news WHERE author_id = ? AND status = 'published' AND deleted_at IS NULL", [currentUserId()]);
    $newsPending = $canManageAllNews
    ? $safeCount($pdo, "SELECT COUNT(*) FROM cms_news WHERE status = 'pending' AND deleted_at IS NULL")
    : $safeCount($pdo, "SELECT COUNT(*) FROM cms_news WHERE author_id = ? AND status = 'pending' AND deleted_at IS NULL", [currentUserId()]);

    if ($newsTotal !== null && $newsPublished !== null && $newsPending !== null) {
        $contentSummaries[] = [
            'heading' => $canManageAllNews ? 'Novinky' : 'Vaše novinky',
            'items' => [
                'Celkem' => $newsTotal,
                'Publikováno' => $newsPublished,
                'Čeká na schválení' => $newsPending,
            ],
            'url' => 'news.php',
        ];
    }
}

$pages = [];
if ($canManageSharedContent) {
    try {
        $pages = $pdo->query(
            "SELECT title, slug, is_published
             FROM cms_pages
             ORDER BY nav_order, title"
        )->fetchAll();
    } catch (\PDOException $e) {
        adminDashboardLogSectionError('pages_overview', $e);
        $pages = [];
    }
}

$upcomingEvents = [];
if ($canManageSharedContent && isModuleEnabled('events')) {
    try {
        $upcomingEvents = $pdo->query(
            "SELECT title, event_date, event_end, location
             FROM cms_events
             WHERE " . eventPublicVisibilitySql() . "
               AND " . eventEffectiveEndSql() . " >= NOW()
             ORDER BY
               CASE WHEN event_date <= NOW() AND " . eventEffectiveEndSql() . " >= NOW() THEN 0 ELSE 1 END,
               event_date ASC
             LIMIT 5"
        )->fetchAll();
    } catch (\PDOException $e) {
        adminDashboardLogSectionError('upcoming_events', $e);
        $upcomingEvents = [];
    }
}

$reservationSummary = null;
if ($canManageBookings && isModuleEnabled('reservations')) {
    require_once __DIR__ . '/../lib/reservation_booking_validation.php';
    $notEnded = reservationNotEndedSql('cms_res_bookings');
    $weekEnd = (new DateTimeImmutable('+7 days'))->format('Y-m-d');
    $upcoming = $safeCount(
        $pdo,
        "SELECT COUNT(*) FROM cms_res_bookings
         WHERE status IN ('pending','confirmed') AND {$notEnded} AND booking_date <= '{$weekEnd}'"
    );
    $pending = $safeCount(
        $pdo,
        "SELECT COUNT(*) FROM cms_res_bookings WHERE status = 'pending' AND {$notEnded}"
    );
    if ($upcoming !== null && $pending !== null) {
        $reservationSummary = [
            'upcoming' => $upcoming,
            'pending' => $pending,
        ];
    }
}

$enabledModules = [];
if ($canManageSettings) {
    foreach ([
        'blog' => 'Blog',
        'news' => 'Novinky',
        'chat' => 'Chat',
        'contact' => 'Kontakt',
        'events' => 'Události',
        'podcast' => 'Podcast',
        'places' => 'Zajímavá místa',
        'food' => 'Jídelní lístek',
        'gallery' => 'Galerie',
        'newsletter' => 'Newsletter',
        'downloads' => 'Ke stažení',
        'polls' => 'Ankety',
        'faq' => 'Znalostní báze',
        'forms' => 'Formuláře',
        'board' => 'Úřední deska',
        'reservations' => 'Rezervace',
        'statistics' => 'Statistiky',
    ] as $moduleKey => $moduleLabel) {
        if (isModuleEnabled($moduleKey)) {
            $enabledModules[] = $moduleLabel;
        }
    }
}

$quickLinks = [];
$dashboardFocusHeading = 'Na čem chcete pracovat';
$dashboardFocusIntro = 'Vyberte si nejbližší krok, který teď chcete na webu udělat.';

$appendQuickLink = static function (array &$target, string $url, string $label): void {
    foreach ($target as $existing) {
        if ($existing['url'] === $url) {
            return;
        }
    }
    $target[] = ['url' => $url, 'label' => $label];
};

if ($dashboardMode === 'content') {
    $dashboardFocusHeading = 'Na čem chcete pracovat';
    $dashboardFocusIntro = 'Začněte tím, co právě potřebujete napsat, upravit nebo schválit.';
    if (canAccessReviewQueue() && $pendingReviewTotal > 0) {
        $appendQuickLink($quickLinks, 'review_queue.php', 'Co čeká na schválení');
    }
    if ($canManageBlog && isModuleEnabled('blog')) {
        $appendQuickLink($quickLinks, 'blog_form.php', 'Nový článek');
        $appendQuickLink($quickLinks, 'blog.php', 'Správa článků');
    }
    if ($canManageNews && isModuleEnabled('news')) {
        $appendQuickLink($quickLinks, 'news.php', 'Správa novinek');
    }
    if ($canManageSharedContent) {
        $appendQuickLink($quickLinks, 'pages.php', 'Stránky webu');
        if (isModuleEnabled('forms')) {
            $appendQuickLink($quickLinks, 'forms.php', 'Formuláře');
        }
    }
} elseif ($dashboardMode === 'moderation') {
    $dashboardFocusHeading = 'Co chcete vyřídit';
    $dashboardFocusIntro = 'Začněte zprávami a komentáři, které právě čekají na reakci nebo schválení.';
    if ($canManageComments && isModuleEnabled('blog')) {
        $appendQuickLink($quickLinks, 'comments.php?filter=pending', 'Čekající komentáře');
    }
    if (isModuleEnabled('contact')) {
        $appendQuickLink($quickLinks, $newContactCount > 0 ? 'contact.php?status=new' : 'contact.php', $newContactCount > 0 ? 'Nové kontaktní zprávy' : 'Kontaktní zprávy');
    }
    if (isModuleEnabled('chat')) {
        $appendQuickLink($quickLinks, $newChatCount > 0 ? 'chat.php?status=new' : 'chat.php', $newChatCount > 0 ? 'Nové chat zprávy' : 'Chat zprávy');
    }
    if (canAccessReviewQueue() && $pendingReviewTotal > 0) {
        $appendQuickLink($quickLinks, 'review_queue.php', 'Co čeká na schválení');
    }
    if ($canManageNewsletter && isModuleEnabled('newsletter')) {
        $appendQuickLink($quickLinks, 'newsletter.php', 'Newsletter');
    }
} elseif ($dashboardMode === 'bookings') {
    $dashboardFocusHeading = 'Rezervace';
    $dashboardFocusIntro = 'Začněte rezervacemi, které čekají na vyřízení, nebo správou zdrojů a lokalit.';
    $appendQuickLink($quickLinks, 'res_bookings.php?status=pending', 'Čekající rezervace');
    $appendQuickLink($quickLinks, 'res_bookings.php', 'Všechny rezervace');
    $appendQuickLink($quickLinks, 'res_resources.php', 'Zdroje rezervací');
    $appendQuickLink($quickLinks, 'res_locations.php', 'Lokality rezervací');
} else {
    if (canAccessReviewQueue() && pendingReviewSources() !== []) {
        $appendQuickLink($quickLinks, 'review_queue.php', $pendingReviewTotal > 0 ? 'Co čeká na schválení' : 'Schvalovací fronta');
    }
    if ($canManageBlog && isModuleEnabled('blog')) {
        $appendQuickLink($quickLinks, 'blog.php', 'Správa článků');
        $appendQuickLink($quickLinks, 'blog_form.php', 'Nový článek');
    }
    if ($canManageMessages && isModuleEnabled('contact')) {
        $appendQuickLink($quickLinks, $newContactCount > 0 ? 'contact.php?status=new' : 'contact.php', $newContactCount > 0 ? 'Nové kontaktní zprávy' : 'Kontaktní zprávy');
    }
    if ($canManageBookings && isModuleEnabled('reservations')) {
        $appendQuickLink($quickLinks, 'res_bookings.php', 'Správa rezervací');
    }
    if ($canManageSettings) {
        $appendQuickLink($quickLinks, 'settings.php', 'Nastavení webu');
    }
    if ($canManageSharedContent && isModuleEnabled('forms')) {
        $appendQuickLink($quickLinks, 'forms.php', 'Formuláře');
    }
    if ($canManageUsers) {
        $appendQuickLink($quickLinks, 'users.php', 'Uživatelé');
    }
    if (isSuperAdmin()) {
        $appendQuickLink($quickLinks, 'themes.php', 'Vzhled a šablony');
    }
}
if (count($quickLinks) > 5) {
    $quickLinks = array_slice($quickLinks, 0, 5);
}

$adminShortcutItems = adminCommandPinnedItems($pdo, adminCommandCurrentUserId());

$showOperationalOverview = $dashboardMode === 'general';
$showContentSecondaryBlocks = in_array($dashboardMode, ['general', 'content'], true);
$showReservationSecondaryBlocks = in_array($dashboardMode, ['general', 'bookings'], true);

$visitorStats = null;
$chartData = [];
$maxViews = 1;
if ($showOperationalOverview && $canViewStatistics && isModuleEnabled('statistics') && getSetting('visitor_tracking_enabled', '0') === '1') {
    statsCleanup();
    $visitorStats = getVisitorStats();

    try {
        $rows = $pdo->query(
            "SELECT DATE(created_at) AS d, COUNT(*) AS views
             FROM cms_page_views
             WHERE DATE(created_at) >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)
             GROUP BY DATE(created_at)
             ORDER BY d"
        )->fetchAll();
        $viewsByDay = [];
        foreach ($rows as $row) {
            $viewsByDay[$row['d']] = (int)$row['views'];
        }

        for ($offset = 6; $offset >= 0; $offset--) {
            $date = date('Y-m-d', strtotime("-{$offset} days"));
            $views = $viewsByDay[$date] ?? 0;
            $chartData[] = [
                'date' => $date,
                'label' => date('j.n.', strtotime($date)),
                'views' => $views,
            ];
            $maxViews = max($maxViews, $views);
        }
    } catch (\PDOException $e) {
        adminDashboardLogSectionError('visitor_chart', $e);
        $chartData = [];
    }
}

$scheduledContent = [];
if ($showContentSecondaryBlocks && $showBlog) {
    try {
        $scheduledArticles = $pdo->prepare(
            "SELECT id, title, slug, publish_at
             FROM cms_articles a
             WHERE {$articleScope['sql']} AND a.status = 'published' AND publish_at IS NOT NULL AND publish_at > NOW()
             ORDER BY publish_at ASC
             LIMIT 10"
        );
        $scheduledArticles->execute($blogScopeParams);
        foreach ($scheduledArticles->fetchAll() as $row) {
            $scheduledContent[] = $row;
        }
    } catch (\PDOException $e) {
        adminDashboardLogSectionError('scheduled_content', $e);
        // publish_at může chybět ve starší instalaci
    }
}

$operations = [];
if ($showOperationalOverview && $canManageSettings) {
    require_once dirname(__DIR__) . '/lib/operational_health.php';
    require_once dirname(__DIR__) . '/lib/integrity.php';
    require_once dirname(__DIR__) . '/lib/admin_operations.php';

    try {
        $operationsCheckedAt = time();
        $operations = adminLoadOperationalSummary(
            koraOperationalHealthChecks(false, $operationsCheckedAt),
            $operationsCheckedAt,
            'adminDashboardLogSectionError'
        );
    } catch (Throwable $exception) {
        adminDashboardLogSectionError('operations', $exception);
    }
}

$latestVersion = null;
$migrationAssessment = null;
$migrationState = null;
if (isSuperAdmin()) {
    require_once dirname(__DIR__) . '/lib/admin_updates.php';
    require_once dirname(__DIR__) . '/lib/migration.php';
    try {
        $migrationState = migrationReadState($pdo);
    } catch (Throwable $exception) {
        adminDashboardLogSectionError('migration', $exception);
    }
    $migrationAssessment = migrationAssessment(KORA_VERSION, $migrationState);
    $latestVersion = adminAvailableUpdate();
}

adminHeader('Přehled', $pendingReviewTotal);
if (!empty($_SESSION['blog_team_access_ended'])) {
    unset($_SESSION['blog_team_access_ended']);
    echo '<p class="success" role="status">Tým blogu byl uložen. Tento tým už nespravujete.</p>';
}
?>

<p>
  Jste přihlášen jako <strong><?= h($accountName) ?></strong>.
  Role vašeho účtu: <strong><?= h($accountLabel) ?></strong>.
</p>

<?php if ($showOperationalOverview && $canManageSettings):
    $needsAttention = !empty($migrationAssessment['attention']) || $operations === [] || in_array(true, array_column($operations, 'attention'), true);
    ?>
<section class="admin-panel <?= $needsAttention ? 'admin-panel--warning' : 'admin-panel--info' ?>" aria-labelledby="operational-heading">
  <h2 id="operational-heading" class="admin-panel__heading">Provoz webu</h2>
  <details<?= $needsAttention ? ' open' : '' ?>>
    <summary><?= $needsAttention ? 'Provoz vyžaduje kontrolu' : ($migrationAssessment !== null
        ? 'Zobrazit stav aktualizace, cronu, zálohy a souborů' : 'Zobrazit stav cronu, zálohy a souborů') ?></summary>
    <?php if ($migrationAssessment !== null): ?>
    <section aria-labelledby="deployment-heading">
      <h3 id="deployment-heading">Stav aktualizace</h3>
      <dl>
        <dt>Verze souborů</dt>
        <dd><?= h(koraReleaseParts(KORA_VERSION) !== null ? KORA_VERSION : 'Nelze ověřit') ?></dd>
        <dt>Poslední dokončená verze databáze</dt>
        <dd><?= h($migrationState !== null && koraReleaseParts($migrationState['version']) !== null ? $migrationState['version'] : 'Neznámá') ?></dd>
      </dl>
      <p><?= h($migrationAssessment['message']) ?></p>
      <?php if ($migrationAssessment['attention'] && $migrationAssessment['can_run']): ?>
        <?php if (is_file(dirname(__DIR__) . '/migrate.php')): ?>
          <p><a href="<?= h(BASE_URL) ?>/migrate.php">Zkontrolovat a potvrdit migraci</a></p>
        <?php else: ?>
          <p>Nahrajte soubor <code>migrate.php</code> ze stejného vydání systému.</p>
        <?php endif; ?>
      <?php endif; ?>
      <details>
        <summary>Kontrola po nasazení na hosting</summary>
        <ol>
          <li>Uchovejte zálohu před aktualizací. Po úspěšné migraci odstraňte z webu instalační a migrační skripty.</li>
          <li>V jiném okně ověřte přihlášení, ovládání klávesnicí a čtení chyb formulářů s odečítačem.</li>
          <li>Zkontrolujte článek, fotografie, stažení souboru a doručení zkušebního e-mailu.</li>
          <li>Obnovte provoz cronu, ověřte jeho nejbližší běh a projděte nové chyby v logu PHP.</li>
        </ol>
      </details>
    </section>
    <?php endif; ?>
    <?php if ($operations === []): ?>
      <p>Provozní údaje nelze načíst. Zkuste to později.</p>
    <?php else: ?>
      <dl>
        <?php foreach ($operations as $operation): ?>
          <dt><strong><?= h($operation['label']) ?></strong></dt>
          <dd>
            <?= h($operation['text']) ?>
            <?php if ($operation['at'] !== null): ?>
              <?= h($operation['timeLabel']) ?>:
              <time datetime="<?= h($operation['at']) ?>"><?= h(formatCzechDateTime($operation['at'])) ?></time>.
            <?php endif; ?>
          </dd>
        <?php endforeach; ?>
      </dl>
    <?php endif; ?>
    <p><a href="audit_log.php?action=cron">Záznamy cronu</a></p>
    <p><a href="integrity.php?action=check">Zkontrolovat integritu souborů nyní</a></p>
  </details>
</section>
<?php endif; ?>

<?php if ($latestVersion !== null): ?>
<section class="admin-panel admin-panel--info" aria-labelledby="update-heading">
  <h2 id="update-heading" class="admin-panel__heading">Dostupná aktualizace</h2>
  <p>Je k dispozici nová verze Kora CMS: <strong><?= h($latestVersion) ?></strong> (nainstalovaná: <?= h(KORA_VERSION) ?>).</p>
</section>
<?php endif; ?>

<?php if ($pendingReviewItems !== []): ?>
<section class="admin-panel admin-panel--warning" aria-labelledby="pending-attention-heading">
  <h2 id="pending-attention-heading" class="admin-panel__heading">Co potřebuje pozornost</h2>
  <p>Máte <strong><?= (int)$pendingReviewTotal ?></strong> položek, které čekají na schválení nebo vyřízení.</p>
  <ul class="admin-panel__list">
    <?php foreach ($pendingReviewItems as $item): ?>
      <li>
        <?= h($item['label']) ?>: <strong><?= (int)$item['count'] ?></strong>
        <a href="<?= h($item['url']) ?>">zobrazit<span class="sr-only">: <?= h($item['label']) ?></span> <span aria-hidden="true">→</span></a>
      </li>
    <?php endforeach; ?>
  </ul>
  <p><a href="review_queue.php">Otevřít frontu <span aria-hidden="true">→</span></a></p>
</section>
<?php endif; ?>

<section class="admin-section-spaced" aria-labelledby="admin-shortcuts-heading">
  <h2 id="admin-shortcuts-heading">Moje zkratky</h2>
  <?php if ($adminShortcutItems !== []): ?>
    <ul class="admin-command-results admin-command-results--dashboard">
      <?php foreach ($adminShortcutItems as $shortcut): ?>
        <?php $shortcutLabel = adminCommandDisplayLabel($shortcut); ?>
        <li class="admin-command-result">
          <div class="admin-command-result__body">
            <a class="admin-command-result__link" href="<?= h((string)$shortcut['url']) ?>"><?= h($shortcutLabel) ?></a>
            <p class="admin-command-result__meta"><?= h((string)$shortcut['description']) ?></p>
            <?php if (!isset($shortcut['context']) && (string)($shortcut['badge'] ?? '') !== ''): ?>
              <span class="admin-command-result__badge"><?= h((string)$shortcut['badge']) ?></span>
            <?php endif; ?>
          </div>
          <form method="post" action="<?= h(BASE_URL . '/admin/shortcut.php') ?>" class="admin-command-pin-form">
            <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
            <input type="hidden" name="action" value="unpin">
            <input type="hidden" name="item_type" value="<?= h((string)$shortcut['type']) ?>">
            <input type="hidden" name="item_key" value="<?= h((string)$shortcut['key']) ?>">
            <input type="hidden" name="redirect" value="<?= h(BASE_URL . '/admin/index.php') ?>">
            <button type="submit" class="btn btn-muted">Odepnout<span class="sr-only"> zkratku <?= h($shortcutLabel) ?></span></button>
          </form>
        </li>
      <?php endforeach; ?>
    </ul>
  <?php else: ?>
    <p class="admin-description admin-description--flush admin-description--muted">Připněte si nejčastější obrazovky, akce nebo obsah z command centra. Zkratky jsou osobní a uvidíte je jen vy.</p>
    <p><a href="<?= h(BASE_URL . '/admin/command.php') ?>" class="btn">Otevřít command centrum</a></p>
  <?php endif; ?>
</section>

<?php if (!empty($quickLinks)): ?>
<section class="admin-stack-md" aria-labelledby="task-links-heading">
  <h2 id="task-links-heading"><?= h($dashboardFocusHeading) ?></h2>
  <p class="admin-description admin-description--flush admin-description--muted"><?= h($dashboardFocusIntro) ?></p>
  <nav aria-labelledby="task-links-heading" class="button-row">
    <?php foreach ($quickLinks as $link): ?>
      <a href="<?= h($link['url']) ?>" class="btn"><?= h($link['label']) ?></a>
    <?php endforeach; ?>
  </nav>
</section>
<?php endif; ?>

<?php if ($contentSummaries !== []): ?>
<section class="admin-section-spaced--balanced" aria-labelledby="content-summary-heading-new">
  <h2 id="content-summary-heading-new">Práce s obsahem</h2>
  <div class="admin-summary-grid">
    <?php foreach ($contentSummaries as $summary): ?>
      <section class="admin-summary-card">
        <h3 class="admin-summary-card__heading"><?= h($summary['heading']) ?></h3>
        <ul class="table-list-compact">
          <?php foreach ($summary['items'] as $label => $value): ?>
            <li>
              <strong><?= h($label) ?>:</strong> <?= (int)$value ?>
            </li>
          <?php endforeach; ?>
        </ul>
        <p class="admin-summary-card__footer"><a href="<?= h($summary['url']) ?>">Otevřít sekci <span aria-hidden="true">→</span></a></p>
      </section>
    <?php endforeach; ?>
  </div>
</section>
<?php endif; ?>

<?php if ($scheduledContent !== []): ?>
<section class="admin-section-spaced--balanced" aria-labelledby="scheduled-heading">
  <h2 id="scheduled-heading">Naplánovaný obsah</h2>
  <p class="admin-description admin-description--flush admin-description--muted">Články, které se automaticky zveřejní v budoucnu.</p>
  <div class="table-responsive" role="region" tabindex="0" aria-labelledby="scheduled-table-caption">
  <table>
    <caption id="scheduled-table-caption" class="sr-only">Naplánované publikace</caption>
    <thead>
      <tr>
        <th scope="col">Název</th>
        <th scope="col">Publikace</th>
        <th scope="col">Akce</th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($scheduledContent as $scheduled): ?>
        <tr>
          <td><?= h((string)$scheduled['title']) ?></td>
          <td>
            <time datetime="<?= h(str_replace(' ', 'T', (string)$scheduled['publish_at'])) ?>">
              <?= formatCzechDate((string)$scheduled['publish_at']) ?>
            </time>
          </td>
          <td>
            <a href="blog_form.php?id=<?= (int)$scheduled['id'] ?>">Upravit <span aria-hidden="true">→</span></a>
          </td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
  </div>
</section>
<?php endif; ?>

<?php if ($overviewRows !== []): ?>
<section class="admin-section-spaced" aria-labelledby="overview-heading-new">
  <h2 id="overview-heading-new"><?= $showOperationalOverview ? 'Přehled administrace' : 'Další přehledy' ?></h2>
  <?php if ($showOperationalOverview): ?>
    <div class="table-responsive" role="region" tabindex="0" aria-labelledby="overview-table-caption">
    <table>
      <caption id="overview-table-caption">Přehled dostupných sekcí</caption>
      <thead>
        <tr>
          <th scope="col">Sekce</th>
          <th scope="col">Počet</th>
          <th scope="col">Akce</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($overviewRows as $row): ?>
          <tr>
            <td><?= h($row['label']) ?></td>
            <td><?= (int)$row['count'] ?></td>
            <td><a href="<?= h($row['url']) ?>">Otevřít sekci <span aria-hidden="true">→</span></a></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
    </div>
  <?php else: ?>
    <ul>
      <?php foreach ($overviewRows as $row): ?>
        <li>
          <a href="<?= h($row['url']) ?>"><?= h($row['label']) ?></a>
          <span class="admin-inline-meta"> · <?= (int)$row['count'] ?></span>
        </li>
      <?php endforeach; ?>
    </ul>
  <?php endif; ?>
</section>
<?php else: ?>
  <p>Pro tento účet teď není dostupná žádná část administrace.</p>
<?php endif; ?>

<?php if ($showContentSecondaryBlocks && $pages !== []): ?>
<section class="admin-section-spaced" aria-labelledby="pages-heading-new">
  <h2 id="pages-heading-new">Důležité stránky webu</h2>
  <ul>
    <?php foreach ($pages as $page): ?>
      <li>
        <a href="<?= h(pagePublicPath($page)) ?>" target="_blank" rel="noopener noreferrer">
          <?= h((string)$page['title']) ?>
          <?= newWindowLinkSrOnlySuffix() ?>
        </a>
        <?= (int)$page['is_published'] === 1 ? '' : ' <em>(koncept)</em>' ?>
      </li>
    <?php endforeach; ?>
  </ul>
  <p><a href="pages.php">Spravovat stránky <span aria-hidden="true">→</span></a></p>
</section>
<?php endif; ?>

<?php if ($showContentSecondaryBlocks && $upcomingEvents !== []): ?>
<section class="admin-section-spaced" aria-labelledby="events-heading-new">
  <h2 id="events-heading-new">Nejbližší události</h2>
  <ul>
    <?php foreach ($upcomingEvents as $eventItem): ?>
      <li>
        <strong><?= h((string)$eventItem['title']) ?></strong>
        –
        <time datetime="<?= h(str_replace(' ', 'T', (string)$eventItem['event_date'])) ?>">
          <?= formatCzechDate((string)$eventItem['event_date']) ?>
        </time>
        <?= trim((string)$eventItem['location']) !== '' ? ' · ' . h((string)$eventItem['location']) : '' ?>
      </li>
    <?php endforeach; ?>
  </ul>
  <p><a href="events.php">Všechny události <span aria-hidden="true">→</span></a></p>
</section>
<?php endif; ?>

<?php if ($showReservationSecondaryBlocks && $reservationSummary !== null): ?>
<section class="admin-section-spaced" aria-labelledby="reservations-heading-new">
  <h2 id="reservations-heading-new">Přehled rezervací</h2>
  <ul>
    <li>Nadcházejících rezervací za 7 dnů: <strong><?= (int)$reservationSummary['upcoming'] ?></strong></li>
    <li>Čekajících na schválení: <strong><?= (int)$reservationSummary['pending'] ?></strong></li>
  </ul>
  <p><a href="res_bookings.php">Správa rezervací <span aria-hidden="true">→</span></a></p>
</section>
<?php endif; ?>

<?php if ($visitorStats !== null): ?>
<section class="admin-section-spaced" aria-labelledby="stats-heading-new">
  <h2 id="stats-heading-new">Návštěvnost webu</h2>
  <div class="admin-summary-grid admin-stack-sm" role="list" aria-labelledby="stats-heading-new">
    <?php foreach ([
        ['label' => 'Online', 'value' => (int)$visitorStats['online']],
        ['label' => 'Dnes', 'value' => (int)$visitorStats['today']],
        ['label' => 'Měsíc', 'value' => (int)$visitorStats['month']],
        ['label' => 'Celkem', 'value' => (int)$visitorStats['total']],
    ] as $statItem): ?>
      <div class="admin-summary-card" role="listitem">
        <div class="admin-summary-card__heading"><?= h($statItem['label']) ?>:</div>
        <div class="admin-summary-card__value"><?= number_format($statItem['value'], 0, ',', "\u{00a0}") ?></div>
      </div>
    <?php endforeach; ?>
  </div>

  <?php if ($chartData !== []): ?>
  <figure class="admin-stat-chart admin-stat-chart--compact">
    <figcaption>Návštěvnost za posledních 7 dnů</figcaption>
    <ol class="admin-stat-bars">
      <?php foreach ($chartData as $chartIndex => $chartItem):
          $chartLabelId = 'dashboard-stat-label-' . $chartIndex;
          $chartValueId = 'dashboard-stat-value-' . $chartIndex;
          ?>
        <li class="admin-stat-bar">
          <span id="<?= h($chartLabelId) ?>" class="admin-stat-bar__label"><?= h($chartItem['label']) ?></span>
          <progress
            class="admin-stat-progress"
            value="<?= (int)$chartItem['views'] ?>"
            max="<?= (int)$maxViews ?>"
            aria-labelledby="<?= h($chartLabelId . ' ' . $chartValueId) ?>"
          ><?= (int)$chartItem['views'] ?></progress>
          <span id="<?= h($chartValueId) ?>" class="admin-stat-bar__value"><?= number_format((int)$chartItem['views'], 0, ',', ' ') ?> zobrazení</span>
        </li>
      <?php endforeach; ?>
    </ol>
  </figure>
  <p><a href="statistics.php">Podrobné statistiky <span aria-hidden="true">→</span></a></p>
  <?php endif; ?>
</section>
<?php endif; ?>

<?php
// Poslední aktivita – jen pro uživatele s přístupem k audit logu
if ($showOperationalOverview && $canManageSettings):
    require_once dirname(__DIR__) . '/lib/admin_audit_log.php';
    try {
        $projection = adminAuditLogProjection($canManageUsers);
        $recentActivity = $pdo->query($projection['select'] . ' ORDER BY l.created_at DESC, l.id DESC LIMIT 15')->fetchAll();
    } catch (\PDOException $e) {
        adminDashboardLogSectionError('recent_activity', $e);
        $recentActivity = [];
    }
    ?>
<?php if ($recentActivity !== []): ?>
<section class="admin-section-spaced" aria-labelledby="activity-feed-heading">
  <h2 id="activity-feed-heading">Poslední aktivita</h2>
  <?php if (!$canManageUsers): ?>
    <p>Bez oprávnění ke správě uživatelů se zobrazují pouze ID uživatelů a podrobnosti akcí jsou skryté.</p>
  <?php endif; ?>
  <div class="table-responsive" tabindex="0" role="region" aria-labelledby="recent-activity-caption">
    <table>
      <caption id="recent-activity-caption" class="sr-only">Posledních 15 akcí v systému</caption>
      <thead>
        <tr>
          <th scope="col">Čas</th>
          <th scope="col">Uživatel</th>
          <th scope="col">Akce</th>
          <?php if ($canManageUsers): ?><th scope="col">Detail</th><?php endif; ?>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($recentActivity as $actEntry): ?>
          <tr>
            <td>
              <time datetime="<?= h(str_replace(' ', 'T', (string)$actEntry['created_at'])) ?>">
                <?= h(relativeTime((string)$actEntry['created_at'])) ?>
                <span class="sr-only">, přesně <?= h((string)$actEntry['created_at']) ?></span>
              </time>
            </td>
            <td><?= h(adminAuditLogActor($actEntry['user_id'] === null ? null : (int)$actEntry['user_id'], $actEntry['user_name'])) ?></td>
            <th scope="row"><code><?= h((string)$actEntry['action']) ?></code><span class="sr-only">, záznam <?= (int)$actEntry['id'] ?></span></th>
            <?php if ($canManageUsers): ?>
              <?php $detail = trim((string)$actEntry['detail']); ?>
              <td class="table-cell--detail">
                <?= $detail === '' ? 'Bez podrobností' : h(mb_substr($detail, 0, 80)) ?><?= mb_strlen($detail) > 80 ? '… (zkráceno)' : '' ?>
              </td>
            <?php endif; ?>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <p><a href="audit_log.php">Zobrazit celý log <span aria-hidden="true">→</span></a></p>
</section>
<?php endif; ?>
<?php endif; ?>

<?php if ($showOperationalOverview && $enabledModules !== []): ?>
<section class="admin-section-spaced" aria-labelledby="modules-heading-new">
  <h2 id="modules-heading-new">Zapnuté moduly na webu</h2>
  <p><?= h(implode(', ', $enabledModules)) ?></p>
</section>
<?php endif; ?>

<?php adminFooter(); ?>
