<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once dirname(__DIR__) . '/lib/presentation.php';
require_once dirname(__DIR__) . '/lib/comments.php';
require_once dirname(__DIR__) . '/lib/blog_transfer.php';

// URL validation with the real bootstrap is exercised by the HTTP suite.
function storedRedirectTarget(string $target, string $fallback): string
{
    return $target === 'https://example.org/' ? $target : $fallback;
}

function checkTransfer(bool $ok, string $context): void
{
    if (!$ok) {
        throw new RuntimeException($context);
    }
}

final class BlogTransferDatabase extends PDO
{
    public function __construct()
    {
        parent::__construct('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        foreach ([
            'blogs' => 'id, name, slug, description, intro_content, logo_file, logo_alt_text, meta_title, meta_description,
                rss_subtitle, comments_default, feed_item_limit, sort_order, show_in_nav, team_restricted, created_by_user_id, created_at, updated_at',
            'blog_members' => 'blog_id, user_id',
            'blog_slug_redirects' => 'blog_id, old_slug, created_at',
            'categories' => 'id, blog_id, parent_id, name, slug, description, meta_title, meta_description, created_at, updated_at',
            'tags' => 'id, blog_id, name, slug, description, meta_title, meta_description, created_at, updated_at',
            'blog_series' => 'id, blog_id, title, slug, description, is_active, sort_order, created_at, updated_at',
            'articles' => 'id, title, slug, perex, content, category_id, blog_id, comments_enabled, image_file,
                meta_title, meta_description, publish_at, unpublish_at, admin_note, is_featured_in_blog, status, created_at, deleted_at',
            'article_tags' => 'article_id, tag_id',
            'article_related' => 'article_id, related_article_id, sort_order, created_at',
            'blog_series_items' => 'series_id, article_id, sort_order, created_at',
            'comments' => 'id, article_id, author_name, author_email, content, status, is_approved, created_at',
            'pages' => 'id, title, slug, content, blog_id, blog_nav_order, show_in_nav, nav_order, is_published, status,
                publish_at, unpublish_at, admin_note, created_at, deleted_at',
            'nav_links' => 'id, blog_id, title, url, alt_text, target_blank, is_active, nav_order, created_at, updated_at',
        ] as $table => $fields) {
            $fields = preg_replace('/\b(id|[a-z_]+_id)\b/', '$1 INTEGER', $fields);
            $fields = preg_replace('/^id INTEGER/', 'id INTEGER PRIMARY KEY', $fields);
            $this->exec("CREATE TABLE cms_{$table} ({$fields})");
        }
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        return parent::prepare(str_replace('INSERT IGNORE', 'INSERT OR IGNORE', $query), $options);
    }

    public function expect(string $select, mixed $expected): void
    {
        $actual = $this->query('SELECT ' . $select)->fetchColumn();
        if (is_int($expected) && is_string($actual) && (string)$expected === $actual) {
            return; // PDO can return integer columns as decimal strings.
        }
        checkTransfer($actual === $expected, $select . ': ' . var_export($actual, true));
    }
}

