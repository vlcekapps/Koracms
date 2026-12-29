<?php
/**
 * Koš – přehled smazaného obsahu s možností obnovení nebo trvalého smazání.
 */
require_once __DIR__ . '/layout.php';
requireCapability('content_manage_shared', 'Přístup odepřen.');

$pdo = db_connect();
$success = match ($_GET['ok'] ?? '') {
    'restored' => 'Položka byla obnovena.',
    'purged' => 'Položka byla trvale smazána.',
    default => '',
};
$error = match ($_GET['err'] ?? '') {
    'confirm_purge' => 'Před trvalým smazáním potvrďte, že položku už nebude možné obnovit.',
    'podcast_parent' => 'Nejdřív obnovte podcastový pořad. Epizoda zůstala v Koši.',
    'gallery_parent' => 'Nejdřív obnovte nadřazené album. Položka zůstala v Koši.',
    'gallery_contents' => 'Album stále obsahuje fotografie nebo podalba. Nejdřív je vyřešte v Koši. Album nebylo smazáno.',
    'restore_failed' => 'Položku se nepodařilo obnovit. Zkuste to znovu.',
    'invalid_action' => 'Akci se nepodařilo provést. Vyberte položku z koše znovu.',
    default => '',
};
$purgeConfirmError = ($_GET['err'] ?? '') === 'confirm_purge';
$purgeErrorModule = $purgeConfirmError && is_string($_GET['purge_module'] ?? null) ? trim($_GET['purge_module']) : '';
$purgeErrorItemId = inputInt('get', 'purge_id');
if ($error !== '') {
    $success = '';
}

