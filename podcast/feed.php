<?php
require_once __DIR__ . '/../db.php';

$isHeadRequest = requireReadOnlyHttpMethod();
checkMaintenanceMode('text');

if (!isModuleEnabled('podcast')) {
    sendReadOnlyNotFoundResponse('Podcast není dostupný.', $isHeadRequest);
}

$pdo = db_connect();
$slug = publicRouteSlug($_GET['slug'] ?? null);
if ($slug === '') {
    sendReadOnlyNotFoundResponse('Podcast nebyl nalezen.', $isHeadRequest);
}

$showStmt = $pdo->prepare("SELECT * FROM cms_podcast_shows WHERE slug = ? LIMIT 1");
$showStmt->execute([$slug]);
$show = $showStmt->fetch() ?: null;
if (!$show || publicRouteSlug($show['slug']) !== $slug) {
    sendReadOnlyNotFoundResponse('Podcast nebyl nalezen.', $isHeadRequest);
}
$show = hydratePodcastShowPresentation($show);
if (empty($show['is_public']) && (!isLoggedIn() || !currentUserHasCapability('content_manage_shared'))) {
    sendReadOnlyNotFoundResponse('Podcast nebyl nalezen.', $isHeadRequest);
}
$feedEpisodeLimit = (int)$show['feed_episode_limit'];

$episodesStmt = $pdo->prepare(
    "SELECT p.*, s.slug AS show_slug, s.title AS show_title, s.cover_image AS show_cover_image,
            s.status AS show_status, s.is_published AS show_is_published, s.deleted_at AS show_deleted_at,
            (SELECT COUNT(*) FROM cms_podcast_chapters c WHERE c.episode_id = p.id) AS chapter_count
     FROM cms_podcasts p
     INNER JOIN cms_podcast_shows s ON s.id = p.show_id
     WHERE p.show_id = ?
       AND COALESCE(p.block_from_feed, 0) = 0
       AND " . podcastEpisodePublicVisibilitySql('p') . "
     ORDER BY " . contentPublicationDateSql('p') . " DESC, COALESCE(p.episode_num, 0) DESC, p.id DESC
     LIMIT {$feedEpisodeLimit}"
);
$episodesStmt->execute([(int)$show['id']]);
$episodes = array_map(
    static fn (array $episode): array => hydratePodcastEpisodePresentation($episode),
    $episodesStmt->fetchAll()
);
// Include disk availability and legacy file lengths in the validator as well as the XML.
foreach ($episodes as $index => $episode) {
    $episodes[$index]['enclosure_length'] = $episode['audio_src'] !== '' ? podcastEpisodeEnclosureLength($episode) : 0;
}
$peopleStmt = $pdo->prepare(
    "SELECT * FROM cms_podcast_people
     WHERE show_id = ?
     ORDER BY episode_id IS NOT NULL, episode_id ASC, sort_order ASC, name ASC, id ASC"
);
$peopleStmt->execute([(int)$show['id']]);
$showPeople = [];
$episodePeople = [];
$includedEpisodes = array_fill_keys(array_column($episodes, 'id'), true);
foreach ($peopleStmt->fetchAll() as $person) {
    if ($person['episode_id'] === null) {
        $showPeople[] = $person;
    } elseif (isset($includedEpisodes[(int)$person['episode_id']])) {
        $episodePeople[(int)$person['episode_id']][] = $person;
    }
}

$showUrl = $show['website_url'] !== '' ? (string)$show['website_url'] : $show['public_url'];
$selfUrl = siteUrl('/podcast/feed.php?slug=' . rawurlencode((string)$show['slug']));
$coverUrl = (string)($show['cover_url'] !== ''
    ? siteUrl(str_starts_with((string)$show['cover_url'], BASE_URL) ? substr((string)$show['cover_url'], strlen(BASE_URL)) : (string)$show['cover_url'])
    : '');
