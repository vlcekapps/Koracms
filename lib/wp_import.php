<?php

declare(strict_types=1);

function wpImportBlogSlug(PDO $pdo, string $title): string
{
    $base = rtrim(substr(slugify($title), 0, 100), '-');
    if ($base === '') {
        $base = 'import';
    }
    $used = $pdo->prepare('SELECT id FROM cms_blogs WHERE slug = ?');
    $reserved = reservedBlogSlugs();
    for ($i = 1; $i <= 1000; $i++) {
        $suffix = $i === 1 ? '' : '-' . $i;
        $candidate = rtrim(substr($base, 0, 100 - strlen($suffix)), '-') . $suffix;
        if (in_array($candidate, $reserved, true) || is_dir(dirname(__DIR__) . '/' . $candidate)) {
            continue;
        }
        $used->execute([$candidate]);
        if (!$used->fetchColumn()) {
            return $candidate;
        }
    }

    throw new RuntimeException('Pro nový blog není volný slug.');
}

function wpImportPreviewDirectory(): string
{
    return dirname(__DIR__) . '/uploads/tmp';
}

function wpImportPreviewPath(string $filename): ?string
{
    if (!preg_match('/^kora_wp_import_[a-f0-9]{32}\.xml$/D', $filename)) {
        return null;
    }
    $path = wpImportPreviewDirectory() . DIRECTORY_SEPARATOR . $filename;

    return !is_link($path) && is_file($path) ? $path : null;
}

function wpImportForgetPreview(): void
{
    $filename = $_SESSION['wp_import_preview']['file'] ?? '';
    unset($_SESSION['wp_import_preview']);
    $path = wpImportPreviewPath($filename);
    if ($path !== null) {
        @unlink($path);
    }
}

/** @return array<string, mixed>|null */
function wpImportCreatePreview(string $filename): ?array
{
    $path = wpImportPreviewPath($filename);
    if ($path === null) {
        return null;
    }
    $source = @file_get_contents($path);
    $preview = $source !== false ? wpParseWxr($source) : null;
    $ownerId = (int)currentUserId();
    if ($preview === null || $ownerId <= 0 || $source === false) {
        @unlink($path);
        return null;
    }

    wpImportForgetPreview();
    $_SESSION['wp_import_preview'] = [
        'token' => bin2hex(random_bytes(16)),
        'owner' => $ownerId,
        'expires' => time() + 1800,
        'file' => $filename,
        'digest' => hash('sha256', $source),
    ];

    return $preview;
}

/** @return array<string, mixed>|null */
function wpImportReadPreview(string $token): ?array
{
    $state = $_SESSION['wp_import_preview'] ?? null;
    if (!$state || $state['owner'] !== currentUserId() || !hash_equals($state['token'], $token)) {
        return null;
    }
    if ($state['expires'] > time()) {
        $path = wpImportPreviewPath($state['file']);
        $source = $path !== null ? @file_get_contents($path) : false;
        if ($source !== false && hash_equals($state['digest'], hash('sha256', $source))) {
            return wpParseWxr($source);
        }
    }

    wpImportForgetPreview();
    return null;
}

/**
 * Parsuje WXR soubor a vrátí strukturovaná data.
 *
 * @return array<string, mixed>|null
 */
function wpParseWxr(string $source): ?array
{
    if ($source === '' || str_contains($source, "\0") || stripos($source, '<!DOCTYPE') !== false) {
        return null;
    }
    $xml = @simplexml_load_string($source, SimpleXMLElement::class, LIBXML_NONET);
    if ($xml === false || !isset($xml->channel)) {
        return null;
    }

    $ns = $xml->getNamespaces(true);
    $wpNsUri = $ns['wp'] ?? 'http://wordpress.org/export/1.2/';
    $contentNsUri = $ns['content'] ?? 'http://purl.org/rss/1.0/modules/content/';
    $excerptNsUri = $ns['excerpt'] ?? 'http://wordpress.org/export/1.2/excerpt/';

    $wp = $xml->channel->children($wpNsUri);

    if (trim((string)$wp->wxr_version) === '') {
        return null;
    }

    $categories = [];
    foreach ($wp->category as $c) {
        $slug = (string)($c->category_nicename ?? '');
        $name = (string)($c->cat_name ?? '');
        if ($name !== '' && $name !== 'Nezařazené' && $name !== 'Uncategorized') {
            $categories[$slug] = $name;
        }
    }

    $tags = [];
    foreach ($wp->tag as $t) {
        $slug = (string)($t->tag_slug ?? '');
        $name = (string)($t->tag_name ?? '');
        if ($name !== '') {
            $tags[$slug] = $name;
        }
    }

    $posts = [];
    $pages = [];
    foreach ($xml->channel->item as $item) {
        $itemWp = $item->children($wpNsUri);
        $contentNs = $item->children($contentNsUri);
        $excerptNs = $item->children($excerptNsUri);

        $postType = (string)($itemWp->post_type ?? '');
        $status = (string)($itemWp->status ?? '');
        if (!in_array($status, ['publish', 'draft', 'pending'], true)) {
            continue;
        }

        $title = trim((string)($item->title ?? ''));
        if ($title === '') {
            continue;
        }

        $entry = [
            'wp_id'     => (int)($itemWp->post_id ?? 0),
            'title'     => $title,
            'slug'      => (string)($itemWp->post_name ?? ''),
            'content'   => (string)($contentNs->encoded ?? ''),
            'excerpt'   => trim((string)($excerptNs->encoded ?? '')),
            'date'      => (string)($itemWp->post_date ?? ''),
            'status'    => $status,
            'comment_status' => (string)($itemWp->comment_status ?? 'open'),
            'menu_order' => (int)($itemWp->menu_order ?? 0),
            'categories' => [],
            'tags'       => [],
            'comments'   => [],
        ];

        foreach ($item->category as $cat) {
            $domain = (string)$cat['domain'];
            $nicename = (string)$cat['nicename'];
            if ($domain === 'category' && isset($categories[$nicename])) {
                $entry['categories'][] = $nicename;
            } elseif ($domain === 'post_tag') {
                $entry['tags'][] = $nicename;
            }
        }

        foreach ($itemWp->comment as $cm) {
            $cmType = (string)($cm->comment_type ?? '');
            $cmApproved = (string)($cm->comment_approved ?? '');
            if ($cmType !== '' && $cmType !== 'comment') {
                continue;
            }
            if (!in_array($cmApproved, ['0', '1'], true)) {
                continue;
            }
            $cmContent = trim((string)($cm->comment_content ?? ''));
            if ($cmContent === '') {
                continue;
            }

            $entry['comments'][] = [
                'author'  => trim((string)($cm->comment_author ?? '')),
                'email'   => trim((string)($cm->comment_author_email ?? '')),
                'content' => $cmContent,
                'approved' => $cmApproved === '1' ? 1 : 0,
                'date'    => (string)($cm->comment_date ?? ''),
            ];
        }

        if ($postType === 'post') {
            $posts[] = $entry;
        } elseif ($postType === 'page') {
            $pages[] = $entry;
        }
    }

    return [
        'title'       => (string)($xml->channel->title ?? ''),
        'description' => (string)($xml->channel->description ?? ''),
        'wxr'         => (string)($wp->wxr_version ?? ''),
        'categories'  => $categories,
        'tags'        => $tags,
        'posts'       => $posts,
        'pages'       => $pages,
    ];
}