// Akce: obnovit nebo trvale smazat
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = is_string($_POST['action'] ?? null) ? trim($_POST['action']) : '';
    $module = is_string($_POST['module'] ?? null) ? trim($_POST['module']) : '';
    $itemId = inputInt('post', 'id');
    $redirectQuery = 'err=invalid_action';

    $moduleConfig = [
        'articles'       => ['table' => 'cms_articles',       'label' => 'Článek'],
        'news'           => ['table' => 'cms_news',           'label' => 'Novinka'],
        'pages'          => ['table' => 'cms_pages',          'label' => 'Stránka'],
        'events'         => ['table' => 'cms_events',         'label' => 'Událost'],
        'faq'            => ['table' => 'cms_faqs',           'label' => 'Znalostní báze'],
        'board'          => ['table' => 'cms_board',          'label' => 'Úřední deska'],
        'downloads'      => ['table' => 'cms_downloads',      'label' => 'Soubor ke stažení'],
        'food_cards'     => ['table' => 'cms_food_cards',     'label' => 'Jídelní lístek'],
        'podcasts'       => ['table' => 'cms_podcasts',       'label' => 'Podcast – epizoda'],
        'podcast_shows'  => ['table' => 'cms_podcast_shows',  'label' => 'Podcast – pořad'],
        'gallery_albums' => ['table' => 'cms_gallery_albums', 'label' => 'Galerie – album'],
        'gallery_photos' => ['table' => 'cms_gallery_photos', 'label' => 'Galerie – fotografie'],
        'polls'          => ['table' => 'cms_polls',          'label' => 'Anketa'],
        'places'        => ['table' => 'cms_places',         'label' => 'Místo'],
    ];

    if ($itemId !== null && isset($moduleConfig[$module])) {
        $cfg = $moduleConfig[$module];
        if ($action === 'restore' && $module === 'board') {
            $restoredBoardNotice = null;
            try {
                $pdo->beginTransaction();
                $restoreBoardStmt = $pdo->prepare('SELECT * FROM cms_board WHERE id = ? AND deleted_at IS NOT NULL FOR UPDATE');
                $restoreBoardStmt->execute([$itemId]);
                $previousBoardDocument = $restoreBoardStmt->fetch() ?: null;
                if ($previousBoardDocument === null) {
                    throw new RuntimeException('Položka vývěsky již není v Koši.');
                }
                $restoreBoardUpdate = $pdo->prepare('UPDATE cms_board SET deleted_at = NULL WHERE id = ? AND deleted_at IS NOT NULL');
                $restoreBoardUpdate->execute([$itemId]);
                if ($restoreBoardUpdate->rowCount() !== 1) {
                    throw new RuntimeException('Položku vývěsky se nepodařilo obnovit.');
                }
                $updatedBoardDocument = $previousBoardDocument;
                $updatedBoardDocument['deleted_at'] = null;
                recordBoardPublicationEvent($pdo, $updatedBoardDocument, 'restored', currentUserId(), true);
                if (shouldSendBoardPublicationNotice($previousBoardDocument, $updatedBoardDocument, (string)$pdo->query('SELECT NOW()')->fetchColumn())) {
                    $restoredBoardNotice = $updatedBoardDocument;
                }
                logAction('trash_restore', "module={$module} id={$itemId}");
                $pdo->commit();
                $redirectQuery = 'ok=restored';
            } catch (Throwable $exception) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $redirectQuery = 'err=invalid_action';
                koraLog('warning', 'board restore failed', ['board_id' => $itemId, 'exception' => $exception]);
            }
            if ($redirectQuery === 'ok=restored' && $restoredBoardNotice !== null) {
                try {
                    $sentNotifications = notifyBoardSubscribers($pdo, $restoredBoardNotice);
                    if ($sentNotifications > 0) {
                        logAction('board_notify', "id={$itemId} sent={$sentNotifications}");
                    }
                } catch (Throwable $exception) {
                    koraLog('warning', 'board restore notification failed', ['board_id' => $itemId, 'exception' => $exception]);
                }
            }
        } elseif ($action === 'restore' && in_array($module, ['gallery_albums', 'gallery_photos', 'podcasts'], true)) {
            $parentColumn = match ($module) {
                'podcasts' => 'show_id',
                'gallery_albums' => 'parent_id',
                default => 'album_id',
            };
            $parentTable = $module === 'podcasts' ? 'cms_podcast_shows' : 'cms_gallery_albums';
            try {
                $pdo->beginTransaction();
                $entry = $pdo->prepare("SELECT {$parentColumn} AS parent_id FROM {$cfg['table']} WHERE id = ? AND deleted_at IS NOT NULL FOR UPDATE");
                $entry->execute([$itemId]);
                $row = $entry->fetch();
                if (!$row) {
                    $pdo->rollBack();
                } else {
                    $parent = $pdo->prepare("SELECT id FROM {$parentTable} WHERE id = ? AND deleted_at IS NULL FOR UPDATE");
                    $parent->execute([$row['parent_id']]);
                    if (($module === 'podcasts' || $row['parent_id'] !== null) && $parent->fetchColumn() === false) {
                        $pdo->rollBack();
                        $redirectQuery = $module === 'podcasts' ? 'err=podcast_parent' : 'err=gallery_parent';
                    } else {
                        $restoreChild = $pdo->prepare("UPDATE {$cfg['table']} SET deleted_at = NULL WHERE id = ? AND deleted_at IS NOT NULL");
                        $restoreChild->execute([$itemId]);
                        if ($restoreChild->rowCount() !== 1) {
                            throw new RuntimeException('Podřízenou položku se nepodařilo obnovit.');
                        }
                        $pdo->commit();
                        logAction('trash_restore', "module={$module} id={$itemId}");
                        $redirectQuery = 'ok=restored';
                    }
                }
            } catch (Throwable $exception) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $redirectQuery = 'err=restore_failed';
                koraLog('warning', 'Child item restore failed', ['exception' => $exception, 'id' => $itemId]);
            }
        } elseif ($action === 'restore') {
            try {
                if ($module === 'pages') {
                    $pdo->beginTransaction();
                }
                $restoreStmt = $pdo->prepare("UPDATE {$cfg['table']} SET deleted_at = NULL WHERE id = ? AND deleted_at IS NOT NULL");
                $restoreStmt->execute([$itemId]);
                if ($restoreStmt->rowCount() === 1) {
                    if ($module === 'pages') {
                        // Při přesunu do Koše se původní pozice mohla přidělit jiné stránce nebo odkazu.
                        $scope = $pdo->prepare('SELECT blog_id FROM cms_pages WHERE id = ?');
                        $scope->execute([$itemId]);
                        $blogId = $scope->fetchColumn();
                        if ($blogId === null) {
                            normalizePageNavigationOrder($pdo);
                        } else {
                            normalizeBlogPageNavigationOrder($pdo, (int)$blogId);
                        }
                        $pdo->commit();
                    }
                    logAction('trash_restore', "module={$module} id={$itemId}");
                    $redirectQuery = 'ok=restored';
                } elseif ($module === 'pages') {
                    $pdo->rollBack();
                }
            } catch (Throwable $exception) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $redirectQuery = 'err=restore_failed';
                koraLog('warning', 'trash restore failed', ['module' => $module, 'id' => $itemId, 'exception' => $exception]);
            }
        } elseif ($action === 'purge') {
            $confirmedPermanentDelete = isset($_POST['confirm_permanent_delete'])
                && $_POST['confirm_permanent_delete'] === '1';
            if (!$confirmedPermanentDelete) {
                $redirectQuery = http_build_query([
                    'err' => 'confirm_purge',
                    'purge_module' => $module,
                    'purge_id' => $itemId,
                ]);
            } else {
                $genericPurge = !in_array($module, ['places', 'articles', 'polls'], true);
                $purgedEventImageFile = '';
                $purgedBoardFiles = [];
                $purgedDownload = [];
                $purgedGalleryFile = '';
                $podcastFiles = [];
                try {
                    if ($genericPurge) {
                        $pdo->beginTransaction();
                        $purgeItemStmt = $pdo->prepare("SELECT id FROM {$cfg['table']} WHERE id = ? AND deleted_at IS NOT NULL FOR UPDATE");
                        $purgeItemStmt->execute([$itemId]);
                        if ($purgeItemStmt->fetchColumn() === false) {
                            $pdo->rollBack();
                            header('Location: ' . BASE_URL . '/admin/trash.php?err=invalid_action');
                            exit;
                        }
                    }
                    if ($module === 'places') {
                        $placeImageFile = '';
                        try {
                            $pdo->beginTransaction();
                            $placeStmt = $pdo->prepare(
                                "SELECT id, slug, image_file
                             FROM cms_places
                             WHERE id = ? AND deleted_at IS NOT NULL
                             FOR UPDATE"
                            );
                            $placeStmt->execute([$itemId]);
                            $place = $placeStmt->fetch() ?: null;
                            if (!$place) {
                                $pdo->rollBack();
                                $redirectQuery = 'err=invalid_action';
                            } else {
                                $placeImageFile = trim((string)($place['image_file'] ?? ''));
                                deleteRedirectsTargetingPath($pdo, placePublicPath($place));
                                $pdo->prepare("UPDATE cms_events SET place_id = NULL WHERE place_id = ?")->execute([$itemId]);
                                $pdo->prepare("DELETE FROM cms_revisions WHERE entity_type = 'place' AND entity_id = ?")->execute([$itemId]);
                                $deletePlaceStmt = $pdo->prepare("DELETE FROM cms_places WHERE id = ? AND deleted_at IS NOT NULL");
                                $deletePlaceStmt->execute([$itemId]);
                                if ($deletePlaceStmt->rowCount() !== 1) {
                                    throw new RuntimeException('Místo se nepodařilo trvale smazat.');
                                }
                                logAction('trash_purge', "module={$module} id={$itemId}");
                                $pdo->commit();
                                if ($placeImageFile !== '') {
                                    deleteUnusedPlaceImageFile($pdo, $placeImageFile);
                                }
                                $redirectQuery = 'ok=purged';
                            }
                        } catch (Throwable $e) {
                            if ($pdo->inTransaction()) {
                                $pdo->rollBack();
                            }
                            koraLog('warning', 'place trash purge failed', [
                                'operation' => 'place_trash_purge',
                                'place_id' => $itemId,
                                'exception' => $e,
                            ]);
                            $redirectQuery = 'err=invalid_action';
                        }
                    } elseif ($module === 'articles') {
                        $articleImageFile = '';
                        try {
                            $pdo->beginTransaction();
                            $articleStmt = $pdo->prepare(
                                "SELECT a.id, a.slug, a.blog_id, a.image_file, b.slug AS blog_slug
                             FROM cms_articles a
                             INNER JOIN cms_blogs b ON b.id = a.blog_id
                             WHERE a.id = ? AND a.deleted_at IS NOT NULL
                             FOR UPDATE"
                            );
                            $articleStmt->execute([$itemId]);
                            $articleForPurge = $articleStmt->fetch() ?: null;
                            if (!$articleForPurge) {
                                $pdo->rollBack();
                                $redirectQuery = 'err=invalid_action';
                            } else {
                                $articleImageFile = trim((string)($articleForPurge['image_file'] ?? ''));
                                deleteRedirectsTargetingPath($pdo, articlePublicPath($articleForPurge));
                                $pdo->prepare("DELETE FROM cms_article_tags WHERE article_id = ?")->execute([$itemId]);
                                $pdo->prepare("DELETE FROM cms_article_related WHERE article_id = ? OR related_article_id = ?")->execute([$itemId, $itemId]);
                                $pdo->prepare("DELETE FROM cms_blog_series_items WHERE article_id = ?")->execute([$itemId]);
                                $pdo->prepare("DELETE FROM cms_comments WHERE article_id = ?")->execute([$itemId]);
                                $pdo->prepare("DELETE FROM cms_content_locks WHERE entity_type = 'article' AND entity_id = ?")->execute([$itemId]);
                                $pdo->prepare("DELETE FROM cms_revisions WHERE entity_type = 'article' AND entity_id = ?")->execute([$itemId]);
                                $deleteArticleStmt = $pdo->prepare("DELETE FROM cms_articles WHERE id = ? AND deleted_at IS NOT NULL");
                                $deleteArticleStmt->execute([$itemId]);
                                if ($deleteArticleStmt->rowCount() !== 1) {
                                    throw new RuntimeException('Článek se nepodařilo trvale smazat.');
                                }
                                logAction('trash_purge', "module={$module} id={$itemId}");
                                $pdo->commit();
                                if ($articleImageFile !== '') {
                                    deleteUnusedArticleImageFile($pdo, $articleImageFile);
                                }
                                $redirectQuery = 'ok=purged';
                            }
                        } catch (Throwable $e) {
                            if ($pdo->inTransaction()) {
                                $pdo->rollBack();
                            }
                            koraLog('warning', 'article trash purge failed', [
                                'operation' => 'article_trash_purge',
                                'article_id' => $itemId,
                                'exception' => $e,
                            ]);
                            $redirectQuery = 'err=invalid_action';
                        }
                    } elseif ($module === 'polls') {
                        try {
                            if (pollDeletePermanently($pdo, $itemId)) {
                                logAction('trash_purge', "module={$module} id={$itemId}");
                                $redirectQuery = 'ok=purged';
                            }
                        } catch (Throwable $e) {
                            koraLog('warning', 'poll permanent deletion failed', ['poll_id' => $itemId, 'exception' => $e]);
                        }
                    } elseif ($module === 'faq' || $module === 'news') {
                        $contentStmt = $pdo->prepare("SELECT id, slug FROM {$cfg['table']} WHERE id = ?");
                        $contentStmt->execute([$itemId]);
                        $trashedContent = $contentStmt->fetch();
                        $path = $module === 'faq' ? faqPublicPath($trashedContent) : newsPublicPath($trashedContent);
                        deleteRedirectsTargetingPath($pdo, $path, true);
                        $pdo->prepare('DELETE FROM cms_revisions WHERE entity_type = ? AND entity_id = ?')->execute([$module, $itemId]);
                        if ($module === 'faq') {
                            $pdo->prepare('DELETE FROM cms_faq_feedback WHERE faq_id = ?')->execute([$itemId]);
                        } else {
                            $pdo->prepare("DELETE FROM cms_content_locks WHERE entity_type = 'news' AND entity_id = ?")->execute([$itemId]);
                        }
                    } elseif ($module === 'pages') {
                        $pageStmt = $pdo->prepare('SELECT id, slug, blog_id FROM cms_pages WHERE id = ?');
                        $pageStmt->execute([$itemId]);
                        $trashedPage = $pageStmt->fetch();
                        if (empty($trashedPage['blog_id']) || pageBlogContext($trashedPage)) {
                            deleteRedirectsTargetingPath($pdo, pagePublicPath($trashedPage), true);
                        }
                        $pdo->prepare("DELETE FROM cms_revisions WHERE entity_type = 'page' AND entity_id = ?")->execute([$itemId]);
                        $pdo->prepare("DELETE FROM cms_content_locks WHERE entity_type = 'page' AND entity_id = ?")->execute([$itemId]);
                    } elseif ($module === 'events') {
                        $imageStmt = $pdo->prepare('SELECT id, slug, image_file FROM cms_events WHERE id = ?');
                        $imageStmt->execute([$itemId]);
                        $trashedEvent = $imageStmt->fetch();
                        $purgedEventImageFile = (string)$trashedEvent['image_file'];
                        deleteRedirectsTargetingPath($pdo, eventPublicPath($trashedEvent), true);
                        $pdo->prepare("DELETE FROM cms_content_locks WHERE entity_type = 'event' AND entity_id = ?")->execute([$itemId]);
                        $pdo->prepare("DELETE FROM cms_revisions WHERE entity_type = 'event' AND entity_id = ?")->execute([$itemId]);
                    } elseif ($module === 'downloads') {
                        $downloadStmt = $pdo->prepare('SELECT id, slug, filename, image_file FROM cms_downloads WHERE id = ?');
                        $downloadStmt->execute([$itemId]);
                        $purgedDownload = $downloadStmt->fetch();
                        deleteRedirectsTargetingPath($pdo, downloadPublicPath($purgedDownload), true);
                        $pdo->prepare("DELETE FROM cms_revisions WHERE entity_type = 'download' AND entity_id = ?")->execute([$itemId]);
                    } elseif ($module === 'food_cards') {
                        $cardStmt = $pdo->prepare('SELECT id, slug FROM cms_food_cards WHERE id = ?');
                        $cardStmt->execute([$itemId]);
                        deleteRedirectsTargetingPath($pdo, foodCardPublicPath($cardStmt->fetch()), true);
                        $orderIds = $pdo->prepare("SELECT id FROM cms_food_orders WHERE card_id = ?");
                        $orderIds->execute([$itemId]);
                        $foodOrderIds = array_map('intval', array_column($orderIds->fetchAll(), 'id'));
                        if ($foodOrderIds !== []) {
                            $foodOrderPlaceholders = implode(',', array_fill(0, count($foodOrderIds), '?'));
                            $pdo->prepare("DELETE FROM cms_food_order_items WHERE order_id IN ({$foodOrderPlaceholders})")->execute($foodOrderIds);
                        }
                        $pdo->prepare("DELETE FROM cms_food_orders WHERE card_id = ?")->execute([$itemId]);
                        $pdo->prepare("DELETE FROM cms_food_item_variants WHERE card_id = ?")->execute([$itemId]);
                        $pdo->prepare("DELETE FROM cms_food_items WHERE card_id = ?")->execute([$itemId]);
                        $pdo->prepare("DELETE FROM cms_food_sections WHERE card_id = ?")->execute([$itemId]);
                        $pdo->prepare("DELETE FROM cms_revisions WHERE entity_type = 'food' AND entity_id = ?")->execute([$itemId]);
                    } elseif ($module === 'podcasts') {
                        $episode = $pdo->prepare("SELECT p.id, p.slug, p.audio_file, p.image_file, s.slug AS show_slug
                            FROM cms_podcasts p LEFT JOIN cms_podcast_shows s ON s.id = p.show_id WHERE p.id = ?");
                        $episode->execute([$itemId]);
                        if ($removed = $episode->fetch()) {
                            $podcastFiles[] = ['audio_file' => $removed['audio_file'], 'image_file' => $removed['image_file']];
                            if (!empty($removed['show_slug'])) {
                                deleteRedirectsTargetingPath($pdo, podcastEpisodePublicPath($removed), true);
                            }
                        }
                        $pdo->prepare("DELETE FROM cms_podcast_chapters WHERE episode_id = ?")->execute([$itemId]);
                        $pdo->prepare("DELETE FROM cms_podcast_people WHERE episode_id = ?")->execute([$itemId]);
                        $pdo->prepare("DELETE FROM cms_revisions WHERE entity_type = 'podcast_episode' AND entity_id = ?")->execute([$itemId]);
                    } elseif ($module === 'podcast_shows') {
                        $showStmt = $pdo->prepare("SELECT id, slug, cover_image FROM cms_podcast_shows WHERE id = ?");
                        $showStmt->execute([$itemId]);
                        $removedShow = $showStmt->fetch();
                        $podcastFiles[] = ['cover_image' => $removedShow['cover_image']];
                        deleteRedirectsTargetingPath($pdo, podcastShowPublicPath($removedShow), true);
                        $episodeIdsStmt = $pdo->prepare("SELECT id, slug, audio_file, image_file FROM cms_podcasts WHERE show_id = ? FOR UPDATE");
                        $episodeIdsStmt->execute([$itemId]);
                        $podcastEpisodeIds = [];
                        foreach ($episodeIdsStmt->fetchAll() as $removed) {
                            $podcastEpisodeIds[] = (int)$removed['id'];
                            $podcastFiles[] = ['audio_file' => $removed['audio_file'], 'image_file' => $removed['image_file']];
                            $removed['show_slug'] = $removedShow['slug'];
                            deleteRedirectsTargetingPath($pdo, podcastEpisodePublicPath($removed), true);
                        }
                        if ($podcastEpisodeIds !== []) {
                            $chapterPlaceholders = implode(',', array_fill(0, count($podcastEpisodeIds), '?'));
                            $pdo->prepare("DELETE FROM cms_podcast_chapters WHERE episode_id IN ({$chapterPlaceholders})")->execute($podcastEpisodeIds);
                            foreach ($podcastEpisodeIds as $podcastEpisodeId) {
                                $pdo->prepare("DELETE FROM cms_revisions WHERE entity_type = 'podcast_episode' AND entity_id = ?")->execute([$podcastEpisodeId]);
                            }
                        }
                        $pdo->prepare("DELETE FROM cms_podcast_people WHERE show_id = ?")->execute([$itemId]);
                        $pdo->prepare("DELETE FROM cms_podcast_platform_links WHERE show_id = ?")->execute([$itemId]);
                        $pdo->prepare("DELETE FROM cms_podcasts WHERE show_id = ?")->execute([$itemId]);
                        $pdo->prepare("DELETE FROM cms_revisions WHERE entity_type = 'podcast_show' AND entity_id = ?")->execute([$itemId]);
                    } elseif ($module === 'gallery_albums') {
                        foreach (['cms_gallery_photos' => 'album_id', 'cms_gallery_albums' => 'parent_id'] as $table => $column) {
                            $child = $pdo->prepare("SELECT id FROM {$table} WHERE {$column} = ? LIMIT 1 FOR UPDATE");
                            $child->execute([$itemId]);
                            if ($child->fetchColumn() !== false) {
                                $pdo->rollBack();
                                header('Location: ' . BASE_URL . '/admin/trash.php?err=gallery_contents');
                                exit;
                            }
                        }
                        $album = $pdo->prepare('SELECT id, slug FROM cms_gallery_albums WHERE id = ?');
                        $album->execute([$itemId]);
                        deleteRedirectsTargetingPath($pdo, galleryAlbumPublicPath($album->fetch()), true);
                        $pdo->prepare("DELETE FROM cms_revisions WHERE entity_type = 'gallery_album' AND entity_id = ?")->execute([$itemId]);
                    } elseif ($module === 'gallery_photos') {
                        $photo = $pdo->prepare('SELECT id, slug, filename FROM cms_gallery_photos WHERE id = ?');
                        $photo->execute([$itemId]);
                        $photoRow = $photo->fetch();
                        $purgedGalleryFile = galleryStoredFilename((string)$photoRow['filename']);
                        deleteRedirectsTargetingPath($pdo, galleryPhotoPublicPath($photoRow), true);
                        $pdo->prepare('UPDATE cms_gallery_albums SET cover_photo_id = NULL WHERE cover_photo_id = ?')->execute([$itemId]);
                        $pdo->prepare("DELETE FROM cms_revisions WHERE entity_type = 'gallery_photo' AND entity_id = ?")->execute([$itemId]);
                    } elseif ($module === 'board') {
                        $boardRedirectStmt = $pdo->prepare(
                            "SELECT id, slug, filename, image_file
                         FROM cms_board
                         WHERE id = ?
                         LIMIT 1"
                        );
                        $boardRedirectStmt->execute([$itemId]);
                        $boardForRedirectCleanup = $boardRedirectStmt->fetch() ?: null;
                        if ($boardForRedirectCleanup) {
                            $purgedBoardFiles = $boardForRedirectCleanup;
                            deleteRedirectsTargetingPath($pdo, boardPublicPath($boardForRedirectCleanup), true);
                        }
                        $pdo->prepare("DELETE FROM cms_board_publication_events WHERE board_id = ?")->execute([$itemId]);
                        $pdo->prepare("DELETE FROM cms_content_locks WHERE entity_type = 'board' AND entity_id = ?")->execute([$itemId]);
                        $pdo->prepare("DELETE FROM cms_revisions WHERE entity_type = 'board' AND entity_id = ?")->execute([$itemId]);
                    }
                    if (!in_array($module, ['places', 'articles', 'polls'], true)) {
                        $purgeDeleteStmt = $pdo->prepare("DELETE FROM {$cfg['table']} WHERE id = ? AND deleted_at IS NOT NULL");
                        $purgeDeleteStmt->execute([$itemId]);
                        if ($purgeDeleteStmt->rowCount() !== 1) {
                            throw new RuntimeException('Položku se nepodařilo trvale smazat.');
                        }
                        logAction('trash_purge', "module={$module} id={$itemId}");
                        $pdo->commit();
                        foreach ($podcastFiles as $files) {
                            foreach ($files as $field => $filename) {
                                deleteUnusedPodcastFile($pdo, $field, (string)$filename);
                            }
                        }
                        if ($module === 'events') {
                            deleteUnusedEventImageFile($pdo, $purgedEventImageFile);
                        } elseif ($module === 'board') {
                            deleteUnusedBoardFiles($pdo, $purgedBoardFiles);
                        } elseif ($module === 'downloads') {
                            deleteUnusedDownloadFiles($pdo, $purgedDownload);
                        } elseif ($module === 'gallery_photos' && $purgedGalleryFile !== '') {
                            try {
                                $owner = $pdo->prepare('SELECT id FROM cms_gallery_photos WHERE filename = ? LIMIT 1');
                                $owner->execute([$purgedGalleryFile]);
                                if ($owner->fetchColumn() === false) {
                                    deleteGalleryPhotoFile($purgedGalleryFile);
                                }
                            } catch (Throwable $exception) {
                                koraLog('warning', 'gallery file cleanup failed', ['exception' => $exception, 'id' => $itemId]);
                            }
                        }
                        $redirectQuery = 'ok=purged';
                    }
                } catch (Throwable $e) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    koraLog('warning', 'trash permanent deletion failed', ['module' => $module, 'item_id' => $itemId, 'exception' => $e]);
                    $redirectQuery = 'err=invalid_action';
                }
            }
        }
    }

    header('Location: ' . BASE_URL . '/admin/trash.php?' . $redirectQuery);
    exit;
}

