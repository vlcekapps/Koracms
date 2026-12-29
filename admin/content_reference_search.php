<?php

declare(strict_types=1);

require_once __DIR__ . '/../db.php';

sendAdminJsonHeaders();
requireLogin(BASE_URL . '/admin/login.php');
$requestMethod = requireJsonHttpMethods(['GET', 'HEAD']);
if ($requestMethod === 'HEAD') {
    exit;
}

/**
 * @param array<string,mixed> $payload
 */
function contentReferenceJsonResponse(array $payload): void
{
    sendJsonResponse($payload);
}

/**
 * @return list<string>
 */
function contentReferenceAllowedTypes(): array
{
    return [
        'all',
        'page',
        'media',
        ...array_keys(contentReferenceTypeModuleMap()),
    ];
}

function contentReferenceLogSourceError(string $source, \Throwable $e): void
{
    koraLog('warning', 'content reference search source failed', ['source' => $source, 'exception' => $e]);
}

function contentReferenceTypeLabel(string $type): string
{
    return match ($type) {
        'blog' => 'Článek blogu',
        'page' => 'Statická stránka',
        'news' => 'Novinka',
        'event' => 'Událost',
        'faq' => 'FAQ',
        'gallery_album' => 'Fotogalerie',
        'gallery_photo' => 'Fotografie',
        'podcast_show' => 'Podcast',
        'podcast_episode' => 'Epizoda podcastu',
        'download' => 'Položka ke stažení',
        'recipe' => 'Recept',
        'form' => 'Formulář',
        'media_image' => 'Obrázek z knihovny médií',
        'media_audio' => 'Audio z knihovny médií',
        'media_video' => 'Video z knihovny médií',
        'media_file' => 'Soubor z knihovny médií',
        'place' => 'Zajímavé místo',
        'board' => boardModulePublicLabel(),
        'poll' => 'Anketa',
        default => 'Obsah webu',
    };
}

/**
 * @param array<string, mixed> $row
 */
function contentReferenceTitle(array $row): string
{
    $type = (string)($row['type'] ?? '');

    return match ($type) {
        'blog',
        'page',
        'news',
        'event',
        'podcast_show',
        'podcast_episode',
        'download',
        'recipe',
        'form',
        'place',
        'board',
        'faq',
        'poll',
        'gallery_album' => trim((string)($row['title'] ?? '')),
        'gallery_photo' => galleryPhotoLabel($row),
        default => trim((string)($row['title'] ?? '')),
    };
}

/**
 * @param array<string, mixed> $row
 */
function contentReferenceExcerpt(array $row, int $limit = 180): string
{
    $type = (string)($row['type'] ?? '');

    return match ($type) {
        'blog' => trim((string)($row['perex'] ?? '')) !== ''
            ? mb_strimwidth(normalizePlainText((string)$row['perex']), 0, $limit, '…', 'UTF-8')
            : mb_strimwidth(normalizePlainText((string)($row['content'] ?? '')), 0, $limit, '…', 'UTF-8'),
        'page' => mb_strimwidth(normalizePlainText((string)($row['content'] ?? '')), 0, $limit, '…', 'UTF-8'),
        'news' => newsExcerpt((string)($row['content'] ?? ''), $limit),
        'event' => mb_strimwidth(normalizePlainText((string)($row['description'] ?? '')), 0, $limit, '…', 'UTF-8'),
        'faq' => faqExcerpt($row, $limit),
        'gallery_album' => galleryAlbumExcerpt($row, $limit),
        'gallery_photo' => trim((string)($row['album_title'] ?? '')) !== ''
            ? 'Album: ' . trim((string)$row['album_title'])
            : '',
        'podcast_show' => mb_strimwidth(normalizePlainText((string)($row['description'] ?? '')), 0, $limit, '…', 'UTF-8'),
        'podcast_episode' => podcastEpisodeExcerpt($row, $limit),
        'download' => downloadExcerpt($row, $limit),
        'recipe' => mb_strimwidth(normalizePlainText((string)($row['summary'] ?? '')), 0, $limit, '…', 'UTF-8'),
        'form' => mb_strimwidth(normalizePlainText((string)($row['description'] ?? '')), 0, $limit, '…', 'UTF-8'),
        'media_image', 'media_audio', 'media_video', 'media_file' => mediaReferenceExcerpt($row, $limit),
        'place' => placeExcerpt($row, $limit),
        'board' => boardExcerpt($row, $limit),
        'poll' => pollExcerpt($row, $limit),
        default => '',
    };
}

/**
 * @param array<string, mixed> $row
 */
function mediaReferenceKind(array $row): string
{
    $mimeType = strtolower(trim((string)($row['mime_type'] ?? '')));
    if (mediaIsSvgMime($mimeType)) {
        return 'media_file';
    }
    if (str_starts_with($mimeType, 'image/')) {
        return 'media_image';
    }
    if (str_starts_with($mimeType, 'audio/')) {
        return 'media_audio';
    }
    if (str_starts_with($mimeType, 'video/')) {
        return 'media_video';
    }

    return 'media_file';
}

/**
 * @param array<string, mixed> $row
 */
