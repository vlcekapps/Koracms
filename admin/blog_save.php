<?php

require_once __DIR__ . '/layout.php';
requireLogin(BASE_URL . '/admin/login.php');
requireModuleEnabled('blog');
requireHttpMethods(['POST']);
verifyCsrf();

$pdo = db_connect();
$id = inputInt('post', 'id');
$textField = static fn (string $key): string => is_string($_POST[$key] ?? null) ? trim($_POST[$key]) : '';
$title = $textField('title');
$submittedSlug = $textField('slug');
$perex = $textField('perex');
$content = $textField('content');
$categoryId = inputInt('post', 'category_id');
$tagIds = blogSelectionIds($_POST['tags'] ?? []);
$selectedRelated = blogSelectionIds($_POST['related_article_ids'] ?? []);
$selectedSeries = blogSelectionIds($_POST['series_ids'] ?? []);
$categorySelectionMode = $textField('category_selection_mode') ?: ($id !== null ? 'auto' : 'manual');
$tagSelectionMode = $textField('tag_selection_mode') ?: ($id !== null ? 'auto' : 'manual');
$missingCategoryAction = $textField('missing_category_action') ?: 'drop';
$missingTagsAction = $textField('missing_tags_action') ?: 'drop';
$publishAt = $textField('publish_at');
$metaTitle = $textField('meta_title');
$metaDescription = $textField('meta_description');
$commentsEnabled = isset($_POST['comments_enabled']) ? 1 : 0;
$isFeaturedInBlog = isset($_POST['is_featured_in_blog']) ? 1 : 0;
$adminNote = $textField('admin_note');
$blogId = isset($_POST['blog_id']) ? (inputInt('post', 'blog_id') ?? 0) : (int)(getDefaultBlog()['id'] ?? 0);
$defaultRedirect = BASE_URL . '/admin/blog.php' . ($blogId > 0 ? '?blog=' . $blogId : '');
$redirect = internalRedirectTarget($textField('redirect'), $defaultRedirect);
$redirectToForm = static function (?int $articleId, int $targetBlogId, string $errorCode) use ($pdo): void {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    adminEditorFormFlashStore('article', $articleId, $_POST, $targetBlogId);
    $params = ['err' => $errorCode];
    if ($targetBlogId > 0) {
        $params['blog_id'] = $targetBlogId;
    }
    if ($articleId !== null) {
        $params['id'] = $articleId;
    }

    header('Location: ' . BASE_URL . '/admin/blog_form.php?' . http_build_query($params));
    exit;
};

$originalId = $id;
$existingArticle = $id !== null ? adminEditableArticle($pdo, $id) : null;
if ((isset($_POST['id']) && !$existingArticle) || !canCurrentUserWriteToBlog($blogId)) {
    header('Location: ' . BASE_URL . '/admin/blog.php?msg=no_blog_access');
    exit;
}
if ($title === '' || $content === '') {
    $redirectToForm($id, $blogId, match (true) {
        $title === '' && $content === '' => 'required',
        $title === '' => 'title_required',
        default => 'content_required',
    });
}
if ($tagIds === null) {
    $redirectToForm($id, $blogId, 'tags_target');
}
if ($selectedSeries === null) {
    $redirectToForm($id, $blogId, 'series_target');
}
if ($selectedRelated === null) {
    $redirectToForm($id, $blogId, 'related_articles_target');
}
if ($categoryId === null && ($_POST['category_id'] ?? '') !== '') {
    $redirectToForm($id, $blogId, 'category_target');
}
$seriesIds = normalizeBlogSeriesIds($selectedSeries);
$relatedArticleIds = normalizeRelatedArticleIds($selectedRelated, $id ?? 0);
$articleIsMovingToAnotherBlog = $existingArticle !== null
    && (int)($existingArticle['blog_id'] ?? 0) > 0
    && (int)($existingArticle['blog_id'] ?? 0) !== $blogId;