// Načtení smazaných položek
$trashItems = [];
$trashTitleCounts = [];
$unavailableModules = [];

$modules = [
    'articles'       => ['table' => 'cms_articles',       'label' => 'Článek',              'title_col' => 'title',    'edit_url' => 'blog_form.php?id='],
    'news'           => ['table' => 'cms_news',           'label' => 'Novinka',              'title_col' => 'title',    'edit_url' => 'news_form.php?id='],
    'pages'          => ['table' => 'cms_pages',          'label' => 'Stránka',              'title_col' => 'title',    'edit_url' => 'page_form.php?id='],
    'events'         => ['table' => 'cms_events',         'label' => 'Událost',              'title_col' => 'title',    'edit_url' => 'event_form.php?id='],
    'faq'            => ['table' => 'cms_faqs',           'label' => 'Znalostní báze',       'title_col' => 'question', 'edit_url' => 'faq_form.php?id='],
    'board'          => ['table' => 'cms_board',          'label' => 'Úřední deska',         'title_col' => 'title',    'edit_url' => 'board_form.php?id='],
    'downloads'      => ['table' => 'cms_downloads',      'label' => 'Soubor ke stažení',    'title_col' => 'title',    'edit_url' => 'download_form.php?id='],
    'food_cards'     => ['table' => 'cms_food_cards',     'label' => 'Jídelní lístek',       'title_col' => 'title',    'edit_url' => 'food_form.php?id='],
    'podcasts'       => ['table' => 'cms_podcasts',       'label' => 'Podcast – epizoda',    'title_col' => 'title',    'edit_url' => 'podcast_form.php?id='],
    'podcast_shows'  => ['table' => 'cms_podcast_shows',  'label' => 'Podcast – pořad',      'title_col' => 'title',    'edit_url' => 'podcast_show_form.php?id='],
    'gallery_albums' => ['table' => 'cms_gallery_albums', 'label' => 'Galerie – album',      'title_col' => 'name',     'edit_url' => 'gallery_album_form.php?id='],
    'gallery_photos' => ['table' => 'cms_gallery_photos', 'label' => 'Galerie – fotografie', 'title_col' => 'title',    'edit_url' => 'gallery_photo_form.php?id='],
    'polls'          => ['table' => 'cms_polls',          'label' => 'Anketa',               'title_col' => 'question', 'edit_url' => 'polls_form.php?id='],
    'places'        => ['table' => 'cms_places',         'label' => 'Místo',                'title_col' => 'name',     'edit_url' => 'place_form.php?id='],
];