$showSubtitle = (string)($show['feed_subtitle'] ?? '');
$showSummary = (string)($show['feed_summary'] ?? '');
$buildTimestamp = strtotime((string)($show['updated_at'] ?? $show['created_at'] ?? 'now')) ?: time();
foreach ($episodes as $episode) {
    $episodeUpdatedTimestamp = strtotime((string)($episode['updated_at'] ?? $episode['created_at'] ?? '')) ?: 0;
    $buildTimestamp = max($buildTimestamp, $episodeUpdatedTimestamp, strtotime((string)$episode['display_date']) ?: 0);
}
foreach (array_merge($showPeople, ...array_values($episodePeople)) as $person) {
    $personUpdatedTimestamp = strtotime((string)($person['updated_at'] ?? $person['created_at'] ?? '')) ?: 0;
    $buildTimestamp = max($buildTimestamp, $personUpdatedTimestamp);
}
$buildDate = date(DATE_RSS, $buildTimestamp);
if (empty($show['is_public']) || getSetting('maintenance_mode', '0') === '1') {
    sendNoStoreNoIndexHeaders();
} else {
    // Po odebrání epizody může nejnovější datum klesnout. Pro 304 rozhoduje obsah, nikoli datum.
    $validator = hash_init('sha256');
    hash_update($validator, serialize([KORA_VERSION, $selfUrl, $show, $showPeople, $episodePeople]));
    foreach ($episodes as $episode) {
        hash_update($validator, serialize($episode));
    }
    $feedEtag = '"' . hash_final($validator) . '"';
    header('Cache-Control: public, no-cache, must-revalidate');
    header('ETag: ' . $feedEtag);
    header('Last-Modified: ' . gmdate('D, d M Y H:i:s', $buildTimestamp) . ' GMT');
    if (storedFileRequestValidatorsMatch($feedEtag, null)) {
        http_response_code(304);
        exit;
    }
}

sendReadOnlyContentHeaders('application/rss+xml; charset=utf-8', $isHeadRequest);

echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
?>
<rss version="2.0"
     xmlns:itunes="http://www.itunes.com/dtds/podcast-1.0.dtd"
     xmlns:podcast="https://podcastindex.org/namespace/1.0"
     xmlns:content="http://purl.org/rss/1.0/modules/content/"
     xmlns:atom="http://www.w3.org/2005/Atom">
  <channel>
    <title><?= feedXml((string)$show['title']) ?></title>
    <link><?= feedXml($showUrl) ?></link>
    <description><?= feedXml((string)($show['description_plain'] ?? '')) ?></description>
<?php if ($showSummary !== ''): ?>
    <itunes:summary><?= feedXml($showSummary) ?></itunes:summary>
<?php endif; ?>
<?php if ($showSubtitle !== ''): ?>
    <itunes:subtitle><?= feedXml($showSubtitle) ?></itunes:subtitle>
<?php endif; ?>
    <language><?= feedXml((string)($show['language'] ?: 'cs')) ?></language>
    <lastBuildDate><?= $buildDate ?></lastBuildDate>
    <atom:link href="<?= feedXml($selfUrl) ?>" rel="self" type="application/rss+xml"/>
<?php if (!empty($show['feed_guid'])): ?>
    <podcast:guid><?= feedXml((string)$show['feed_guid']) ?></podcast:guid>
<?php endif; ?>
<?php foreach ($showPeople as $person): ?>
<?= podcastPersonFeedTag($person, '    ') . "\n" ?><?php endforeach; ?>
<?php if (!empty($show['author'])): ?>
    <itunes:author><?= feedXml((string)$show['author']) ?></itunes:author>
<?php endif; ?>
<?php if (podcastFeedManagingEditor($show) !== ''): ?>
    <managingEditor><?= feedXml(podcastFeedManagingEditor($show)) ?></managingEditor>
<?php endif; ?>
<?php if (!empty($show['owner_name']) || !empty($show['owner_email'])): ?>
    <itunes:owner>
<?php if (!empty($show['owner_name'])): ?>
      <itunes:name><?= feedXml((string)$show['owner_name']) ?></itunes:name>
<?php endif; ?>
<?php if (!empty($show['owner_email'])): ?>
      <itunes:email><?= feedXml((string)$show['owner_email']) ?></itunes:email>
<?php endif; ?>
    </itunes:owner>
<?php endif; ?>
<?php if (!empty($show['category'])): ?>
    <itunes:category text="<?= feedXml((string)$show['category']) ?>"/>
<?php endif; ?>
<?php if ($coverUrl !== ''): ?>
    <image>
      <url><?= feedXml($coverUrl) ?></url>
      <title><?= feedXml((string)$show['title']) ?></title>
      <link><?= feedXml($showUrl) ?></link>
    </image>
    <itunes:image href="<?= feedXml($coverUrl) ?>"/>
<?php endif; ?>
    <itunes:explicit><?= feedXml((string)$show['explicit_mode']) ?></itunes:explicit>
    <itunes:type><?= feedXml((string)$show['show_type']) ?></itunes:type>