function mediaReferencePublicPath(array $row): string
{
    if ((int)($row['id'] ?? 0) <= 0 || trim((string)($row['filename'] ?? '')) === '') {
        return BASE_URL . '/';
    }

    return mediaFileUrl($row);
}

/**
 * @param array<string, mixed> $row
 */
function mediaReferenceExcerpt(array $row, int $limit = 180): string
{
    $parts = [];
    $altText = trim((string)($row['alt_text'] ?? ''));
    $caption = trim((string)($row['caption'] ?? ''));
    $description = trim((string)($row['description'] ?? ''));
    $credit = trim((string)($row['credit'] ?? ''));
    $licenseLabel = trim((string)($row['license_label'] ?? ''));
    $collectionName = trim((string)($row['collection_name'] ?? ''));
    $mimeType = trim((string)($row['mime_type'] ?? ''));
    $fileSize = (int)($row['file_size'] ?? 0);

    if ($altText !== '') {
        $parts[] = 'Popis: ' . $altText;
    }
    if ($caption !== '') {
        $parts[] = 'Titulek: ' . $caption;
    }
    if ($description !== '') {
        $parts[] = 'Popis: ' . $description;
    }
    if ($collectionName !== '') {
        $parts[] = 'Kolekce: ' . $collectionName;
    }
    if ($credit !== '') {
        $parts[] = 'Kredit: ' . $credit;
    }
    if ($licenseLabel !== '') {
        $parts[] = 'Licence: ' . $licenseLabel;
    }
    if ($mimeType !== '') {
        $parts[] = strtoupper($mimeType);
    }
    if ($fileSize > 0) {
        $parts[] = number_format($fileSize / 1024, 0, ',', ' ') . ' KB';
    }

    return mb_strimwidth(implode(' · ', $parts), 0, $limit, '…', 'UTF-8');
}

/**
 * @param array<string, mixed> $row
 */
function contentReferencePublicPath(array $row): string
{
    return match ((string)($row['type'] ?? '')) {
        'blog' => articlePublicPath($row),
        'page' => pagePublicPath($row),
        'news' => newsPublicPath($row),
        'event' => eventPublicPath($row),
        'faq' => faqPublicPath($row),
        'gallery_album' => galleryAlbumPublicPath($row),
        'gallery_photo' => galleryPhotoPublicPath($row),
        'podcast_show' => podcastShowPublicPath($row),
        'podcast_episode' => podcastEpisodePublicPath($row),
        'download' => downloadPublicPath($row),
        'recipe' => recipePublicPath($row),
        'form' => formPublicPath($row),
        'media_image', 'media_audio', 'media_video', 'media_file' => mediaReferencePublicPath($row),
        'place' => placePublicPath($row),
        'board' => boardPublicPath($row),
        'poll' => pollPublicPath($row),
        default => BASE_URL . '/',
    };
}

/**
 * @param array<string, mixed> $row
 */
function contentReferenceTimestamp(array $row): int
{
    $value = trim((string)($row['created_at'] ?? ''));
    if ($value === '') {
        return 0;
    }

    $timestamp = strtotime($value);
    return $timestamp !== false ? $timestamp : 0;
}

/**
 * @param array<string, mixed> $row
 * @return array{
 *     type: string,
 *     kind_label: string,
 *     title: string,
 *     url: string,
 *     path: string,
 *     excerpt: string,
 *     media_alt: string,
 *     thumbnail_url: string,
 *     insert_actions: list<array<string, mixed>>
 * }
 */
function contentReferenceResult(array $row): array
{
    if (($row['type'] ?? '') === 'gallery_photo') {
        // The detail page, preview and full image can each have different availability.
        $row = hydratePublicGalleryPhotoPresentation($row);
    }
    $title = contentReferenceTitle($row);
    if ($title === '') {
        $title = contentReferenceTypeLabel((string)($row['type'] ?? ''));
    }

    $path = contentReferencePublicPath($row);

    return [
        'type' => (string)($row['type'] ?? ''),
        'kind_label' => contentReferenceTypeLabel((string)($row['type'] ?? '')),
        'title' => $title,
        'url' => $path,
        'path' => $path,
        'excerpt' => contentReferenceExcerpt($row),
        'media_alt' => trim((string)($row['alt_text'] ?? '')),
        'thumbnail_url' => contentReferenceThumbnailUrl($row),
        'insert_actions' => contentReferenceInsertActions($row),
    ];
}

/**
 * @param array<string, mixed> $row
 * @return array<string, mixed>
 */
function contentReferenceSearchResult(array $row): array
{
    // Keep only the compact projection and its sort date, not full source bodies.
    return contentReferenceResult($row) + ['created_at' => (string)($row['created_at'] ?? '')];
}

function contentReferenceShortcodeAttribute(string $name, string $value): string
{
    return $name . '="' . addcslashes(trim($value), "\\\"") . '"';
}

function contentReferenceAudioShortcode(string $url, string $mimeType = ''): string
{
    $attributes = [contentReferenceShortcodeAttribute('src', $url)];
    if ($mimeType !== '') {
        $attributes[] = contentReferenceShortcodeAttribute('mime', $mimeType);
    }

    return '[audio ' . implode(' ', $attributes) . '][/audio]';
}