foreach ($modules as $moduleKey => $cfg) {
    try {
        $parentColumn = match ($moduleKey) {
            'gallery_albums' => 'parent_id',
            'gallery_photos' => 'album_id',
            'podcasts' => 'show_id',
            default => 'NULL',
        };
        $stmt = $pdo->query(
            "SELECT id, {$cfg['title_col']} AS title, deleted_at, {$parentColumn} AS parent_id
             FROM {$cfg['table']} WHERE deleted_at IS NOT NULL ORDER BY deleted_at DESC, id"
        );
        foreach ($stmt->fetchAll() as $row) {
            $title = trim((string)$row['title']);
            $trashTitleCounts[$moduleKey][$title] = ($trashTitleCounts[$moduleKey][$title] ?? 0) + 1;
            $trashItems[$moduleKey . '-' . (int)$row['id']] = [
                'module'     => $moduleKey,
                'label'      => $cfg['label'],
                'id'         => (int)$row['id'],
                'title'      => $title,
                'parent_id'  => (int)$row['parent_id'],
                'deleted_at' => (string)$row['deleted_at'],
                'edit_url'   => $cfg['edit_url'] . (int)$row['id'],
            ];
        }
    } catch (\PDOException $e) {
        $unavailableModules[] = $cfg['label'];
        koraLog('warning', 'trash listing failed', ['module' => $moduleKey, 'exception' => $e]);
    }
}

