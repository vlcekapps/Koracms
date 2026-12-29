<?php

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/lib/changelog.php';
checkMaintenanceMode();

$changelogPath = __DIR__ . '/CHANGELOG.md';
// On Windows is_readable() can disagree with the actual read.
$changelogMarkdown = normalizeChangelogMarkdown(is_file($changelogPath) ? @file_get_contents($changelogPath) : false);
$changelogData = $changelogMarkdown === null
    ? null
    : buildChangelogViewData(renderProjectMarkdown($changelogMarkdown));
if ($changelogData === null) {
    renderPublicNotFoundPage([
        'title' => 'Changelog není dostupný',
        'view_data' => [
            'title' => 'Changelog není dostupný',
            'message' => 'Seznam změn Kora CMS se teď nepodařilo načíst. Zkuste to prosím později.',
        ],
        'meta' => [
            'url' => BASE_URL . '/changelog',
        ],
        'body_class' => 'page-not-found',
    ]);
    return;
}

$siteName = getSetting('site_name', 'Kora CMS');

renderPublicPage([
    'title' => 'Changelog Kora CMS – ' . $siteName,
    'meta' => [
        'title' => 'Changelog Kora CMS – ' . $siteName,
        'description' => 'Veřejný seznam změn redakčního systému Kora CMS včetně připravovaných změn.',
        'url' => BASE_URL . '/changelog',
        'canonical' => BASE_URL . '/changelog',
    ],
    'view' => 'changelog',
    'view_data' => $changelogData,
    'current_nav' => 'changelog',
    'page_kind' => 'utility',
    'body_class' => 'page-changelog',
]);
