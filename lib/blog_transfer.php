<?php

require_once __DIR__ . '/blog_teams.php';

/** Source identifiers must be unambiguous positive MySQL INTs, not coerced values. */
function blogTransferId(mixed $value): int
{
    return is_int($value) || is_string($value)
        ? (int)filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 2147483647]])
        : 0;
}

/**
 * @param array<string,mixed> $data
 * @return array<int,array<string,mixed>>
 */
function blogTransferRows(array $data, string $key): array
{
    $rows = [];
    $seen = [];
    foreach ($data[$key] ?? [] as $row) {
        $id = blogTransferId($row['id'] ?? null);
        if (!$id || isset($seen[$id])) {
            unset($rows[$id]);
            continue;
        }
        $seen[$id] = true;
        if (is_array($row) && empty($row['deleted_at'])) {
            $rows[$id] = $row;
        }
    }
    return $rows;
}

/** @param array<string,mixed> $row */
function blogTransferScheduleValid(array $row): bool
{
    foreach (['publish_at', 'unpublish_at'] as $field) {
        $value = $row[$field] ?? '';
        if ($value === '') {
            continue;
        }
        if (!is_string($value) || !preg_match('/^[1-9][0-9]{3}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}$/D', $value)
            || !checkdate((int)substr($value, 5, 2), (int)substr($value, 8, 2), (int)substr($value, 0, 4))
            || substr($value, 11, 2) > 23 || substr($value, 14, 2) > 59 || substr($value, 17, 2) > 59) {
            return false;
        }
    }
    return empty($row['publish_at']) || empty($row['unpublish_at']) || $row['publish_at'] < $row['unpublish_at'];
}

/**
 * Never infer a different blog from an ID collision. Only a matching blog can
 * receive new rows; relationships are limited to rows inserted by this import.
 * @param array<string,mixed> $data
 * @return list<string>
 */