uasort($trashItems, fn ($a, $b) => $b['deleted_at'] <=> $a['deleted_at']);
$purgeErrorKey = $purgeErrorModule . '-' . $purgeErrorItemId;

adminHeader('Koš');
?>
<?php if ($success !== ''): ?><p class="success" role="status"><?= h($success) ?></p><?php endif; ?>
<?php if ($error !== ''): ?><p id="trash-purge-error" class="error" role="alert" aria-atomic="true"><?= h($error) ?></p><?php endif; ?>
<?php if ($purgeConfirmError && isset($trashItems[$purgeErrorKey])): ?>
  <p><a href="#trash-<?= h($purgeErrorKey) ?>-purge-confirm">Přejít k chybějícímu potvrzení: <?= h($trashItems[$purgeErrorKey]['label']) ?> (ID <?= $purgeErrorItemId ?>)</a></p>
<?php endif; ?>
<?php if ($unavailableModules !== []): ?>
  <p class="error" role="alert">Výpis Koše není úplný. Nepodařilo se načíst tyto typy položek: <?= h(implode(', ', $unavailableModules)) ?>. Zkuste stránku načíst znovu.</p>
<?php endif; ?>

<p class="admin-description">Obnova zachová nastavení zveřejnění. Položka se proto může ihned znovu zobrazit na webu. Trvalé smazání je nevratné a před odesláním vyžaduje samostatné potvrzení u konkrétní položky.</p>

