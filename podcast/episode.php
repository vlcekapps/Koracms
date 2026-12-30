<?php

require_once __DIR__ . '/../db.php';
checkMaintenanceMode();
$method = requireHttpMethods(['GET', 'HEAD']);

if (!isModuleEnabled('podcast')) {
    header('Location: ' . BASE_URL . '/index.php');
    exit;
}

$id = inputInt('get', 'id');
$showSlug = publicRouteSlug($_GET['show'] ?? null);
$episodeSlug = publicRouteSlug($_GET['slug'] ?? null);
$bySlug = array_key_exists('show', $_GET) || array_key_exists('slug', $_GET);

// Vadný nebo neúplný pár slugů nesmí přepnout na jiný díl podle ID.
if ($bySlug ? ($showSlug === '' || $episodeSlug === '') : $id === null) {
    renderPublicNotFoundPage(['title' => 'Epizoda nenalezena', 'body_class' => 'page-podcast-episode-not-found']);
}

$pdo = db_connect();
$siteName = getSetting('site_name', 'Kora CMS');

$lookup = $bySlug ? 's.slug = ? AND p.slug = ?' : 'p.id = ?';
$stmt = $pdo->prepare(
    "SELECT p.*,
            s.id AS show_id, s.slug AS show_slug, s.title AS show_title, s.author AS show_author,
            s.cover_image AS show_cover_image, s.website_url AS show_website_url, s.description AS show_description,
            s.subtitle AS show_subtitle, s.language AS show_language, s.category AS show_category,
            s.owner_name AS show_owner_name, s.owner_email AS show_owner_email,
            s.explicit_mode AS show_explicit_mode, s.show_type AS show_show_type,
            s.feed_complete AS show_feed_complete, s.feed_episode_limit AS show_feed_episode_limit,
            s.status AS show_status, s.is_published AS show_is_published, s.deleted_at AS show_deleted_at
     FROM cms_podcasts p
     INNER JOIN cms_podcast_shows s ON s.id = p.show_id
     WHERE {$lookup} AND " . podcastEpisodePublicVisibilitySql('p', 's') . "
     LIMIT 1"
);
$stmt->execute($bySlug ? [$showSlug, $episodeSlug] : [$id]);
$episode = $stmt->fetch() ?: null;
$storedShowSlug = publicRouteSlug($episode['show_slug'] ?? null);
$storedEpisodeSlug = publicRouteSlug($episode['slug'] ?? null);
if (!$episode || $storedShowSlug === '' || ($bySlug && ($storedShowSlug !== $showSlug || $storedEpisodeSlug !== $episodeSlug))) {
    renderPublicNotFoundPage(['title' => 'Epizoda nenalezena', 'body_class' => 'page-podcast-episode-not-found']);
}

$episode['slug'] = $storedEpisodeSlug;
$episode['show_slug'] = $storedShowSlug;
$episode = hydratePodcastEpisodePresentation($episode);
$indexQuery = podcastListingContext($_GET);
$episodeQuery = $indexQuery;
$neighborParams = [(int)$episode['show_id']];
$seasonSql = '';
$season = inputInt('get', 'sezona');
if ($season !== null && $season > 0 && $season === (int)$episode['season_num']) {
    $episodeQuery['sezona'] = $season;
    $seasonSql = ' AND p.season_num = ?';
    $neighborParams[] = $season;
}
$originPage = inputInt('get', 'strana');
if ($originPage !== null && $originPage > 1 && (!isset($_GET['sezona']) || isset($episodeQuery['sezona']))) {
    $episodeQuery['strana'] = $originPage;
}

$requestPath = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
if ($storedEpisodeSlug !== '' && (!$bySlug || $requestPath === BASE_URL . '/podcast/episode.php')) {
    $target = internalRedirectTarget(podcastEpisodePublicPath($episode, $episodeQuery), BASE_URL . '/podcast/index.php');
    header('Location: ' . $target);
    exit;
}