function contentReferenceVideoShortcode(string $url, string $mimeType = ''): string
{
    $attributes = [contentReferenceShortcodeAttribute('src', $url)];
    if ($mimeType !== '') {
        $attributes[] = contentReferenceShortcodeAttribute('mime', $mimeType);
    }

    return '[video ' . implode(' ', $attributes) . '][/video]';
}

function contentReferenceGalleryShortcode(string $slug): string
{
    return '[gallery]' . $slug . '[/gallery]';
}

function contentReferencePdfShortcode(string $url, string $title = '', string $mimeType = '', int $mediaId = 0): string
{
    $attributes = [contentReferenceShortcodeAttribute('src', $url)];
    if ($mediaId > 0) {
        $attributes[] = contentReferenceShortcodeAttribute('media_id', (string)$mediaId);
    }
    if (trim($title) !== '') {
        $attributes[] = contentReferenceShortcodeAttribute('title', $title);
    }
    if (trim($mimeType) !== '') {
        $attributes[] = contentReferenceShortcodeAttribute('mime', $mimeType);
    }

    return '[pdf ' . implode(' ', $attributes) . '][/pdf]';
}

function contentReferenceSimpleEntityShortcode(string $tag, string $slug): string
{
    return '[' . $tag . ']' . $slug . '[/' . $tag . ']';
}

function contentReferencePodcastEpisodeShortcode(string $showSlug, string $episodeSlug): string
{
    return '[podcast_episode]' . $showSlug . '/' . $episodeSlug . '[/podcast_episode]';
}

/**
 * @param array<string, mixed> $extra
 * @return array<string, mixed>
 */
function contentReferenceBuildAction(
    string $kind,
    string $label,
    string $status,
    bool $block = false,
    string $snippet = '',
    array $extra = []
): array {
    $action = [
        'kind' => $kind,
        'label' => $label,
        'status' => $status,
        'block' => $block,
    ];

    if ($snippet !== '') {
        $action['snippet'] = $snippet;
    }

    return array_merge($action, $extra);
}

/**
 * @param array<string, mixed> $row
 */
function contentReferenceThumbnailUrl(array $row): string
{
    $type = (string)($row['type'] ?? '');

    if ($type === 'gallery_album') {
        return (string)(hydrateGalleryAlbumPresentation($row)['cover_url'] ?? '');
    }
    if ($type === 'gallery_photo') {
        return (string)($row['thumb_url'] ?? '');
    }
    if ($type === 'podcast_show') {
        return podcastCoverUrl($row);
    }
    if ($type === 'download') {
        return downloadStoredFilePath((string)($row['image_file'] ?? ''), true) !== '' ? downloadImageUrl($row) : '';
    }
    if ($type === 'recipe') {
        $media = [
            'id' => $row['media_id'] ?? 0,
            'filename' => $row['media_filename'] ?? '',
            'file_size' => $row['media_file_size'] ?? 0,
            'mime_type' => $row['media_mime_type'] ?? '',
            'visibility' => $row['media_visibility'] ?? '',
        ];
        return mediaIsPublic($media) && mediaAvailableThumbPath($media) !== '' ? mediaThumbUrl($media) : '';
    }
    if ($type === 'place') {
        return placeImageUrl($row);
    }
    if ($type === 'board') {
        return boardImageUrl($row);
    }
    if (str_starts_with($type, 'media_') && mediaReferenceKind($row) === 'media_image') {
        return mediaIsPublic($row) && mediaAvailableThumbPath($row) !== '' ? mediaThumbUrl($row) : '';
    }

    return '';
}

/**
 * @param array<string, mixed> $row
 * @return array<string, mixed>|null
 */
function contentReferenceDownloadMediaAction(array $row): ?array
{
    $externalUrl = normalizeDownloadExternalUrl((string)($row['external_url'] ?? ''));
    if ($externalUrl !== '') {
        $audioMime = contentEmbedMediaMimeType($externalUrl, 'audio');
        if ($audioMime !== '') {
            return contentReferenceBuildAction(
                'audio_shortcode',
                'Vložit audio přehrávač',
                'Do textu byl vložen audio přehrávač.',
                true,
                contentReferenceAudioShortcode($externalUrl, $audioMime)
            );
        }

        $videoMime = contentEmbedMediaMimeType($externalUrl, 'video');
        if ($videoMime !== '') {
            return contentReferenceBuildAction(
                'video_shortcode',
                'Vložit video přehrávač',
                'Do textu byl vložen video přehrávač.',
                true,
                contentReferenceVideoShortcode($externalUrl, $videoMime)
            );
        }
    }

    if (downloadPublicSources($row)['size'] === 0) {
        return null;
    }
    $sourceName = trim((string)($row['original_name'] ?? ''));
    if ($sourceName === '') {
        $sourceName = trim((string)($row['filename'] ?? ''));
    }
    if ($sourceName === '') {
        return null;
    }

    $mediaProbePath = '/downloads/' . rawurlencode($sourceName);
    $audioMime = contentEmbedMediaMimeType($mediaProbePath, 'audio');
    $videoMime = contentEmbedMediaMimeType($mediaProbePath, 'video');
    $downloadUrl = BASE_URL . '/downloads/file.php?id=' . (int)($row['id'] ?? 0);

    if ($audioMime !== '') {
        return contentReferenceBuildAction(
            'audio_shortcode',
            'Vložit audio přehrávač',
            'Do textu byl vložen audio přehrávač.',
            true,
            contentReferenceAudioShortcode($downloadUrl, $audioMime)
        );
    }

    if ($videoMime !== '') {
        return contentReferenceBuildAction(
            'video_shortcode',
            'Vložit video přehrávač',
            'Do textu byl vložen video přehrávač.',
            true,
            contentReferenceVideoShortcode($downloadUrl, $videoMime)
        );
    }

    return null;
}

