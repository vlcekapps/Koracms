<?php

require_once __DIR__ . '/../db.php';
checkMaintenanceMode();
requireHttpMethods(['GET', 'HEAD']);

$pdo = db_connect();
$authors = fetchPublicAuthors($pdo);
$siteName = getSetting('site_name', 'Kora CMS');
$blogEnabled = isModuleEnabled('blog');
$navigationBlog = $blogEnabled ? (getPublicBlogNavigationBlogs()[0] ?? null) : null;

renderPublicPage([
    'title' => 'Autoři – ' . $siteName,
    'meta' => [
        'title' => 'Autoři – ' . $siteName,
        'description' => 'Veřejné profily autorů a přehled jejich publikovaného obsahu.',
        'url' => authorIndexUrl(),
        'type' => 'website',
    ],
    'view' => 'account/authors',
    'view_data' => [
        'authors' => $authors,
        'blogEnabled' => $blogEnabled,
        'navigationBlog' => $navigationBlog,
    ],
    'body_class' => 'page-authors',
    'page_kind' => 'listing',
]);
