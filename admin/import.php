<?php
require_once __DIR__ . '/layout.php';
require_once dirname(__DIR__) . '/lib/blog_teams.php';
requireCapability('import_export_manage', 'Přístup odepřen. Pro import a export dat nemáte potřebné oprávnění.');

$errors  = [];
$fieldErrors = [];
$success = false;
$summary = [];
$jsonImportFileRequiredErrorMessage = 'Vyberte JSON export z Kora CMS. Soubor má mít příponu .json a musí pocházet z administrace Export dat.';
$jsonImportFileInvalidErrorMessage = 'Nahrajte neupravený JSON export z Kora CMS v platném UTF-8. Poškozený soubor, jiný formát nebo ručně změněné kódování import odmítne.';
$jsonImportConfirmErrorMessage = 'Před importem potvrďte, že jste zkontroloval(a) zdroj JSON souboru a rozumíte dopadu importu na obsah a nastavení CMS.';

/**
 * @param list<string> $errors
 * @return array<string, mixed>|null
 */
function importDecodeJsonUpload(string $path, array &$errors): ?array
{
    $json = @file_get_contents($path);
    if ($json === false) {
        $errors[] = 'Importní soubor se nepodařilo načíst.';
        return null;
    }

    if (str_starts_with($json, "\xEF\xBB\xBF")) {
        $json = substr($json, 3);
    }

    if (!mb_check_encoding($json, 'UTF-8')) {
        $errors[] = 'Importní JSON není v platném UTF-8. Export z Kora CMS importujte beze změn a při ručním SQL restore používejte utf8mb4.';
        return null;
    }

    try {
        $data = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
    } catch (\JsonException $e) {
        $errors[] = 'Neplatný nebo poškozený exportní soubor.';
        return null;
    }

    return is_array($data) ? $data : null;
}

/**
 * Option IDs are local to the installation. Never append options to a skipped
 * poll or attach a new poll to orphaned votes. The caller owns the transaction.
 * @param array<mixed> $polls
 * @param array<mixed> $rows
 */
