<?php

require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../lib/json_transfer.php';
requireCapability('import_export_manage', 'Přístup odepřen. Pro export dat nemáte potřebné oprávnění.');

$requestMethod = requireHttpMethods(['GET', 'HEAD', 'POST']);

if ($requestMethod === 'HEAD') {
    header('Content-Type: text/html; charset=UTF-8');
    sendAdminNoStoreHeaders();
    exit;
}

function renderJsonExportForm(bool $confirmExportError = false, bool $exportFailed = false): void
{
    require_once __DIR__ . '/layout.php';

    $exportErrorFields = $confirmExportError ? ['confirm_json_export'] : [];
    $exportConfirmErrorMessage = 'JSON export nejde stáhnout bez potvrzení kontroly citlivosti exportu. U pole Potvrzení stažení je konkrétní nápověda.';

    adminHeader('Export dat');
    ?>
    <p class="admin-description">
      Připraví JSON export obsahu, nastavení a vybraných provozních metadat CMS pro přenos nebo zálohu.
    </p>

    <?php if ($exportFailed): ?>
      <p class="error" role="alert" aria-atomic="true">Úplný export se nepodařilo vytvořit. Soubor se nestáhl. Zkontrolujte migrace a protokol chyb, potom export opakujte.</p>
    <?php elseif ($confirmExportError): ?>
      <p id="json-export-form-error" class="error" role="alert" aria-atomic="true"><?= h($exportConfirmErrorMessage) ?></p>
    <?php endif; ?>

    <form method="post" novalidate<?= $confirmExportError ? ' aria-describedby="json-export-form-error"' : '' ?>>
      <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
      <fieldset class="admin-fieldset-card">
        <legend>Volitelné části exportu</legend>
        <?php if (currentUserHasCapability('content_manage_shared') && isModuleEnabled('forms')): ?>
          <label for="confirm_export_forms" class="admin-checkbox-label">
            <input type="checkbox" id="confirm_export_forms" name="confirm_export_forms" value="1" aria-describedby="export-forms-help">
            Přidat definice formulářů
          </label>
          <p id="export-forms-help" class="field-help">Zahrne i výchozí hodnoty skrytých polí. Zkontrolujte jejich obsah. Odpovědi, přílohy, nastavení e-mailů, přesměrování a webhooky se nepřenášejí.</p>
        <?php endif; ?>
        <label for="confirm_export_subscriptions" class="admin-checkbox-label">
          <input type="checkbox" id="confirm_export_subscriptions" name="confirm_export_subscriptions" value="1" aria-describedby="export-subscriptions-help">
          Přidat potvrzené odběratele newsletteru a vývěsky
        </label>
        <p id="export-subscriptions-help" class="field-help">Zahrne e-mailové adresy a výběr kategorií vývěsky. Nepřenese čekající odběry ani osobní odkazy pro potvrzení a odhlášení.</p>
        <?php if (isSuperAdmin()): ?>
          <label for="confirm_export_shop" class="admin-checkbox-label">
            <input type="checkbox" id="confirm_export_shop" name="confirm_export_shop" value="1" aria-describedby="export-shop-help">
            Přidat katalog digitálního obchodu
          </label>
          <p id="export-shop-help" class="field-help">Zahrne produkty, kategorie, daňová pravidla a čísla účtů. Bez souborů, objednávek, údajů prodávajícího a klíčů.</p>
        <?php endif; ?>
      </fieldset>
      <fieldset class="admin-fieldset-card">
        <legend>Export dat</legend>
        <p id="json-export-review-help" class="field-help field-help--flush">
          JSON export obsahuje články, stránky, metadata médií, chatové zprávy, komentáře, historii newsletteru a další provozní údaje.
          Z nastavení přenáší jen název a popis webu, označení vývěsky a počty položek na stránku. Nenahrazuje úplnou zálohu.
          U chatu zahrnuje i soukromé dotazy, e-mailové adresy, interní poznámky a historii odpovědí.
          U blogů obsahuje i původní čísla účtů pro evidenci. Import z nich neobnoví práva ani zakladatele.
          Články a stránky v koši, jejich vazby a komentáře v koši se nepřenesou. Termíny zveřejnění a stažení stránek se zachovají.
          Heslo administrátora, osobní rezervace a historie rezervací se neexportují, přesto soubor ukládejte jen do oprávněného a bezpečného úložiště.
        </p>
        <label for="confirm_json_export" class="admin-checkbox-label">
          <input type="checkbox" id="confirm_json_export" name="confirm_json_export" value="1" required aria-required="true"<?= adminFieldAttributes('confirm_json_export', $exportErrorFields, [], ['json-export-review-help'], 'confirm-json-export-error') ?>>
          Potvrzuji, že jsem zkontroloval(a) citlivost JSON exportu a mám oprávnění jej stáhnout.
        </label>
        <?php adminRenderFieldError('confirm_json_export', $exportErrorFields, [], 'Před stažením JSON exportu potvrďte, že rozumíte citlivosti exportovaných dat a máte oprávnění soubor stáhnout.', 'confirm-json-export-error'); ?>
        <div class="admin-field-row">
          <button type="submit" class="btn" data-confirm="Stáhnout JSON export CMS? Soubor může obsahovat osobní a provozní údaje.">Stáhnout JSON export</button>
        </div>
      </fieldset>
    </form>

    <p><a href="import.php"><span aria-hidden="true">←</span> Zpět na Import / Export dat</a></p>
    <?php
    adminFooter();
}