/**
 * @param array<string, mixed> $row
 * @return array<string, mixed>|null
 */
function contentReferenceDownloadDirectLinkAction(array $row): ?array
{
    $linkUrl = '';
    if (normalizeDownloadExternalUrl((string)($row['external_url'] ?? '')) !== '') {
        $linkUrl = normalizeDownloadExternalUrl((string)($row['external_url'] ?? ''));
    } elseif ((int)($row['id'] ?? 0) > 0 && downloadPublicSources($row)['size'] > 0) {
        $linkUrl = BASE_URL . '/downloads/file.php?id=' . (int)$row['id'];
    }

    if ($linkUrl === '') {
        return null;
    }

    $linkTitle = contentReferenceTitle($row);
    $snippet = '<a href="' . htmlspecialchars($linkUrl, ENT_QUOTES, 'UTF-8') . '">' . htmlspecialchars($linkTitle, ENT_QUOTES, 'UTF-8') . '</a>';

    return contentReferenceBuildAction(
        'snippet',
        'Vložit odkaz ke stažení',
        'Do textu byl vložen odkaz ke stažení.',
        false,
        $snippet
    );
}

/**
 * @param array<string, mixed> $row
 * @return array<string, mixed>|null
 */
function contentReferencePodcastEpisodeMediaAction(array $row): ?array
{
    $audioSrc = podcastEpisodeAudioUrl($row);
    if ($audioSrc === '') {
        return null;
    }

    $mimeType = contentEmbedMediaMimeType($audioSrc, 'audio', podcastEpisodeMediaType($row));
    if ($mimeType === '') {
        return null;
    }

    return contentReferenceBuildAction(
        'audio_shortcode',
        'Vložit audio přehrávač',
        'Do textu byl vložen audio přehrávač.',
        true,
        contentReferenceAudioShortcode($audioSrc, $mimeType)
    );
}

/**
 * @param array<string, mixed> $row
 * @return array<string, mixed>|null
 */
function contentReferenceMediaLibraryAction(array $row): ?array
{
    $type = mediaReferenceKind($row);
    $url = mediaReferencePublicPath($row);
    $mimeType = trim((string)($row['mime_type'] ?? ''));

    if ($url === '') {
        return null;
    }

    if ($type === 'media_image') {
        return contentReferenceBuildAction(
            'image_html',
            'Vložit obrázek',
            'Do textu byl vložen obrázek.',
            true
        );
    }

    if ($type === 'media_audio') {
        $normalizedMimeType = contentEmbedMediaMimeType($url, 'audio', $mimeType);
        if ($normalizedMimeType === '') {
            return null;
        }

        return contentReferenceBuildAction(
            'audio_shortcode',
            'Vložit audio přehrávač',
            'Do textu byl vložen audio přehrávač.',
            true,
            contentReferenceAudioShortcode($url, $normalizedMimeType)
        );
    }

    if ($type === 'media_video') {
        $normalizedMimeType = contentEmbedMediaMimeType($url, 'video', $mimeType);
        if ($normalizedMimeType === '') {
            return null;
        }

        return contentReferenceBuildAction(
            'video_shortcode',
            'Vložit video přehrávač',
            'Do textu byl vložen video přehrávač.',
            true,
            contentReferenceVideoShortcode($url, $normalizedMimeType)
        );
    }

    if ($type === 'media_file') {
        $pdfMimeType = contentEmbedPdfMimeType($url, $mimeType);
        if ($pdfMimeType !== 'application/pdf') {
            return null;
        }

        return contentReferenceBuildAction(
            'pdf_shortcode',
            'Vložit PDF náhled',
            'Do textu byl vložen PDF náhled.',
            true,
            contentReferencePdfShortcode($url, contentReferenceTitle($row), $pdfMimeType, (int)($row['id'] ?? 0))
        );
    }

    return null;
}

/**
 * @param array<string, mixed> $row
 * @return array<string, mixed>|null
 */
function contentReferenceGalleryPhotoImageAction(array $row): ?array
{
    $imageUrl = trim((string)($row['image_url'] ?? ''));
    if ($imageUrl === '') {
        return null;
    }

    return contentReferenceBuildAction(
        'image_html',
        'Vložit fotografii',
        'Do textu byla vložena fotografie.',
        true,
        '',
        ['url' => $imageUrl]
    );
}

/**
 * @param array<string, mixed> $row
 * @return list<array<string, mixed>>
 */
