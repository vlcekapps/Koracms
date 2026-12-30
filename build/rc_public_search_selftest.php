<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

const BASE_URL = '/kora';

function searchCheck(bool $ok, string $message): void
{
    if (!$ok) {
        throw new RuntimeException($message);
    }
}

set_error_handler(static function (int $level, string $message): void {
    throw new RuntimeException($message);
});

require_once dirname(__DIR__) . '/lib/definitions.php';
require_once dirname(__DIR__) . '/lib/presentation.php';
require_once dirname(__DIR__) . '/lib/recipes.php';
require_once dirname(__DIR__) . '/lib/pagination.php';

// Only load function definitions, never db.php or the HTTP bootstrap.
$source = (string)file_get_contents(dirname(__DIR__) . '/search.php');
$start = strpos($source, 'function searchLogSourceError(');
searchCheck($start !== false, 'Search functions missing');
eval(substr($source, $start));
$dbSource = (string)file_get_contents(dirname(__DIR__) . '/db.php');
foreach (['inputInt', 'h'] as $name) {
    searchCheck(preg_match('/^function ' . $name . '\b.*?^\}/ms', $dbSource, $match) === 1, 'Missing ' . $name);
    eval($match[0]);
}

final class SearchFixture extends PDO
{
    public array $queries = [];
    public array $rows = [];
    public array $errors = [];
    public bool $failGallery = false;
    public bool $fulltext = false;

    public function __construct() {}

    public function prepare(string $query, array $options = []): PDOStatement
    {
        return new SearchStatement($this, $query);
    }
}

final class SearchStatement extends PDOStatement
{
    private array $rows = [];

    public function __construct(private SearchFixture $fixture, private string $sql) {}

    public function execute(?array $params = null): bool
    {
        searchCheck(substr_count($this->sql, '?') === count($params), 'Unexpected bind count');
        $this->fixture->queries[] = [$this->sql, $params];
        searchCheck(preg_match('/FROM (cms_\w+)/', $this->sql, $table) === 1, 'Missing source');
        $this->rows = $this->fixture->rows[$table[1]] ?? [];
        if (str_contains($this->sql, 'MATCH(') && !$this->fixture->fulltext) {
            throw new PDOException('Missing index');
        }
        return true;
    }

    public function fetchColumn(int $column = 0): mixed
    {
        searchCheck(str_starts_with($this->sql, 'SELECT COUNT(*)'), 'Missing count');
        return count($this->rows);
    }

    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        searchCheck(preg_match('/ORDER BY .*\bid DESC LIMIT (\d+) OFFSET (\d+)$/s', $this->sql, $bounds) === 1, 'Unstable or unbounded page');
        return array_slice($this->rows, (int)$bounds[2], (int)$bounds[1]);
    }
}

function db_connect(): SearchFixture { return $GLOBALS['fixture']; }
function isModuleEnabled(string $module): bool { return in_array($module, ['news', 'gallery', 'podcast', 'recipes', 'food'], true); }
function rateLimit(string $key, int $count, int $period): void { searchCheck($key === 'search', 'Rate limit'); }
function koraLog(string $level, string $message, array $context): void { db_connect()->errors[] = $context['source']; }
function galleryPublicParentIds(PDO $pdo): array
{
    if ($pdo->failGallery) {
        throw new PDOException('Private failure');
    }
    return [12];
}

function searchRender(array $get): DOMXPath
{
    $_GET = $get;
    db_connect()->queries = [];
    extract(publicSearchViewData());
    ob_start();
    require dirname(__DIR__) . '/themes/default/views/search.php';
    $html = (string)ob_get_clean();
    $doc = new DOMDocument();
    $doc->loadHTML('<!doctype html><meta charset="utf-8">' . $html, LIBXML_NOERROR | LIBXML_NOWARNING);
    $dom = new DOMXPath($doc);
    foreach ($dom->query('//@aria-labelledby | //@aria-describedby | //label/@for') as $attr) {
        foreach (explode(' ', $attr->value) as $id) {
            searchCheck($dom->evaluate('count(//*[@id="' . $id . '"])') === 1.0, 'Missing or repeated ID: ' . $id);
        }
    }
    return $dom;
}

