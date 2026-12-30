<?php

require_once __DIR__ . '/../db.php';
checkMaintenanceMode();
requireHttpMethods(['GET', 'HEAD']);

$pdo = db_connect();
$authors = array_values(array_filter(
    fetchPublicAuthors($pdo),
    static fn (array $author): bool => $author['author_public_path'] !== ''
));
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