$canCreateTargetTaxonomies = $articleIsMovingToAnotherBlog && canCurrentUserManageBlogTaxonomies($blogId);
$categorySelectionMode = in_array($categorySelectionMode, ['auto', 'manual'], true) ? $categorySelectionMode : 'manual';
$tagSelectionMode = in_array($tagSelectionMode, ['auto', 'manual'], true) ? $tagSelectionMode : 'manual';
$missingCategoryAction = in_array($missingCategoryAction, ['drop', 'create'], true) ? $missingCategoryAction : 'drop';
$missingTagsAction = in_array($missingTagsAction, ['drop', 'create'], true) ? $missingTagsAction : 'drop';

if ($articleIsMovingToAnotherBlog && $missingCategoryAction === 'create' && !$canCreateTargetTaxonomies) {
    $redirectToForm($id, $blogId, 'missing_category_action');
}
if ($articleIsMovingToAnotherBlog && $missingTagsAction === 'create' && !$canCreateTargetTaxonomies) {
    $redirectToForm($id, $blogId, 'missing_tags_action');
}

$slug = articleSlug($submittedSlug !== '' ? $submittedSlug : $title);
if ($slug === '' || strlen($slug) > 255) {
    $redirectToForm($id, $blogId, 'slug');
}

$uniqueSlug = uniqueArticleSlug($pdo, $slug, $id, $blogId);
if ($submittedSlug !== '' && $uniqueSlug !== $slug) {
    $redirectToForm($id, $blogId, 'slug');
}
$slug = $uniqueSlug;

$sourceCategoryName = '';
$sourceTagDetails = [];
$targetCategoryRows = [];
$targetCategoryLookup = [];
$targetTagRows = [];
$targetTagLookup = ['by_slug' => [], 'by_name' => []];
$articleMoveTaxonomyState = [
    'matched_category_id' => null,
    'matched_tag_ids' => [],
    'missing_category_name' => '',
    'missing_tags' => [],
];
if ($articleIsMovingToAnotherBlog) {
    $sourceCategoryId = (int)($existingArticle['category_id'] ?? 0);
    if ($sourceCategoryId > 0) {
        $sourceCategoryStmt = $pdo->prepare("SELECT name FROM cms_categories WHERE id = ? LIMIT 1");
        $sourceCategoryStmt->execute([$sourceCategoryId]);
        $sourceCategoryName = trim((string)$sourceCategoryStmt->fetchColumn());
    }

    $sourceTagDetails = loadArticleTagDetails($pdo, $id);

    $targetCategoryStmt = $pdo->prepare("SELECT id, name FROM cms_categories WHERE blog_id = ? ORDER BY name ASC, id ASC");
    $targetCategoryStmt->execute([$blogId]);
    $targetCategoryRows = $targetCategoryStmt->fetchAll() ?: [];
    $targetCategoryLookup = blogCategoryLookupByNormalizedName($targetCategoryRows);

    $targetTagStmt = $pdo->prepare("SELECT id, name, slug FROM cms_tags WHERE blog_id = ? ORDER BY name ASC, id ASC");
    $targetTagStmt->execute([$blogId]);
    $targetTagRows = $targetTagStmt->fetchAll() ?: [];
    $targetTagLookup = blogTagLookupMaps($targetTagRows);

    $articleMoveTaxonomyState = resolveArticleMoveTaxonomyState(
        $sourceCategoryName,
        $sourceTagDetails,
        $targetCategoryRows,
        $targetTagRows
    );
}