$fixture = new SearchFixture();
$fixture->failGallery = true;
$dom = searchRender([]);
searchCheck(!$fixture->queries && !$dom->evaluate('boolean(//*[@role="alert"] | //option[@value="blog"])'), 'Empty form or disabled module');
foreach (['blog', ['news'], 'unknown'] as $invalid) {
    $dom = searchRender(['q' => 'text', 'type' => $invalid]);
    searchCheck(!$fixture->queries && $dom->evaluate('boolean(//select[@aria-invalid="true" and @aria-describedby="search-type-error"])')
        && !$dom->evaluate('boolean(//*[@id="search-results-title"])'), 'Invalid type broadened search');
}
$dom = searchRender(['q' => ['text'], 'type' => 'news']);
searchCheck(!$fixture->queries && $dom->evaluate('boolean(//input[@aria-invalid="true" and @aria-describedby="search-help search-error"])')
    && $dom->evaluate('boolean(//option[@value="news" and @selected])'), 'Invalid query lost type');

$literal = 'Žluť & "10%_!" +#';
foreach (range(1, 21) as $id) {
    $fixture->rows['cms_news'][] = [
        'id' => $id, 'slug' => 'zprava-' . $id, 'type' => 'news', 'title' => 'Zpráva ' . $id, 'perex' => '<b>Text</b>',
    ];
}
$sources = publicSearchSources();
searchCheck(str_contains($sources['podcast_episode']['columns'], 'p.transcript'), 'Search must include episode transcripts');
foreach (['news' => '', 'podcast_episode' => 'p', 'page' => 'p'] as $sourceType => $alias) {
    searchCheck(str_contains($sources[$sourceType]['select'], contentPublicationDateSql($alias) . ' AS created_at'),
        'Search result must use publication time: ' . $sourceType);
    if ($sourceType !== 'page') {
        searchCheck(str_starts_with($sources[$sourceType]['order'], 'created_at DESC,'), 'Search order: ' . $sourceType);
    }
}
$filtered = ['q' => $literal, 'type' => 'news', 'extra' => 'private'];
$dom = searchRender($filtered + ['strana' => '2']);
searchCheck(!$fixture->errors && count($fixture->queries) === 2, 'Filtered search queried another source');
foreach ($fixture->queries as [$sql, $params]) {
    searchCheck(str_contains($sql, 'FROM cms_news WHERE ' . newsPublicVisibilitySql())
        && str_contains($sql, "LIKE ? ESCAPE '!'") && $params === array_fill(0, 2, siteSearchLikePattern($literal)), 'Literal search or visibility changed');
}
searchCheck($dom->evaluate('count(//article)') === 10.0 && $dom->evaluate('string((//h3/a)[1])') === 'Zpráva 11', 'Second page bounds');
searchCheck($dom->evaluate('string(//input[@name="q"]/@value)') === $literal && !$dom->evaluate('boolean(//form//*[@name="strana"])')
    && $dom->evaluate('string(//form/@action)') === '/kora/search.php', 'New search must reset page');
$base = '/kora/search.php?q=' . rawurlencode($literal);
foreach (['prev' => 1, 'next' => 3] as $rel => $number) {
    searchCheck($dom->evaluate('string(//nav//a[@rel="' . $rel . '"]/@href)') === $base . '&type=news&strana=' . $number . '#search-results-title', 'Broken pager: ' . $rel);
}
searchCheck($dom->evaluate('count(//nav//*[@aria-current="page"])') === 1.0
    && $dom->evaluate('boolean(//h2[@id="search-results-title" and @tabindex="-1"])')
    && $dom->evaluate('string(//h2[@id="search-results-title"]/following-sibling::a/@href)') === $base . '#search-results-title', 'Missing page context or filter reset');
$dom = searchRender($filtered + ['strana' => '999']);
searchCheck($dom->evaluate('count(//article)') === 1.0 && $dom->evaluate('string(//h3/a/@href)') === '/kora/news/zprava-21', 'Past last page');
foreach ([['2'], '2oops', '-2'] as $badPage) {
    $dom = searchRender($filtered + ['strana' => $badPage]);
    searchCheck($dom->evaluate('string((//h3/a)[1])') === 'Zpráva 1', 'Malformed page');
}