$source = new BlogTransferDatabase();
$source->exec("INSERT INTO cms_blogs (id, name, slug, team_restricted) VALUES
    (1,'Blog','blog',0), (2,'Další','dalsi',0), (3,'Redakce','redakce',0), (4,'Tým','tym',0)");
$source->exec("INSERT INTO cms_blog_members VALUES (4,7)");
$source->exec("INSERT INTO cms_blog_slug_redirects (blog_id, old_slug) VALUES (2,'predchozi'), (3,'cizi')");
$source->exec("INSERT INTO cms_categories (id, blog_id, parent_id, name) VALUES
    (1,1,2,'Dítě'), (2,1,NULL,'Rodič'), (3,2,2,'Jiný blog'), (4,1,5,'A'), (5,1,4,'B'),
    (6,1,4,'Větev'), (7,1,1,'Vnuk'), (8,1,8,'Smyčka')");
$source->exec("INSERT INTO cms_articles (id, title, blog_id, category_id, deleted_at) VALUES
    (1,'První',1,1,NULL), (2,'Druhý',1,3,NULL), (3,'Další',2,3,NULL), (4,'Původní',3,NULL,NULL),
    (5,'Týmový',4,NULL,NULL), (6,'Kolize',1,NULL,NULL), (7,'Koš',1,NULL,'2026-01-01 00:00:00')");
$source->exec("INSERT INTO cms_tags (id, blog_id, name) VALUES (1,1,'Domácí'), (2,2,'Cizí'), (3,1,'Kolize')");
$source->exec("INSERT INTO cms_article_tags VALUES (1,1), (1,2), (6,1), (7,1), (1,3)");
$source->exec("INSERT INTO cms_article_related (article_id,related_article_id) VALUES (1,2),(1,3),(1,6),(1,7),(1,1)");
$source->exec("INSERT INTO cms_blog_series (id, blog_id, title) VALUES (1,1,'Řada')");
$source->exec("INSERT INTO cms_blog_series_items (series_id,article_id) VALUES (1,1),(1,3),(1,6),(1,7)");
$source->exec("INSERT INTO cms_comments (id,article_id,author_name,content,status) VALUES
    (1,1,'A','Ano','approved'), (2,6,'B','Ne','pending'), (3,7,'C','Ne','approved'), (4,1,'D','Ne','trash')");
$source->exec("INSERT INTO cms_pages (id, blog_id, title, publish_at, deleted_at) VALUES
    (1,2,'Termín','2030-01-01 00:00:00',NULL), (2,3,'Jiná',NULL,NULL), (3,NULL,'Globální',NULL,NULL),
    (4,NULL,'Koš',NULL,'2026-01-01 00:00:00')");
$source->exec("INSERT INTO cms_nav_links (id,blog_id,title,url) VALUES (1,3,'Jiný','https://example.org/'),(2,2,'Vlastní','https://example.org/')");

$export = file_get_contents(dirname(__DIR__) . '/admin/export.php');
$data = ['version' => 11];
foreach (['blogs','blog_slug_redirects','categories','tags','blog_series','articles','article_tags',
    'article_related','blog_series_items','comments','pages','nav_links'] as $name) {
    checkTransfer(preg_match("~'{$name}'\s*=>\s*\"([^\"]+)\"~", $export, $query) === 1, 'Export ' . $name);
    $data[$name] = $source->query($query[1])->fetchAll(PDO::FETCH_ASSOC);
}
foreach (['articles' => 6, 'pages' => 3, 'comments' => 2, 'article_tags' => 3,
    'article_related' => 2, 'blog_series_items' => 2] as $name => $count) {
    checkTransfer(count($data[$name]) === $count, 'Neplatný rozsah exportu: ' . $name);
}

$target = new BlogTransferDatabase();
$target->exec("INSERT INTO cms_blogs (id,slug,team_restricted) VALUES (1,'blog',0),(3,'jiny',0),(4,'tym',0)");
$target->exec("INSERT INTO cms_articles (id,title,blog_id) VALUES (6,'Nedotknout',1)");
$target->exec("INSERT INTO cms_tags (id,name,blog_id) VALUES (3,'Lokální',1)");
$data['articles'][] = ['id' => 8, 'blog_id' => null, 'title' => 'Chybný blog'];
$data['articles'][] = ['id' => 9, 'blog_id' => 1, 'title' => 'Neplatný čas', 'publish_at' => '2026-02-29 12:00:00'];
$data['article_tags'][] = ['article_id' => 1, 'tag_id' => 2];
$data['article_related'][] = ['article_id' => 1, 'related_article_id' => 3];
$data['blog_series_items'][] = ['series_id' => 1, 'article_id' => 3];
$target->beginTransaction();
$summary = importBlogContent($target, $data);
checkTransfer(str_contains(implode(' ', $summary), 'přeskočeno'), 'Chybí výsledek přenosu.');
importBlogContent($target, $data);
$target->expect('COUNT(*) FROM cms_blogs', 4);
$target->expect('COUNT(*) FROM cms_blog_members', 0);
$target->expect('COUNT(*) FROM cms_blog_slug_redirects', 1);
$target->expect('old_slug FROM cms_blog_slug_redirects', 'predchozi');
$target->expect('COUNT(*) FROM cms_articles', 4);
$target->expect('title FROM cms_articles WHERE id = 6', 'Nedotknout');
$target->expect('category_id FROM cms_articles WHERE id = 1', 1);
$target->expect('category_id FROM cms_articles WHERE id = 2', null);
$target->expect('parent_id FROM cms_categories WHERE id = 1', 2);
$target->expect('parent_id FROM cms_categories WHERE id = 6', 4);
$target->expect('parent_id FROM cms_categories WHERE id = 7', 1);
$target->expect('COUNT(parent_id) FROM cms_categories', 3);
foreach (['article_tags','article_related','blog_series_items','comments'] as $name) {
    $target->expect("COUNT(*) FROM cms_{$name}", 1);
    $target->expect("article_id FROM cms_{$name}", 1);
}
$target->expect('related_article_id FROM cms_article_related', 2);
$target->expect('tag_id FROM cms_article_tags', 1);
$target->expect('COUNT(*) FROM cms_pages', 2);
$target->expect('publish_at FROM cms_pages WHERE blog_id = 2', '2030-01-01 00:00:00');
$target->expect('COUNT(*) FROM cms_nav_links', 1);
$target->expect('blog_id FROM cms_nav_links', 2);
$target->rollBack();

$target->beginTransaction();
try {
    importBlogContent($target, ['blogs' => 'poškozeno', 'pages' => $data['pages']]);
    throw new RuntimeException('Poškozený seznam blogů nebyl odmítnut.');
} catch (UnexpectedValueException) {
    $target->expect('COUNT(*) FROM cms_pages', 0);
}
foreach (['aplikace', 'appmarket', 'changelog', 'recipes'] as $reserved) {
    checkTransfer(in_array($reserved, reservedBlogSlugs(), true), 'Kolize veřejné adresy: ' . $reserved);
    importBlogContent($target, ['blogs' => [['id' => 9876, 'name' => 'Kolize', 'slug' => $reserved]]]);
    $target->expect('COUNT(*) FROM cms_blogs WHERE id = 9876', 0);
}
importBlogContent($target, ['articles' => [
    ['id' => '1', 'title' => 'Starší'], ['id' => 2, 'title' => 'A'], ['id' => '2', 'title' => 'B'],
]]);
$target->expect('blog_id FROM cms_articles WHERE id = 1', 1);
$target->expect('COUNT(*) FROM cms_articles WHERE id = 2', 0);
foreach (['categories' => [150, 'uniqueBlogCategorySlug'], 'tags' => [100, 'uniqueBlogTagSlug'],
    'blog_series' => [255, 'uniqueBlogSeriesSlug']] as $table => [$width, $slugger]) {
    $slug = str_repeat('a', $width);
    $target->prepare("INSERT INTO cms_{$table} (slug,blog_id) VALUES (?,1)")->execute([$slug]);
    checkTransfer($slugger($target, $slug, 1) === substr($slug, 2) . '-2', 'Délka slugu: ' . $table);
}
$target->rollBack();
echo "OK: blog JSON transfer\n";