<?php if ($trashItems === [] && $unavailableModules === []): ?>
  <p>Koš je prázdný.</p>
<?php elseif ($trashItems !== []): ?>
  <div class="table-responsive" tabindex="0" role="region" aria-labelledby="trash-caption">
  <table>
    <caption id="trash-caption">Smazané položky</caption>
    <thead>
      <tr>
        <th scope="col">Typ</th>
        <th scope="col">Název</th>
        <th scope="col">Smazáno</th>
        <th scope="col">Akce</th>
      </tr>
    </thead>
    <tbody>
    <?php foreach ($trashItems as $itemKey => $item): ?>
      <?php
        $trashItemDomId = 'trash-' . $itemKey;
        $trashItemTitle = $item['title'] !== '' ? $item['title'] : 'Bez názvu';
        if ($item['title'] === '' || $trashTitleCounts[$item['module']][$item['title']] > 1) {
            $trashItemTitle .= ' (ID ' . $item['id'] . ')';
        }
        $trashItemContext = (string)$item['label'] . ' „' . $trashItemTitle . '“';
        $parentKey = ($item['module'] === 'podcasts' ? 'podcast_shows-' : 'gallery_albums-') . $item['parent_id'];
        $parentItem = $item['parent_id'] > 0 ? ($trashItems[$parentKey] ?? null) : null;
        $restoreHint = match ($item['module']) {
            'gallery_albums' => 'Obnoví se jen album. Podalba a fotografie je potřeba obnovit zvlášť.',
            'podcast_shows' => 'S pořadem se vrátí i jeho epizody kromě těch, které jsou samostatně v Koši.',
            'board' => 'Při opětovném zveřejnění mohou odběratelé dostat oznámení.',
            default => '',
        };
        $hasRestoreHint = $parentItem !== null || $restoreHint !== '';
        $purgeReviewId = $trashItemDomId . '-purge-review';
        $purgeImpact = match ($item['module']) {
            'articles' => 'Odstraní se také komentáře, revize, vazby na štítky, série a související články i nesdílený obrázek.',
            'places' => 'Události zůstanou zachované, ale ztratí vazbu na místo. Odstraní se i revize místa a nesdílený obrázek.',
            'faq' => 'Odstraní se také zpětná vazba k této otázce.',
            'food_cards' => 'Odstraní se také sekce, položky, varianty a všechny objednávky tohoto lístku.',
            'polls' => 'Odstraní se také možnosti a všechny hlasy této ankety.',
            'downloads' => 'Odstraní se také nesdílený místní soubor a obrázek položky.',
            'board' => 'Odstraní se také evidence zveřejnění a nesdílené soubory dokumentu.',
            'gallery_albums' => 'Trvale smazat lze pouze prázdné album.',
            'podcast_shows' => 'Trvalým smazáním pořadu odstraníte i všechny epizody včetně těch v koši, kapitoly, osoby, odkazy, revize a nesdílené soubory.',
            'podcasts' => 'Trvalé smazání epizody odstraní kapitoly, osoby, revize a nesdílené soubory.',
            'gallery_photos' => 'Trvalé smazání odstraní i nesdílený originál a náhled.',
            default => '',
        };
        $purgeConfirmField = 'confirm_permanent_delete';
        $purgeConfirmId = $trashItemDomId . '-purge-confirm';
        $purgeConfirmErrorId = $trashItemDomId . '-purge-confirm-error';
        $purgeHasError = $purgeConfirmError
            && $purgeErrorModule === (string)$item['module']
            && $purgeErrorItemId === (int)$item['id'];
        $purgeErrorFields = $purgeHasError ? [$purgeConfirmField] : [];
        ?>
      <tr>
        <td><?= h($item['label']) ?></td>
        <th scope="row"><?= h($trashItemTitle) ?></th>
        <td><time datetime="<?= h(str_replace(' ', 'T', $item['deleted_at'])) ?>"><?= h($item['deleted_at']) ?></time></td>
        <td class="actions admin-trash-actions">
          <form method="post" class="admin-trash-action-form admin-trash-action-form--restore">
            <fieldset class="admin-filter-fieldset">
              <legend class="sr-only">Obnovit položku <?= h($trashItemContext) ?></legend>
              <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
              <input type="hidden" name="module" value="<?= h($item['module']) ?>">
              <input type="hidden" name="id" value="<?= $item['id'] ?>">
              <input type="hidden" name="action" value="restore">
              <?php if ($hasRestoreHint): ?>
                <p id="<?= h($trashItemDomId) ?>-restore-hint" class="admin-description admin-copy--compact">
                  <?php if ($parentItem !== null): ?>
                    Nejdřív obnovte <?= $item['module'] === 'podcasts' ? 'pořad' : 'album' ?>
                    <a href="#trash-<?= h($parentKey) ?>-restore"><?= h($parentItem['title'] !== '' ? $parentItem['title'] : 'Bez názvu') ?> (ID <?= $parentItem['id'] ?>)</a>.
                  <?php endif; ?>
                  <?= h($restoreHint) ?>
                </p>
              <?php endif; ?>
              <button type="submit" id="<?= h($trashItemDomId) ?>-restore" class="btn"<?= $hasRestoreHint ? ' aria-describedby="' . h($trashItemDomId) . '-restore-hint"' : '' ?>>Obnovit<span class="sr-only"> položku <?= h($trashItemContext) ?></span></button>
            </fieldset>
          </form>
          <form method="post" class="admin-trash-action-form admin-trash-action-form--purge"
                autocomplete="off"<?= $purgeHasError ? ' aria-describedby="trash-purge-error"' : '' ?>
                data-confirm="<?= h('Trvale smazat položku ' . $trashItemContext . '? Tuto akci nelze vrátit zpět.') ?>">
            <fieldset class="admin-filter-fieldset">
              <legend class="sr-only">Trvale smazat položku <?= h($trashItemContext) ?></legend>
              <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
              <input type="hidden" name="module" value="<?= h($item['module']) ?>">
              <input type="hidden" name="id" value="<?= $item['id'] ?>">
              <input type="hidden" name="action" value="purge">
              <p id="<?= h($purgeReviewId) ?>" class="admin-description admin-description--muted admin-copy--compact">Zkontrolujte typ, název a datum smazání v tomto řádku. Trvalé smazání nejde vrátit zpět.<?= $purgeImpact !== '' ? ' ' . h($purgeImpact) : '' ?></p>
              <label for="<?= h($purgeConfirmId) ?>" class="admin-checkbox-label">
                <input type="checkbox" id="<?= h($purgeConfirmId) ?>" name="<?= h($purgeConfirmField) ?>" value="1" required aria-required="true"<?= adminFieldAttributes($purgeConfirmField, $purgeErrorFields, [], [$purgeReviewId], $purgeConfirmErrorId) ?>>
                Rozumím, že položku nepůjde obnovit.<span class="sr-only"> <?= h($trashItemContext) ?></span>
              </label>
              <?php adminRenderFieldError($purgeConfirmField, $purgeErrorFields, [], 'Před trvalým smazáním potvrďte, že jste zkontrolovali typ, název a datum smazání této položky.', $purgeConfirmErrorId); ?>
              <button type="submit" class="btn btn-danger">Trvale smazat<span class="sr-only"> položku <?= h($trashItemContext) ?></span></button>
            </fieldset>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  </div>
<?php endif; ?>

<?php adminFooter(); ?>