function contentReferenceInsertActions(array $row): array
{
    $actions = [
        contentReferenceBuildAction('link', 'Vložit jako odkaz', 'Do textu byl vložen odkaz.'),
        contentReferenceBuildAction('html_block', 'Vložit jako HTML blok', 'Do textu byl vložen HTML blok.', true),
    ];

    $type = (string)($row['type'] ?? '');
    if ($type === 'form') {
        $slug = formSlug((string)($row['slug'] ?? ''));
        if ($slug !== '') {
            $actions[] = contentReferenceBuildAction(
                'shortcode',
                'Vložit formulář',
                'Do textu byl vložen formulář.',
                true,
                contentReferenceSimpleEntityShortcode('form', $slug)
            );
        }
    } elseif ($type === 'poll') {
        $slug = pollSlug((string)($row['slug'] ?? ''));
        if ($slug !== '') {
            $actions[] = contentReferenceBuildAction(
                'shortcode',
                'Vložit anketu',
                'Do textu byla vložena anketa.',
                true,
                contentReferenceSimpleEntityShortcode('poll', $slug)
            );
        }
    } elseif ($type === 'gallery_album') {
        $slug = galleryAlbumSlug((string)($row['slug'] ?? ''));
        if ($slug !== '') {
            $actions[] = contentReferenceBuildAction(
                'gallery_shortcode',
                'Vložit fotogalerii',
                'Do textu byla vložena fotogalerie.',
                true,
                contentReferenceGalleryShortcode($slug)
            );
        }
    } elseif ($type === 'podcast_episode') {
        $showSlug = podcastShowSlug((string)($row['show_slug'] ?? ''));
        $episodeSlug = podcastEpisodeSlug((string)($row['slug'] ?? ''));
        if ($showSlug !== '' && $episodeSlug !== '') {
            $actions[] = contentReferenceBuildAction(
                'shortcode',
                'Vložit epizodu podcastu',
                'Do textu byla vložena epizoda podcastu.',
                true,
                contentReferencePodcastEpisodeShortcode($showSlug, $episodeSlug)
            );
        }
        $mediaAction = contentReferencePodcastEpisodeMediaAction($row);
        if ($mediaAction !== null) {
            $actions[] = $mediaAction;
        }
    } elseif ($type === 'podcast_show') {
        $slug = podcastShowSlug((string)($row['slug'] ?? ''));
        if ($slug !== '') {
            $actions[] = contentReferenceBuildAction(
                'shortcode',
                'Vložit podcast',
                'Do textu byl vložen podcast.',
                true,
                contentReferenceSimpleEntityShortcode('podcast', $slug)
            );
        }
    } elseif ($type === 'download') {
        $slug = downloadSlug((string)($row['slug'] ?? ''));
        if ($slug !== '') {
            $actions[] = contentReferenceBuildAction(
                'shortcode',
                'Vložit blok ke stažení',
                'Do textu byl vložen blok ke stažení.',
                true,
                contentReferenceSimpleEntityShortcode('download', $slug)
            );
        }
        $mediaAction = contentReferenceDownloadMediaAction($row);
        if ($mediaAction !== null) {
            $actions[] = $mediaAction;
        }
        $downloadLinkAction = contentReferenceDownloadDirectLinkAction($row);
        if ($downloadLinkAction !== null) {
            $actions[] = $downloadLinkAction;
        }
    } elseif ($type === 'place') {
        $slug = placeSlug((string)($row['slug'] ?? ''));
        if ($slug !== '') {
            $actions[] = contentReferenceBuildAction(
                'shortcode',
                'Vložit místo',
                'Do textu bylo vloženo místo.',
                true,
                contentReferenceSimpleEntityShortcode('place', $slug)
            );
        }
    } elseif ($type === 'event') {
        $slug = eventSlug((string)($row['slug'] ?? ''));
        if ($slug !== '') {
            $actions[] = contentReferenceBuildAction(
                'shortcode',
                'Vložit událost',
                'Do textu byla vložena událost.',
                true,
                contentReferenceSimpleEntityShortcode('event', $slug)
            );
        }
    } elseif ($type === 'board') {
        $slug = boardSlug((string)($row['slug'] ?? ''));
        if ($slug !== '') {
            $actions[] = contentReferenceBuildAction(
                'shortcode',
                'Vložit oznámení',
                'Do textu bylo vloženo oznámení.',
                true,
                contentReferenceSimpleEntityShortcode('board', $slug)
            );
        }
    } elseif ($type === 'recipe') {
        $slug = recipeSlug((string)($row['slug'] ?? ''));
        if ($slug !== '') {
            $actions[] = contentReferenceBuildAction(
                'shortcode',
                'Vložit recept',
                'Do textu byl vložen recept.',
                true,
                contentReferenceSimpleEntityShortcode('recipe', $slug)
            );
        }
    } elseif ($type === 'gallery_photo') {
        $galleryPhotoAction = contentReferenceGalleryPhotoImageAction($row);
        if ($galleryPhotoAction !== null) {
            $actions[] = $galleryPhotoAction;
        }
    } elseif (str_starts_with($type, 'media_')) {
        $mediaAction = contentReferenceMediaLibraryAction($row);
        if ($mediaAction !== null) {
            $actions[] = $mediaAction;
        }
    }

    return $actions;
}
$queryInput = $_GET['q'] ?? '';
$typeInput = $_GET['type'] ?? 'all';
$query = is_string($queryInput) ? trim($queryInput) : '';
$requestedType = is_string($typeInput) ? strtolower(trim($typeInput)) : 'all';