if ($requestMethod !== 'POST') {
    renderJsonExportForm();
    exit;
}

verifyCsrf();
$confirmJsonExport = ($_POST['confirm_json_export'] ?? null) === '1';
if (!$confirmJsonExport) {
    renderJsonExportForm(true);
    exit;
}

$pdo = db_connect();

$data = [
    'exported_at' => date('c'),
    'site'        => 'cms',
    'version'     => 12,
];

$tables = [
    'shop_categories' => 'SELECT id,name,slug,description,is_active,sort_order FROM cms_shop_categories',
    'shop_products' => 'SELECT id,category_id,title,slug,description,requirements,license_text,update_policy,price_cents,tax_class FROM cms_shop_products',
    'shop_tax_rules' => 'SELECT country_code,country_name,general_rate_bp,publication_rate_bp,tax_note FROM cms_shop_tax_rules',
    'shop_payment_methods' => 'SELECT name,account_number,iban FROM cms_shop_payment_methods',
    'categories'  => "SELECT id, name, slug, blog_id, parent_id, description, meta_title, meta_description, created_at, updated_at FROM cms_categories",
    'blogs'       => "SELECT id, name, slug, description, intro_content, logo_file, logo_alt_text, meta_title, meta_description,
                             rss_subtitle, comments_default, feed_item_limit, sort_order, show_in_nav,
                             created_by_user_id, (team_restricted <> 0 OR EXISTS
                                (SELECT 1 FROM cms_blog_members m WHERE m.blog_id = cms_blogs.id)) AS team_restricted,
                             created_at, updated_at
                      FROM cms_blogs",
    'blog_members' => "SELECT blog_id, user_id, member_role, created_at FROM cms_blog_members",
    'blog_slug_redirects' => "SELECT blog_id, old_slug, created_at FROM cms_blog_slug_redirects",
    'articles'    => "SELECT id, title, slug, perex, content, category_id, blog_id, comments_enabled, image_file,
                             meta_title, meta_description, publish_at, unpublish_at, admin_note, is_featured_in_blog,
                             status, created_at FROM cms_articles WHERE deleted_at IS NULL",
    'article_tags' => "SELECT atg.article_id, atg.tag_id FROM cms_article_tags atg
                       JOIN cms_articles a ON a.id = atg.article_id AND a.deleted_at IS NULL
                       JOIN cms_tags t ON t.id = atg.tag_id AND t.blog_id = a.blog_id",
    'article_related' => "SELECT r.article_id, r.related_article_id, r.sort_order, r.created_at FROM cms_article_related r
                          JOIN cms_articles a ON a.id = r.article_id AND a.deleted_at IS NULL
                          JOIN cms_articles b ON b.id = r.related_article_id AND b.deleted_at IS NULL AND b.blog_id = a.blog_id
                          WHERE a.id <> b.id",
    'blog_series' => "SELECT id, blog_id, title, slug, description, is_active, sort_order, created_at, updated_at FROM cms_blog_series",
    'blog_series_items' => "SELECT i.series_id, i.article_id, i.sort_order, i.created_at FROM cms_blog_series_items i
                            JOIN cms_articles a ON a.id = i.article_id AND a.deleted_at IS NULL
                            JOIN cms_blog_series s ON s.id = i.series_id AND s.blog_id = a.blog_id",
    'tags'        => "SELECT id, name, slug, blog_id, description, meta_title, meta_description, created_at, updated_at FROM cms_tags",
    'pages'       => "SELECT id, title, slug, content, blog_id, blog_nav_order, show_in_nav, nav_order,
                             is_published, status, publish_at, unpublish_at, admin_note, created_at
                      FROM cms_pages WHERE deleted_at IS NULL",
    'nav_links'   => "SELECT id, blog_id, title, url, alt_text, target_blank, is_active, nav_order, created_at, updated_at
                      FROM cms_nav_links",
    'news'          => "SELECT id, title, slug, content, author_id, status, created_at, updated_at,
                               publish_at, unpublish_at, admin_note, meta_title, meta_description, deleted_at
                        FROM cms_news",
    'chat_topics'   => "SELECT id, name, slug, description, is_active, sort_order, created_at, updated_at
                        FROM cms_chat_topics",
    'chat'          => "SELECT id, topic_id, topic_label, conversation_type, reference_code,
                               name, email, web, message, status, public_visibility,
                               is_pinned, pinned_until, pinned_at, pinned_by_user_id,
                               approved_at, approved_by_user_id,
                               internal_note, replied_at, replied_by_user_id, replied_subject, replied_to_email, replied_body,
                               created_at, updated_at
                        FROM cms_chat",
    'chat_replies'  => "SELECT id, chat_id, name, email, message, status, approved_at, approved_by_user_id, created_at, updated_at
                        FROM cms_chat_replies",
    'chat_history'  => "SELECT id, chat_id, actor_user_id, event_type, message, created_at
                        FROM cms_chat_history",
    'contact_topics' => "SELECT id, name, slug, description, recipient_email, is_active, sort_order, created_at, updated_at
                         FROM cms_contact_topics",
    'event_types'   => "SELECT id, legacy_key, title, slug, description, meta_title, meta_description,
                               is_active, sort_order, created_at, updated_at
                        FROM cms_event_types",
    'events'        => "SELECT id, title, slug, event_kind, event_type_id, place_id, recurrence_group_id,
                               excerpt, description, program_note, location,
                               organizer_name, organizer_email, registration_url, price_note, accessibility_note,
                               image_file, event_date, event_end, is_published, status, publish_at, unpublish_at, admin_note, deleted_at,
                               created_at, updated_at FROM cms_events",
    'places'        => "SELECT id, name, slug, place_kind, excerpt, description, url, image_file, category,
                               address, locality, latitude, longitude, contact_phone, contact_email,
                               opening_hours, meta_title, meta_description, is_published, sort_order, status, deleted_at, created_at, updated_at
                               FROM cms_places",
    'gallery_albums' => "SELECT id, parent_id, name, slug, description, cover_photo_id,
                               default_credit, default_license_label, default_license_url,
                               status, is_published, deleted_at, created_at, updated_at
                               FROM cms_gallery_albums WHERE deleted_at IS NULL",
    'gallery_photos' => "SELECT id, album_id, filename, title, slug, alt_text, caption, description,
                               credit, license_label, license_url, taken_at, location_label, sort_order, status, is_published, deleted_at, created_at
                               FROM cms_gallery_photos WHERE deleted_at IS NULL",
    'media_collections' => "SELECT id, name, slug, description, default_visibility, default_credit,
                                   default_license_label, default_license_url, sort_order, created_at, updated_at
                            FROM cms_media_collections",
    'media'         => "SELECT id, filename, original_name, mime_type, file_size, folder, collection_id,
                               alt_text, caption, description, credit, license_label, license_url,
                               visibility, uploaded_by, created_at, updated_at
                        FROM cms_media",
    'appmarket_apps' => "SELECT id, name, slug, package_id, short_description, description, icon_media_id,
                                website_url, support_url, privacy_url, license_label, status, is_featured,
                                sort_order, created_at, updated_at
                         FROM cms_appmarket_apps",
    'appmarket_certificates' => "SELECT id, app_id, fingerprint_sha256, subject_dn, serial_number,
                                        valid_from, valid_to, is_active, notes, created_at, updated_at
                                 FROM cms_appmarket_certificates",
    'appmarket_releases' => "SELECT id, app_id, version_name, version_code, release_notes, min_sdk, target_sdk,
                                    platform, system_requirements, file_original_name, file_size, file_sha256, file_extension,
                                    package_id_snapshot, apk_original_name, apk_size, apk_sha256,
                                    certificate_id, certificate_fingerprint_sha256, permissions_json, supported_abis_json,
                                    analysis_json, metadata_source, update_priority, required_below_version_code,
                                    release_channel, rollout_percentage, status, download_count, published_at,
                                    created_at, updated_at
                             FROM cms_appmarket_releases",
    'appmarket_screenshots' => "SELECT id, app_id, media_id, alt_text, caption, sort_order, created_at, updated_at
                               FROM cms_appmarket_screenshots",
    'dl_categories' => "SELECT id, name, slug, description, meta_title, meta_description, created_at, updated_at FROM cms_dl_categories",
    'download_series' => "SELECT id, title, slug, description, is_active, sort_order, created_at, updated_at FROM cms_download_series",
    'downloads'     => "SELECT id, title, slug, download_type, dl_category_id, excerpt, description,
                               image_file, version_label, platform_label, license_label, project_url,
                               release_date, requirements, checksum_sha256, series_key, download_series_id, is_current_version, external_url,
                               filename, original_name, file_size, download_count, external_click_count, is_featured, sort_order, is_published, status,
                               deleted_at, created_at, updated_at
                               FROM cms_downloads",
    'food_cards'    => "SELECT id, type, title, slug, description, content, valid_from, valid_to,
                               orders_enabled, order_email, order_instructions, order_fulfillment_modes, order_requested_at_enabled,
                               is_current, is_published, status, deleted_at, created_at, updated_at FROM cms_food_cards WHERE deleted_at IS NULL ORDER BY id",
    'food_sections' => "SELECT id, card_id, title, description, serving_date, serving_time_from, serving_time_to, serving_note,
                               sort_order, created_at, updated_at FROM cms_food_sections
                             WHERE card_id IN (SELECT id FROM cms_food_cards WHERE deleted_at IS NULL)
                             ORDER BY sort_order, id",
    'food_items'    => "SELECT id, card_id, section_id, title, description, price_amount, price_currency,
                               price_note, portion_label, energy_kj, energy_kcal, protein_g, carbs_g, fat_g, salt_g,
                               media_id, image_alt_text, allergens, dietary_flags, is_available, sort_order, created_at, updated_at
                        FROM cms_food_items
                             WHERE card_id IN (SELECT id FROM cms_food_cards WHERE deleted_at IS NULL)
                             ORDER BY sort_order, id",
    'food_item_variants' => "SELECT id, card_id, item_id, label, portion_label, price_amount, price_currency,
                                    price_note, is_available, sort_order, created_at, updated_at
                             FROM cms_food_item_variants
                             WHERE card_id IN (SELECT id FROM cms_food_cards WHERE deleted_at IS NULL)
                             ORDER BY sort_order, id",
    'recipe_categories' => "SELECT id, name, slug, description, meta_title, meta_description,
                                   sort_order, is_active, created_at, updated_at
                            FROM cms_recipe_categories",
    'recipes' => "SELECT id, category_id, author_id, title, slug, summary, notes, servings,
                         prep_minutes, cook_minutes, difficulty, dietary_flags, allergens, calories_kcal,
                         media_id, image_alt_text, source_name, source_url, meta_title, meta_description,
                         status, publish_at, created_at, updated_at
                  FROM cms_recipes
                  WHERE deleted_at IS NULL",
    'recipe_ingredient_groups' => "SELECT id, recipe_id, title, sort_order, created_at, updated_at
                                   FROM cms_recipe_ingredient_groups
                                   WHERE recipe_id IN (SELECT id FROM cms_recipes WHERE deleted_at IS NULL) ORDER BY sort_order, id",
    'recipe_ingredients' => "SELECT id, recipe_id, group_id, amount, quantity_min, quantity_max, unit, name, note,
                                    is_optional, sort_order, created_at, updated_at
                             FROM cms_recipe_ingredients
                             WHERE recipe_id IN (SELECT id FROM cms_recipes WHERE deleted_at IS NULL) ORDER BY sort_order, id",
    'recipe_steps' => "SELECT id, recipe_id, title, instruction, media_id, image_alt_text,
                              sort_order, created_at, updated_at
                       FROM cms_recipe_steps
                       WHERE recipe_id IN (SELECT id FROM cms_recipes WHERE deleted_at IS NULL) ORDER BY sort_order, id",
    'res_categories' => "SELECT id, name, sort_order, created_at FROM cms_res_categories",
    'res_resources' => "SELECT id, category_id, name, slug, description, capacity, slot_mode, slot_duration_min,
                               min_advance_hours, max_advance_days, cancellation_hours, requires_approval, allow_guests,
                               reminders_enabled, reminder_hours_before, reminder_message, calendar_invite_enabled,
                               max_concurrent, location, is_active, created_at, updated_at
                        FROM cms_res_resources",
    'res_hours' => "SELECT id, resource_id, day_of_week, open_time, close_time, is_closed FROM cms_res_hours",
    'res_slots' => "SELECT id, resource_id, day_of_week, start_time, end_time, max_bookings FROM cms_res_slots",
    'res_blocked' => "SELECT id, resource_id, blocked_date, reason, created_at FROM cms_res_blocked",
    'res_locations' => "SELECT id, name, address, created_at FROM cms_res_locations",
    'res_resource_locations' => "SELECT resource_id, location_id FROM cms_res_resource_locations",
    'podcast_shows' => "SELECT id, title, slug, description, author, subtitle, cover_image,
                               language, category, owner_name, owner_email, explicit_mode, show_type, feed_complete,
                               feed_episode_limit, feed_guid, website_url, is_published, status, deleted_at, created_at, updated_at FROM cms_podcast_shows",
    'podcasts'      => "SELECT id, show_id, title, slug, description, transcript, audio_file, image_file, audio_url,
                               audio_mime_type, audio_file_size, feed_guid, subtitle,
                               duration, episode_num, season_num, episode_type, explicit_mode, block_from_feed,
                               publish_at, status, deleted_at, created_at, updated_at FROM cms_podcasts",
    'podcast_chapters' => "SELECT id, episode_id, start_time_seconds, title, url, image_url, created_at, updated_at
                           FROM cms_podcast_chapters",
    'podcast_people' => "SELECT id, show_id, episode_id, name, role_key, group_key, profile_url, image_url,
                                sort_order, created_at, updated_at FROM cms_podcast_people",
    'podcast_platform_links' => "SELECT id, show_id, platform_key, label, url, sort_order, created_at, updated_at
                                 FROM cms_podcast_platform_links",
    'polls'         => "SELECT id, question, slug, description, vote_mode, max_choices, results_visibility,
                               meta_title, meta_description, start_date, end_date, status, created_at, updated_at
                        FROM cms_polls WHERE deleted_at IS NULL",
    'poll_options'  => "SELECT o.id, o.poll_id, o.option_text, o.sort_order FROM cms_poll_options o
                        JOIN cms_polls p ON p.id = o.poll_id WHERE p.deleted_at IS NULL
                        ORDER BY o.poll_id, o.sort_order, o.id",
    'faq_categories' => "SELECT id, name, slug, description, meta_title, meta_description, parent_id, sort_order, created_at, updated_at FROM cms_faq_categories",
    'faqs'          => "SELECT id, question, slug, excerpt, answer, category_id, meta_title, meta_description,
                               sort_order, is_published, status, deleted_at, created_at, updated_at FROM cms_faqs",
    'board_categories' => "SELECT id, name, slug, description, meta_title, meta_description, sort_order, created_at, updated_at
                               FROM cms_board_categories",
    'board'         => "SELECT id, title, slug, board_type, excerpt, description, category_id, posted_date, removal_date,
                               image_file, contact_name, contact_phone, contact_email,
                               filename, original_name, file_size, sort_order, is_pinned, is_published,
                               status, publish_at, unpublish_at, deleted_at, created_at FROM cms_board",
    'board_publication_events' => "SELECT id, board_id, event_type, event_date, public_path,
                                          attachment_name, attachment_size, attachment_checksum, created_at
                                   FROM cms_board_publication_events e WHERE EXISTS (SELECT 1 FROM cms_board b WHERE b.id = e.board_id)",
    'board_subscribers' => "SELECT id, email, confirmed, all_categories, created_at, confirmed_at
                            FROM cms_board_subscribers WHERE confirmed = 1",
    'board_subscriber_categories' => "SELECT c.subscriber_id, c.category_id FROM cms_board_subscriber_categories c
                                      JOIN cms_board_subscribers s ON s.id = c.subscriber_id WHERE s.confirmed = 1",
    'comments'      => "SELECT c.id, c.article_id, c.author_name, c.author_email, c.content, c.status, c.is_approved, c.created_at
                        FROM cms_comments c JOIN cms_articles a ON a.id = c.article_id
                        WHERE a.deleted_at IS NULL AND c.status <> 'trash'",
    'subscribers'   => "SELECT id, email, confirmed, created_at FROM cms_subscribers WHERE confirmed = 1",
    'newsletters'   => "SELECT id, subject, body, recipient_count, sent_at, created_at FROM cms_newsletters",
];