function importPollBallots(PDO $pdo, array $polls, array $rows): int
{
    if (!$pdo->inTransaction()) {
        throw new LogicException('Poll import requires a transaction.');
    }
    $positiveId = static fn (mixed $value): int => is_int($value) || is_string($value)
        ? (int)filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 2147483647]])
        : 0;
    $groups = [];
    $invalid = [];
    foreach ($rows as $item) {
        $id = $positiveId($item['poll_id'] ?? null);
        if (!$id) {
            continue;
        }
        $text = is_string($item['option_text'] ?? null) ? trim($item['option_text']) : '';
        $optionId = $positiveId($item['id'] ?? null);
        if ($text === '' || mb_strlen($text) > 500 || !$optionId || isset($groups[$id][$optionId])
            || count($groups[$id] ?? []) >= 10) {
            $invalid[$id] = true;
            continue;
        }
        $groups[$id][$optionId] = ['id' => $optionId, 'sort' => (int)($item['sort_order'] ?? 0), 'text' => $text];
    }

    $occupied = $pdo->prepare(
        'SELECT EXISTS(SELECT 1 FROM cms_polls WHERE id = ?)
             OR EXISTS(SELECT 1 FROM cms_poll_options WHERE poll_id = ?)
             OR EXISTS(SELECT 1 FROM cms_poll_votes WHERE poll_id = ?)
             OR EXISTS(SELECT 1 FROM cms_poll_vote_sessions WHERE poll_id = ?)'
    );
    $ins = $pdo->prepare(
        'INSERT INTO cms_polls
         (id, question, slug, description, vote_mode, max_choices, results_visibility,
          meta_title, meta_description, start_date, end_date, status, created_at, updated_at)
         VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)'
    );
    $insertOption = $pdo->prepare('INSERT INTO cms_poll_options (poll_id, option_text, sort_order) VALUES (?,?,?)');
    $imported = 0;
    foreach ($polls as $row) {
        $id = $positiveId($row['id'] ?? null);
        $options = $groups[$id] ?? [];
        $question = is_string($row['question'] ?? null) ? trim($row['question']) : '';
        if (!$id || isset($invalid[$id]) || !empty($row['deleted_at']) || count($options) < 2
            || $question === '' || mb_strlen($question) > 500) {
            continue;
        }
        $occupied->execute([$id, $id, $id, $id]);
        if ($occupied->fetchColumn()) {
            continue;
        }
        $slug = pollSlug((string)($row['slug'] ?? ''));
        $slug = uniquePollSlug($pdo, $slug !== '' ? $slug : $question);
        $createdAt = !empty($row['created_at']) ? (string)$row['created_at'] : date('Y-m-d H:i:s');
        $updatedAt = !empty($row['updated_at']) ? (string)$row['updated_at'] : $createdAt;
        $voteMode = pollVoteMode((string)($row['vote_mode'] ?? 'single'));
        $maxChoices = !empty($row['max_choices']) ? max(2, min(count($options), (int)$row['max_choices'])) : null;
        if ($voteMode !== 'multiple') {
            $maxChoices = null;
        }
        $resultsVisibility = pollResultsVisibility((string)($row['results_visibility'] ?? 'after_vote'));
        $ins->execute([
            $id,
            $question,
            $slug,
            $row['description'] ?? '',
            $voteMode,
            $maxChoices,
            $resultsVisibility,
            trim((string)($row['meta_title'] ?? '')),
            trim((string)($row['meta_description'] ?? '')),
            !empty($row['start_date']) ? (string)$row['start_date'] : null,
            !empty($row['end_date']) ? (string)$row['end_date'] : null,
            in_array(($row['status'] ?? ''), ['active', 'closed'], true) ? $row['status'] : 'active',
            $createdAt,
            $updatedAt,
        ]);
        usort($options, static fn (array $a, array $b): int => [$a['sort'], $a['id']] <=> [$b['sort'], $b['id']]);
        foreach ($options as $order => $option) {
            $insertOption->execute([$id, $option['text'], $order]);
        }
        ++$imported;
    }
    return $imported;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $jsonImportConfirmed = isset($_POST['confirm_json_import'])
        && (string)$_POST['confirm_json_import'] === '1';

    if (empty($_FILES['import_file']['name'])) {
        $errors[] = $jsonImportFileRequiredErrorMessage;
        $fieldErrors['import_file'] = $jsonImportFileRequiredErrorMessage;
    } elseif (!$jsonImportConfirmed) {
        $errors[] = $jsonImportConfirmErrorMessage;
        $fieldErrors['confirm_json_import'] = $jsonImportConfirmErrorMessage;
    } else {
        $tmp = $_FILES['import_file']['tmp_name'];
        $data = importDecodeJsonUpload($tmp, $errors);

        if ($data === null) {
            // Přesná validační chyba už byla zapsaná do $errors v importDecodeJsonUpload().
            $fieldErrors['import_file'] = $jsonImportFileInvalidErrorMessage;
        } elseif (($data['site'] ?? '') !== 'cms') {
            $errors[] = 'Neplatný nebo poškozený exportní soubor.';
            $fieldErrors['import_file'] = $jsonImportFileInvalidErrorMessage;
        } else {
            $pdo = db_connect();
            $pdo->beginTransaction();
            try {
                // Nastavení (přepíše jen existující klíče, heslo neimportujeme)
                if (!empty($data['settings']) && is_array($data['settings'])) {
                    $s = $pdo->prepare(
                        "INSERT INTO cms_settings (`key`, value) VALUES (?, ?)
                         ON DUPLICATE KEY UPDATE value = VALUES(value)"
                    );
                    $skip = ['admin_password','shop_ready','module_shop'];
                    foreach ($data['settings'] as $row) {
                        if (in_array($row['key'], $skip, true)) {
                            continue;
                        }
                        $s->execute([$row['key'], $row['value']]);
                    }
                    $summary[] = 'Nastavení importována.';
                }

                // Kategorie (přidá jen chybějící podle jména)
                if (shopImportCatalog($pdo, $data)) {
                    $summary[] = 'Katalog obchodu importován bez souborů, objednávek a API klíčů; produkty, daňová pravidla a prodej jsou vypnuté do kontroly.';
                }

                // Kategorie (přidá jen chybějící podle jména)
                if (!empty($data['categories']) && is_array($data['categories'])) {
                    $ins = $pdo->prepare(
                        "INSERT IGNORE INTO cms_categories
                         (id, name, slug, blog_id, parent_id, description, meta_title, meta_description, created_at, updated_at)
                         VALUES (?,?,?,?,?,?,?,?,?,?)"
                    );
                    foreach ($data['categories'] as $row) {
                        $rowBlogId = max(1, (int)($row['blog_id'] ?? 1));
                        $rowName = trim((string)($row['name'] ?? ''));
                        if ($rowName === '') {
                            continue;
                        }
                        $rowId = (int)($row['id'] ?? 0);
                        $rowSlug = blogCategorySlug((string)($row['slug'] ?? ''));
                        if ($rowSlug === '') {
                            $rowSlug = blogCategorySlug($rowName);
                        }
                        $rowSlug = uniqueBlogCategorySlug($pdo, $rowSlug, $rowBlogId, $rowId > 0 ? $rowId : null);
                        $ins->execute([
                            $rowId,
                            $rowName,
                            $rowSlug,
                            $rowBlogId,
                            !empty($row['parent_id']) ? (int)$row['parent_id'] : null,
                            (string)($row['description'] ?? ''),
                            (string)($row['meta_title'] ?? ''),
                            (string)($row['meta_description'] ?? ''),
                            (string)($row['created_at'] ?? date('Y-m-d H:i:s')),
                            (string)($row['updated_at'] ?? date('Y-m-d H:i:s')),
                        ]);
                    }
                    $summary[] = 'Kategorie importovány.';
                }

                // Tagy
                if (!empty($data['tags']) && is_array($data['tags'])) {
                    $ins = $pdo->prepare(
                        "INSERT IGNORE INTO cms_tags
                         (id, name, slug, blog_id, description, meta_title, meta_description, created_at, updated_at)
                         VALUES (?,?,?,?,?,?,?,?,?)"
                    );
                    foreach ($data['tags'] as $row) {
                        $rowBlogId = max(1, (int)($row['blog_id'] ?? 1));
                        $rowName = trim((string)($row['name'] ?? ''));
                        if ($rowName === '') {
                            continue;
                        }
                        $rowId = (int)($row['id'] ?? 0);
                        $rowSlug = blogTagSlug((string)($row['slug'] ?? ''));
                        if ($rowSlug === '') {
                            $rowSlug = blogTagSlug($rowName);
                        }
                        $rowSlug = uniqueBlogTagSlug($pdo, $rowSlug, $rowBlogId, $rowId > 0 ? $rowId : null);
                        $ins->execute([
                            $rowId,
                            $rowName,
                            $rowSlug,
                            $rowBlogId,
                            (string)($row['description'] ?? ''),
                            (string)($row['meta_title'] ?? ''),
                            (string)($row['meta_description'] ?? ''),
                            (string)($row['created_at'] ?? date('Y-m-d H:i:s')),
                            (string)($row['updated_at'] ?? date('Y-m-d H:i:s')),
                        ]);
                    }
                    $summary[] = 'Tagy importovány.';
                }

                // Blogy
                if (!empty($data['blogs']) && is_array($data['blogs'])) {
                    $legacyTeams = [];
                    foreach (is_array($data['blog_members'] ?? null) ? $data['blog_members'] : [] as $membership) {
                        $legacyBlogId = (int)($membership['blog_id'] ?? 0);
                        if ($legacyBlogId > 0) {
                            $legacyTeams[$legacyBlogId] = true;
                        }
                    }
                    $ins = $pdo->prepare(
                        "INSERT IGNORE INTO cms_blogs
                         (id, name, slug, description, intro_content, logo_file, logo_alt_text, meta_title, meta_description,
                          rss_subtitle, comments_default, feed_item_limit, sort_order, show_in_nav, team_restricted, created_at, updated_at)
                         VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)"
                    );
                    foreach ($data['blogs'] as $row) {
                        $ins->execute([
                            (int)$row['id'], $row['name'], $row['slug'],
                            $row['description'] ?? '',
                            $row['intro_content'] ?? '',
                            $row['logo_file'] ?? '',
                            $row['logo_alt_text'] ?? '',
                            $row['meta_title'] ?? '',
                            $row['meta_description'] ?? '',
                            $row['rss_subtitle'] ?? '',
                            (int)($row['comments_default'] ?? 1),
                            max(1, min(100, (int)($row['feed_item_limit'] ?? 20))),
                            (int)($row['sort_order'] ?? 0),
                            (int)($row['show_in_nav'] ?? 1),
                            (int)importedBlogRestricted($row, $legacyTeams),
                            $row['created_at'] ?? date('Y-m-d H:i:s'),
                            $row['updated_at'] ?? ($row['created_at'] ?? date('Y-m-d H:i:s')),
                        ]);
                    }
                    $summary[] = 'Blogy importovány. U nových blogů zkontrolujte tým a zakladatele. Původní čísla účtů se nepřiřazují.';
                }

                if (!empty($data['blog_slug_redirects']) && is_array($data['blog_slug_redirects'])) {
                    $ins = $pdo->prepare(
                        "INSERT IGNORE INTO cms_blog_slug_redirects (blog_id, old_slug, created_at)
                         VALUES (?,?,?)"
                    );
                    foreach ($data['blog_slug_redirects'] as $row) {
                        $oldSlug = slugify((string)($row['old_slug'] ?? ''));
                        if ($oldSlug === '') {
                            continue;
                        }
                        $ins->execute([
                            max(1, (int)($row['blog_id'] ?? 1)),
                            $oldSlug,
                            $row['created_at'] ?? date('Y-m-d H:i:s'),
                        ]);
                    }
                    $summary[] = 'Redirecty starých slugů blogů importovány.';
                }

                // Články
                if (!empty($data['articles']) && is_array($data['articles'])) {
                    $ins = $pdo->prepare(
                        "INSERT IGNORE INTO cms_articles
                         (id, title, slug, perex, content, category_id, blog_id, comments_enabled, image_file,
                          meta_title, meta_description, publish_at, unpublish_at, admin_note, is_featured_in_blog, status, created_at)
                         VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)"
                    );
                    foreach ($data['articles'] as $row) {
                        $importBlogId = (int)($row['blog_id'] ?? 1);
                        $importSlug = articleSlug((string)($row['slug'] ?? ''));
                        if ($importSlug === '') {
                            $importSlug = uniqueArticleSlug($pdo, (string)($row['title'] ?? 'clanek'), null, $importBlogId);
                        } else {
                            $importSlug = uniqueArticleSlug($pdo, $importSlug, (int)$row['id'], $importBlogId);
                        }
                        $ins->execute([
                            (int)$row['id'], $row['title'], $importSlug, $row['perex'] ?? '',
                            $row['content'] ?? '', ($row['category_id'] ?? null) ?: null,
                            $importBlogId,
                            (int)($row['comments_enabled'] ?? 1),
                            $row['image_file'] ?? '',
                            $row['meta_title'] ?? '', $row['meta_description'] ?? '',
                            ($row['publish_at'] ?? null) ?: null,
                            ($row['unpublish_at'] ?? null) ?: null,
                            $row['admin_note'] ?? '',
                            (int)($row['is_featured_in_blog'] ?? 0),
                            $row['status'] ?? 'published', $row['created_at'],
                        ]);
                    }
                    $summary[] = 'Články importovány.';
                }

                if (!empty($data['article_tags']) && is_array($data['article_tags'])) {
                    $ins = $pdo->prepare("INSERT IGNORE INTO cms_article_tags (article_id, tag_id) VALUES (?, ?)");
                    foreach ($data['article_tags'] as $row) {
                        $articleId = (int)($row['article_id'] ?? 0);
                        $tagId = (int)($row['tag_id'] ?? 0);
                        if ($articleId <= 0 || $tagId <= 0) {
                            continue;
                        }
                        $ins->execute([$articleId, $tagId]);
                    }
                    $summary[] = 'Vazby článků na štítky importovány.';
                }

                if (!empty($data['article_related']) && is_array($data['article_related'])) {
                    $ins = $pdo->prepare(
                        "INSERT IGNORE INTO cms_article_related (article_id, related_article_id, sort_order, created_at)
                         VALUES (?, ?, ?, ?)"
                    );
                    foreach ($data['article_related'] as $row) {
                        $articleId = (int)($row['article_id'] ?? 0);
                        $relatedArticleId = (int)($row['related_article_id'] ?? 0);
                        if ($articleId <= 0 || $relatedArticleId <= 0 || $articleId === $relatedArticleId) {
                            continue;
                        }
                        $ins->execute([
                            $articleId,
                            $relatedArticleId,
                            (int)($row['sort_order'] ?? 0),
                            $row['created_at'] ?? date('Y-m-d H:i:s'),
                        ]);
                    }
                    $summary[] = 'Ručně související články importovány.';
                }

                if (!empty($data['blog_series']) && is_array($data['blog_series'])) {
                    $ins = $pdo->prepare(
                        "INSERT IGNORE INTO cms_blog_series
                         (id, blog_id, title, slug, description, is_active, sort_order, created_at, updated_at)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)"
                    );
                    foreach ($data['blog_series'] as $row) {
                        $title = trim((string)($row['title'] ?? ''));
                        if ($title === '') {
                            continue;
                        }
                        $importBlogId = max(1, (int)($row['blog_id'] ?? 1));
                        if (!getBlogById($importBlogId)) {
                            continue;
                        }
                        $slug = blogSeriesSlug((string)($row['slug'] ?? $title));
                        if ($slug === '') {
                            $slug = blogSeriesSlug($title);
                        }
                        $slug = uniqueBlogSeriesSlug($pdo, $slug, $importBlogId, (int)($row['id'] ?? 0));
                        $ins->execute([
                            (int)$row['id'],
                            $importBlogId,
                            $title,
                            $slug,
                            (string)($row['description'] ?? ''),
                            (int)($row['is_active'] ?? 1),
                            (int)($row['sort_order'] ?? 0),
                            $row['created_at'] ?? date('Y-m-d H:i:s'),
                            $row['updated_at'] ?? ($row['created_at'] ?? date('Y-m-d H:i:s')),
                        ]);
                    }
                    $summary[] = 'Série článků importovány.';
                }

                if (!empty($data['blog_series_items']) && is_array($data['blog_series_items'])) {
                    $ins = $pdo->prepare(
                        "INSERT IGNORE INTO cms_blog_series_items (series_id, article_id, sort_order, created_at)
                         VALUES (?, ?, ?, ?)"
                    );
                    foreach ($data['blog_series_items'] as $row) {
                        $seriesId = (int)($row['series_id'] ?? 0);
                        $articleId = (int)($row['article_id'] ?? 0);
                        if ($seriesId <= 0 || $articleId <= 0) {
                            continue;
                        }
                        $ins->execute([
                            $seriesId,
                            $articleId,
                            (int)($row['sort_order'] ?? 0),
                            $row['created_at'] ?? date('Y-m-d H:i:s'),
                        ]);
                    }
                    $summary[] = 'Vazby článků do sérií importovány.';
                }

                // Statické stránky
                if (!empty($data['pages']) && is_array($data['pages'])) {
                    $ins = $pdo->prepare(
                        "INSERT IGNORE INTO cms_pages
                         (id, title, slug, content, blog_id, blog_nav_order, show_in_nav, nav_order, is_published, status)
                         VALUES (?,?,?,?,?,?,?,?,?,?)"
                    );
                    foreach ($data['pages'] as $row) {
                        $importTitle = trim((string)($row['title'] ?? ''));
                        if ($importTitle === '') {
                            continue;
                        }
                        $importBlogId = !empty($row['blog_id']) ? (int)$row['blog_id'] : null;
                        if ($importBlogId !== null && !getBlogById($importBlogId)) {
                            $importBlogId = null;
                        }
                        $importSlug = trim((string)($row['slug'] ?? ''));
                        if ($importSlug === '') {
                            $importSlug = uniquePageSlug($pdo, $importTitle, null, $importBlogId);
                        } else {
                            $importSlug = uniquePageSlug($pdo, $importSlug, (int)$row['id'], $importBlogId);
                        }
                        $ins->execute([
                            (int)$row['id'], $importTitle, $importSlug,
                            $row['content'] ?? '', $importBlogId,
                            $importBlogId !== null ? (int)($row['blog_nav_order'] ?? 0) : 0,
                            $importBlogId === null ? (int)$row['show_in_nav'] : 0,
                            (int)$row['nav_order'], (int)$row['is_published'],
                            $row['status'] ?? 'published',
                        ]);
                    }
                    $summary[] = 'Stránky importovány.';
                }

                // Externí odkazy navigace
                if (!empty($data['nav_links']) && is_array($data['nav_links'])) {
                    $ins = $pdo->prepare(
                        "INSERT IGNORE INTO cms_nav_links
                         (id, blog_id, title, url, alt_text, target_blank, is_active, nav_order, created_at, updated_at)
                         VALUES (?,?,?,?,?,?,?,?,?,?)"
                    );
                    foreach ($data['nav_links'] as $row) {
                        $importTitle = trim((string)($row['title'] ?? ''));
                        $importUrl = navigationLinkUrl((string)($row['url'] ?? ''));
                        if ($importTitle === '' || $importUrl === '') {
                            continue;
                        }
                        $importBlogId = !empty($row['blog_id']) ? (int)$row['blog_id'] : null;
                        if ($importBlogId !== null && !getBlogById($importBlogId)) {
                            $importBlogId = null;
                        }
                        $createdAt = (string)($row['created_at'] ?? date('Y-m-d H:i:s'));
                        $updatedAt = (string)($row['updated_at'] ?? $createdAt);
                        $ins->execute([
                            (int)($row['id'] ?? 0),
                            $importBlogId,
                            mb_substr($importTitle, 0, 255),
                            $importUrl,
                            mb_substr(trim((string)($row['alt_text'] ?? '')), 0, 255),
                            !empty($row['target_blank']) ? 1 : 0,
                            !isset($row['is_active']) || (int)$row['is_active'] === 1 ? 1 : 0,
                            (int)($row['nav_order'] ?? 0),
                            $createdAt,
                            $updatedAt,
                        ]);
                    }
                    $summary[] = 'Externí odkazy navigace importovány.';
                }

                // Novinky
                if (!empty($data['news']) && is_array($data['news'])) {
                    $ins = $pdo->prepare(
                        "INSERT IGNORE INTO cms_news (
                            id, title, slug, content, author_id, status, created_at, updated_at,
                            unpublish_at, admin_note, meta_title, meta_description, deleted_at
                         ) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)"
                    );
                    foreach ($data['news'] as $row) {
                        $importTitle = newsTitleCandidate((string)($row['title'] ?? ''), (string)($row['content'] ?? ''));
                        $importSlug = newsSlug((string)($row['slug'] ?? ''));
                        if ($importSlug === '') {
                            $importSlug = uniqueNewsSlug($pdo, $importTitle);
                        } else {
                            $importSlug = uniqueNewsSlug($pdo, $importSlug, (int)$row['id']);
                        }
                        $ins->execute([
                            (int)$row['id'],
                            $importTitle,
                            $importSlug,
                            $row['content'] ?? '',
                            !empty($row['author_id']) ? (int)$row['author_id'] : null,
                            $row['status'] ?? 'published',
                            $row['created_at'],
                            $row['updated_at'] ?? $row['created_at'],
                            !empty($row['unpublish_at']) ? $row['unpublish_at'] : null,
                            (string)($row['admin_note'] ?? ''),
                            mb_substr(trim((string)($row['meta_title'] ?? '')), 0, 160),
                            trim((string)($row['meta_description'] ?? '')),
                            !empty($row['deleted_at']) ? $row['deleted_at'] : null,
                        ]);
                    }
                    $summary[] = 'Novinky importovány.';
                }

                if (!empty($data['chat_topics']) && is_array($data['chat_topics'])) {
                    $ins = $pdo->prepare(
                        "INSERT IGNORE INTO cms_chat_topics
                         (id, name, slug, description, is_active, sort_order, created_at, updated_at)
                         VALUES (?,?,?,?,?,?,?,?)"
                    );
                    foreach ($data['chat_topics'] as $row) {
                        $topicName = trim((string)($row['name'] ?? ''));
                        if ($topicName === '') {
                            continue;
                        }
                        $topicId = (int)($row['id'] ?? 0);
                        $topicSlug = chatTopicSlug((string)($row['slug'] ?? ''));
                        $topicSlug = uniqueChatTopicSlug(
                            $pdo,
                            $topicSlug !== '' ? $topicSlug : $topicName,
                            $topicId > 0 ? $topicId : null
                        );
                        $ins->execute([
                            $topicId,
                            $topicName,
                            $topicSlug,
                            (string)($row['description'] ?? ''),
                            !empty($row['is_active']) ? 1 : 0,
                            max(0, (int)($row['sort_order'] ?? 0)),
                            $row['created_at'] ?? date('Y-m-d H:i:s'),
                            $row['updated_at'] ?? ($row['created_at'] ?? date('Y-m-d H:i:s')),
                        ]);
                    }
                    $summary[] = 'Témata chatu importována.';
                }

                // INSERT IGNORE may skip a parent already owned by this installation.
                $importedChats = [];
                if (!empty($data['chat']) && is_array($data['chat'])) {
                    $ins = $pdo->prepare(
                        "INSERT IGNORE INTO cms_chat
                         (id, topic_id, topic_label, conversation_type, reference_code,
                          name, email, web, message, status, public_visibility,
                          is_pinned, pinned_until, pinned_at, pinned_by_user_id,
                          approved_at, approved_by_user_id, internal_note, replied_at, replied_by_user_id,
                          replied_subject, replied_to_email, replied_body, created_at, updated_at)
                         VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)"
                    );
                    foreach ($data['chat'] as $row) {
                        $chatId = (int)($row['id'] ?? 0);
                        if ($chatId <= 0 || isset($importedChats[$chatId])) {
                            continue;
                        }
                        $type = chatImportedType($row);
                        $visibility = $type === 'public' ? normalizeChatPublicVisibility((string)($row['public_visibility'] ?? 'pending')) : 'hidden';
                        $approved = $visibility === 'approved';
                        $pinned = $approved && !empty($row['is_pinned']);
                        $ins->execute([
                            $chatId,
                            !empty($row['topic_id']) ? (int)$row['topic_id'] : null,
                            trim((string)($row['topic_label'] ?? '')),
                            $type,
                            trim((string)($row['reference_code'] ?? '')),
                            trim((string)($row['name'] ?? '')),
                            trim((string)($row['email'] ?? '')),
                            trim((string)($row['web'] ?? '')),
                            (string)($row['message'] ?? ''),
                            normalizeMessageStatus((string)($row['status'] ?? 'new')),
                            $visibility,
                            (int)$pinned,
                            $pinned && !empty($row['pinned_until']) ? $row['pinned_until'] : null,
                            $pinned && !empty($row['pinned_at']) ? $row['pinned_at'] : null,
                            $pinned && !empty($row['pinned_by_user_id']) ? (int)$row['pinned_by_user_id'] : null,
                            $approved && !empty($row['approved_at']) ? $row['approved_at'] : null,
                            $approved && !empty($row['approved_by_user_id']) ? (int)$row['approved_by_user_id'] : null,
                            (string)($row['internal_note'] ?? ''),
                            !empty($row['replied_at']) ? $row['replied_at'] : null,
                            !empty($row['replied_by_user_id']) ? (int)$row['replied_by_user_id'] : null,
                            (string)($row['replied_subject'] ?? ''),
                            trim((string)($row['replied_to_email'] ?? '')),
                            (string)($row['replied_body'] ?? ''),
                            $row['created_at'] ?? date('Y-m-d H:i:s'),
                            $row['updated_at'] ?? ($row['created_at'] ?? date('Y-m-d H:i:s')),
                        ]);
                        if ($ins->rowCount() === 1) {
                            $importedChats[$chatId] = $type;
                        }
                    }
                    $summary[] = 'Chat zprávy importovány: ' . count($importedChats) . '. Přeskočeno: ' . (count($data['chat']) - count($importedChats)) . '.';
                }

                if (!empty($data['chat_replies']) && is_array($data['chat_replies'])) {
                    $ins = $pdo->prepare(
                        "INSERT IGNORE INTO cms_chat_replies
                         (id, chat_id, name, email, message, status, approved_at, approved_by_user_id, created_at, updated_at)
                         VALUES (?,?,?,?,?,?,?,?,?,?)"
                    );
                    foreach ($data['chat_replies'] as $row) {
                        $chatId = (int)($row['chat_id'] ?? 0);
                        if (($importedChats[$chatId] ?? null) !== 'public') {
                            continue;
                        }
                        $ins->execute([
                            (int)($row['id'] ?? 0),
                            $chatId,
                            trim((string)($row['name'] ?? '')),
                            trim((string)($row['email'] ?? '')),
                            (string)($row['message'] ?? ''),
                            normalizeChatReplyStatus((string)($row['status'] ?? 'pending')),
                            !empty($row['approved_at']) ? $row['approved_at'] : null,
                            !empty($row['approved_by_user_id']) ? (int)$row['approved_by_user_id'] : null,
                            $row['created_at'] ?? date('Y-m-d H:i:s'),
                            $row['updated_at'] ?? ($row['created_at'] ?? date('Y-m-d H:i:s')),
                        ]);
                    }
                    $summary[] = 'Odpovědi chatu importovány.';
                }

                if (!empty($data['chat_history']) && is_array($data['chat_history'])) {
                    $ins = $pdo->prepare(
                        "INSERT IGNORE INTO cms_chat_history (id, chat_id, actor_user_id, event_type, message, created_at)
                         VALUES (?,?,?,?,?,?)"
                    );
                    foreach ($data['chat_history'] as $row) {
                        $chatId = (int)($row['chat_id'] ?? 0);
                        if (!isset($importedChats[$chatId])) {
                            continue;
                        }
                        $ins->execute([
                            (int)($row['id'] ?? 0),
                            $chatId,
                            !empty($row['actor_user_id']) ? (int)$row['actor_user_id'] : null,
                            trim((string)($row['event_type'] ?? 'workflow')),
                            (string)($row['message'] ?? ''),
                            $row['created_at'] ?? date('Y-m-d H:i:s'),
                        ]);
                    }
                    $summary[] = 'Historie chat zpráv importována.';
                }

                if (!empty($data['contact_topics']) && is_array($data['contact_topics'])) {
                    $ins = $pdo->prepare(
                        "INSERT IGNORE INTO cms_contact_topics
                         (id, name, slug, description, recipient_email, is_active, sort_order, created_at, updated_at)
                         VALUES (?,?,?,?,?,?,?,?,?)"
                    );
                    foreach ($data['contact_topics'] as $row) {
                        $topicName = trim((string)($row['name'] ?? ''));
                        if ($topicName === '') {
                            continue;
                        }
                        $topicId = (int)($row['id'] ?? 0);
                        $topicSlug = contactTopicSlug((string)($row['slug'] ?? ''));
                        $topicSlug = uniqueContactTopicSlug(
                            $pdo,
                            $topicSlug !== '' ? $topicSlug : $topicName,
                            $topicId > 0 ? $topicId : null
                        );
                        $topicEmail = trim((string)($row['recipient_email'] ?? ''));
                        if ($topicEmail !== '' && !filter_var($topicEmail, FILTER_VALIDATE_EMAIL)) {
                            $topicEmail = '';
                        }
                        $ins->execute([
                            $topicId,
                            $topicName,
                            $topicSlug,
                            (string)($row['description'] ?? ''),
                            $topicEmail,
                            (int)($row['is_active'] ?? 1),
                            (int)($row['sort_order'] ?? 0),
                            $row['created_at'] ?? date('Y-m-d H:i:s'),
                            $row['updated_at'] ?? ($row['created_at'] ?? date('Y-m-d H:i:s')),
                        ]);
                    }
                    $summary[] = 'Témata kontaktu importována.';
                }

                // Typy akcí
                if (!empty($data['event_types']) && is_array($data['event_types'])) {
                    $ins = $pdo->prepare(
                        "INSERT IGNORE INTO cms_event_types
                         (id, legacy_key, title, slug, description, meta_title, meta_description,
                          is_active, sort_order, created_at, updated_at)
                         VALUES (?,?,?,?,?,?,?,?,?,?,?)"
                    );
                    foreach ($data['event_types'] as $row) {
                        $typeTitle = trim((string)($row['title'] ?? ''));
                        if ($typeTitle === '') {
                            continue;
                        }
                        $typeSlug = uniqueEventTypeSlug(
                            $pdo,
                            trim((string)($row['slug'] ?? '')) !== '' ? (string)$row['slug'] : $typeTitle,
                            (int)($row['id'] ?? 0)
                        );
                        $legacyKey = trim((string)($row['legacy_key'] ?? ''));
                        $ins->execute([
                            (int)$row['id'],
                            $legacyKey !== '' ? $legacyKey : null,
                            $typeTitle,
                            $typeSlug,
                            (string)($row['description'] ?? ''),
                            trim((string)($row['meta_title'] ?? '')),
                            trim((string)($row['meta_description'] ?? '')),
                            (int)($row['is_active'] ?? 1),
                            (int)($row['sort_order'] ?? 0),
                            $row['created_at'] ?? date('Y-m-d H:i:s'),
                            $row['updated_at'] ?? ($row['created_at'] ?? date('Y-m-d H:i:s')),
                        ]);
                    }
                    $summary[] = 'Typy akcí importovány.';
                } else {
                    seedDefaultEventTypes($pdo);
                }

                // Události
                if (!empty($data['events']) && is_array($data['events'])) {
                    $ins = $pdo->prepare(
                        "INSERT IGNORE INTO cms_events
                         (id, title, slug, event_kind, event_type_id, place_id, recurrence_group_id,
                          excerpt, description, program_note, location,
                          organizer_name, organizer_email, registration_url, price_note, accessibility_note,
                          image_file, event_date, event_end, is_published, status, publish_at, unpublish_at, admin_note,
                          created_at, updated_at)
                         VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)"
                    );
                    $eventTypeByLegacy = [];
                    foreach (loadEventTypes($pdo, false) as $eventType) {
                        $legacyKey = trim((string)($eventType['legacy_key'] ?? ''));
                        if ($legacyKey !== '') {
                            $eventTypeByLegacy[$legacyKey] = (int)$eventType['id'];
                        }
                    }
                    foreach ($data['events'] as $row) {
                        $importTitle = trim((string)($row['title'] ?? ''));
                        if ($importTitle === '') {
                            $importTitle = 'Událost';
                        }
                        $importSlug = eventSlug((string)($row['slug'] ?? ''));
                        if ($importSlug === '') {
                            $importSlug = uniqueEventSlug($pdo, $importTitle);
                        } else {
                            $importSlug = uniqueEventSlug($pdo, $importSlug, (int)$row['id']);
                        }
                        $legacyEventKind = normalizeEventKind((string)($row['event_kind'] ?? 'general'));
                        $importEventTypeId = !empty($row['event_type_id'])
                            ? (int)$row['event_type_id']
                            : ($eventTypeByLegacy[$legacyEventKind] ?? null);
                        $ins->execute([
                            (int)$row['id'],
                            $importTitle,
                            $importSlug,
                            $legacyEventKind,
                            $importEventTypeId,
                            !empty($row['place_id']) ? (int)$row['place_id'] : null,
                            substr(trim((string)($row['recurrence_group_id'] ?? '')), 0, 64),
                            $row['excerpt'] ?? '',
                            $row['description'] ?? '',
                            $row['program_note'] ?? '',
                            $row['location'] ?? '',
                            trim((string)($row['organizer_name'] ?? '')),
                            trim((string)($row['organizer_email'] ?? '')),
                            normalizeDownloadExternalUrl((string)($row['registration_url'] ?? '')),
                            trim((string)($row['price_note'] ?? '')),
                            $row['accessibility_note'] ?? '',
                            trim((string)($row['image_file'] ?? '')),
                            $row['event_date'],
                            ($row['event_end'] ?? null) ?: null,
                            (int)($row['is_published'] ?? 1),
                            in_array(($row['status'] ?? 'published'), ['draft', 'pending', 'published'], true) ? $row['status'] : 'published',
                            !empty($row['publish_at']) ? $row['publish_at'] : null,
                            !empty($row['unpublish_at']) ? $row['unpublish_at'] : null,
                            $row['admin_note'] ?? '',
                            $row['created_at'] ?? date('Y-m-d H:i:s'),
                            $row['updated_at'] ?? ($row['created_at'] ?? date('Y-m-d H:i:s')),
                        ]);
                    }
                    $summary[] = 'Události importovány.';
                }

                // Místa
                if (!empty($data['places']) && is_array($data['places'])) {
                    $ins = $pdo->prepare(
                        "INSERT IGNORE INTO cms_places
                         (id, name, slug, place_kind, excerpt, description, url, image_file, category,
                          address, locality, latitude, longitude, contact_phone, contact_email,
                          opening_hours, meta_title, meta_description, is_published, sort_order, status, deleted_at, created_at, updated_at)
                         VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)"
                    );
                    foreach ($data['places'] as $row) {
                        $importName = trim((string)($row['name'] ?? ''));
                        if ($importName === '') {
                            continue;
                        }
                        $importSlug = uniquePlaceSlug(
                            $pdo,
                            trim((string)($row['slug'] ?? '')) !== '' ? (string)$row['slug'] : $importName,
                            (int)($row['id'] ?? 0)
                        );
                        $ins->execute([
                            (int)$row['id'],
                            $importName,
                            $importSlug,
                            normalizePlaceKind((string)($row['place_kind'] ?? 'sight')),
                            $row['excerpt'] ?? '',
                            $row['description'] ?? '',
                            normalizePlaceUrl((string)($row['url'] ?? '')),
                            $row['image_file'] ?? '',
                            $row['category'] ?? '',
                            $row['address'] ?? '',
                            $row['locality'] ?? '',
                            $row['latitude'] !== '' ? ($row['latitude'] ?? null) : null,
                            $row['longitude'] !== '' ? ($row['longitude'] ?? null) : null,
                            $row['contact_phone'] ?? '',
                            $row['contact_email'] ?? '',
                            $row['opening_hours'] ?? '',
                            trim((string)($row['meta_title'] ?? '')),
                            trim((string)($row['meta_description'] ?? '')),
                            (int)($row['is_published'] ?? 1),
                            (int)($row['sort_order'] ?? 0),
                            $row['status'] ?? 'published',
                            !empty($row['deleted_at']) ? $row['deleted_at'] : null,
                            $row['created_at'] ?? date('Y-m-d H:i:s'),
                            $row['updated_at'] ?? ($row['created_at'] ?? date('Y-m-d H:i:s')),
                        ]);
                    }
                    $summary[] = 'Zajímavá místa importována.';
                }

                // Galerie – alba (nejdřív, fotky odkazují na album_id)
                if (!empty($data['gallery_albums']) && is_array($data['gallery_albums'])) {
                    $ins = $pdo->prepare(
                        "INSERT IGNORE INTO cms_gallery_albums
                         (id, parent_id, name, slug, description, cover_photo_id,
                          default_credit, default_license_label, default_license_url, created_at, updated_at)
                         VALUES (?,?,?,?,?,?,?,?,?,?,?)"
                    );
                    foreach ($data['gallery_albums'] as $row) {
                        $albumName = trim((string)($row['name'] ?? ''));
                        if ($albumName === '') {
                            $albumName = 'Album';
                        }
                        $albumSlug = galleryAlbumSlug((string)($row['slug'] ?? ''));
                        if ($albumSlug === '') {
                            $albumSlug = uniqueGalleryAlbumSlug($pdo, $albumName);
                        } else {
                            $albumSlug = uniqueGalleryAlbumSlug($pdo, $albumSlug, (int)$row['id']);
                        }
                        $createdAt = !empty($row['created_at']) ? (string)$row['created_at'] : date('Y-m-d H:i:s');
                        $updatedAt = !empty($row['updated_at']) ? (string)$row['updated_at'] : $createdAt;
                        $ins->execute([
                            (int)$row['id'],
                            ($row['parent_id'] ?? null) ?: null,
                            $albumName,
                            $albumSlug,
                            $row['description'] ?? '',
                            ($row['cover_photo_id'] ?? null) ?: null,
                            (string)($row['default_credit'] ?? ''),
                            (string)($row['default_license_label'] ?? ''),
                            normalizeGalleryLicenseUrl((string)($row['default_license_url'] ?? '')),
                            $createdAt,
                            $updatedAt,
                        ]);
                    }
                    $summary[] = 'Galerie – alba importována.';
                }

                // Galerie – fotografie
                if (!empty($data['gallery_photos']) && is_array($data['gallery_photos'])) {
                    $ins = $pdo->prepare(
                        "INSERT IGNORE INTO cms_gallery_photos
                         (id, album_id, filename, title, slug, alt_text, caption, description,
                          credit, license_label, license_url, taken_at, location_label, sort_order, created_at)
                         VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)"
                    );
                    $skippedGalleryPhotos = 0;
                    foreach ($data['gallery_photos'] as $row) {
                        $photoFilename = galleryStoredFilename((string)($row['filename'] ?? ''));
                        if ($photoFilename === '') {
                            $skippedGalleryPhotos++;
                            continue;
                        }
                        $photoTitle = (string)($row['title'] ?? '');
                        $photoSlugCandidate = trim((string)($row['slug'] ?? ''));
                        if ($photoSlugCandidate === '') {
                            $photoSlugCandidate = $photoTitle !== ''
                                ? $photoTitle
                                : pathinfo((string)($row['filename'] ?? ''), PATHINFO_FILENAME);
                        }
                        $photoSlug = uniqueGalleryPhotoSlug($pdo, $photoSlugCandidate, (int)$row['id']);
                        $ins->execute([
                            (int)$row['id'],
                            (int)$row['album_id'],
                            $photoFilename,
                            $photoTitle,
                            $photoSlug,
                            (string)($row['alt_text'] ?? ''),
                            (string)($row['caption'] ?? ''),
                            (string)($row['description'] ?? ''),
                            (string)($row['credit'] ?? ''),
                            (string)($row['license_label'] ?? ''),
                            normalizeGalleryLicenseUrl((string)($row['license_url'] ?? '')),
                            !empty($row['taken_at']) ? (string)$row['taken_at'] : null,
                            (string)($row['location_label'] ?? ''),
                            (int)$row['sort_order'],
                            $row['created_at'] ?? date('Y-m-d H:i:s'),
                        ]);
                    }
                    if ($skippedGalleryPhotos > 0) {
                        $summary[] = 'Přeskočené fotografie s neplatným názvem souboru: ' . $skippedGalleryPhotos . '.';
                    }
                    $summary[] = 'Galerie – fotografie importovány.';
                }

                // Knihovna médií – kolekce
                if (!empty($data['media_collections']) && is_array($data['media_collections'])) {
                    $ins = $pdo->prepare(
                        "INSERT IGNORE INTO cms_media_collections
                         (id, name, slug, description, default_visibility, default_credit,
                          default_license_label, default_license_url, sort_order, created_at, updated_at)
                         VALUES (?,?,?,?,?,?,?,?,?,?,?)"
                    );
                    foreach ($data['media_collections'] as $row) {
                        $name = trim((string)($row['name'] ?? 'Kolekce médií'));
                        if ($name === '') {
                            $name = 'Kolekce médií';
                        }
                        $createdAt = !empty($row['created_at']) ? (string)$row['created_at'] : date('Y-m-d H:i:s');
                        $updatedAt = !empty($row['updated_at']) ? (string)$row['updated_at'] : $createdAt;
                        $slug = uniqueMediaCollectionSlug(
                            $pdo,
                            trim((string)($row['slug'] ?? '')) !== '' ? (string)$row['slug'] : $name,
                            (int)($row['id'] ?? 0)
                        );
                        $ins->execute([
                            (int)($row['id'] ?? 0),
                            $name,
                            $slug,
                            (string)($row['description'] ?? ''),
                            normalizeMediaVisibility((string)($row['default_visibility'] ?? 'public')),
                            trim((string)($row['default_credit'] ?? '')),
                            trim((string)($row['default_license_label'] ?? '')),
                            normalizeMediaLicenseUrl((string)($row['default_license_url'] ?? '')),
                            max(0, (int)($row['sort_order'] ?? 0)),
                            $createdAt,
                            $updatedAt,
                        ]);
                    }
                    $summary[] = 'Knihovna médií – kolekce importovány.';
                }

                // Knihovna médií
                if (!empty($data['media']) && is_array($data['media'])) {
                    $ins = $pdo->prepare(
                        "INSERT IGNORE INTO cms_media
                         (id, filename, original_name, mime_type, file_size, folder, collection_id,
                          alt_text, caption, description, credit, license_label, license_url, visibility,
                          uploaded_by, created_at, updated_at)
                         VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)"
                    );
                    $collectionExistsStmt = $pdo->prepare("SELECT id FROM cms_media_collections WHERE id = ?");
                    foreach ($data['media'] as $row) {
                        $filename = basename((string)($row['filename'] ?? ''));
                        if ($filename === '') {
                            continue;
                        }
                        $collectionId = !empty($row['collection_id']) ? (int)$row['collection_id'] : 0;
                        if ($collectionId > 0) {
                            $collectionExistsStmt->execute([$collectionId]);
                            if (!$collectionExistsStmt->fetch()) {
                                $collectionId = 0;
                            }
                        }
                        $createdAt = $row['created_at'] ?? date('Y-m-d H:i:s');
                        $updatedAt = $row['updated_at'] ?? $createdAt;
                        $ins->execute([
                            (int)($row['id'] ?? 0),
                            $filename,
                            trim((string)($row['original_name'] ?? '')),
                            trim((string)($row['mime_type'] ?? 'application/octet-stream')),
                            max(0, (int)($row['file_size'] ?? 0)),
                            trim((string)($row['folder'] ?? 'media')) !== '' ? trim((string)$row['folder']) : 'media',
                            $collectionId > 0 ? $collectionId : null,
                            (string)($row['alt_text'] ?? ''),
                            (string)($row['caption'] ?? ''),
                            (string)($row['description'] ?? ''),
                            trim((string)($row['credit'] ?? '')),
                            trim((string)($row['license_label'] ?? '')),
                            normalizeMediaLicenseUrl((string)($row['license_url'] ?? '')),
                            normalizeMediaVisibility((string)($row['visibility'] ?? 'public')),
                            !empty($row['uploaded_by']) ? (int)$row['uploaded_by'] : null,
                            $createdAt,
                            $updatedAt,
                        ]);
                    }
                    $summary[] = 'Knihovna médií importována.';
                }

                // Appmarket – katalogová metadata bez souborů, tokenů a automatické důvěry certifikátům
                $appmarketAppIdMap = [];
                if (!empty($data['appmarket_apps']) && is_array($data['appmarket_apps'])) {
                    $findAppmarketAppStmt = $pdo->prepare(
                        'SELECT id FROM cms_appmarket_apps WHERE package_id = ? LIMIT 1'
                    );
                    $findAppmarketGenericAppStmt = $pdo->prepare(
                        'SELECT id FROM cms_appmarket_apps WHERE slug = ? AND package_id IS NULL LIMIT 1'
                    );
                    $mediaExistsStmt = $pdo->prepare('SELECT id FROM cms_media WHERE id = ? LIMIT 1');
                    $insertAppmarketAppStmt = $pdo->prepare(
                        "INSERT INTO cms_appmarket_apps
                         (name, slug, package_id, short_description, description, icon_media_id,
                          website_url, support_url, privacy_url, license_label, status, is_featured,
                          sort_order, created_at, updated_at)
                         VALUES (?,?,?,?,?,?,?,?,?,?,'draft',?,?,?,?)"
                    );

                    foreach ($data['appmarket_apps'] as $row) {
                        $sourceId = max(0, (int)($row['id'] ?? 0));
                        $name = trim((string)($row['name'] ?? ''));
                        $rawPackageId = trim((string)($row['package_id'] ?? ''));
                        $packageId = $rawPackageId !== '' ? appmarketNormalizePackageId($rawPackageId) : null;
                        if ($name === '' || $packageId === '') {
                            continue;
                        }

                        $slugCandidate = trim((string)($row['slug'] ?? ''));
                        $slugCandidate = appmarketAppSlug($slugCandidate !== '' ? $slugCandidate : $name);
                        if ($slugCandidate === '') {
                            $slugCandidate = 'aplikace';
                        }
                        if ($packageId === null) {
                            $findAppmarketGenericAppStmt->execute([$slugCandidate]);
                            $existingAppId = $findAppmarketGenericAppStmt->fetchColumn();
                        } else {
                            $findAppmarketAppStmt->execute([$packageId]);
                            $existingAppId = $findAppmarketAppStmt->fetchColumn();
                        }
                        if ($existingAppId !== false) {
                            if ($sourceId > 0) {
                                $appmarketAppIdMap[$sourceId] = (int)$existingAppId;
                            }
                            continue;
                        }

                        $iconMediaId = !empty($row['icon_media_id']) ? (int)$row['icon_media_id'] : 0;
                        if ($iconMediaId > 0) {
                            $mediaExistsStmt->execute([$iconMediaId]);
                            if (!$mediaExistsStmt->fetch()) {
                                $iconMediaId = 0;
                            }
                        }

                        $createdAt = appmarketNormalizeDateTime((string)($row['created_at'] ?? ''))
                            ?? date('Y-m-d H:i:s');
                        $updatedAt = appmarketNormalizeDateTime((string)($row['updated_at'] ?? ''))
                            ?? $createdAt;
                        $slug = uniqueAppmarketAppSlug($pdo, $slugCandidate);

                        $insertAppmarketAppStmt->execute([
                            mb_substr($name, 0, 255, 'UTF-8'),
                            $slug,
                            $packageId,
                            mb_substr(trim((string)($row['short_description'] ?? '')), 0, 500, 'UTF-8'),
                            (string)($row['description'] ?? ''),
                            $iconMediaId > 0 ? $iconMediaId : null,
                            normalizeHttpExternalUrl((string)($row['website_url'] ?? '')),
                            normalizeHttpExternalUrl((string)($row['support_url'] ?? '')),
                            normalizeHttpExternalUrl((string)($row['privacy_url'] ?? '')),
                            mb_substr(trim((string)($row['license_label'] ?? '')), 0, 100, 'UTF-8'),
                            !empty($row['is_featured']) ? 1 : 0,
                            max(0, (int)($row['sort_order'] ?? 0)),
                            $createdAt,
                            $updatedAt,
                        ]);
                        if ($sourceId > 0) {
                            $appmarketAppIdMap[$sourceId] = (int)$pdo->lastInsertId();
                        }
                    }
                    $summary[] = 'Appmarket – aplikace importovány jako koncepty.';
                }

                $appmarketCertificateIdMap = [];
                if (!empty($data['appmarket_certificates']) && is_array($data['appmarket_certificates'])) {
                    $findAppmarketCertificateStmt = $pdo->prepare(
                        'SELECT id FROM cms_appmarket_certificates WHERE app_id = ? AND fingerprint_sha256 = ? LIMIT 1'
                    );
                    $insertAppmarketCertificateStmt = $pdo->prepare(
                        "INSERT INTO cms_appmarket_certificates
                         (app_id, fingerprint_sha256, subject_dn, serial_number, valid_from, valid_to,
                          is_active, notes, created_at, updated_at)
                         VALUES (?,?,?,?,?,?,0,?,?,?)"
                    );

                    foreach ($data['appmarket_certificates'] as $row) {
                        $sourceId = max(0, (int)($row['id'] ?? 0));
                        $sourceAppId = max(0, (int)($row['app_id'] ?? 0));
                        $appId = $appmarketAppIdMap[$sourceAppId] ?? null;
                        $fingerprint = appmarketNormalizeCertificateFingerprint(
                            (string)($row['fingerprint_sha256'] ?? '')
                        );
                        if ($appId === null || $fingerprint === '') {
                            continue;
                        }

                        $findAppmarketCertificateStmt->execute([$appId, $fingerprint]);
                        $existingCertificateId = $findAppmarketCertificateStmt->fetchColumn();
                        if ($existingCertificateId !== false) {
                            if ($sourceId > 0) {
                                $appmarketCertificateIdMap[$sourceId] = (int)$existingCertificateId;
                            }
                            continue;
                        }

                        $createdAt = appmarketNormalizeDateTime((string)($row['created_at'] ?? ''))
                            ?? date('Y-m-d H:i:s');
                        $updatedAt = appmarketNormalizeDateTime((string)($row['updated_at'] ?? ''))
                            ?? $createdAt;
                        $insertAppmarketCertificateStmt->execute([
                            $appId,
                            $fingerprint,
                            (string)($row['subject_dn'] ?? ''),
                            mb_substr(trim((string)($row['serial_number'] ?? '')), 0, 255, 'UTF-8'),
                            appmarketNormalizeDateTime((string)($row['valid_from'] ?? '')),
                            appmarketNormalizeDateTime((string)($row['valid_to'] ?? '')),
                            (string)($row['notes'] ?? ''),
                            $createdAt,
                            $updatedAt,
                        ]);
                        if ($sourceId > 0) {
                            $appmarketCertificateIdMap[$sourceId] = (int)$pdo->lastInsertId();
                        }
                    }
                    $summary[] = 'Appmarket – podpisové certifikáty importovány jako neaktivní.';
                }

                if (!empty($data['appmarket_releases']) && is_array($data['appmarket_releases'])) {
                    $findAppmarketReleaseStmt = $pdo->prepare(
                        'SELECT id FROM cms_appmarket_releases WHERE app_id = ? AND version_code = ? LIMIT 1'
                    );
                    $findAppmarketPackageStmt = $pdo->prepare(
                        'SELECT package_id FROM cms_appmarket_apps WHERE id = ? LIMIT 1'
                    );
                    $insertAppmarketReleaseStmt = $pdo->prepare(
                        "INSERT INTO cms_appmarket_releases
                         (app_id, version_name, version_code, release_notes, min_sdk, target_sdk,
                          platform, system_requirements, file_storage_name, file_original_name, file_size,
                          file_sha256, file_extension,
                          package_id_snapshot, apk_storage_name, apk_original_name, apk_size, apk_sha256,
                          certificate_id, certificate_fingerprint_sha256, permissions_json, supported_abis_json,
                          analysis_json,
                          metadata_source, update_priority, required_below_version_code,
                          release_channel, rollout_percentage,
                          status, download_count, created_at, updated_at)
                         VALUES (?,?,?,?,?,?,?,?,'',?,?,?,?,?,'',?,0,?,?,?,?,?,?,?,?,?,?,?,'draft',0,?,?)"
                    );

                    foreach ($data['appmarket_releases'] as $row) {
                        $sourceAppId = max(0, (int)($row['app_id'] ?? 0));
                        $appId = $appmarketAppIdMap[$sourceAppId] ?? null;
                        $versionName = appmarketNormalizeVersionName((string)($row['version_name'] ?? ''));
                        $versionCode = appmarketNormalizeVersionCode($row['version_code'] ?? null);
                        $platform = appmarketNormalizePlatform((string)($row['platform'] ?? 'android'));
                        if ($appId === null || $versionName === '' || $versionCode === null || $platform === '') {
                            continue;
                        }

                        $findAppmarketReleaseStmt->execute([$appId, $versionCode]);
                        if ($findAppmarketReleaseStmt->fetch()) {
                            continue;
                        }

                        $findAppmarketPackageStmt->execute([$appId]);
                        $importApp = $findAppmarketPackageStmt->fetch(PDO::FETCH_ASSOC);
                        if (!is_array($importApp)) {
                            continue;
                        }
                        $packageId = appmarketNormalizePackageId((string)($importApp['package_id'] ?? ''));

                        $sourceCertificateId = max(0, (int)($row['certificate_id'] ?? 0));
                        $certificateId = $appmarketCertificateIdMap[$sourceCertificateId] ?? null;
                        $fingerprint = appmarketNormalizeCertificateFingerprint(
                            (string)($row['certificate_fingerprint_sha256'] ?? '')
                        );
                        $createdAt = appmarketNormalizeDateTime((string)($row['created_at'] ?? ''))
                            ?? date('Y-m-d H:i:s');
                        $updatedAt = appmarketNormalizeDateTime((string)($row['updated_at'] ?? ''))
                            ?? $createdAt;
                        $policy = appmarketNormalizeReleasePolicy(
                            (string)($row['update_priority'] ?? 'normal'),
                            $row['required_below_version_code'] ?? null,
                            $versionCode,
                            (string)($row['release_channel'] ?? 'stable'),
                            $row['rollout_percentage'] ?? 100
                        );
                        $supportedAbisJson = array_key_exists('supported_abis_json', $row)
                            && $row['supported_abis_json'] !== null
                            ? appmarketNormalizeJsonMetadata($row['supported_abis_json'])
                            : null;
                        $fileOriginalName = basename(str_replace(
                            '\\',
                            '/',
                            (string)($row['file_original_name'] ?? $row['apk_original_name'] ?? '')
                        ));
                        $fileOriginalName = mb_substr($fileOriginalName, 0, 255, 'UTF-8');
                        $fileExtension = appmarketSoftwareExtension($fileOriginalName);
                        if ($fileExtension === '' && !empty($row['file_extension'])) {
                            $fileExtension = appmarketSoftwareExtension('file.' . (string)$row['file_extension']);
                        }
                        // Imported hashes and sizes are descriptive only; never attach a local binary by reference.
                        $fileSha256 = appmarketNormalizeSha256((string)($row['file_sha256'] ?? $row['apk_sha256'] ?? ''));
                        $fileSize = max(0, (int)($row['file_size'] ?? $row['apk_size'] ?? 0));
                        $metadataSource = $packageId === '' || ($row['metadata_source'] ?? '') === 'manual'
                            ? 'manual'
                            : 'apk';

                        $insertAppmarketReleaseStmt->execute([
                            $appId,
                            $versionName,
                            $versionCode,
                            (string)($row['release_notes'] ?? ''),
                            appmarketNormalizeSdkLevel($row['min_sdk'] ?? null),
                            appmarketNormalizeSdkLevel($row['target_sdk'] ?? null),
                            $platform,
                            isset($row['system_requirements']) ? (string)$row['system_requirements'] : null,
                            $fileOriginalName,
                            $fileSize,
                            $fileSha256,
                            $fileExtension,
                            $packageId,
                            basename((string)($row['apk_original_name'] ?? '')),
                            appmarketNormalizeSha256((string)($row['apk_sha256'] ?? '')),
                            $certificateId,
                            $fingerprint,
                            appmarketNormalizeJsonMetadata($row['permissions_json'] ?? []),
                            $supportedAbisJson,
                            appmarketNormalizeJsonMetadata($row['analysis_json'] ?? []),
                            $metadataSource,
                            $policy['priority'],
                            $policy['required_below_version_code'],
                            $policy['channel'],
                            $policy['rollout_percentage'],
                            $createdAt,
                            $updatedAt,
                        ]);
                    }
                    $summary[] = 'Appmarket – metadata vydání importována jako koncepty bez souborů.';
                }

                if (!empty($data['appmarket_screenshots']) && is_array($data['appmarket_screenshots'])) {
                    $mediaExistsStmt = $pdo->prepare(
                        "SELECT id FROM cms_media WHERE id = ? AND visibility = 'public' LIMIT 1"
                    );
                    $insertAppmarketScreenshotStmt = $pdo->prepare(
                        "INSERT IGNORE INTO cms_appmarket_screenshots
                         (app_id, media_id, alt_text, caption, sort_order, created_at, updated_at)
                         VALUES (?,?,?,?,?,?,?)"
                    );
                    foreach ($data['appmarket_screenshots'] as $row) {
                        $sourceAppId = max(0, (int)($row['app_id'] ?? 0));
                        $appId = $appmarketAppIdMap[$sourceAppId] ?? null;
                        $mediaId = max(0, (int)($row['media_id'] ?? 0));
                        if ($appId === null || $mediaId < 1) {
                            continue;
                        }
                        $mediaExistsStmt->execute([$mediaId]);
                        if (!$mediaExistsStmt->fetch()) {
                            continue;
                        }

                        $createdAt = appmarketNormalizeDateTime((string)($row['created_at'] ?? ''))
                            ?? date('Y-m-d H:i:s');
                        $updatedAt = appmarketNormalizeDateTime((string)($row['updated_at'] ?? ''))
                            ?? $createdAt;
                        $insertAppmarketScreenshotStmt->execute([
                            $appId,
                            $mediaId,
                            mb_substr(trim((string)($row['alt_text'] ?? '')), 0, 255, 'UTF-8'),
                            (string)($row['caption'] ?? ''),
                            max(0, (int)($row['sort_order'] ?? 0)),
                            $createdAt,
                            $updatedAt,
                        ]);
                    }
                    $summary[] = 'Appmarket – screenshoty importovány.';
                }

                // Kategorie ke stažení
                if (!empty($data['dl_categories']) && is_array($data['dl_categories'])) {
                    $ins = $pdo->prepare(
                        "INSERT IGNORE INTO cms_dl_categories
                         (id, name, slug, description, meta_title, meta_description, created_at, updated_at)
                         VALUES (?,?,?,?,?,?,?,?)"
                    );
                    foreach ($data['dl_categories'] as $row) {
                        $name = trim((string)($row['name'] ?? 'Kategorie ke stažení'));
                        $createdAt = !empty($row['created_at']) ? (string)$row['created_at'] : date('Y-m-d H:i:s');
                        $updatedAt = !empty($row['updated_at']) ? (string)$row['updated_at'] : $createdAt;
                        $slug = uniqueDownloadCategorySlug(
                            $pdo,
                            (string)($row['slug'] ?? '') !== '' ? (string)$row['slug'] : $name,
                            (int)$row['id']
                        );
                        $ins->execute([
                            (int)$row['id'],
                            $name,
                            $slug,
                            $row['description'] ?? '',
                            mb_substr(trim((string)($row['meta_title'] ?? '')), 0, 160, 'UTF-8'),
                            $row['meta_description'] ?? '',
                            $createdAt,
                            $updatedAt,
                        ]);
                    }
                    $summary[] = 'Kategorie ke stažení importovány.';
                }

                // Série ke stažení
                if (!empty($data['download_series']) && is_array($data['download_series'])) {
                    $ins = $pdo->prepare(
                        "INSERT IGNORE INTO cms_download_series
                         (id, title, slug, description, is_active, sort_order, created_at, updated_at)
                         VALUES (?,?,?,?,?,?,?,?)"
                    );
                    foreach ($data['download_series'] as $row) {
                        $title = trim((string)($row['title'] ?? 'Série ke stažení'));
                        $createdAt = !empty($row['created_at']) ? (string)$row['created_at'] : date('Y-m-d H:i:s');
                        $updatedAt = !empty($row['updated_at']) ? (string)$row['updated_at'] : $createdAt;
                        $slug = uniqueDownloadSeriesSlug(
                            $pdo,
                            (string)($row['slug'] ?? '') !== '' ? (string)$row['slug'] : $title,
                            (int)$row['id']
                        );
                        $ins->execute([
                            (int)$row['id'],
                            $title,
                            $slug,
                            $row['description'] ?? '',
                            (int)($row['is_active'] ?? 1),
                            (int)($row['sort_order'] ?? 0),
                            $createdAt,
                            $updatedAt,
                        ]);
                    }
                    $summary[] = 'Série ke stažení importovány.';
                }

                // Soubory ke stažení
                if (!empty($data['downloads']) && is_array($data['downloads'])) {
                    $invalidDownloadReferences = 0;
                    $ins = $pdo->prepare(
                        "INSERT IGNORE INTO cms_downloads
                         (id, title, slug, download_type, dl_category_id, excerpt, description,
                          image_file, version_label, platform_label, license_label, project_url,
                          release_date, requirements, checksum_sha256, series_key, download_series_id, is_current_version, external_url,
                          filename, original_name, file_size, download_count, external_click_count, is_featured, sort_order, is_published, status,
                          created_at, updated_at)
                          VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)"
                    );
                    $findDownloadSeriesStmt = $pdo->prepare("SELECT id FROM cms_download_series WHERE slug = ? LIMIT 1");
                    foreach ($data['downloads'] as $row) {
                        foreach (['filename' => false, 'image_file' => true] as $column => $image) {
                            $reference = $row[$column] ?? '';
                            $row[$column] = is_string($reference) ? downloadStoredFilename($reference, $image) : '';
                            if ($reference !== '' && $row[$column] === '') {
                                $invalidDownloadReferences++;
                                if (!$image) {
                                    $row['file_size'] = 0;
                                    $row['original_name'] = '';
                                    $row['checksum_sha256'] = '';
                                    if (normalizeDownloadExternalUrl((string)($row['external_url'] ?? '')) === '') {
                                        $row['is_published'] = 0;
                                    }
                                }
                            }
                        }
                        $catId = $row['dl_category_id'] ?? null;
                        $title = (string)($row['title'] ?? 'Soubor ke stažení');
                        $createdAt = !empty($row['created_at']) ? (string)$row['created_at'] : date('Y-m-d H:i:s');
                        $updatedAt = !empty($row['updated_at']) ? (string)$row['updated_at'] : $createdAt;
                        $slug = uniqueDownloadSlug(
                            $pdo,
                            (string)($row['slug'] ?? '') !== '' ? (string)$row['slug'] : $title,
                            (int)$row['id']
                        );
                        $seriesKey = normalizeDownloadSeriesKey((string)($row['series_key'] ?? ''));
                        $downloadSeriesId = !empty($row['download_series_id']) ? (int)$row['download_series_id'] : null;
                        if ($downloadSeriesId === null && $seriesKey !== '') {
                            $findDownloadSeriesStmt->execute([$seriesKey]);
                            $foundSeriesId = $findDownloadSeriesStmt->fetchColumn();
                            $downloadSeriesId = $foundSeriesId !== false ? (int)$foundSeriesId : null;
                        }
                        $ins->execute([
                            (int)$row['id'],
                            $title,
                            $slug,
                            normalizeDownloadType((string)($row['download_type'] ?? 'document')),
                            $catId !== '' ? $catId : null,
                            $row['excerpt'] ?? '',
                            $row['description'] ?? '',
                            $row['image_file'] ?? '',
                            $row['version_label'] ?? '',
                            $row['platform_label'] ?? '',
                            $row['license_label'] ?? '',
                            normalizeDownloadExternalUrl((string)($row['project_url'] ?? '')),
                            !empty($row['release_date']) ? (string)$row['release_date'] : null,
                            $row['requirements'] ?? '',
                            normalizeDownloadChecksum((string)($row['checksum_sha256'] ?? '')),
                            $seriesKey,
                            $downloadSeriesId,
                            (int)($row['is_current_version'] ?? 0),
                            normalizeDownloadExternalUrl((string)($row['external_url'] ?? '')),
                            $row['filename'] ?? '',
                            $row['original_name'] ?? '',
                            (int)($row['file_size'] ?? 0),
                            max(0, min(2147483647, (int)($row['download_count'] ?? 0))),
                            max(0, min(2147483647, (int)($row['external_click_count'] ?? 0))),
                            (int)($row['is_featured'] ?? 0),
                            (int)($row['sort_order'] ?? 0),
                            (int)($row['is_published'] ?? 1),
                            $row['status'] ?? 'published',
                            $createdAt,
                            $updatedAt,
                        ]);
                    }
                    $summary[] = 'Soubory ke stažení importovány.';
                    if ($invalidDownloadReferences > 0) {
                        $summary[] = 'Ke stažení: počet vynechaných neplatných odkazů na soubory: ' . $invalidDownloadReferences . '. Položky bez náhradního odkazu byly skryty.';
                    }
                }

                // Jídelní / nápojové lístky
                if (!empty($data['food_cards']) && is_array($data['food_cards'])) {
                    $ins = $pdo->prepare(
                        "INSERT IGNORE INTO cms_food_cards
                         (id, type, title, slug, description, content, valid_from, valid_to,
                          orders_enabled, order_email, order_instructions, order_fulfillment_modes, order_requested_at_enabled,
                          is_current, is_published, status, created_at, updated_at)
                         VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)"
                    );
                    foreach ($data['food_cards'] as $row) {
                        $title = trim((string)($row['title'] ?? ''));
                        if ($title === '') {
                            $title = 'Lístek';
                        }
                        $importSlug = trim((string)($row['slug'] ?? ''));
                        if ($importSlug === '') {
                            $importSlug = uniqueFoodCardSlug($pdo, $title);
                        } else {
                            $importSlug = uniqueFoodCardSlug($pdo, $importSlug, (int)$row['id']);
                        }
                        $createdAt = $row['created_at'] ?? date('Y-m-d H:i:s');
                        $updatedAt = $row['updated_at'] ?? $createdAt;
                        $orderEmail = trim((string)($row['order_email'] ?? ''));
                        if ($orderEmail !== '' && !filter_var($orderEmail, FILTER_VALIDATE_EMAIL)) {
                            $orderEmail = '';
                        }
                        $ins->execute([
                            (int)$row['id'],
                            $row['type'] ?? 'food',
                            $title,
                            $importSlug,
                            $row['description'] ?? '',
                            $row['content'] ?? '',
                            ($row['valid_from'] ?? null) ?: null,
                            ($row['valid_to'] ?? null) ?: null,
                            (int)($row['orders_enabled'] ?? 0) === 1 ? 1 : 0,
                            $orderEmail,
                            trim((string)($row['order_instructions'] ?? '')),
                            implode(',', normalizeFoodOrderFulfillmentModes($row['order_fulfillment_modes'] ?? '')),
                            (int)($row['order_requested_at_enabled'] ?? 0) === 1 ? 1 : 0,
                            (int)($row['is_current'] ?? 0),
                            (int)($row['is_published'] ?? 1),
                            $row['status'] ?? 'published',
                            $createdAt,
                            $updatedAt,
                        ]);
                    }
                    $summary[] = 'Jídelní lístky importovány.';
                }

                if (!empty($data['food_sections']) && is_array($data['food_sections'])) {
                    $sectionExistsStmt = $pdo->prepare("SELECT id FROM cms_food_cards WHERE id = ?");
                    $ins = $pdo->prepare(
                        "INSERT IGNORE INTO cms_food_sections
                         (id, card_id, title, description, serving_date, serving_time_from, serving_time_to, serving_note, sort_order, created_at, updated_at)
                         VALUES (?,?,?,?,?,?,?,?,?,?,?)"
                    );
                    foreach ($data['food_sections'] as $row) {
                        $cardId = (int)($row['card_id'] ?? 0);
                        $sectionExistsStmt->execute([$cardId]);
                        if (!$sectionExistsStmt->fetch()) {
                            continue;
                        }
                        $title = trim((string)($row['title'] ?? ''));
                        if ($title === '') {
                            continue;
                        }
                        $createdAt = $row['created_at'] ?? date('Y-m-d H:i:s');
                        $updatedAt = $row['updated_at'] ?? $createdAt;
                        $ins->execute([
                            (int)($row['id'] ?? 0),
                            $cardId,
                            $title,
                            $row['description'] ?? '',
                            normalizeFoodServingDate((string)($row['serving_date'] ?? '')) ?: null,
                            normalizeFoodServingTime(substr((string)($row['serving_time_from'] ?? ''), 0, 5)) ?: null,
                            normalizeFoodServingTime(substr((string)($row['serving_time_to'] ?? ''), 0, 5)) ?: null,
                            mb_substr(trim((string)($row['serving_note'] ?? '')), 0, 255),
                            max(0, (int)($row['sort_order'] ?? 0)),
                            $createdAt,
                            $updatedAt,
                        ]);
                    }
                    $summary[] = 'Sekce jídelních lístků importovány.';
                }

                if (!empty($data['food_items']) && is_array($data['food_items'])) {
                    $sectionExistsStmt = $pdo->prepare("SELECT id, card_id FROM cms_food_sections WHERE id = ?");
                    $ins = $pdo->prepare(
                        "INSERT IGNORE INTO cms_food_items
                         (id, card_id, section_id, title, description, price_amount, price_currency, price_note,
                          portion_label, energy_kj, energy_kcal, protein_g, carbs_g, fat_g, salt_g,
                          media_id, image_alt_text, allergens, dietary_flags, is_available, sort_order, created_at, updated_at)
                         VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)"
                    );
                    $mediaExistsStmt = $pdo->prepare(
                        "SELECT id FROM cms_media
                         WHERE id = ? AND visibility = 'public' AND mime_type LIKE 'image/%' AND mime_type <> 'image/svg+xml'"
                    );
                    foreach ($data['food_items'] as $row) {
                        $sectionId = (int)($row['section_id'] ?? 0);
                        $sectionExistsStmt->execute([$sectionId]);
                        $section = $sectionExistsStmt->fetch() ?: null;
                        if (!$section) {
                            continue;
                        }
                        $title = trim((string)($row['title'] ?? ''));
                        if ($title === '') {
                            continue;
                        }
                        $priceAmount = normalizeFoodPriceInput((string)($row['price_amount'] ?? ''));
                        $mediaId = (int)($row['media_id'] ?? 0);
                        if ($mediaId > 0) {
                            $mediaExistsStmt->execute([$mediaId]);
                            if (!$mediaExistsStmt->fetch()) {
                                $mediaId = 0;
                            }
                        }
                        $createdAt = $row['created_at'] ?? date('Y-m-d H:i:s');
                        $updatedAt = $row['updated_at'] ?? $createdAt;
                        $energyKj = normalizeFoodNutritionIntegerInput((string)($row['energy_kj'] ?? ''));
                        $energyKcal = normalizeFoodNutritionIntegerInput((string)($row['energy_kcal'] ?? ''));
                        $protein = normalizeFoodNutritionDecimalInput((string)($row['protein_g'] ?? ''));
                        $carbs = normalizeFoodNutritionDecimalInput((string)($row['carbs_g'] ?? ''));
                        $fat = normalizeFoodNutritionDecimalInput((string)($row['fat_g'] ?? ''));
                        $salt = normalizeFoodNutritionDecimalInput((string)($row['salt_g'] ?? ''));
                        $ins->execute([
                            (int)($row['id'] ?? 0),
                            (int)$section['card_id'],
                            $sectionId,
                            $title,
                            $row['description'] ?? '',
                            $priceAmount === false ? null : $priceAmount,
                            normalizeFoodCurrency((string)($row['price_currency'] ?? 'CZK')),
                            trim((string)($row['price_note'] ?? '')),
                            mb_substr(trim((string)($row['portion_label'] ?? '')), 0, 80),
                            $energyKj === false ? null : $energyKj,
                            $energyKcal === false ? null : $energyKcal,
                            $protein === false ? null : $protein,
                            $carbs === false ? null : $carbs,
                            $fat === false ? null : $fat,
                            $salt === false ? null : $salt,
                            $mediaId > 0 ? $mediaId : null,
                            mb_substr(trim((string)($row['image_alt_text'] ?? '')), 0, 255),
                            implode(',', normalizeFoodAllergenList($row['allergens'] ?? '')),
                            implode(',', normalizeFoodDietaryFlags($row['dietary_flags'] ?? '')),
                            (int)($row['is_available'] ?? 1) === 1 ? 1 : 0,
                            max(0, (int)($row['sort_order'] ?? 0)),
                            $createdAt,
                            $updatedAt,
                        ]);
                    }
                    $summary[] = 'Položky jídelních lístků importovány.';
                }

                if (!empty($data['food_item_variants']) && is_array($data['food_item_variants'])) {
                    $itemExistsStmt = $pdo->prepare("SELECT id, card_id FROM cms_food_items WHERE id = ?");
                    $ins = $pdo->prepare(
                        "INSERT IGNORE INTO cms_food_item_variants
                         (id, card_id, item_id, label, portion_label, price_amount, price_currency,
                          price_note, is_available, sort_order, created_at, updated_at)
                         VALUES (?,?,?,?,?,?,?,?,?,?,?,?)"
                    );
                    foreach ($data['food_item_variants'] as $row) {
                        $itemId = (int)($row['item_id'] ?? 0);
                        $itemExistsStmt->execute([$itemId]);
                        $itemRow = $itemExistsStmt->fetch() ?: null;
                        if (!$itemRow) {
                            continue;
                        }
                        $label = mb_substr(trim((string)($row['label'] ?? '')), 0, 120);
                        if ($label === '') {
                            continue;
                        }
                        $priceAmount = normalizeFoodPriceInput((string)($row['price_amount'] ?? ''));
                        if ($priceAmount === false) {
                            $priceAmount = null;
                        }
                        $createdAt = $row['created_at'] ?? date('Y-m-d H:i:s');
                        $updatedAt = $row['updated_at'] ?? $createdAt;
                        $ins->execute([
                            (int)($row['id'] ?? 0),
                            (int)$itemRow['card_id'],
                            $itemId,
                            $label,
                            mb_substr(trim((string)($row['portion_label'] ?? '')), 0, 80),
                            $priceAmount,
                            normalizeFoodCurrency((string)($row['price_currency'] ?? 'CZK')),
                            mb_substr(trim((string)($row['price_note'] ?? '')), 0, 255),
                            (int)($row['is_available'] ?? 1) === 1 ? 1 : 0,
                            max(0, (int)($row['sort_order'] ?? 0)),
                            $createdAt,
                            $updatedAt,
                        ]);
                    }
                    $summary[] = 'Varianty položek jídelních lístků importovány.';
                }

                // Recepty – kategorie, recepty a jejich strukturovaný obsah.
                $recipeCategoryIdMap = [];
                if (!empty($data['recipe_categories']) && is_array($data['recipe_categories'])) {
                    $findRecipeCategoryStmt = $pdo->prepare(
                        'SELECT id FROM cms_recipe_categories WHERE slug = ? LIMIT 1'
                    );
                    $insertRecipeCategoryStmt = $pdo->prepare(
                        'INSERT INTO cms_recipe_categories
                         (name, slug, description, meta_title, meta_description, sort_order, is_active, created_at, updated_at)
                         VALUES (?,?,?,?,?,?,?,?,?)'
                    );
                    foreach ($data['recipe_categories'] as $row) {
                        $sourceId = max(0, (int)($row['id'] ?? 0));
                        $name = trim((string)($row['name'] ?? ''));
                        if ($sourceId < 1 || $name === '') {
                            continue;
                        }
                        $slugCandidate = trim((string)($row['slug'] ?? ''));
                        $slug = recipeCategorySlug($slugCandidate !== '' ? $slugCandidate : $name);
                        if ($slug === '') {
                            $slug = 'kategorie';
                        }
                        $findRecipeCategoryStmt->execute([$slug]);
                        $existingId = $findRecipeCategoryStmt->fetchColumn();
                        if ($existingId !== false) {
                            $recipeCategoryIdMap[$sourceId] = (int)$existingId;
                            continue;
                        }
                        $createdAt = !empty($row['created_at']) ? (string)$row['created_at'] : date('Y-m-d H:i:s');
                        $updatedAt = !empty($row['updated_at']) ? (string)$row['updated_at'] : $createdAt;
                        $insertRecipeCategoryStmt->execute([
                            $name,
                            uniqueRecipeCategorySlug($pdo, $slug),
                            (string)($row['description'] ?? ''),
                            mb_substr(trim((string)($row['meta_title'] ?? '')), 0, 160, 'UTF-8'),
                            (string)($row['meta_description'] ?? ''),
                            max(0, (int)($row['sort_order'] ?? 0)),
                            (int)($row['is_active'] ?? 1) === 1 ? 1 : 0,
                            $createdAt,
                            $updatedAt,
                        ]);
                        $recipeCategoryIdMap[$sourceId] = (int)$pdo->lastInsertId();
                    }
                    $summary[] = 'Kategorie receptů importovány.';
                }

                $recipeIdMap = [];
                $newRecipeSourceIds = [];
                if (!empty($data['recipes']) && is_array($data['recipes'])) {
                    $findRecipeStmt = $pdo->prepare('SELECT id FROM cms_recipes WHERE slug = ? LIMIT 1');
                    $userExistsStmt = $pdo->prepare('SELECT id FROM cms_users WHERE id = ? LIMIT 1');
                    $recipeMediaExistsStmt = $pdo->prepare(
                        "SELECT id FROM cms_media
                         WHERE id = ? AND visibility = 'public'
                           AND mime_type LIKE 'image/%' AND mime_type <> 'image/svg+xml'
                         LIMIT 1"
                    );
                    $insertRecipeStmt = $pdo->prepare(
                        'INSERT INTO cms_recipes
                         (category_id, author_id, title, slug, summary, notes, servings,
                          prep_minutes, cook_minutes, difficulty, dietary_flags, allergens, calories_kcal,
                          media_id, image_alt_text, source_name, source_url, meta_title, meta_description,
                          status, publish_at, created_at, updated_at)
                         VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)'
                    );
                    foreach ($data['recipes'] as $row) {
                        $sourceId = max(0, (int)($row['id'] ?? 0));
                        $sourceCategoryId = max(0, (int)($row['category_id'] ?? 0));
                        $categoryId = $recipeCategoryIdMap[$sourceCategoryId] ?? null;
                        $title = trim((string)($row['title'] ?? ''));
                        if ($sourceId < 1 || $categoryId === null || $title === '') {
                            continue;
                        }
                        $slugCandidate = trim((string)($row['slug'] ?? ''));
                        $slug = recipeSlug($slugCandidate !== '' ? $slugCandidate : $title);
                        if ($slug === '') {
                            $slug = 'recept';
                        }
                        $findRecipeStmt->execute([$slug]);
                        $existingId = $findRecipeStmt->fetchColumn();
                        if ($existingId !== false) {
                            $recipeIdMap[$sourceId] = (int)$existingId;
                            continue;
                        }

                        $authorId = max(0, (int)($row['author_id'] ?? 0));
                        if ($authorId > 0) {
                            $userExistsStmt->execute([$authorId]);
                            if (!$userExistsStmt->fetchColumn()) {
                                $authorId = 0;
                            }
                        }
                        $mediaId = max(0, (int)($row['media_id'] ?? 0));
                        if ($mediaId > 0) {
                            $recipeMediaExistsStmt->execute([$mediaId]);
                            if (!$recipeMediaExistsStmt->fetchColumn()) {
                                $mediaId = 0;
                            }
                        }
                        $difficulty = trim((string)($row['difficulty'] ?? ''));
                        if (!isset(recipeDifficultyDefinitions()[$difficulty])) {
                            $difficulty = '';
                        }
                        $status = (string)($row['status'] ?? 'draft');
                        if (!in_array($status, ['draft', 'pending', 'published'], true)) {
                            $status = 'draft';
                        }
                        $sourceUrl = normalizeHttpExternalUrl((string)($row['source_url'] ?? ''), false);
                        $createdAt = !empty($row['created_at']) ? (string)$row['created_at'] : date('Y-m-d H:i:s');
                        $updatedAt = !empty($row['updated_at']) ? (string)$row['updated_at'] : $createdAt;
                        $insertRecipeStmt->execute([
                            $categoryId,
                            $authorId > 0 ? $authorId : null,
                            $title,
                            uniqueRecipeSlug($pdo, $slug),
                            (string)($row['summary'] ?? ''),
                            (string)($row['notes'] ?? ''),
                            recipeNullablePositiveInt($row['servings'] ?? null),
                            recipeNullablePositiveInt($row['prep_minutes'] ?? null),
                            recipeNullablePositiveInt($row['cook_minutes'] ?? null),
                            $difficulty !== '' ? $difficulty : null,
                            implode(',', normalizeRecipeSelection($row['dietary_flags'] ?? '', recipeDietaryFlagDefinitions())),
                            implode(',', normalizeRecipeSelection($row['allergens'] ?? '', recipeAllergenDefinitions())),
                            recipeNullablePositiveInt($row['calories_kcal'] ?? null),
                            $mediaId > 0 ? $mediaId : null,
                            mb_substr(trim((string)($row['image_alt_text'] ?? '')), 0, 255, 'UTF-8'),
                            mb_substr(trim((string)($row['source_name'] ?? '')), 0, 255, 'UTF-8'),
                            $sourceUrl,
                            mb_substr(trim((string)($row['meta_title'] ?? '')), 0, 160, 'UTF-8'),
                            (string)($row['meta_description'] ?? ''),
                            $status,
                            !empty($row['publish_at']) ? (string)$row['publish_at'] : null,
                            $createdAt,
                            $updatedAt,
                        ]);
                        $recipeIdMap[$sourceId] = (int)$pdo->lastInsertId();
                        $newRecipeSourceIds[$sourceId] = true;
                    }
                    $summary[] = 'Recepty importovány.';
                }

                $recipeGroupIdMap = [];
                if (!empty($data['recipe_ingredient_groups']) && is_array($data['recipe_ingredient_groups'])) {
                    $insertRecipeGroupStmt = $pdo->prepare(
                        'INSERT INTO cms_recipe_ingredient_groups
                         (recipe_id, title, sort_order, created_at, updated_at)
                         VALUES (?,?,?,?,?)'
                    );
                    foreach ($data['recipe_ingredient_groups'] as $row) {
                        $sourceId = max(0, (int)($row['id'] ?? 0));
                        $sourceRecipeId = max(0, (int)($row['recipe_id'] ?? 0));
                        $recipeId = $recipeIdMap[$sourceRecipeId] ?? null;
                        if ($sourceId < 1 || $recipeId === null || !isset($newRecipeSourceIds[$sourceRecipeId])) {
                            continue;
                        }
                        $createdAt = !empty($row['created_at']) ? (string)$row['created_at'] : date('Y-m-d H:i:s');
                        $updatedAt = !empty($row['updated_at']) ? (string)$row['updated_at'] : $createdAt;
                        $insertRecipeGroupStmt->execute([
                            $recipeId,
                            mb_substr(trim((string)($row['title'] ?? '')), 0, 255, 'UTF-8'),
                            max(0, (int)($row['sort_order'] ?? 0)),
                            $createdAt,
                            $updatedAt,
                        ]);
                        $recipeGroupIdMap[$sourceId] = [
                            'id' => (int)$pdo->lastInsertId(),
                            'recipe_id' => $recipeId,
                        ];
                    }
                    $summary[] = 'Skupiny ingrediencí receptů importovány.';
                }

                if (!empty($data['recipe_ingredients']) && is_array($data['recipe_ingredients'])) {
                    $insertRecipeIngredientStmt = $pdo->prepare(
                        'INSERT INTO cms_recipe_ingredients
                         (recipe_id, group_id, amount, quantity_min, quantity_max, unit, name, note,
                          is_optional, sort_order, created_at, updated_at)
                         VALUES (?,?,?,?,?,?,?,?,?,?,?,?)'
                    );
                    foreach ($data['recipe_ingredients'] as $row) {
                        $sourceRecipeId = max(0, (int)($row['recipe_id'] ?? 0));
                        $sourceGroupId = max(0, (int)($row['group_id'] ?? 0));
                        $recipeId = $recipeIdMap[$sourceRecipeId] ?? null;
                        $group = $recipeGroupIdMap[$sourceGroupId] ?? null;
                        $name = trim((string)($row['name'] ?? ''));
                        if (
                            $recipeId === null
                            || !is_array($group)
                            || (int)$group['recipe_id'] !== $recipeId
                            || $name === ''
                        ) {
                            continue;
                        }
                        $createdAt = !empty($row['created_at']) ? (string)$row['created_at'] : date('Y-m-d H:i:s');
                        $updatedAt = !empty($row['updated_at']) ? (string)$row['updated_at'] : $createdAt;
                        $quantityMin = recipeNullableQuantity($row['quantity_min'] ?? null);
                        $quantityMax = recipeNullableQuantity($row['quantity_max'] ?? null);
                        if ($quantityMin === null || ($quantityMax !== null && (float)$quantityMax < (float)$quantityMin)) {
                            $quantityMax = null;
                        }
                        $insertRecipeIngredientStmt->execute([
                            $recipeId,
                            (int)$group['id'],
                            mb_substr(trim((string)($row['amount'] ?? '')), 0, 40, 'UTF-8'),
                            $quantityMin,
                            $quantityMax,
                            mb_substr(trim((string)($row['unit'] ?? '')), 0, 40, 'UTF-8'),
                            mb_substr($name, 0, 255, 'UTF-8'),
                            mb_substr(trim((string)($row['note'] ?? '')), 0, 255, 'UTF-8'),
                            (int)($row['is_optional'] ?? 0) === 1 ? 1 : 0,
                            max(0, (int)($row['sort_order'] ?? 0)),
                            $createdAt,
                            $updatedAt,
                        ]);
                    }
                    $summary[] = 'Ingredience receptů importovány.';
                }

                if (!empty($data['recipe_steps']) && is_array($data['recipe_steps'])) {
                    $recipeStepMediaExistsStmt = $pdo->prepare(
                        "SELECT id FROM cms_media
                         WHERE id = ? AND visibility = 'public'
                           AND mime_type LIKE 'image/%' AND mime_type <> 'image/svg+xml'
                         LIMIT 1"
                    );
                    $insertRecipeStepStmt = $pdo->prepare(
                        'INSERT INTO cms_recipe_steps
                         (recipe_id, title, instruction, media_id, image_alt_text, sort_order, created_at, updated_at)
                         VALUES (?,?,?,?,?,?,?,?)'
                    );
                    foreach ($data['recipe_steps'] as $row) {
                        $sourceRecipeId = max(0, (int)($row['recipe_id'] ?? 0));
                        $recipeId = $recipeIdMap[$sourceRecipeId] ?? null;
                        $instruction = trim((string)($row['instruction'] ?? ''));
                        if ($recipeId === null || !isset($newRecipeSourceIds[$sourceRecipeId]) || $instruction === '') {
                            continue;
                        }
                        $mediaId = max(0, (int)($row['media_id'] ?? 0));
                        if ($mediaId > 0) {
                            $recipeStepMediaExistsStmt->execute([$mediaId]);
                            if (!$recipeStepMediaExistsStmt->fetchColumn()) {
                                $mediaId = 0;
                            }
                        }
                        $createdAt = !empty($row['created_at']) ? (string)$row['created_at'] : date('Y-m-d H:i:s');
                        $updatedAt = !empty($row['updated_at']) ? (string)$row['updated_at'] : $createdAt;
                        $insertRecipeStepStmt->execute([
                            $recipeId,
                            mb_substr(trim((string)($row['title'] ?? '')), 0, 255, 'UTF-8'),
                            $instruction,
                            $mediaId > 0 ? $mediaId : null,
                            mb_substr(trim((string)($row['image_alt_text'] ?? '')), 0, 255, 'UTF-8'),
                            max(0, (int)($row['sort_order'] ?? 0)),
                            $createdAt,
                            $updatedAt,
                        ]);
                    }
                    $summary[] = 'Postupy receptů importovány.';
                }

                // Rezervace – importuje se jen konfigurace, ne osobní rezervace ani historie.
                if (!empty($data['res_categories']) && is_array($data['res_categories'])) {
                    $ins = $pdo->prepare(
                        "INSERT IGNORE INTO cms_res_categories (id, name, sort_order, created_at)
                         VALUES (?,?,?,?)"
                    );
                    foreach ($data['res_categories'] as $row) {
                        $name = trim((string)($row['name'] ?? ''));
                        if ($name === '') {
                            continue;
                        }
                        $ins->execute([
                            (int)($row['id'] ?? 0),
                            $name,
                            (int)($row['sort_order'] ?? 0),
                            $row['created_at'] ?? date('Y-m-d H:i:s'),
                        ]);
                    }
                    $summary[] = 'Kategorie rezervací importovány.';
                }

                if (!empty($data['res_resources']) && is_array($data['res_resources'])) {
                    $ins = $pdo->prepare(
                        "INSERT IGNORE INTO cms_res_resources
                         (id, category_id, name, slug, description, capacity, slot_mode, slot_duration_min,
                          min_advance_hours, max_advance_days, cancellation_hours, requires_approval, allow_guests,
                          reminders_enabled, reminder_hours_before, reminder_message, calendar_invite_enabled,
                          max_concurrent, location, is_active, created_at, updated_at)
                         VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)"
                    );
                    foreach ($data['res_resources'] as $row) {
                        $name = trim((string)($row['name'] ?? ''));
                        if ($name === '') {
                            continue;
                        }
                        $slug = reservationResourceSlug((string)($row['slug'] ?? ''));
                        if ($slug === '') {
                            $slug = reservationResourceSlug($name);
                        }
                        $slotMode = in_array((string)($row['slot_mode'] ?? 'slots'), ['slots', 'range', 'duration'], true)
                            ? (string)$row['slot_mode']
                            : 'slots';
                        $createdAt = $row['created_at'] ?? date('Y-m-d H:i:s');
                        $ins->execute([
                            (int)($row['id'] ?? 0),
                            !empty($row['category_id']) ? (int)$row['category_id'] : null,
                            $name,
                            $slug,
                            (string)($row['description'] ?? ''),
                            max(1, (int)($row['capacity'] ?? 1)),
                            $slotMode,
                            max(1, (int)($row['slot_duration_min'] ?? 60)),
                            max(0, (int)($row['min_advance_hours'] ?? 1)),
                            max(1, (int)($row['max_advance_days'] ?? 30)),
                            max(0, (int)($row['cancellation_hours'] ?? 24)),
                            (int)($row['requires_approval'] ?? 0) === 1 ? 1 : 0,
                            (int)($row['allow_guests'] ?? 0) === 1 ? 1 : 0,
                            (int)($row['reminders_enabled'] ?? 0) === 1 ? 1 : 0,
                            max(1, (int)($row['reminder_hours_before'] ?? 24)),
                            (string)($row['reminder_message'] ?? ''),
                            (int)($row['calendar_invite_enabled'] ?? 1) === 1 ? 1 : 0,
                            max(1, (int)($row['max_concurrent'] ?? 1)),
                            (string)($row['location'] ?? ''),
                            (int)($row['is_active'] ?? 1) === 1 ? 1 : 0,
                            $createdAt,
                            $row['updated_at'] ?? $createdAt,
                        ]);
                    }
                    $summary[] = 'Zdroje rezervací importovány.';
                }

                if (!empty($data['res_hours']) && is_array($data['res_hours'])) {
                    $ins = $pdo->prepare(
                        "INSERT IGNORE INTO cms_res_hours
                         (id, resource_id, day_of_week, open_time, close_time, is_closed)
                         VALUES (?,?,?,?,?,?)"
                    );
                    foreach ($data['res_hours'] as $row) {
                        $resourceId = (int)($row['resource_id'] ?? 0);
                        if ($resourceId <= 0) {
                            continue;
                        }
                        $ins->execute([
                            (int)($row['id'] ?? 0),
                            $resourceId,
                            max(0, min(6, (int)($row['day_of_week'] ?? 0))),
                            preg_match('/^\d{2}:\d{2}/', (string)($row['open_time'] ?? '')) ? (string)$row['open_time'] : '09:00:00',
                            preg_match('/^\d{2}:\d{2}/', (string)($row['close_time'] ?? '')) ? (string)$row['close_time'] : '17:00:00',
                            (int)($row['is_closed'] ?? 0) === 1 ? 1 : 0,
                        ]);
                    }
                    $summary[] = 'Otevírací hodiny rezervací importovány.';
                }

                if (!empty($data['res_slots']) && is_array($data['res_slots'])) {
                    $ins = $pdo->prepare(
                        "INSERT IGNORE INTO cms_res_slots
                         (id, resource_id, day_of_week, start_time, end_time, max_bookings)
                         VALUES (?,?,?,?,?,?)"
                    );
                    foreach ($data['res_slots'] as $row) {
                        $resourceId = (int)($row['resource_id'] ?? 0);
                        if ($resourceId <= 0) {
                            continue;
                        }
                        $ins->execute([
                            (int)($row['id'] ?? 0),
                            $resourceId,
                            max(0, min(6, (int)($row['day_of_week'] ?? 0))),
                            preg_match('/^\d{2}:\d{2}/', (string)($row['start_time'] ?? '')) ? (string)$row['start_time'] : '09:00:00',
                            preg_match('/^\d{2}:\d{2}/', (string)($row['end_time'] ?? '')) ? (string)$row['end_time'] : '10:00:00',
                            max(1, (int)($row['max_bookings'] ?? 1)),
                        ]);
                    }
                    $summary[] = 'Rezervační sloty importovány.';
                }

                if (!empty($data['res_blocked']) && is_array($data['res_blocked'])) {
                    $ins = $pdo->prepare(
                        "INSERT IGNORE INTO cms_res_blocked (id, resource_id, blocked_date, reason, created_at)
                         VALUES (?,?,?,?,?)"
                    );
                    foreach ($data['res_blocked'] as $row) {
                        $resourceId = (int)($row['resource_id'] ?? 0);
                        $blockedDate = trim((string)($row['blocked_date'] ?? ''));
                        if ($resourceId <= 0 || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $blockedDate)) {
                            continue;
                        }
                        $ins->execute([
                            (int)($row['id'] ?? 0),
                            $resourceId,
                            $blockedDate,
                            (string)($row['reason'] ?? ''),
                            $row['created_at'] ?? date('Y-m-d H:i:s'),
                        ]);
                    }
                    $summary[] = 'Blokované termíny rezervací importovány.';
                }

                if (!empty($data['res_locations']) && is_array($data['res_locations'])) {
                    $ins = $pdo->prepare(
                        "INSERT IGNORE INTO cms_res_locations (id, name, address, created_at)
                         VALUES (?,?,?,?)"
                    );
                    foreach ($data['res_locations'] as $row) {
                        $name = trim((string)($row['name'] ?? ''));
                        if ($name === '') {
                            continue;
                        }
                        $ins->execute([
                            (int)($row['id'] ?? 0),
                            $name,
                            (string)($row['address'] ?? ''),
                            $row['created_at'] ?? date('Y-m-d H:i:s'),
                        ]);
                    }
                    $summary[] = 'Lokality rezervací importovány.';
                }

                if (!empty($data['res_resource_locations']) && is_array($data['res_resource_locations'])) {
                    $ins = $pdo->prepare(
                        "INSERT IGNORE INTO cms_res_resource_locations (resource_id, location_id)
                         VALUES (?,?)"
                    );
                    foreach ($data['res_resource_locations'] as $row) {
                        $resourceId = (int)($row['resource_id'] ?? 0);
                        $locationId = (int)($row['location_id'] ?? 0);
                        if ($resourceId > 0 && $locationId > 0) {
                            $ins->execute([$resourceId, $locationId]);
                        }
                    }
                    $summary[] = 'Vazby zdrojů rezervací na lokality importovány.';
                }

                // Podcast shows (nejdřív – epizody na ně odkazují přes show_id)
                if (!empty($data['podcast_shows']) && is_array($data['podcast_shows'])) {
                    $ins = $pdo->prepare(
                        "INSERT IGNORE INTO cms_podcast_shows
                         (id, title, slug, description, author, subtitle, cover_image, language, category, owner_name, owner_email,
                          explicit_mode, show_type, feed_complete, feed_episode_limit, feed_guid, website_url, is_published, status, created_at, updated_at)
                         VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)"
                    );
                    foreach ($data['podcast_shows'] as $row) {
                        $title = trim((string)($row['title'] ?? ''));
                        if ($title === '') {
                            $title = 'Podcast';
                        }
                        $slug = podcastShowSlug((string)($row['slug'] ?? ''));
                        if ($slug === '') {
                            $slug = uniquePodcastShowSlug($pdo, $title);
                        } else {
                            $slug = uniquePodcastShowSlug($pdo, $slug, (int)$row['id']);
                        }
                        $createdAt = !empty($row['created_at']) ? (string)$row['created_at'] : date('Y-m-d H:i:s');
                        $updatedAt = !empty($row['updated_at']) ? (string)$row['updated_at'] : $createdAt;
                        $ins->execute([
                            (int)$row['id'], $title, $slug,
                            $row['description'] ?? '', $row['author'] ?? '', $row['subtitle'] ?? '',
                            $row['cover_image'] ?? '', $row['language'] ?? 'cs',
                            $row['category'] ?? '', $row['owner_name'] ?? '',
                            filter_var((string)($row['owner_email'] ?? ''), FILTER_VALIDATE_EMAIL) ?: '',
                            in_array((string)($row['explicit_mode'] ?? ''), ['no', 'clean', 'yes'], true) ? (string)$row['explicit_mode'] : 'no',
                            in_array((string)($row['show_type'] ?? ''), ['episodic', 'serial'], true) ? (string)$row['show_type'] : 'episodic',
                            !empty($row['feed_complete']) ? 1 : 0,
                            max(1, min(1000, (int)($row['feed_episode_limit'] ?? 100))),
                            uniquePodcastFeedGuid($pdo, 'cms_podcast_shows', (string)($row['feed_guid'] ?? '')),
                            normalizePodcastWebsiteUrl((string)($row['website_url'] ?? '')),
                            (int)($row['is_published'] ?? 1),
                            in_array((string)($row['status'] ?? 'published'), ['draft', 'pending', 'published'], true) ? (string)$row['status'] : 'published',
                            $createdAt, $updatedAt,
                        ]);
                    }
                    $summary[] = 'Podcast shows importovány.';
                }

                // Epizody podcastů
                if (!empty($data['podcasts']) && is_array($data['podcasts'])) {
                    $ins = $pdo->prepare(
                        "INSERT IGNORE INTO cms_podcasts
                          (id, show_id, title, slug, description, transcript, audio_file, image_file, audio_url,
                           audio_mime_type, audio_file_size, feed_guid, subtitle,
                           duration, episode_num, season_num, episode_type, explicit_mode, block_from_feed,
                           publish_at, status, created_at, updated_at)
                          VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)"
                    );
                    foreach ($data['podcasts'] as $row) {
                        $showId = max(1, (int)($row['show_id'] ?? 1));
                        $title = trim((string)($row['title'] ?? ''));
                        if ($title === '') {
                            $title = 'Epizoda';
                        }
                        $slug = podcastEpisodeSlug((string)($row['slug'] ?? ''));
                        if ($slug === '') {
                            $slug = uniquePodcastEpisodeSlug($pdo, $showId, $title);
                        } else {
                            $slug = uniquePodcastEpisodeSlug($pdo, $showId, $slug, (int)$row['id']);
                        }
                        $createdAt = !empty($row['created_at']) ? (string)$row['created_at'] : date('Y-m-d H:i:s');
                        $updatedAt = !empty($row['updated_at']) ? (string)$row['updated_at'] : $createdAt;
                        $ins->execute([
                            (int)$row['id'], $showId,
                            $title, $slug, $row['description'] ?? '',
                            $row['transcript'] ?? '',
                            $row['audio_file'] ?? '', $row['image_file'] ?? '',
                            normalizePodcastEpisodeAudioUrl((string)($row['audio_url'] ?? '')),
                            normalizePodcastAudioMimeType((string)($row['audio_mime_type'] ?? '')),
                            normalizePodcastAudioFileSize($row['audio_file_size'] ?? 0),
                            uniquePodcastFeedGuid($pdo, 'cms_podcasts', (string)($row['feed_guid'] ?? '')),
                            $row['subtitle'] ?? '',
                            $row['duration'] ?? '', !empty($row['episode_num']) ? (int)$row['episode_num'] : null,
                            !empty($row['season_num']) ? (int)$row['season_num'] : null,
                            in_array((string)($row['episode_type'] ?? ''), ['full', 'trailer', 'bonus'], true) ? (string)$row['episode_type'] : 'full',
                            in_array((string)($row['explicit_mode'] ?? ''), ['inherit', 'no', 'clean', 'yes'], true) ? (string)$row['explicit_mode'] : 'inherit',
                            !empty($row['block_from_feed']) ? 1 : 0,
                            ($row['publish_at'] ?? null) ?: null,
                            in_array((string)($row['status'] ?? 'published'), ['draft', 'pending', 'published'], true) ? (string)$row['status'] : 'published',
                            $createdAt, $updatedAt,
                        ]);
                    }
                    $summary[] = 'Epizody podcastů importovány.';
                }

                if (!empty($data['podcast_chapters']) && is_array($data['podcast_chapters'])) {
                    $ins = $pdo->prepare(
                        "INSERT IGNORE INTO cms_podcast_chapters
                         (id, episode_id, start_time_seconds, title, url, image_url, created_at, updated_at)
                         VALUES (?,?,?,?,?,?,?,?)"
                    );
                    foreach ($data['podcast_chapters'] as $row) {
                        $episodeId = (int)($row['episode_id'] ?? 0);
                        $title = trim((string)($row['title'] ?? ''));
                        $startSeconds = podcastChapterStartSeconds($row['start_time_seconds'] ?? '');
                        if ($episodeId < 1 || $title === '' || $startSeconds === null) {
                            continue;
                        }
                        $createdAt = !empty($row['created_at']) ? (string)$row['created_at'] : date('Y-m-d H:i:s');
                        $updatedAt = !empty($row['updated_at']) ? (string)$row['updated_at'] : $createdAt;
                        $ins->execute([
                            (int)($row['id'] ?? 0),
                            $episodeId,
                            $startSeconds,
                            $title,
                            normalizePodcastChapterUrl((string)($row['url'] ?? '')),
                            normalizePodcastChapterUrl((string)($row['image_url'] ?? '')),
                            $createdAt,
                            $updatedAt,
                        ]);
                    }
                    $summary[] = 'Kapitoly podcastů importovány.';
                }

                if (!empty($data['podcast_people']) && is_array($data['podcast_people'])) {
                    $ins = $pdo->prepare(
                        "INSERT IGNORE INTO cms_podcast_people
                         (id, show_id, episode_id, name, role_key, group_key, profile_url, image_url, sort_order, created_at, updated_at)
                         VALUES (?,?,?,?,?,?,?,?,?,?,?)"
                    );
                    foreach ($data['podcast_people'] as $row) {
                        $showId = (int)($row['show_id'] ?? 0);
                        $episodeId = !empty($row['episode_id']) ? (int)$row['episode_id'] : null;
                        $name = trim((string)($row['name'] ?? ''));
                        if ($showId < 1 || $name === '') {
                            continue;
                        }
                        $createdAt = !empty($row['created_at']) ? (string)$row['created_at'] : date('Y-m-d H:i:s');
                        $updatedAt = !empty($row['updated_at']) ? (string)$row['updated_at'] : $createdAt;
                        $ins->execute([
                            (int)($row['id'] ?? 0),
                            $showId,
                            $episodeId,
                            $name,
                            normalizePodcastPersonRole((string)($row['role_key'] ?? 'guest')),
                            normalizePodcastPersonGroup((string)($row['group_key'] ?? 'cast')),
                            normalizePodcastPersonUrl((string)($row['profile_url'] ?? '')),
                            normalizePodcastPersonUrl((string)($row['image_url'] ?? '')),
                            max(0, (int)($row['sort_order'] ?? 0)),
                            $createdAt,
                            $updatedAt,
                        ]);
                    }
                    $summary[] = 'Hosté a tvůrci podcastů importováni.';
                }

                if (!empty($data['podcast_platform_links']) && is_array($data['podcast_platform_links'])) {
                    $ins = $pdo->prepare(
                        "INSERT IGNORE INTO cms_podcast_platform_links
                         (id, show_id, platform_key, label, url, sort_order, created_at, updated_at)
                         VALUES (?,?,?,?,?,?,?,?)"
                    );
                    foreach ($data['podcast_platform_links'] as $row) {
                        $showId = (int)($row['show_id'] ?? 0);
                        $platformKey = normalizePodcastPlatformKey((string)($row['platform_key'] ?? 'other'));
                        $label = mb_substr(trim((string)($row['label'] ?? '')), 0, 100);
                        $url = normalizePodcastPlatformUrl((string)($row['url'] ?? ''));
                        if ($showId < 1 || $url === '' || ($platformKey === 'other' && $label === '')) {
                            continue;
                        }
                        $createdAt = !empty($row['created_at']) ? (string)$row['created_at'] : date('Y-m-d H:i:s');
                        $updatedAt = !empty($row['updated_at']) ? (string)$row['updated_at'] : $createdAt;
                        $ins->execute([
                            (int)($row['id'] ?? 0), $showId, $platformKey, $label, $url,
                            max(0, (int)($row['sort_order'] ?? 0)), $createdAt, $updatedAt,
                        ]);
                    }
                    $summary[] = 'Odkazy podcastů na platformy importovány.';
                }

                if (!empty($data['polls']) && is_array($data['polls'])) {
                    $importedPolls = importPollBallots($pdo, $data['polls'], is_array($data['poll_options'] ?? null) ? $data['poll_options'] : []);
                    $summary[] = 'Ankety: importováno ' . $importedPolls . ', přeskočeno (konflikt nebo neúplná data): '
                        . (count($data['polls']) - $importedPolls) . '.';
                }

                // FAQ kategorie
                if (!empty($data['faq_categories']) && is_array($data['faq_categories'])) {
                    $ins = $pdo->prepare(
                        "INSERT IGNORE INTO cms_faq_categories
                         (id, name, slug, description, meta_title, meta_description, parent_id, sort_order, created_at, updated_at)
                         VALUES (?,?,?,?,?,?,?,?,?,?)"
                    );
                    foreach ($data['faq_categories'] as $row) {
                        $categoryName = trim((string)($row['name'] ?? ''));
                        if ($categoryName === '') {
                            $categoryName = 'Kategorie FAQ';
                        }
                        $categorySlug = uniqueFaqCategorySlug(
                            $pdo,
                            (string)($row['slug'] ?? $categoryName),
                            isset($row['id']) ? (int)$row['id'] : null
                        );
                        $ins->execute([
                            (int)$row['id'],
                            $categoryName,
                            $categorySlug,
                            (string)($row['description'] ?? ''),
                            trim((string)($row['meta_title'] ?? '')),
                            trim((string)($row['meta_description'] ?? '')),
                            !empty($row['parent_id']) ? (int)$row['parent_id'] : null,
                            (int)($row['sort_order'] ?? 0),
                            $row['created_at'] ?? date('Y-m-d H:i:s'),
                            $row['updated_at'] ?? ($row['created_at'] ?? date('Y-m-d H:i:s')),
                        ]);
                    }
                    $summary[] = 'FAQ kategorie importovány.';
                }

                // FAQ
                if (!empty($data['faqs']) && is_array($data['faqs'])) {
                    $ins = $pdo->prepare(
                        "INSERT IGNORE INTO cms_faqs
                         (id, question, slug, excerpt, answer, category_id, meta_title, meta_description, is_published, status, created_at, updated_at)
                         VALUES (?,?,?,?,?,?,?,?,?,?,?,?)"
                    );
                    foreach ($data['faqs'] as $row) {
                        $importQuestion = trim((string)($row['question'] ?? ''));
                        if ($importQuestion === '') {
                            $importQuestion = 'Otázka';
                        }
                        $importSlug = faqSlug((string)($row['slug'] ?? ''));
                        if ($importSlug === '') {
                            $importSlug = uniqueFaqSlug($pdo, $importQuestion);
                        } else {
                            $importSlug = uniqueFaqSlug($pdo, $importSlug, (int)$row['id']);
                        }
                        $ins->execute([
                            (int)$row['id'],
                            $importQuestion,
                            $importSlug,
                            $row['excerpt'] ?? '',
                            $row['answer'] ?? '',
                            ($row['category_id'] ?? null) ?: null,
                            trim((string)($row['meta_title'] ?? '')),
                            trim((string)($row['meta_description'] ?? '')),
                            (int)($row['is_published'] ?? 1),
                            $row['status'] ?? 'published',
                            $row['created_at'] ?? date('Y-m-d H:i:s'),
                            $row['updated_at'] ?? ($row['created_at'] ?? date('Y-m-d H:i:s')),
                        ]);
                    }
                    $summary[] = 'FAQ importovány.';
                }

                // Kategorie úřední desky
                if (!empty($data['board_categories']) && is_array($data['board_categories'])) {
                    $ins = $pdo->prepare(
                        "INSERT IGNORE INTO cms_board_categories
                         (id, name, slug, description, meta_title, meta_description, sort_order, created_at, updated_at)
                         VALUES (?,?,?,?,?,?,?,?,?)"
                    );
                    foreach ($data['board_categories'] as $row) {
                        $categoryName = trim((string)($row['name'] ?? ''));
                        if ($categoryName === '') {
                            continue;
                        }
                        $categorySlug = boardCategorySlug((string)($row['slug'] ?? ''));
                        $categorySlug = uniqueBoardCategorySlug(
                            $pdo,
                            $categorySlug !== '' ? $categorySlug : $categoryName,
                            (int)$row['id']
                        );
                        $createdAt = $row['created_at'] ?? date('Y-m-d H:i:s');
                        $ins->execute([
                            (int)$row['id'],
                            $categoryName,
                            $categorySlug,
                            $row['description'] ?? '',
                            trim((string)($row['meta_title'] ?? '')),
                            trim((string)($row['meta_description'] ?? '')),
                            (int)($row['sort_order'] ?? 0),
                            $createdAt,
                            $row['updated_at'] ?? $createdAt,
                        ]);
                    }
                    $summary[] = 'Kategorie úřední desky importovány.';
                }

                // Úřední deska
                if (!empty($data['board']) && is_array($data['board'])) {
                    $invalidBoardFileReferences = 0;
                    $ins = $pdo->prepare(
                        "INSERT IGNORE INTO cms_board
                         (id, title, slug, board_type, excerpt, description, category_id, posted_date, removal_date,
                          image_file, contact_name, contact_phone, contact_email,
                          filename, original_name, file_size, sort_order, is_pinned, is_published, status,
                          publish_at, unpublish_at, preview_token, deleted_at, created_at)
                         VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)"
                    );
                    foreach ($data['board'] as $row) {
                        foreach (['filename' => false, 'image_file' => true] as $fileColumn => $isImage) {
                            $importFilename = (string)($row[$fileColumn] ?? '');
                            $row[$fileColumn] = boardStoredFilename($importFilename, $isImage);
                            if ($importFilename !== '' && $row[$fileColumn] === '') {
                                $invalidBoardFileReferences++;
                            }
                        }
                        $importTitle = trim((string)($row['title'] ?? ''));
                        if ($importTitle === '') {
                            $importTitle = 'Dokument';
                        }
                        $importSlug = boardSlug((string)($row['slug'] ?? ''));
                        if ($importSlug === '') {
                            $importSlug = uniqueBoardSlug($pdo, $importTitle);
                        } else {
                            $importSlug = uniqueBoardSlug($pdo, $importSlug, (int)$row['id']);
                        }
                        $ins->execute([
                            (int)$row['id'],
                            $importTitle,
                            $importSlug,
                            normalizeBoardType((string)($row['board_type'] ?? 'document')),
                            $row['excerpt'] ?? '',
                            $row['description'] ?? '',
                            ($row['category_id'] ?? null) ?: null,
                            $row['posted_date'],
                            ($row['removal_date'] ?? null) ?: null,
                            $row['image_file'] ?? '',
                            $row['contact_name'] ?? '',
                            $row['contact_phone'] ?? '',
                            $row['contact_email'] ?? '',
                            $row['filename'] ?? '',
                            $row['original_name'] ?? '',
                            (int)($row['file_size'] ?? 0),
                            (int)($row['sort_order'] ?? 0),
                            (int)($row['is_pinned'] ?? 0),
                            (int)($row['is_published'] ?? 1),
                            $row['status'] ?? 'published',
                            $row['publish_at'] ?? null,
                            $row['unpublish_at'] ?? null,
                            $row['preview_token'] ?? '',
                            $row['deleted_at'] ?? null,
                            $row['created_at'] ?? date('Y-m-d H:i:s'),
                        ]);
                    }
                    $summary[] = 'Úřední deska importována.';
                    if ($invalidBoardFileReferences > 0) {
                        $summary[] = 'Neplatné odkazy na soubory vývěsky byly vynechány: ' . $invalidBoardFileReferences . '. Soubory se JSON importem nepřenášejí.';
                    }
                }

                // Evidence zveřejnění vývěsky
                if (!empty($data['board_publication_events']) && is_array($data['board_publication_events'])) {
                    $ins = $pdo->prepare(
                        "INSERT IGNORE INTO cms_board_publication_events
                         (id, board_id, event_type, event_date, actor_user_id, public_path,
                          attachment_name, attachment_size, attachment_checksum, created_at)
                         VALUES (?,?,?,?,?,?,?,?,?,?)"
                    );
                    foreach ($data['board_publication_events'] as $row) {
                        $ins->execute([
                            (int)($row['id'] ?? 0),
                            (int)($row['board_id'] ?? 0),
                            trim((string)($row['event_type'] ?? 'published')),
                            $row['event_date'] ?? date('Y-m-d H:i:s'),
                            isset($row['actor_user_id']) && $row['actor_user_id'] !== '' ? (int)$row['actor_user_id'] : null,
                            (string)($row['public_path'] ?? ''),
                            (string)($row['attachment_name'] ?? ''),
                            (int)($row['attachment_size'] ?? 0),
                            (string)($row['attachment_checksum'] ?? ''),
                            $row['created_at'] ?? date('Y-m-d H:i:s'),
                        ]);
                    }
                    $summary[] = 'Evidence zveřejnění vývěsky importována.';
                }

                // Odběratelé vývěsky
                if (!empty($data['board_subscribers']) && is_array($data['board_subscribers'])) {
                    $ins = $pdo->prepare(
                        "INSERT IGNORE INTO cms_board_subscribers
                         (id, email, token, confirmed, all_categories, created_at, confirmed_at)
                         VALUES (?,?,?,?,?,?,?)"
                    );
                    foreach ($data['board_subscribers'] as $row) {
                        $email = trim((string)($row['email'] ?? ''));
                        $token = trim((string)($row['token'] ?? ''));
                        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $token === '') {
                            continue;
                        }
                        $ins->execute([
                            (int)($row['id'] ?? 0),
                            $email,
                            $token,
                            (int)($row['confirmed'] ?? 0),
                            (int)($row['all_categories'] ?? 1),
                            $row['created_at'] ?? date('Y-m-d H:i:s'),
                            $row['confirmed_at'] ?? null,
                        ]);
                    }
                    $summary[] = 'Odběratelé vývěsky importováni.';
                }

                if (!empty($data['board_subscriber_categories']) && is_array($data['board_subscriber_categories'])) {
                    $ins = $pdo->prepare(
                        "INSERT IGNORE INTO cms_board_subscriber_categories (subscriber_id, category_id) VALUES (?, ?)"
                    );
                    foreach ($data['board_subscriber_categories'] as $row) {
                        $subscriberId = (int)($row['subscriber_id'] ?? 0);
                        $categoryId = (int)($row['category_id'] ?? 0);
                        if ($subscriberId > 0 && $categoryId > 0) {
                            $ins->execute([$subscriberId, $categoryId]);
                        }
                    }
                    $summary[] = 'Předvolby odběru vývěsky importovány.';
                }

                // Komentáře
                if (!empty($data['comments']) && is_array($data['comments'])) {
                    $ins = $pdo->prepare(
                        "INSERT IGNORE INTO cms_comments
                         (id, article_id, author_name, author_email, content, status, is_approved, created_at)
                         VALUES (?,?,?,?,?,?,?,?)"
                    );
                    foreach ($data['comments'] as $row) {
                        $status = normalizeCommentStatus((string)($row['status'] ?? ((int)($row['is_approved'] ?? 0) === 1 ? 'approved' : 'pending')));
                        $ins->execute([
                            (int)$row['id'], (int)$row['article_id'],
                            $row['author_name'], $row['author_email'] ?? '', $row['content'],
                            $status, commentStatusApprovalValue($status), $row['created_at'],
                        ]);
                    }
                    $summary[] = 'Komentáře importovány.';
                }

                // Odběratelé newsletteru
                if (!empty($data['subscribers']) && is_array($data['subscribers'])) {
                    $ins = $pdo->prepare(
                        "INSERT IGNORE INTO cms_subscribers
                         (id, email, confirmed, token, created_at)
                         VALUES (?,?,?,?,?)"
                    );
                    foreach ($data['subscribers'] as $row) {
                        $ins->execute([
                            (int)$row['id'], $row['email'],
                            (int)($row['confirmed'] ?? 0), $row['token'] ?? '',
                            $row['created_at'],
                        ]);
                    }
                    $summary[] = 'Odběratelé importováni.';
                }

                // Newslettery
                if (!empty($data['newsletters']) && is_array($data['newsletters'])) {
                    $ins = $pdo->prepare(
                        "INSERT IGNORE INTO cms_newsletters
                         (id, subject, body, recipient_count, sent_at, created_at)
                         VALUES (?,?,?,?,?,?)"
                    );
                    foreach ($data['newsletters'] as $row) {
                        $ins->execute([
                            (int)$row['id'],
                            $row['subject'],
                            $row['body'],
                            (int)($row['recipient_count'] ?? 0),
                            $row['sent_at'] ?? null,
                            $row['created_at'] ?? date('Y-m-d H:i:s'),
                        ]);
                    }
                    $summary[] = 'Newslettery importovány.';
                }

                $pdo->commit();
                clearSettingsCache();
                logAction('import_json');
                $success = true;
            } catch (\Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                koraLog('warning', 'admin JSON import failed', ['exception' => $e]);
                $errors[] = 'Import se nepodařilo dokončit. Zkontrolujte exportní soubor a záznam v protokolu chyb.';
            }
        }
    }
}