if (!in_array($requestedType, contentReferenceAllowedTypes(), true)) {
    $requestedType = 'all';
}

if (mb_strlen($query) < 2) {
    contentReferenceJsonResponse([
        'ok' => true,
        'count' => 0,
        'message' => 'Zadejte alespoň 2 znaky.',
        'results' => [],
    ]);
}

$pdo = db_connect();
$like = '%' . $query . '%';
$results = [];

if (($requestedType === 'all' || $requestedType === 'blog') && isModuleEnabled('blog')) {
    try {
        $stmt = $pdo->prepare(
            "SELECT a.id, a.blog_id, a.title, a.slug, a.perex, a.content, a.created_at, 'blog' AS type, b.slug AS blog_slug
             FROM cms_articles a
             INNER JOIN cms_blogs b ON b.id = a.blog_id
             WHERE a.deleted_at IS NULL AND a.status = 'published'
               AND (a.publish_at IS NULL OR a.publish_at <= NOW())
               AND (a.unpublish_at IS NULL OR a.unpublish_at > NOW())
               AND (a.title LIKE ? OR a.perex LIKE ? OR a.content LIKE ?)
             ORDER BY a.created_at DESC
             LIMIT 10"
        );
        $stmt->execute([$like, $like, $like]);
        foreach ($stmt->fetchAll() as $row) {
            $results[] = contentReferenceSearchResult($row);
        }
    } catch (\PDOException $e) {
        contentReferenceLogSourceError('blog', $e);
    }
}

if ($requestedType === 'all' || $requestedType === 'page') {
    try {
        $pageBlogScopeSql = isModuleEnabled('blog') ? '(p.blog_id IS NULL OR b.id IS NOT NULL)' : 'p.blog_id IS NULL';
        $stmt = $pdo->prepare(
            "SELECT p.id, p.blog_id, p.title, p.slug, p.content, p.created_at, b.slug AS blog_slug, 'page' AS type
             FROM cms_pages p
             LEFT JOIN cms_blogs b ON b.id = p.blog_id
             WHERE p.deleted_at IS NULL AND p.status = 'published' AND p.is_published = 1
               AND (p.publish_at IS NULL OR p.publish_at <= NOW())
               AND (p.unpublish_at IS NULL OR p.unpublish_at > NOW())
               AND {$pageBlogScopeSql}
               AND (p.title LIKE ? OR p.content LIKE ? OR p.slug LIKE ?)
             ORDER BY p.created_at DESC, p.id DESC
             LIMIT 10"
        );
        $stmt->execute([$like, $like, $like]);
        foreach ($stmt->fetchAll() as $row) {
            $results[] = contentReferenceSearchResult($row);
        }
    } catch (\PDOException $e) {
        contentReferenceLogSourceError('page', $e);
    }
}

if (($requestedType === 'all' || $requestedType === 'news') && isModuleEnabled('news')) {
    try {
        $stmt = $pdo->prepare(
            "SELECT id, title, slug, content, created_at, 'news' AS type
              FROM cms_news
              WHERE " . newsPublicVisibilitySql() . "
                AND (title LIKE ? OR content LIKE ? OR slug LIKE ?)
              ORDER BY created_at DESC
              LIMIT 10"
        );
        $stmt->execute([$like, $like, $like]);
        foreach ($stmt->fetchAll() as $row) {
            $results[] = contentReferenceSearchResult($row);
        }
    } catch (\PDOException $e) {
        contentReferenceLogSourceError('news', $e);
    }
}

if (($requestedType === 'all' || $requestedType === 'event') && isModuleEnabled('events')) {
    try {
        $stmt = $pdo->prepare(
            "SELECT id, title, slug, description, event_date AS created_at, 'event' AS type
             FROM cms_events
             WHERE " . eventPublicVisibilitySql() . "
               AND (title LIKE ? OR description LIKE ? OR location LIKE ? OR slug LIKE ?)
             ORDER BY event_date DESC
             LIMIT 10"
        );
        $stmt->execute([$like, $like, $like, $like]);
        foreach ($stmt->fetchAll() as $row) {
            $results[] = contentReferenceSearchResult($row);
        }
    } catch (\PDOException $e) {
        contentReferenceLogSourceError('event', $e);
    }
}

if (($requestedType === 'all' || $requestedType === 'faq') && isModuleEnabled('faq')) {
    try {
        $stmt = $pdo->prepare(
            "SELECT id, question AS title, slug, excerpt, answer, COALESCE(updated_at, created_at) AS created_at, 'faq' AS type
             FROM cms_faqs
             WHERE " . faqPublicVisibilitySql() . "
               AND (question LIKE ? OR excerpt LIKE ? OR answer LIKE ? OR slug LIKE ?)
             ORDER BY COALESCE(updated_at, created_at) DESC
             LIMIT 10"
        );
        $stmt->execute([$like, $like, $like, $like]);
        foreach ($stmt->fetchAll() as $row) {
            $results[] = contentReferenceSearchResult($row);
        }
    } catch (\PDOException $e) {
        contentReferenceLogSourceError('faq', $e);
    }
}