if (($_POST['confirm_export_forms'] ?? null) === '1' && currentUserHasCapability('content_manage_shared') && isModuleEnabled('forms')) {
    $tables['forms'] = "SELECT f.id, f.title, f.slug, f.description, f.success_message, f.submit_label,
                               (SELECT COUNT(*) FROM cms_form_fields c WHERE c.form_id = f.id) AS field_count
                        FROM cms_forms f ORDER BY f.id";
    $tables['form_fields'] = "SELECT c.id, c.form_id, c.field_type, c.label, c.name, c.placeholder, c.default_value,
                                c.help_text, c.options, c.accept_types, c.max_file_size_mb, c.allow_multiple, c.layout_width,
                                c.start_new_row, c.show_if_field, c.show_if_operator, c.show_if_value, c.is_required, c.sort_order
                              FROM cms_form_fields c JOIN cms_forms f ON f.id = c.form_id ORDER BY c.form_id, c.sort_order, c.id";
}
if (($_POST['confirm_export_subscriptions'] ?? null) !== '1') {
    // Preserve the array shape expected by readers of previous JSON formats.
    foreach (['subscribers', 'board_subscribers', 'board_subscriber_categories'] as $section) {
        unset($tables[$section]);
        $data[$section] = [];
    }
}
if (!isSuperAdmin() || ($_POST['confirm_export_shop'] ?? null) !== '1') {
    unset($tables['shop_categories'], $tables['shop_products'], $tables['shop_tax_rules'], $tables['shop_payment_methods']);
}
if (!currentUserHasCapability('appmarket_manage')) {
    unset($tables['appmarket_apps'], $tables['appmarket_certificates'], $tables['appmarket_releases'], $tables['appmarket_screenshots']);
}

try {
    $pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
    $pdo->beginTransaction();
    $data['settings'] = jsonExportSettings($pdo);
    foreach ($tables as $key => $sql) {
        $data[$key] = $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
    }
    $pdo->commit();
    $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    koraLog('warning', 'admin JSON export failed', ['section' => $key ?? '', 'exception' => $exception]);
    http_response_code(500);
    renderJsonExportForm(false, true);
    exit;
}
$filename = 'cms-export-' . date('Y-m-d') . '.json';

sendAdminAttachmentHeaders('application/json; charset=utf-8', $filename, strlen($json));
logAction('export_json');
echo $json;
exit;