adminHeader('Import / Export dat');
?>

<h2>Export dat</h2>
<p>Stáhne veškerý obsah (články, novinky, stránky, události, galerie, místa, soubory ke stažení,
   jídelní lístky, konfiguraci rezervací, podcasty, ankety, FAQ, úřední desku, komentáře,
   odběratele a newslettery, nastavení) jako JSON soubor.
   Heslo administrátora se neexportuje.
   Osobní rezervace ani jejich historie se z důvodu ochrany soukromí do JSON exportu nepřenášejí.
   Nahrané soubory (obrázky, audio, přílohy) je třeba přenést ručně ze složky <code>uploads/</code>.</p>
<p>
  <a href="export.php" class="btn">Přejít na kontrolu exportu (JSON)</a>
</p>

<h2>Import dat</h2>
<p>Importuje obsah z dříve staženého JSON souboru.
   Existující záznamy (stejné ID) jsou přeskočeny – data nebudou přepsána.</p>
<p>Ankety se přenášejí včetně možností, bez hlasů a bez obsahu koše. Při shodě čísla ankety nebo neúplných možnostech se přeskočí celá anketa.</p>
<p>JSON export i import používá UTF-8. Pokud import narazí na soubor s neplatným kódováním, odmítne ho, aby se česká diakritika neuložila poškozeně. Při ručním SQL restore používejte klientské spojení <code>utf8mb4</code>.</p>