if (($requestedType === 'all' || $requestedType === 'gallery') && isModuleEnabled('gallery')) {
    try {
        $albumStmt = $pdo->prepare(
            "SELECT id, name AS title, slug, description, COALESCE(updated_at, created_at) AS created_at, 'gallery_album' AS type
             FROM cms_gallery_albums
             WHERE " . galleryAlbumPublicVisibilitySql() . "
               AND (name LIKE ? OR description LIKE ? OR slug LIKE ?)
             ORDER BY COALESCE(updated_at, created_at) DESC
             LIMIT 6"
        );
        $albumStmt->execute([$like, $like, $like]);
        foreach ($albumStmt->fetchAll() as $row) {
            $results[] = contentReferenceSearchResult($row);
        }

        $photoStmt = $pdo->prepare(
            "SELECT p.id, p.slug, p.alt_text, p.caption, p.filename, p.created_at, a.name AS album_title,
                    COALESCE(NULLIF(p.title, ''), a.name, CONCAT('Fotografie #', p.id)) AS title,
                    'gallery_photo' AS type
             FROM cms_gallery_photos p
             INNER JOIN cms_gallery_albums a ON a.id = p.album_id
             WHERE " . galleryPhotoPublicVisibilitySql('p', 'a') . "
               AND (p.title LIKE ? OR p.slug LIKE ? OR a.name LIKE ? OR p.caption LIKE ? OR p.alt_text LIKE ?)
             ORDER BY p.created_at DESC
             LIMIT 6"
        );
        $photoStmt->execute([$like, $like, $like, $like, $like]);
        foreach ($photoStmt->fetchAll() as $row) {
            $results[] = contentReferenceSearchResult($row);
        }
    } catch (\PDOException $e) {
        contentReferenceLogSourceError('gallery', $e);
    }
}

if (($requestedType === 'all' || $requestedType === 'podcast') && isModuleEnabled('podcast')) {
    try {
        $showStmt = $pdo->prepare(
            "SELECT id, title, slug, description, cover_image, created_at, 'podcast_show' AS type
             FROM cms_podcast_shows
             WHERE " . podcastShowPublicVisibilitySql() . "
               AND (title LIKE ? OR description LIKE ? OR slug LIKE ?)
             ORDER BY created_at DESC, id DESC
             LIMIT 6"
        );
        $showStmt->execute([$like, $like, $like]);
        foreach ($showStmt->fetchAll() as $row) {
            $results[] = contentReferenceSearchResult($row);
        }

        $episodeStmt = $pdo->prepare(
            "SELECT e.id, e.title, e.slug, e.description, e.audio_file, e.audio_url, e.audio_file_size, e.audio_mime_type, e.created_at,
                    s.slug AS show_slug, s.title AS show_title, s.cover_image AS show_cover_image,
                    s.status AS show_status, s.is_published AS show_is_published,
                    'podcast_episode' AS type
             FROM cms_podcasts e
             INNER JOIN cms_podcast_shows s ON s.id = e.show_id
             WHERE " . podcastEpisodePublicVisibilitySql('e', 's') . "
               AND (e.title LIKE ? OR e.description LIKE ? OR e.slug LIKE ? OR s.title LIKE ?)
             ORDER BY e.created_at DESC
             LIMIT 6"
        );
        $episodeStmt->execute([$like, $like, $like, $like]);
        foreach ($episodeStmt->fetchAll() as $row) {
            $results[] = contentReferenceSearchResult($row);
        }
    } catch (\PDOException $e) {
        contentReferenceLogSourceError('podcast', $e);
    }
}

if (($requestedType === 'all' || $requestedType === 'download') && isModuleEnabled('downloads')) {
    try {
        $stmt = $pdo->prepare(
            "SELECT id, title, slug, excerpt, description, external_url, filename, file_size, original_name, image_file, created_at, 'download' AS type
             FROM cms_downloads
             WHERE deleted_at IS NULL AND status = 'published'
               AND is_published = 1
               AND (title LIKE ? OR excerpt LIKE ? OR description LIKE ? OR slug LIKE ?)
             ORDER BY created_at DESC
             LIMIT 10"
        );
        $stmt->execute([$like, $like, $like, $like]);
        foreach ($stmt->fetchAll() as $row) {
            $results[] = contentReferenceSearchResult($row);
        }
    } catch (\PDOException $e) {
        contentReferenceLogSourceError('download', $e);
    }
}

if (($requestedType === 'all' || $requestedType === 'recipe') && isModuleEnabled('recipes')) {
    try {
        $stmt = $pdo->prepare(
            "SELECT r.id, r.title, r.slug, r.summary, r.created_at,
                    m.id AS media_id, m.filename AS media_filename, m.file_size AS media_file_size,
                    m.mime_type AS media_mime_type, m.visibility AS media_visibility,
                    'recipe' AS type
             FROM cms_recipes r
             INNER JOIN cms_recipe_categories c ON c.id = r.category_id AND c.is_active = 1
             LEFT JOIN cms_media m ON m.id = r.media_id
             WHERE " . recipePublicVisibilitySql('r') . "
               AND (r.title LIKE ? OR r.summary LIKE ? OR r.notes LIKE ? OR r.slug LIKE ?)
             ORDER BY COALESCE(r.publish_at, r.created_at) DESC, r.id DESC
             LIMIT 10"
        );
        $stmt->execute([$like, $like, $like, $like]);
        foreach ($stmt->fetchAll() as $row) {
            $results[] = contentReferenceSearchResult($row);
        }
    } catch (\PDOException $e) {
        contentReferenceLogSourceError('recipes', $e);
    }
}