function importBlogContent(PDO $pdo, array $data): array
{
    if (!$pdo->inTransaction()) {
        throw new LogicException('Blog import requires a transaction.');
    }
    $sections = ['blogs', 'blog_slug_redirects', 'categories', 'tags', 'blog_series', 'articles',
        'article_tags', 'article_related', 'blog_series_items', 'pages', 'nav_links', 'comments'];
    $total = 0;
    if (isset($data['blog_members']) && !is_array($data['blog_members'])) {
        throw new UnexpectedValueException('Invalid blog membership data.');
    }
    foreach ($sections as $section) {
        if (array_key_exists($section, $data) && !is_array($data[$section])) {
            throw new UnexpectedValueException('Invalid blog export section: ' . $section);
        }
        $total += count($data[$section] ?? []);
    }
    if (!$total) {
        return [];
    }

    $now = date('Y-m-d H:i:s');
    $inserted = $detached = $invalidImages = 0;
    $legacyTeams = [];
    foreach ($data['blog_members'] ?? [] as $member) {
        $legacyTeams[blogTransferId($member['blog_id'] ?? null)] = true;
    }
    $lock = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
    $local = $slugs = [];
    foreach ($pdo->query('SELECT id, slug, team_restricted FROM cms_blogs ORDER BY id' . $lock) as $blog) {
        $local[(int)$blog['id']] = $blog;
        $slugs[$blog['slug']] = true;
    }
    foreach ($pdo->query('SELECT old_slug FROM cms_blog_slug_redirects' . $lock) as $alias) {
        $slugs[$alias['old_slug']] = true;
    }
    $blogs = $created = [];
    if (!array_key_exists('blogs', $data) && ($local[1]['slug'] ?? '') === 'blog'
        && (!isset($legacyTeams[1]) || !empty($local[1]['team_restricted']))) {
        $blogs[1] = true;
    }
    $insertBlog = $pdo->prepare(
        'INSERT INTO cms_blogs
         (id, name, slug, description, intro_content, logo_file, logo_alt_text, meta_title, meta_description,
          rss_subtitle, comments_default, feed_item_limit, sort_order, show_in_nav, team_restricted, created_at, updated_at)
         VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)'
    );
    foreach (blogTransferRows($data, 'blogs') as $id => $row) {
        $slug = trim((string)($row['slug'] ?? ''));
        $restricted = importedBlogRestricted($row, $legacyTeams);
        if (isset($local[$id])) {
            if ($slug === $local[$id]['slug'] && (!$restricted || !empty($local[$id]['team_restricted']))) {
                $blogs[$id] = true;
            }
            continue;
        }
        $name = trim((string)($row['name'] ?? ''));
        if ($name === '' || $slug === '' || $slug !== slugify($slug) || strlen($slug) > 100
            || isset($slugs[$slug]) || in_array($slug, reservedBlogSlugs(), true) || is_dir(dirname(__DIR__) . '/' . $slug)) {
            continue;
        }
        $logo = (string)($row['logo_file'] ?? '');
        $safeLogo = presentationStoredImageFilename($logo);
        $invalidImages += (int)($logo !== $safeLogo);
        $insertBlog->execute([
            $id, $name, $slug, $row['description'] ?? '', $row['intro_content'] ?? '', $safeLogo,
            $row['logo_alt_text'] ?? '', $row['meta_title'] ?? '', $row['meta_description'] ?? '',
            $row['rss_subtitle'] ?? '', (int)($row['comments_default'] ?? 1),
            max(1, min(100, (int)($row['feed_item_limit'] ?? 20))), (int)($row['sort_order'] ?? 0),
            (int)($row['show_in_nav'] ?? 1), (int)$restricted, $row['created_at'] ?? $now, $row['updated_at'] ?? $now,
        ]);
        $blogs[$id] = $created[$id] = $slugs[$slug] = true;
        ++$inserted;
    }
    $aliasInsert = $pdo->prepare('INSERT INTO cms_blog_slug_redirects (blog_id, old_slug, created_at) VALUES (?,?,?)');
    foreach ($data['blog_slug_redirects'] ?? [] as $row) {
        $blogId = blogTransferId($row['blog_id'] ?? null);
        $slug = (string)($row['old_slug'] ?? '');
        if (!isset($created[$blogId]) || $slug === '' || $slug !== slugify($slug) || strlen($slug) > 100
            || isset($slugs[$slug]) || in_array($slug, reservedBlogSlugs(), true) || is_dir(dirname(__DIR__) . '/' . $slug)) {
            continue;
        }
        $aliasInsert->execute([$blogId, $slug, $row['created_at'] ?? $now]);
        $slugs[$slug] = true;
        ++$inserted;
    }

    $owners = [];
    $parents = [];
    foreach (['categories', 'tags', 'blog_series'] as $section) {
        $series = $section === 'blog_series';
        $fields = $series ? 'title, description, is_active, sort_order' : 'name, description, meta_title, meta_description';
        $ins = $pdo->prepare("INSERT IGNORE INTO cms_{$section} (id, blog_id, slug, {$fields}, created_at, updated_at)
            VALUES (?,?,?,?,?,?,?,?,?)");
        foreach (blogTransferRows($data, $section) as $id => $row) {
            $blogId = array_key_exists('blog_id', $row) ? blogTransferId($row['blog_id']) : 1;
            $name = trim((string)($row[$series ? 'title' : 'name'] ?? ''));
            if (!isset($blogs[$blogId]) || $name === '') {
                continue;
            }
            $candidate = trim((string)($row['slug'] ?? '')) ?: $name;
            $slug = match ($section) {
                'categories' => uniqueBlogCategorySlug($pdo, $candidate, $blogId, $id),
                'tags' => uniqueBlogTagSlug($pdo, $candidate, $blogId, $id),
                default => uniqueBlogSeriesSlug($pdo, $candidate, $blogId, $id),
            };
            $ins->execute([$id, $blogId, $slug, $name, $row['description'] ?? '',
                $series ? (int)($row['is_active'] ?? 1) : ($row['meta_title'] ?? ''),
                $series ? (int)($row['sort_order'] ?? 0) : ($row['meta_description'] ?? ''),
                $row['created_at'] ?? $now, $row['updated_at'] ?? $now]);
            if ($ins->rowCount() !== 1) {
                continue;
            }
            ++$inserted;
            $owners[$section][$id] = $blogId;
            if ($section === 'categories' && !empty($row['parent_id'])) {
                $parents[$id] = blogTransferId($row['parent_id']);
            }
        }
    }

    // Link parents only after all categories exist, independent of JSON order.
    $parentUpdate = $pdo->prepare('UPDATE cms_categories SET parent_id = ?, updated_at = updated_at WHERE id = ?');
    foreach ($parents as $id => $parent) {
        if (($owners['categories'][$parent] ?? null) !== $owners['categories'][$id]) {
            unset($parents[$id]);
            ++$detached;
        }
    }
    // Visit each edge once. Keep valid descendants, detach only the cycle itself.
    $resolved = [];
    foreach ($parents as $id => $parent) {
        if (isset($resolved[$id])) {
            continue;
        }
        $path = [];
        $cursor = $id;
        while (isset($parents[$cursor]) && !isset($resolved[$cursor]) && !isset($path[$cursor])) {
            $path[$cursor] = count($path);
            $cursor = $parents[$cursor];
        }
        $limit = $path[$cursor] ?? count($path);
        foreach ($path as $child => $position) {
            $resolved[$child] = true;
            if ($position < $limit) {
                $parentUpdate->execute([$parents[$child], $child]);
            } else {
                ++$detached;
            }
        }
    }

    $articles = [];
    $articleInsert = $pdo->prepare(
        'INSERT IGNORE INTO cms_articles
         (id, title, slug, perex, content, category_id, blog_id, comments_enabled, image_file,
          meta_title, meta_description, publish_at, unpublish_at, admin_note, is_featured_in_blog, status, created_at)
         VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)'
    );
    foreach (blogTransferRows($data, 'articles') as $id => $row) {
        $blogId = array_key_exists('blog_id', $row) ? blogTransferId($row['blog_id']) : 1;
        $title = trim((string)($row['title'] ?? ''));
        $status = $row['status'] ?? 'published';
        if (!isset($blogs[$blogId]) || $title === '' || !blogTransferScheduleValid($row)
            || !in_array($status, ['draft', 'pending', 'published'], true)) {
            continue;
        }
        $category = blogTransferId($row['category_id'] ?? null);
        $hasCategory = ($owners['categories'][$category] ?? null) === $blogId;
        $candidate = articleSlug((string)($row['slug'] ?? ''));
        $slug = uniqueArticleSlug($pdo, $candidate !== '' ? $candidate : $title, $id, $blogId);
        $image = (string)($row['image_file'] ?? '');
        $safeImage = presentationStoredImageFilename($image);
        $articleInsert->execute([
            $id, $title, $slug, $row['perex'] ?? '', $row['content'] ?? '', $hasCategory ? $category : null,
            $blogId, (int)($row['comments_enabled'] ?? 1), $safeImage, $row['meta_title'] ?? '', $row['meta_description'] ?? '',
            ($row['publish_at'] ?? null) ?: null, ($row['unpublish_at'] ?? null) ?: null, $row['admin_note'] ?? '',
            (int)($row['is_featured_in_blog'] ?? 0), $status, $row['created_at'] ?? $now,
        ]);
        if ($articleInsert->rowCount() === 1) {
            $articles[$id] = $blogId;
            $detached += (int)(!empty($row['category_id']) && !$hasCategory);
            $invalidImages += (int)($image !== $safeImage);
            ++$inserted;
        }
    }

    $tagInsert = $pdo->prepare('INSERT IGNORE INTO cms_article_tags (article_id, tag_id) VALUES (?,?)');
    foreach ($data['article_tags'] ?? [] as $row) {
        $articleId = blogTransferId($row['article_id'] ?? null);
        $tagId = blogTransferId($row['tag_id'] ?? null);
        if (isset($articles[$articleId]) && ($owners['tags'][$tagId] ?? null) === $articles[$articleId]) {
            $tagInsert->execute([$articleId, $tagId]);
            $inserted += $tagInsert->rowCount();
        }
    }
    $relatedInsert = $pdo->prepare('INSERT IGNORE INTO cms_article_related (article_id, related_article_id, sort_order, created_at) VALUES (?,?,?,?)');
    foreach ($data['article_related'] ?? [] as $row) {
        $articleId = blogTransferId($row['article_id'] ?? null);
        $relatedId = blogTransferId($row['related_article_id'] ?? null);
        if ($articleId !== $relatedId && isset($articles[$articleId]) && ($articles[$relatedId] ?? null) === $articles[$articleId]) {
            $relatedInsert->execute([$articleId, $relatedId, (int)($row['sort_order'] ?? 0), $row['created_at'] ?? $now]);
            $inserted += $relatedInsert->rowCount();
        }
    }
    $itemInsert = $pdo->prepare('INSERT IGNORE INTO cms_blog_series_items (series_id, article_id, sort_order, created_at) VALUES (?,?,?,?)');
    foreach ($data['blog_series_items'] ?? [] as $row) {
        $seriesId = blogTransferId($row['series_id'] ?? null);
        $articleId = blogTransferId($row['article_id'] ?? null);
        if (isset($articles[$articleId]) && ($owners['blog_series'][$seriesId] ?? null) === $articles[$articleId]) {
            $itemInsert->execute([$seriesId, $articleId, (int)($row['sort_order'] ?? 0), $row['created_at'] ?? $now]);
            $inserted += $itemInsert->rowCount();
        }
    }
    $commentInsert = $pdo->prepare('INSERT IGNORE INTO cms_comments
        (id, article_id, author_name, author_email, content, status, is_approved, created_at) VALUES (?,?,?,?,?,?,?,?)');
    foreach (blogTransferRows($data, 'comments') as $id => $row) {
        $articleId = blogTransferId($row['article_id'] ?? null);
        $status = normalizeCommentStatus((string)($row['status'] ?? ((int)($row['is_approved'] ?? 0) === 1 ? 'approved' : 'pending')));
        if (isset($articles[$articleId]) && $status !== 'trash') {
            $commentInsert->execute([$id, $articleId, $row['author_name'], $row['author_email'] ?? '', $row['content'],
                $status, commentStatusApprovalValue($status), $row['created_at'] ?? $now]);
            $inserted += $commentInsert->rowCount();
        }
    }

    $pageInsert = $pdo->prepare('INSERT IGNORE INTO cms_pages
        (id, title, slug, content, blog_id, blog_nav_order, show_in_nav, nav_order, is_published, status,
         publish_at, unpublish_at, admin_note, created_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
    foreach (blogTransferRows($data, 'pages') as $id => $row) {
        $blogId = isset($row['blog_id']) ? blogTransferId($row['blog_id']) : null;
        $title = trim((string)($row['title'] ?? ''));
        $status = $row['status'] ?? 'published';
        if (($blogId !== null && !isset($blogs[$blogId])) || $title === '' || !blogTransferScheduleValid($row)
            || !in_array($status, ['draft', 'pending', 'published'], true)) {
            continue;
        }
        $candidate = trim((string)($row['slug'] ?? ''));
        $slug = uniquePageSlug($pdo, $candidate !== '' ? $candidate : $title, $id, $blogId);
        $pageInsert->execute([$id, $title, $slug, $row['content'] ?? '', $blogId,
            $blogId !== null ? (int)($row['blog_nav_order'] ?? 0) : 0,
            $blogId === null ? (int)($row['show_in_nav'] ?? 0) : 0, (int)($row['nav_order'] ?? 0),
            (int)($row['is_published'] ?? 0), $status, ($row['publish_at'] ?? null) ?: null,
            ($row['unpublish_at'] ?? null) ?: null, $row['admin_note'] ?? '', $row['created_at'] ?? $now]);
        $inserted += $pageInsert->rowCount();
    }

    $linkInsert = $pdo->prepare('INSERT IGNORE INTO cms_nav_links
        (id, blog_id, title, url, alt_text, target_blank, is_active, nav_order, created_at, updated_at) VALUES (?,?,?,?,?,?,?,?,?,?)');
    foreach (blogTransferRows($data, 'nav_links') as $id => $row) {
        $blogId = isset($row['blog_id']) ? blogTransferId($row['blog_id']) : null;
        $title = trim((string)($row['title'] ?? ''));
        $url = navigationLinkUrl((string)($row['url'] ?? ''));
        if (($blogId !== null && !isset($blogs[$blogId])) || $title === '' || $url === '') {
            continue;
        }
        $linkInsert->execute([$id, $blogId, mb_substr($title, 0, 255), $url,
            mb_substr(trim((string)($row['alt_text'] ?? '')), 0, 255), !empty($row['target_blank']) ? 1 : 0,
            !isset($row['is_active']) || (int)$row['is_active'] === 1 ? 1 : 0, (int)($row['nav_order'] ?? 0),
            $row['created_at'] ?? $now, $row['updated_at'] ?? $row['created_at'] ?? $now]);
        $inserted += $linkInsert->rowCount();
    }

    $summary = ['Blogy, stránky, navigace a vazby: přidáno ' . $inserted . ', přeskočeno ' . ($total - $inserted) . '.'];
    if ((int)($data['version'] ?? 0) < 11 && (!empty($data['pages']) || !empty($data['articles']))) {
        $summary[] = 'Starší export nemusí rozlišovat obsah koše ani obsahovat termíny stránek. Zkontrolujte viditelnost přeneseného obsahu.';
    }
    if ($created) {
        $summary[] = 'U nových blogů zkontrolujte tým a zakladatele. Původní čísla účtů se nepřiřazují.';
    }
    if ($detached || $invalidImages) {
        $summary[] = 'Vynechané vazby na kategorie: ' . $detached . '. Neplatné odkazy na obrázky: ' . $invalidImages . '.';
    }
    return $summary;
}