$imageFile = null;
try {
    $pdo->beginTransaction();
    if ($existingArticle) {
        $lockedArticle = adminEditableArticle($pdo, (int)$id, true);
        $counters = ['view_count' => true];
        if (!$lockedArticle || array_diff_key($lockedArticle, $counters) !== array_diff_key($existingArticle, $counters)) {
            $redirectToForm($id, $blogId, 'changed');
        }
    }

    if ($articleIsMovingToAnotherBlog && $categoryId === null && $categorySelectionMode !== 'manual') {
        $matchedCategoryId = (int)$articleMoveTaxonomyState['matched_category_id'];
        if ($matchedCategoryId > 0) {
            $categoryId = $matchedCategoryId;
        } elseif ($articleMoveTaxonomyState['missing_category_name'] !== '' && $missingCategoryAction === 'create' && $canCreateTargetTaxonomies) {
            $missingCategoryName = trim((string)$articleMoveTaxonomyState['missing_category_name']);
            if ($missingCategoryName !== '') {
                $missingCategorySlug = uniqueBlogCategorySlug($pdo, $missingCategoryName, $blogId);
                $insertCategoryStmt = $pdo->prepare("INSERT INTO cms_categories (name, slug, blog_id) VALUES (?, ?, ?)");
                $insertCategoryStmt->execute([$missingCategoryName, $missingCategorySlug, $blogId]);
                $categoryId = (int)$pdo->lastInsertId();
                $targetCategoryLookup[normalizeBlogTaxonomyName($missingCategoryName)] = [
                    'id' => $categoryId,
                    'name' => $missingCategoryName,
                ];
            }
        }
    }

    $validTagIds = [];
    $allowedTagRows = [];
    if ($tagIds !== []) {
        $requestedTagIds = array_values(array_unique(array_filter(array_map('intval', $tagIds), static fn (int $tagId): bool => $tagId > 0)));
        $tagCheckStmt = $pdo->prepare("SELECT id, name, slug FROM cms_tags WHERE blog_id = ? ORDER BY id");
        $tagCheckStmt->execute([$blogId]);
        $allowedTagRows = $tagCheckStmt->fetchAll() ?: [];
        $allowedTagIds = array_map('intval', array_column($allowedTagRows, 'id'));
        $validTagIds = array_values(array_intersect($allowedTagIds, $requestedTagIds));
        if (count($validTagIds) !== count($requestedTagIds)) {
            $redirectToForm($id, $blogId, 'tags_target');
        }
    }

    if ($categoryId !== null) {
        $categoryCheckStmt = $pdo->prepare("SELECT COUNT(*) FROM cms_categories WHERE id = ? AND blog_id = ?");
        $categoryCheckStmt->execute([$categoryId, $blogId]);
        if ((int)$categoryCheckStmt->fetchColumn() === 0) {
            $redirectToForm($id, $blogId, 'category_target');
        }
    }

    if ($relatedArticleIds !== []) {
        $relatedPlaceholders = implode(',', array_fill(0, count($relatedArticleIds), '?'));
        $relatedCheckStmt = $pdo->prepare(
            "SELECT id
             FROM cms_articles
             WHERE blog_id = ?
               AND id IN ({$relatedPlaceholders})
               AND deleted_at IS NULL
               AND status = 'published'
               AND (publish_at IS NULL OR publish_at <= NOW())
               AND (unpublish_at IS NULL OR unpublish_at > NOW())"
        );
        $relatedCheckStmt->execute(array_merge([$blogId], $relatedArticleIds));
        $validRelatedArticleIds = array_values(array_map('intval', $relatedCheckStmt->fetchAll(PDO::FETCH_COLUMN)));
        sort($validRelatedArticleIds);
        $requestedRelatedArticleIds = $relatedArticleIds;
        sort($requestedRelatedArticleIds);
        if ($validRelatedArticleIds !== $requestedRelatedArticleIds) {
            $redirectToForm($id, $blogId, 'related_articles_target');
        }
    }

    if ($seriesIds !== []) {
        $validSeriesIds = validateBlogSeriesIds($pdo, $blogId, $seriesIds);
        $sortedValidSeriesIds = $validSeriesIds;
        $sortedRequestedSeriesIds = $seriesIds;
        sort($sortedValidSeriesIds);
        sort($sortedRequestedSeriesIds);
        if ($sortedValidSeriesIds !== $sortedRequestedSeriesIds) {
            $redirectToForm($id, $blogId, 'series_target');
        }
    }

    if ($articleIsMovingToAnotherBlog && $validTagIds === [] && $tagSelectionMode !== 'manual') {
        $resolvedTagIds = array_values(array_map('intval', $articleMoveTaxonomyState['matched_tag_ids']));
        $missingSourceTags = array_values(array_filter(
            $articleMoveTaxonomyState['missing_tags'],
            static function (array $tag): bool {
                return trim((string)$tag['name']) !== '';
            }
        ));

        if ($missingSourceTags !== [] && $missingTagsAction === 'create' && $canCreateTargetTaxonomies) {
            $insertTagStmt = $pdo->prepare("INSERT INTO cms_tags (name, slug, blog_id) VALUES (?, ?, ?)");
            foreach ($missingSourceTags as $missingSourceTag) {
                $missingTagName = trim((string)$missingSourceTag['name']);
                $missingTagSlug = trim((string)$missingSourceTag['slug']);
                if ($missingTagName === '') {
                    continue;
                }

                if ($missingTagSlug !== '' && isset($targetTagLookup['by_slug'][$missingTagSlug]['id'])) {
                    $existingTargetTagId = (int)$targetTagLookup['by_slug'][$missingTagSlug]['id'];
                    if ($existingTargetTagId > 0 && !in_array($existingTargetTagId, $resolvedTagIds, true)) {
                        $resolvedTagIds[] = $existingTargetTagId;
                    }
                    continue;
                }

                $normalizedMissingTagName = normalizeBlogTaxonomyName($missingTagName);
                if ($normalizedMissingTagName !== '' && isset($targetTagLookup['by_name'][$normalizedMissingTagName]['id'])) {
                    $existingTargetTagId = (int)$targetTagLookup['by_name'][$normalizedMissingTagName]['id'];
                    if ($existingTargetTagId > 0 && !in_array($existingTargetTagId, $resolvedTagIds, true)) {
                        $resolvedTagIds[] = $existingTargetTagId;
                    }
                    continue;
                }

                $candidateSlug = $missingTagSlug !== '' ? $missingTagSlug : slugify($missingTagName);
                if ($candidateSlug === '') {
                    $candidateSlug = 'tag-' . substr(sha1($missingTagName), 0, 8);
                }
                $tagSlug = $candidateSlug;
                $slugSuffix = 2;
                while (isset($targetTagLookup['by_slug'][$tagSlug])) {
                    $tagSlug = $candidateSlug . '-' . $slugSuffix;
                    $slugSuffix++;
                }

                $insertTagStmt->execute([$missingTagName, $tagSlug, $blogId]);
                $newTagId = (int)$pdo->lastInsertId();
                if ($newTagId <= 0) {
                    continue;
                }

                $newTagData = [
                    'id' => $newTagId,
                    'name' => $missingTagName,
                    'slug' => $tagSlug,
                ];
                $targetTagLookup['by_slug'][$tagSlug] = $newTagData;
                if ($normalizedMissingTagName !== '') {
                    $targetTagLookup['by_name'][$normalizedMissingTagName] = $newTagData;
                }
                if (!in_array($newTagId, $resolvedTagIds, true)) {
                    $resolvedTagIds[] = $newTagId;
                }
            }
        }

        $validTagIds = $resolvedTagIds;
    }

    $publishAtSql = null;
    if ($publishAt !== '') {
        $publishAtSql = validateDateTimeLocal($publishAt);
        if ($publishAtSql === null) {
            $redirectToForm($id, $blogId, 'publish_at');
        }
    }

    $unpublishAt = $textField('unpublish_at');
    $unpublishAtSql = null;
    if ($unpublishAt !== '') {
        $unpublishAtSql = validateDateTimeLocal($unpublishAt);
        if ($unpublishAtSql === null) {
            $redirectToForm($id, $blogId, 'unpublish_at');
        }
    }
    if ($publishAtSql !== null && $unpublishAtSql !== null && $unpublishAtSql <= $publishAtSql) {
        $redirectToForm($id, $blogId, 'publish_range');
    }

    if (koraUploadHasFile($_FILES['image'] ?? null)) {
        $articleImageUpload = uploadArticleImage(
            is_array($_FILES['image'] ?? null) ? $_FILES['image'] : [],
            $existingArticle ? (string)($existingArticle['image_file'] ?? '') : ''
        );
        if ((string)$articleImageUpload['error'] !== '') {
            $redirectToForm($id, $blogId, 'image_upload');
        }
        if (!empty($articleImageUpload['uploaded'])) {
            $imageFile = (string)$articleImageUpload['filename'];
        }
    } elseif (isset($_POST['image_delete']) && $_POST['image_delete'] === '1' && $existingArticle) {
        $imageFile = '';
    }

    if ($existingArticle) {
        $oldData = array_intersect_key($existingArticle, array_flip([
            'title', 'slug', 'perex', 'content', 'publish_at', 'unpublish_at', 'meta_title', 'meta_description', 'admin_note',
        ]));
        if ($oldData) {
            saveRevision($pdo, 'article', $id, $oldData, [
                'title' => $title,
                'slug' => $slug,
                'perex' => $perex,
                'content' => $content,
                'publish_at' => $publishAtSql,
                'unpublish_at' => $unpublishAtSql,
                'meta_title' => $metaTitle,
                'meta_description' => $metaDescription,
                'admin_note' => $adminNote,
            ]);
        }

        $requestedStatus = $textField('article_status');
        if (!in_array($requestedStatus, ['draft', 'pending', 'published'], true)) {
            $requestedStatus = $existingArticle['status'];
        }
        if ($requestedStatus === 'published' && !currentUserHasCapability('blog_approve')) {
            $requestedStatus = ($existingArticle['status'] === 'published') ? 'published' : 'pending';
        }
        $status = $requestedStatus;

        // Při první publikaci (draft/pending → published) aktualizovat created_at na čas publikace
        $publishingNow = $status === 'published' && $existingArticle['status'] !== 'published';
        $setClauses = "title=?, slug=?, perex=?, content=?, category_id=?, comments_enabled=?, is_featured_in_blog=?, publish_at=?, unpublish_at=?, meta_title=?, meta_description=?, admin_note=?, author_id=COALESCE(author_id, ?), blog_id=?, status=?, updated_at=NOW()";
        if ($publishingNow) {
            $setClauses .= ", created_at=NOW()";
        }
        $params = [$title, $slug, $perex, $content, $categoryId, $commentsEnabled, $isFeaturedInBlog, $publishAtSql, $unpublishAtSql, $metaTitle, $metaDescription, $adminNote, currentUserId(), $blogId, $status];
        if ($imageFile !== null) {
            $setClauses .= ", image_file=?";
            $params[] = $imageFile;
        }
        $params[] = $id;
        $pdo->prepare("UPDATE cms_articles SET {$setClauses} WHERE id = ?")->execute($params);
        if ($isFeaturedInBlog === 1) {
            $pdo->prepare(
                "UPDATE cms_articles
                 SET is_featured_in_blog = 0
                 WHERE blog_id = ? AND id <> ?"
            )->execute([$blogId, $id]);
        }
        $updatedArticleForRedirect = $existingArticle;
        $updatedArticleForRedirect['title'] = $title;
        $updatedArticleForRedirect['slug'] = $slug;
        $updatedArticleForRedirect['blog_id'] = $blogId;
        $updatedArticleForRedirect['status'] = $status;
        $updatedArticleForRedirect['publish_at'] = $publishAtSql;
        $updatedArticleForRedirect['unpublish_at'] = $unpublishAtSql;
        $updatedArticleForRedirect['deleted_at'] = null;
        if (blogArticleIsPubliclyReachable($existingArticle) && blogArticleIsPubliclyReachable($updatedArticleForRedirect)) {
            moveArticleRedirect($pdo, articlePublicPath($existingArticle), articlePublicPath($updatedArticleForRedirect));
        }
        logAction('article_edit', "id={$id} title={$title} slug={$slug} status={$status}");
    } else {
        $previewToken = generateArticlePreviewToken();
        $authorId = currentUserId();
        $requestedStatus = $textField('article_status');
        if (!in_array($requestedStatus, ['draft', 'pending', 'published'], true)) {
            $requestedStatus = 'draft';
        }
        // Non-approvers cannot directly publish
        if ($requestedStatus === 'published' && !currentUserHasCapability('blog_approve')) {
            $requestedStatus = 'pending';
        }
        $status = $requestedStatus;
        $pdo->prepare(
            "INSERT INTO cms_articles
             (title, slug, perex, content, category_id, comments_enabled, is_featured_in_blog, image_file, publish_at, unpublish_at,
              meta_title, meta_description, preview_token, author_id, status, blog_id)
             VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)"
        )->execute([
            $title,
            $slug,
            $perex,
            $content,
            $categoryId,
            $commentsEnabled,
            $isFeaturedInBlog,
            $imageFile ?? '',
            $publishAtSql,
            $unpublishAtSql,
            $metaTitle,
            $metaDescription,
            $previewToken,
            $authorId,
            $status,
            $blogId,
        ]);
        $id = (int)$pdo->lastInsertId();
        logAction('article_add', "id={$id} title={$title} slug={$slug} status={$status}");
    }

    if ($isFeaturedInBlog === 1 && !$existingArticle) {
        $pdo->prepare(
            "UPDATE cms_articles
             SET is_featured_in_blog = 0
             WHERE blog_id = ? AND id <> ?"
        )->execute([$blogId, $id]);
    }

    $pdo->prepare("DELETE FROM cms_article_tags WHERE article_id = ?")->execute([$id]);
    if ($validTagIds !== []) {
        $insertTag = $pdo->prepare("INSERT IGNORE INTO cms_article_tags (article_id, tag_id) VALUES (?, ?)");
        foreach ($validTagIds as $tagId) {
            $insertTag->execute([$id, $tagId]);
        }
    }

    saveArticleRelatedArticles($pdo, $id, $relatedArticleIds);
    if ($articleIsMovingToAnotherBlog) {
        removeCrossBlogArticleLinks($pdo, [(int)$id]);
    }
    saveArticleSeriesMemberships($pdo, $id, $blogId, $seriesIds);

    $pdo->commit();
} catch (\Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    if ($imageFile !== null && $imageFile !== '') {
        deleteUnusedArticleImageFile($pdo, $imageFile);
    }
    koraLog('warning', 'admin article save failed', [
        'article_id' => $id,
        'blog_id' => $blogId,
        'exception' => $e,
    ]);
    $redirectToForm($originalId, $blogId, $e instanceof DomainException && $e->getMessage() === 'article_redirect_conflict' ? 'redirect_conflict' : 'save_failed');
}

adminEditorFormFlashTake('article', $originalId, $blogId);
if ($imageFile !== null && !empty($existingArticle['image_file'])) {
    deleteUnusedArticleImageFile($pdo, (string)$existingArticle['image_file']);
}
if ($status === 'pending' && ($existingArticle['status'] ?? '') !== 'pending') {
    notifyPendingContent('Článek', $title, '/admin/blog.php');
}

// Uvolnění zámku obsahu po úspěšném uložení
if ($existingArticle !== null) {
    releaseContentLock('article', $id);
}

header('Location: ' . $redirect);
exit;