$chaptersStmt = $pdo->prepare(
    "SELECT * FROM cms_podcast_chapters WHERE episode_id = ? ORDER BY start_time_seconds ASC, id ASC"
);
$chaptersStmt->execute([(int)$episode['id']]);
$chapters = $chaptersStmt->fetchAll();
$peopleStmt = $pdo->prepare(
    "SELECT * FROM cms_podcast_people
     WHERE show_id = ? AND episode_id = ?
     ORDER BY sort_order ASC, name ASC, id ASC"
);
$peopleStmt->execute([(int)$episode['show_id'], (int)$episode['id']]);
$people = $peopleStmt->fetchAll();
$neighborsStmt = $pdo->prepare(
    "SELECT p.id, p.slug, p.title, s.slug AS show_slug
     FROM cms_podcasts p
     INNER JOIN cms_podcast_shows s ON s.id = p.show_id
     WHERE p.show_id = ?{$seasonSql}
       AND " . podcastEpisodePublicVisibilitySql('p', 's') . "
     ORDER BY COALESCE(p.season_num, 0) ASC,
              COALESCE(p.episode_num, 0) ASC,
              " . contentPublicationDateSql('p') . " ASC,
              p.id ASC"
);
$neighborsStmt->execute($neighborParams);
$episodeNeighbors = podcastEpisodeNeighbors($neighborsStmt->fetchAll(), (int)$episode['id']);
foreach ($episodeNeighbors as $direction => $neighbor) {
    if ($neighbor !== null) {
        $episodeNeighbors[$direction]['public_path'] = podcastEpisodePublicPath($neighbor, $episodeQuery);
    }
}
$show = hydratePodcastShowPresentation([
    'id' => $episode['show_id'],
    'title' => $episode['show_title'],
    'slug' => $episode['show_slug'],
    'author' => $episode['show_author'] ?? '',
    'cover_image' => $episode['show_cover_image'] ?? '',
    'website_url' => $episode['show_website_url'] ?? '',
    'description' => $episode['show_description'] ?? '',
    'subtitle' => $episode['show_subtitle'] ?? '',
    'language' => $episode['show_language'] ?? 'cs',
    'category' => $episode['show_category'] ?? '',
    'owner_name' => $episode['show_owner_name'] ?? '',
    'owner_email' => $episode['show_owner_email'] ?? '',
    'explicit_mode' => $episode['show_explicit_mode'] ?? 'no',
    'show_type' => $episode['show_show_type'] ?? 'episodic',
    'feed_complete' => $episode['show_feed_complete'] ?? 0,
    'feed_episode_limit' => $episode['show_feed_episode_limit'] ?? 100,
    'status' => $episode['show_status'] ?? 'published',
    'is_published' => $episode['show_is_published'] ?? 1,
]);

if ($method === 'GET' && !isset($_SESSION['cms_user_id'])) {
    trackPageView('podcast_episode', (int)$episode['id']);
}

$feedUrl = siteUrl('/podcast/feed.php?slug=' . rawurlencode((string)$show['slug']));
$metaDescription = $episode['excerpt'] !== ''
    ? mb_strimwidth((string)$episode['excerpt'], 0, 180, '…', 'UTF-8')
    : 'Detail epizody ' . (string)$episode['title'];

renderPublicPage([
    'title' => $episode['title'] . ' – ' . $show['title'] . ' – ' . $siteName,
    'meta' => [
        'title' => $episode['title'] . ' – ' . $show['title'] . ' – ' . $siteName,
        'description' => $metaDescription,
        'url' => $episode['public_url'],
        'type' => 'article',
    ],
    'extra_head_html' => '  <link rel="alternate" type="application/rss+xml" title="'
        . h((string)$show['title']) . ' – RSS feed" href="' . h($feedUrl) . '">' . PHP_EOL
        . podcastEpisodeStructuredData($show, $episode),
    'view' => 'modules/podcast-episode',
    'view_data' => [
        'show' => $show,
        'indexUrl' => podcastListingBackPath($indexQuery),
        'showBackUrl' => podcastShowPublicPath($show, $episodeQuery),
        'episode' => $episode,
        'feedUrl' => $feedUrl,
        'chapters' => $chapters,
        'people' => $people,
        'previousEpisode' => $episodeNeighbors['previous'],
        'nextEpisode' => $episodeNeighbors['next'],
    ],
    'current_nav' => 'podcast',
    'body_class' => 'page-podcast-episode',
    'page_kind' => 'detail',
    'admin_edit_url' => BASE_URL . '/admin/podcast_form.php?id=' . (int)$episode['id'] . '&show_id=' . (int)$show['id'],
]);
