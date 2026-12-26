<?php

declare(strict_types=1);

require_once __DIR__ . '/json_transfer.php';

/**
 * @param array<string,mixed> $data
 * @return list<string>
 */
function importPodcastContent(PDO $pdo, array $data): array
{
    if (!$pdo->inTransaction()) {
        throw new LogicException('Podcast import requires a transaction.');
    }
    $total = 0;
    foreach (['podcast_shows', 'podcasts', 'podcast_chapters', 'podcast_people', 'podcast_platform_links'] as $key) {
        if (array_key_exists($key, $data) && !is_array($data[$key])) {
            throw new UnexpectedValueException('Invalid podcast export section: ' . $key);
        }
        $total += count($data[$key] ?? []);
    }
    if ($total === 0) {
        return [];
    }

    $now = date('Y-m-d H:i:s');
    $shows = $episodes = [];
    $added = $review = $ignoredFiles = 0;
    $lock = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
    // A reused ID must not take ownership of an unrelated local child or file.
    $showRefs = [
        $pdo->prepare('SELECT id FROM cms_podcasts WHERE show_id = ? LIMIT 1' . $lock),
        $pdo->prepare('SELECT id FROM cms_podcast_people WHERE show_id = ? LIMIT 1' . $lock),
        $pdo->prepare('SELECT id FROM cms_podcast_platform_links WHERE show_id = ? LIMIT 1' . $lock),
    ];
    $episodeRefs = [
        $pdo->prepare('SELECT id FROM cms_podcast_chapters WHERE episode_id = ? LIMIT 1' . $lock),
        $pdo->prepare('SELECT id FROM cms_podcast_people WHERE episode_id = ? LIMIT 1' . $lock),
    ];
    $usedCover = $pdo->prepare("SELECT id FROM cms_podcast_shows WHERE cover_image = ? LIMIT 1" . $lock);
    $usedAudio = $pdo->prepare("SELECT id FROM cms_podcasts WHERE audio_file = ? LIMIT 1" . $lock);
    $usedImage = $pdo->prepare("SELECT id FROM cms_podcasts WHERE image_file = ? LIMIT 1" . $lock);
    /** @param list<PDOStatement> $queries */
    $used = static function (array $queries, int|string $value): bool {
        foreach ($queries as $query) {
            $query->execute([$value]);
            if ($query->fetchColumn() !== false) {
                return true;
            }
        }
        return false;
    };

    $insert = $pdo->prepare('INSERT IGNORE INTO cms_podcast_shows
         (id, title, slug, description, author, subtitle, cover_image, language, category, owner_name, owner_email,
          explicit_mode, show_type, feed_complete, feed_episode_limit, feed_guid, website_url, is_published, status, deleted_at, created_at, updated_at)
         VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
    foreach (jsonTransferRows($data, 'podcast_shows', true) as $id => $row) {
        if (!jsonTransferRowValid($row, [
            'title' => 255, 'author' => 255, 'subtitle' => 255, 'category' => 100, 'language' => 10,
            'owner_name' => 255, 'owner_email' => 255, 'website_url' => 500, 'feed_guid' => 255,
        ]) || $used($showRefs, $id)) {
            continue;
        }
        $title = trim((string)($row['title'] ?? ''));
        if ($title === '') {
            continue;
        }
        $slug = uniquePodcastShowSlug($pdo, trim((string)($row['slug'] ?? '')) ?: $title);
        $cover = presentationStoredImageFilename((string)($row['cover_image'] ?? ''));
        if ($cover !== '' && $used([$usedCover], $cover)) {
            $cover = '';
        }
        $status = $row['status'] ?? 'draft';
        $needsReview = !array_key_exists('deleted_at', $row) && $status === 'published';
        $insert->execute([
            $id, $title, $slug, $row['description'] ?? '', $row['author'] ?? '', $row['subtitle'] ?? '',
            $cover, $row['language'] ?? 'cs', $row['category'] ?? '', $row['owner_name'] ?? '',
            normalizePodcastOwnerEmail((string)($row['owner_email'] ?? '')),
            normalizePodcastExplicitMode((string)($row['explicit_mode'] ?? '')),
            normalizePodcastShowType((string)($row['show_type'] ?? '')), (int)!empty($row['feed_complete']),
            normalizePodcastFeedEpisodeLimit($row['feed_episode_limit'] ?? 100),
            uniquePodcastFeedGuid($pdo, 'cms_podcast_shows', (string)($row['feed_guid'] ?? '')),
            normalizePodcastWebsiteUrl((string)($row['website_url'] ?? '')),
            $needsReview ? 0 : ($row['is_published'] ?? 1), $needsReview ? 'draft' : $status,
            $row['deleted_at'] ?? null, $row['created_at'] ?? $now, $row['updated_at'] ?? $row['created_at'] ?? $now,
        ]);
        if ($insert->rowCount() === 1) {
            $shows[$id] = $slug;
            ++$added;
            $review += (int)$needsReview;
            $ignoredFiles += (int)($cover !== ($row['cover_image'] ?? ''));
        }
    }

    $insert = $pdo->prepare('INSERT IGNORE INTO cms_podcasts
          (id, show_id, title, slug, description, transcript, audio_file, image_file, audio_url,
           audio_mime_type, audio_file_size, feed_guid, subtitle,
           duration, episode_num, season_num, episode_type, explicit_mode, block_from_feed,
           publish_at, status, deleted_at, created_at, updated_at)
          VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
    foreach (jsonTransferRows($data, 'podcasts', true) as $id => $row) {
        $showId = jsonTransferId($row['show_id'] ?? null);
        if (!isset($shows[$showId]) || !jsonTransferRowValid($row, [
            'title' => 255, 'subtitle' => 255, 'duration' => 20, 'feed_guid' => 255, 'audio_url' => 500,
        ]) || !jsonTransferScheduleValid($row) || $used($episodeRefs, $id)
            || !in_array($row['block_from_feed'] ?? 0, [0, 1, '0', '1'], true)) {
            continue;
        }
        $title = trim((string)($row['title'] ?? ''));
        if ($title === '') {
            continue;
        }
        $slug = uniquePodcastEpisodeSlug($pdo, $showId, trim((string)($row['slug'] ?? '')) ?: $title);
        $audio = podcastStoredAudioFilename((string)($row['audio_file'] ?? ''));
        $image = presentationStoredImageFilename((string)($row['image_file'] ?? ''));
        if ($audio !== '' && $used([$usedAudio], $audio)) {
            $audio = '';
        }
        if ($image !== '' && $used([$usedImage], $image)) {
            $image = '';
        }
        $status = $row['status'] ?? 'draft';
        $needsReview = !array_key_exists('deleted_at', $row) && $status === 'published';
        $insert->execute([
            $id, $showId, $title, $slug, $row['description'] ?? '', $row['transcript'] ?? '', $audio, $image,
            normalizePodcastEpisodeAudioUrl((string)($row['audio_url'] ?? '')),
            normalizePodcastAudioMimeType((string)($row['audio_mime_type'] ?? '')),
            normalizePodcastAudioFileSize($row['audio_file_size'] ?? 0),
            uniquePodcastFeedGuid($pdo, 'cms_podcasts', (string)($row['feed_guid'] ?? '')), $row['subtitle'] ?? '',
            $row['duration'] ?? '', jsonTransferId($row['episode_num'] ?? null) ?: null,
            jsonTransferId($row['season_num'] ?? null) ?: null,
            normalizePodcastEpisodeType((string)($row['episode_type'] ?? '')),
            normalizePodcastEpisodeExplicitMode((string)($row['explicit_mode'] ?? '')), $row['block_from_feed'] ?? 0,
            ($row['publish_at'] ?? '') ?: null, $needsReview ? 'draft' : $status, $row['deleted_at'] ?? null,
            $row['created_at'] ?? $now, $row['updated_at'] ?? $row['created_at'] ?? $now,
        ]);
        if ($insert->rowCount() === 1) {
            $episodes[$id] = $showId;
            ++$added;
            $review += (int)$needsReview;
            $ignoredFiles += (int)($audio !== ($row['audio_file'] ?? '')) + (int)($image !== ($row['image_file'] ?? ''));
        }
    }

    $insert = $pdo->prepare('INSERT IGNORE INTO cms_podcast_chapters
         (id, episode_id, start_time_seconds, title, url, image_url, created_at, updated_at)
         VALUES (?,?,?,?,?,?,?,?)');
    foreach (jsonTransferRows($data, 'podcast_chapters') as $id => $row) {
        $episodeId = jsonTransferId($row['episode_id'] ?? null);
        if (!isset($episodes[$episodeId]) || !jsonTransferRowValid($row, ['title' => 255, 'url' => 500, 'image_url' => 500])) {
            continue;
        }
        $title = trim((string)($row['title'] ?? ''));
        $start = podcastChapterStartSeconds($row['start_time_seconds'] ?? '');
        if ($title === '' || $start === null || $start >= 1000000000) {
            continue;
        }
        $insert->execute([
            $id, $episodeId, $start, $title, normalizePodcastChapterUrl((string)($row['url'] ?? '')),
            normalizePodcastChapterUrl((string)($row['image_url'] ?? '')),
            $row['created_at'] ?? $now, $row['updated_at'] ?? $row['created_at'] ?? $now,
        ]);
        $added += $insert->rowCount();
    }

    $insert = $pdo->prepare('INSERT IGNORE INTO cms_podcast_people
         (id, show_id, episode_id, name, role_key, group_key, profile_url, image_url, sort_order, created_at, updated_at)
         VALUES (?,?,?,?,?,?,?,?,?,?,?)');
    foreach (jsonTransferRows($data, 'podcast_people') as $id => $row) {
        $showId = jsonTransferId($row['show_id'] ?? null);
        $episodeId = isset($row['episode_id']) ? jsonTransferId($row['episode_id']) : null;
        if (!isset($shows[$showId]) || ($episodeId !== null && ($episodes[$episodeId] ?? null) !== $showId)
            || !jsonTransferRowValid($row, ['name' => 255, 'profile_url' => 500, 'image_url' => 500])
            || trim((string)($row['name'] ?? '')) === '') {
            continue;
        }
        $insert->execute([
            $id, $showId, $episodeId, trim((string)$row['name']), normalizePodcastPersonRole((string)($row['role_key'] ?? 'guest')),
            normalizePodcastPersonGroup((string)($row['group_key'] ?? 'cast')),
            normalizePodcastPersonUrl((string)($row['profile_url'] ?? '')), normalizePodcastPersonUrl((string)($row['image_url'] ?? '')),
            $row['sort_order'] ?? 0, $row['created_at'] ?? $now, $row['updated_at'] ?? $row['created_at'] ?? $now,
        ]);
        $added += $insert->rowCount();
    }

    $insert = $pdo->prepare('INSERT IGNORE INTO cms_podcast_platform_links
         (id, show_id, platform_key, label, url, sort_order, created_at, updated_at)
         VALUES (?,?,?,?,?,?,?,?)');
    foreach (jsonTransferRows($data, 'podcast_platform_links') as $id => $row) {
        $showId = jsonTransferId($row['show_id'] ?? null);
        if (!isset($shows[$showId]) || !jsonTransferRowValid($row, ['url' => 500, 'label' => 100])) {
            continue;
        }
        $key = normalizePodcastPlatformKey((string)($row['platform_key'] ?? 'other'));
        $label = trim((string)($row['label'] ?? ''));
        $url = normalizePodcastPlatformUrl((string)($row['url'] ?? ''));
        if ($url === '' || ($key === 'other' && $label === '')) {
            continue;
        }
        $insert->execute([
            $id, $showId, $key, $label, $url, $row['sort_order'] ?? 0,
            $row['created_at'] ?? $now, $row['updated_at'] ?? $row['created_at'] ?? $now,
        ]);
        $added += $insert->rowCount();
    }
    return ['Podcasty: přidáno ' . $added . ', přeskočeno ' . ($total - $added)
        . '. Vynechané odkazy na soubory: ' . $ignoredFiles . '.'
        . ($review ? ' Starší export nerozlišuje koš. Před zveřejněním zkontrolujte koncepty pořadů a epizod: ' . $review . '.' : '')];
}
