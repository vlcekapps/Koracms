<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

define('BASE_URL', '');
require_once dirname(__DIR__) . '/lib/presentation.php';
require_once dirname(__DIR__) . '/lib/definitions.php';
require_once dirname(__DIR__) . '/lib/podcast_transfer.php';

function normalizeHttpExternalUrl(string $target): string
{
    return $target === 'https://example.org/' ? $target : '';
}

function h(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

function checkTransfer(bool $ok, string $context): void
{
    if (!$ok) {
        throw new RuntimeException($context);
    }
}

final class PodcastTransferDatabase extends PDO
{
    public function __construct(bool $stringify)
    {
        parent::__construct('sqlite::memory:', null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_STRINGIFY_FETCHES => $stringify,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        $this->exec("CREATE TABLE cms_podcast_shows(id INTEGER PRIMARY KEY, title, slug, description, author, subtitle, cover_image, language, category, owner_name, owner_email,
          explicit_mode, show_type, feed_complete, feed_episode_limit, feed_guid, website_url, is_published, status, deleted_at, created_at, updated_at);
            CREATE TABLE cms_podcasts(id INTEGER PRIMARY KEY, show_id INTEGER, title, slug, description, transcript, audio_file, image_file, audio_url,
           audio_mime_type, audio_file_size, feed_guid, subtitle,
           duration, episode_num, season_num, episode_type, explicit_mode, block_from_feed,
           publish_at, status, deleted_at, created_at, updated_at);
            CREATE TABLE cms_podcast_chapters(id INTEGER PRIMARY KEY, episode_id INTEGER, start_time_seconds, title, url, image_url, created_at, updated_at);
            CREATE TABLE cms_podcast_people(id INTEGER PRIMARY KEY, show_id INTEGER, episode_id INTEGER, name, role_key, group_key, profile_url, image_url, sort_order, created_at, updated_at);
            CREATE TABLE cms_podcast_platform_links(id INTEGER PRIMARY KEY, show_id INTEGER, platform_key, label, url, sort_order, created_at, updated_at);
            CREATE TABLE cms_redirects(old_path TEXT PRIMARY KEY)");
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        return parent::prepare(str_replace('INSERT IGNORE', 'INSERT OR IGNORE', $query), $options);
    }
}

$export = (string)file_get_contents(dirname(__DIR__) . '/admin/export.php');
foreach ([false, true] as $stringify) {
    $source = new PodcastTransferDatabase($stringify);
    $target = new PodcastTransferDatabase($stringify);
    $source->exec("INSERT INTO cms_podcast_shows (id, title, slug, cover_image, is_published, status, deleted_at) VALUES
        (1,'Original','original','cover.jpg',1,'published',NULL),
        (2,'Trashed','trash','',1,'published','2026-03-05 10:00:00'),
        (3,'Conflict','collision','',1,'published',NULL);
        INSERT INTO cms_podcasts (id, show_id, title, slug, status, audio_file, image_file, transcript, block_from_feed, publish_at, deleted_at) VALUES
        (11,1,'First','first','published','episode.mp3','episode.png','Transcript',1,'2035-01-03 04:05:00',NULL),
        (12,1,'Second','second','published','shared.mp3','../image.png','',0,NULL,'2026-02-02 11:00:00'),
        (13,2,'Third','third','published','','','',0,NULL,NULL),
        (14,3,'Fourth','fourth','published','','','',0,NULL,NULL),
        (15,1,'Conflict','conflict','published','','','',0,NULL,NULL);
        INSERT INTO cms_podcast_people (id,show_id,episode_id,name) VALUES
        (1,1,NULL,'Host'),(2,1,11,'Guest'),(3,2,11,'Wrong show'),(4,1,15,'Local conflict'),(5,3,NULL,'Wrong parent');
        INSERT INTO cms_podcast_chapters (id,episode_id,start_time_seconds,title) VALUES
        (1,11,2.25,'Beginning'),(2,15,0,'Wrong'),(3,14,0,'Wrong');
        INSERT INTO cms_podcast_platform_links (id,show_id,platform_key,label,url) VALUES
        (1,1,'other','Platform','https://example.org/'),(2,3,'other','Wrong','https://example.org/')");
    $target->exec("INSERT INTO cms_podcast_shows (id,title,slug,cover_image) VALUES (3,'Local','local','cover.jpg');
        INSERT INTO cms_podcasts (id,show_id,title,slug,audio_file) VALUES (15,3,'Local episode','local','shared.mp3');
        INSERT INTO cms_podcast_chapters (id,episode_id,title) VALUES (8,18,'Orphan')");
    $data = [];
    foreach (['podcast_shows','podcasts','podcast_chapters','podcast_people','podcast_platform_links'] as $key) {
        checkTransfer(preg_match("/'$key'\\s*=>\\s*\"(SELECT [^\"]+ FROM cms_$key)\"/", $export, $match) === 1, 'Export SQL: ' . $key);
        $data[$key] = $source->query($match[1])->fetchAll();
    }
    $data = json_decode(json_encode($data, JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR);
    $data['podcast_shows'][] = ['id' => 4, 'title' => 'Legacy', 'status' => 'published'];
    $data['podcasts'][] = ['id' => 16, 'show_id' => 1, 'title' => 'Legacy', 'status' => 'published'];
    $data['podcasts'][] = ['id' => 17, 'show_id' => 1, 'title' => 'Bad', 'publish_at' => '2030-02-30 12:00:00'];
    $data['podcasts'][] = ['id' => 18, 'show_id' => 1, 'title' => 'Orphan target'];
    $data['podcasts'][] = ['id' => 19, 'show_id' => 1, 'title' => 'Duplicate'];
    $data['podcasts'][] = ['id' => '19', 'show_id' => 1, 'title' => 'Duplicate'];
    $target->beginTransaction();
    $summary = importPodcastContent($target, $data);
    $target->commit();
    $get = static fn (string $sql): mixed => $target->query($sql)->fetchColumn();
    checkTransfer(str_contains($summary[0], 'koncepty pořadů a epizod: 2.'), 'Legacy review count');
    checkTransfer($get("SELECT status FROM cms_podcast_shows WHERE id=4") === 'draft'
        && $get("SELECT status FROM cms_podcasts WHERE id=16") === 'draft', 'Legacy items were published');
    checkTransfer($get("SELECT deleted_at FROM cms_podcast_shows WHERE id=2") === '2026-03-05 10:00:00'
        && $get("SELECT deleted_at FROM cms_podcasts WHERE id=12") === '2026-02-02 11:00:00', 'Trash state');
    checkTransfer($get("SELECT cover_image FROM cms_podcast_shows WHERE id=1") === ''
        && $get("SELECT audio_file || image_file FROM cms_podcasts WHERE id=12") === '', 'Invalid or reused files');
    checkTransfer($get("SELECT title FROM cms_podcasts WHERE id=15") === 'Local episode'
        && (int)$get('SELECT COUNT(*) FROM cms_podcasts') === 5, 'Conflicts, dates, duplicates or orphans');
    checkTransfer($get("SELECT transcript FROM cms_podcasts WHERE id=11 AND audio_file='episode.mp3'
        AND image_file='episode.png' AND publish_at='2035-01-03 04:05:00' AND block_from_feed='1'") === 'Transcript', 'Feed data');
    checkTransfer((float)$get("SELECT start_time_seconds FROM cms_podcast_chapters WHERE id=1") === 2.25
        && (int)$get('SELECT COUNT(*) FROM cms_podcast_chapters') === 2
        && (int)$get('SELECT COUNT(*) FROM cms_podcast_people') === 2
        && (int)$get('SELECT COUNT(*) FROM cms_podcast_platform_links') === 1, 'Dependent metadata scope');
    $members = podcastShowMemberIds($target, [1]);
    checkTransfer($members[1] === [11,16], 'Trash must not count as a member');
    $show = $target->query('SELECT * FROM cms_podcast_shows WHERE id=1')->fetch();
    checkTransfer(podcastRemovalReview($show, [11,16]) !== podcastRemovalReview($show, [11,17]), 'Same count, different episodes');
    checkTransfer(strlen(uniquePodcastShowSlug($target, str_repeat('a', 130))) === 100, 'Show slug width');
    checkTransfer(strlen(uniquePodcastEpisodeSlug($target, 1, str_repeat('b', 280))) === 255, 'Episode slug width');
}
checkTransfer(podcastListingContext(['q'=>'0','kategorie'=>[], 'prehled'=>'3','url'=>'ignored']) === ['q'=>'0','prehled'=>3], 'Navigation parameters');
echo "PASS rc_podcast_transfer_selftest: export, scoped import, files, trash and context\n";