$fixture->fulltext = true;
$dom = searchRender(['type' => 'news', 'q' => 'zpráva', 'strana' => '3']);
searchCheck(count($fixture->queries) === 2 && str_contains($fixture->queries[1][0], 'ORDER BY MATCH(')
    && $dom->evaluate('string(//h3/a)') === 'Zpráva 21', 'FULLTEXT page');
$fixture->fulltext = false;
$fixture->failGallery = false;
$fixture->rows['cms_podcasts'] = [[
    'type' => 'podcast_episode', 'title' => 'Zpráva 21', 'slug' => 'dil', 'show_slug' => 'porad', 'show_title' => 'Rozhovory',
    'perex' => '0',
]];
$fixture->rows['cms_gallery_photos'] = [[
    'type' => 'gallery_photo', 'title' => '', 'alt_text' => 'Květ <růže>', 'slug' => 'kvet', 'id' => 33,
]];
$dom = searchRender(['q' => 'zpráva', 'strana' => '3']);
searchCheck($dom->evaluate('boolean(//article[.//a[@href="/kora/podcast/porad/dil"]]/p[.="0"])'), 'Literal zero in result excerpt');
searchCheck($dom->evaluate('count(//article)') === 3.0
    && $dom->evaluate('string(//h3/a[@href="/kora/news/zprava-21"]/@aria-label)') === 'Zpráva 21, Novinka'
    && $dom->evaluate('string(//h3/a[@href="/kora/podcast/porad/dil"]/@aria-label)') === 'Zpráva 21, Epizoda podcastu, Rozhovory'
    && $dom->evaluate('string(//h3/a[@href="/kora/gallery/photo/kvet"])') === 'Květ <růže>', 'Cross-source page, distinct links or photo label');
$dom = searchRender(['q' => 'zpráva', 'type' => 'gallery_photo']);
foreach ($fixture->queries as [$sql]) {
    searchCheck(str_contains($sql, 'p.alt_text LIKE') && str_contains($sql, 'a.parent_id IN (12)')
        && !str_contains($sql, "p.title <> ''"), 'Photo search scope');
}

foreach ([
    'food_card' => ['cms_food_cards', 'cms_food_items fi', 'fs.card_id = fi.card_id', 'fi.card_id = cms_food_cards.id'],
    'recipe' => ['cms_recipes', 'cms_recipe_ingredients ri', 'ri.recipe_id = r.id', 'c.is_active = 1'],
] as $kind => [$table, $children, $relation, $scope]) {
    $fixture->rows[$table] = [['type' => $kind, 'id' => 42, 'slug' => 'pokus', 'title' => 'Test nabídky']];
    foreach ([true, false] as $fulltext) {
        $fixture->fulltext = $fulltext;
        $dom = searchRender(['q' => 'lilek', 'type' => $kind]);
        searchCheck($dom->evaluate('string(//h3/a)') === 'Test nabídky', 'Missing ' . $kind);
        foreach (array_slice($fixture->queries, -2) as [$sql, $params]) {
            searchCheck(str_contains($sql, $children) && str_contains($sql, $relation) && str_contains($sql, $scope)
                && str_contains($sql, 'MATCH(') === $fulltext && in_array('%lilek%', $params, true), 'Scope of ' . $kind);
        }
    }
}

$fixture->rows = [];
$fixture->failGallery = true;
$dom = searchRender(['q' => 'text', 'type' => 'gallery_photo']);
searchCheck($fixture->errors === ['gallery_photo'] && $dom->evaluate('boolean(//*[@role="status"])')
    && !str_contains($dom->document->textContent, 'Žádné výsledky') && !str_contains($dom->document->textContent, 'Private failure'), 'Partial search');
$dom = searchRender(['q' => 'text', 'type' => 'page']);
searchCheck(str_contains($dom->document->textContent, 'Žádné výsledky') && str_contains($fixture->queries[1][0], 'AND p.blog_id IS NULL')
    && str_contains($fixture->queries[1][0], 'p.deleted_at IS NULL') && str_contains($fixture->queries[1][0], 'p.unpublish_at > NOW()'), 'Page visibility or completed empty search');

echo "OK: public search filters, pagination, links, visibility and accessible states\n";