if (($requestedType === 'all' || $requestedType === 'forms') && isModuleEnabled('forms')) {
    try {
        $stmt = $pdo->prepare(
            "SELECT id, title, slug, description, updated_at AS created_at, 'form' AS type
             FROM cms_forms
             WHERE is_active = 1
               AND (title LIKE ? OR description LIKE ? OR slug LIKE ?)
             ORDER BY updated_at DESC, id DESC
             LIMIT 10"
        );
        $stmt->execute([$like, $like, $like]);
        foreach ($stmt->fetchAll() as $row) {
            $results[] = contentReferenceSearchResult($row);
        }
    } catch (\PDOException $e) {
        contentReferenceLogSourceError('forms', $e);
    }
}

if ($requestedType === 'all' || $requestedType === 'media') {
    try {
        $stmt = $pdo->prepare(
            "SELECT m.id, m.filename, m.original_name, m.alt_text, m.caption, m.description,
                    m.credit, m.license_label, m.license_url, m.visibility, m.mime_type, m.file_size,
                    m.folder, m.created_at, c.name AS collection_name
             FROM cms_media m
             LEFT JOIN cms_media_collections c ON c.id = m.collection_id
             WHERE m.visibility = 'public'
               AND (m.original_name LIKE ? OR m.alt_text LIKE ? OR m.caption LIKE ? OR m.description LIKE ?
                    OR m.credit LIKE ? OR m.license_label LIKE ? OR c.name LIKE ? OR m.mime_type LIKE ?)
             ORDER BY m.created_at DESC, m.id DESC
             LIMIT 10"
        );
        $stmt->execute([$like, $like, $like, $like, $like, $like, $like, $like]);
        foreach ($stmt->fetchAll() as $row) {
            if (mediaAvailableOriginalPath($row) === '') {
                continue;
            }
            $row['title'] = trim((string)($row['original_name'] ?? ''));
            $row['type'] = mediaReferenceKind($row);
            $results[] = contentReferenceSearchResult($row);
        }
    } catch (\PDOException $e) {
        contentReferenceLogSourceError('media', $e);
    }
}

if (($requestedType === 'all' || $requestedType === 'place') && isModuleEnabled('places')) {
    try {
        $stmt = $pdo->prepare(
            "SELECT id, name AS title, slug, excerpt, description, image_file, locality, category, place_kind, created_at, 'place' AS type
             FROM cms_places
             WHERE " . placePublicVisibilitySql() . "
               AND (name LIKE ? OR excerpt LIKE ? OR description LIKE ? OR locality LIKE ? OR slug LIKE ?)
             ORDER BY COALESCE(updated_at, created_at) DESC
             LIMIT 10"
        );
        $stmt->execute([$like, $like, $like, $like, $like]);
        foreach ($stmt->fetchAll() as $row) {
            $results[] = contentReferenceSearchResult($row);
        }
    } catch (\PDOException $e) {
        contentReferenceLogSourceError('place', $e);
    }
}

if (($requestedType === 'all' || $requestedType === 'board') && isModuleEnabled('board')) {
    try {
        $stmt = $pdo->prepare(
            "SELECT id, title, slug, excerpt, description, image_file, posted_date AS created_at, 'board' AS type
             FROM cms_board
             WHERE " . boardPublicVisibilitySql() . "
               AND (title LIKE ? OR excerpt LIKE ? OR description LIKE ? OR slug LIKE ?)
             ORDER BY posted_date DESC, id DESC
             LIMIT 10"
        );
        $stmt->execute([$like, $like, $like, $like]);
        foreach ($stmt->fetchAll() as $row) {
            $results[] = contentReferenceSearchResult($row);
        }
    } catch (\PDOException $e) {
        contentReferenceLogSourceError('board', $e);
    }
}

if (($requestedType === 'all' || $requestedType === 'poll') && isModuleEnabled('polls')) {
    try {
        $stmt = $pdo->prepare(
            "SELECT id, question AS title, slug, description, created_at, 'poll' AS type
             FROM cms_polls
             WHERE " . pollPublicVisibilitySql() . "
               AND (question LIKE ? OR description LIKE ? OR slug LIKE ?)
             ORDER BY created_at DESC
             LIMIT 10"
        );
        $stmt->execute([$like, $like, $like]);
        foreach ($stmt->fetchAll() as $row) {
            $results[] = contentReferenceSearchResult($row);
        }
    } catch (\PDOException $e) {
        contentReferenceLogSourceError('poll', $e);
    }
}

usort(
    $results,
    static fn (array $left, array $right): int => contentReferenceTimestamp($right) <=> contentReferenceTimestamp($left)
);

$results = array_map(static function (array $result): array {
    unset($result['created_at']);
    return $result;
}, array_slice($results, 0, 20));

contentReferenceJsonResponse([
    'ok' => true,
    'count' => count($results),
    'message' => $results === [] ? 'Žádný veřejný obsah neodpovídá hledání.' : '',
    'results' => $results,
]);