<?php if (!empty($show['feed_complete'])): ?>
    <itunes:complete>yes</itunes:complete>
<?php endif; ?>
<?php foreach ($episodes as $episode):
    $audioSrc = (string)$episode['audio_src'];
    if ($audioSrc !== '' && (string)$episode['audio_file'] !== '') {
        $audioSrc = siteUrl('/podcast/audio.php?id=' . (int)$episode['id']);
    }
    $audioType = podcastEpisodeEnclosureMimeType($episode);
    $enclosureLength = $episode['enclosure_length'];

    $pubDateSource = (string)($episode['display_date'] ?? $episode['created_at'] ?? 'now');
    $pubDate = date(DATE_RSS, strtotime($pubDateSource));
    $itemLink = (string)$episode['public_url'];
    $description = podcastEpisodeExcerpt($episode, 400);
    $itemSummary = (string)($episode['feed_summary'] ?? '');
    $itemSubtitle = (string)($episode['feed_subtitle'] ?? '');
    $itemExplicit = (string)($episode['explicit_mode'] === 'inherit' ? $show['explicit_mode'] : $episode['explicit_mode']);
    $episodeImageUrl = (string)(
        !empty($episode['image_url'])
            ? siteUrl(str_starts_with((string)$episode['image_url'], BASE_URL) ? substr((string)$episode['image_url'], strlen(BASE_URL)) : (string)$episode['image_url'])
            : $coverUrl
    );
    ?>
    <item>
      <title><?= feedXml((string)$episode['title']) ?></title>
      <link><?= feedXml($itemLink) ?></link>
      <guid isPermaLink="false"><?= feedXml((string)$episode['feed_guid']) ?></guid>
      <pubDate><?= $pubDate ?></pubDate>
      <description><?= feedXml($description) ?></description>
<?php if (!empty($episode['description'])): ?>
      <content:encoded><?= feedXml((string)$episode['description']) ?></content:encoded>
<?php endif; ?>
<?php if ($itemSummary !== ''): ?>
      <itunes:summary><?= feedXml($itemSummary) ?></itunes:summary>
<?php endif; ?>
<?php if ($itemSubtitle !== ''): ?>
      <itunes:subtitle><?= feedXml($itemSubtitle) ?></itunes:subtitle>
<?php endif; ?>
<?php if ($audioSrc !== ''): ?>
      <enclosure url="<?= feedXml($audioSrc) ?>"
                 type="<?= feedXml($audioType) ?>"
                 length="<?= $enclosureLength > 0 ? $enclosureLength : 0 ?>"/>
<?php endif; ?>
<?php if ($episode['transcript_plain'] !== ''): ?>
      <podcast:transcript url="<?= feedXml(podcastTranscriptPublicUrl($episode)) ?>" type="text/html"/>
<?php endif; ?>
<?php if ((int)($episode['chapter_count'] ?? 0) > 0): ?>
      <podcast:chapters url="<?= feedXml(podcastChaptersPublicUrl($episode)) ?>" type="application/json+chapters"/>
<?php endif; ?>
<?php if ($episodeImageUrl !== ''): ?>
      <itunes:image href="<?= feedXml($episodeImageUrl) ?>"/>
<?php endif; ?>
      <itunes:explicit><?= feedXml($itemExplicit) ?></itunes:explicit>
<?php if (!empty($episode['duration'])): ?>
      <itunes:duration><?= feedXml((string)$episode['duration']) ?></itunes:duration>
<?php endif; ?>
<?php if (!empty($episode['episode_num'])): ?>
      <itunes:episode><?= (int)$episode['episode_num'] ?></itunes:episode>
<?php endif; ?>
<?php if (!empty($episode['season_num'])): ?>
      <itunes:season><?= (int)$episode['season_num'] ?></itunes:season>
<?php endif; ?>
<?php if (!empty($episode['episode_type'])): ?>
      <itunes:episodeType><?= feedXml((string)$episode['episode_type']) ?></itunes:episodeType>
<?php endif; ?>
<?php if (!empty($show['author'])): ?>
      <itunes:author><?= feedXml((string)$show['author']) ?></itunes:author>
<?php endif; ?>
<?php foreach ($episodePeople[(int)$episode['id']] ?? [] as $person): ?>
<?= podcastPersonFeedTag($person, '      ') . "\n" ?><?php endforeach; ?>
    </item>
<?php endforeach; ?>
  </channel>
</rss>