<?php if ($success): ?>
  <p class="success" role="status"><strong>Import proběhl úspěšně.</strong>
    <?= implode(' ', array_map('h', $summary)) ?></p>
<?php endif; ?>

<?php if (!empty($errors)): ?>
  <ul class="error" role="alert" id="import-page-error" aria-atomic="true">
    <?php foreach ($errors as $e): ?><li><?= h($e) ?></li><?php endforeach; ?>
  </ul>
<?php endif; ?>

<form method="post" enctype="multipart/form-data" novalidate<?= !empty($errors) ? ' aria-describedby="import-page-error"' : '' ?>>
  <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
  <fieldset>
    <legend>Zdroj importu</legend>
    <label for="import_file">JSON soubor (export z tohoto CMS) <span aria-hidden="true">*</span></label>
    <input type="file" id="import_file" name="import_file" accept=".json,application/json" required aria-required="true"
           <?= adminFieldAttributes('import_file', array_keys($fieldErrors), [], ['import-file-help'], 'import-file-error') ?>>
    <small id="import-file-help" class="field-help">Nahrajte neupravený JSON soubor stažený přes Export dat v této administraci.</small>
    <?php adminRenderFieldError('import_file', array_keys($fieldErrors), [], $fieldErrors['import_file'] ?? '', 'import-file-error'); ?>
  </fieldset>
  <fieldset>
    <legend>Kontrola před importem</legend>
    <p id="json-import-review-help" class="field-help">
      Import přidá obsah, metadata a nastavení z JSON exportu do databáze. Existující záznamy se stejným ID se přeskočí, nové záznamy a povolená nastavení se uloží.
      Nové blogy si zachovají omezení zápisu. Tým a zakladatele přiřaďte ručně, protože uživatelské účty se nepřenášejí.
    </p>
    <label for="confirm_json_import" class="admin-checkbox-label">
      <input type="checkbox" id="confirm_json_import" name="confirm_json_import" value="1" required
             <?= adminFieldAttributes('confirm_json_import', array_keys($fieldErrors), [], ['json-import-review-help'], 'json-import-confirm-error') ?>>
      Potvrzuji, že jsem zkontroloval(a) zdroj JSON exportu a chci import spustit.
    </label>
    <?php adminRenderFieldError('confirm_json_import', array_keys($fieldErrors), [], $fieldErrors['confirm_json_import'] ?? '', 'json-import-confirm-error'); ?>
  </fieldset>
  <button type="submit" class="btn admin-action-row">Importovat</button>
</form>

<?php adminFooter(); ?>
