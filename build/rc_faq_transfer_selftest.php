<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

define('BASE_URL', '');
require_once dirname(__DIR__) . '/lib/presentation.php';
require_once dirname(__DIR__) . '/lib/definitions.php';
require_once dirname(__DIR__) . '/lib/faq_transfer.php';

function checkTransfer(bool $ok, string $context): void
{
    if (!$ok) {
        throw new RuntimeException($context);
    }
}

final class FaqTransferDatabase extends PDO
{
    public function __construct(bool $stringify)
    {
        parent::__construct('sqlite::memory:', null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_STRINGIFY_FETCHES => $stringify,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        $this->exec("CREATE TABLE cms_faq_categories (id INTEGER PRIMARY KEY, name, slug UNIQUE, description, meta_title,
            meta_description, parent_id INTEGER, sort_order INTEGER DEFAULT 0, created_at, updated_at);
            CREATE TABLE cms_faqs (id INTEGER PRIMARY KEY, question, slug UNIQUE, excerpt, answer, category_id INTEGER, meta_title,
            meta_description, sort_order INTEGER DEFAULT 0, is_published INTEGER DEFAULT 1, status DEFAULT 'published',
            deleted_at, created_at, updated_at);
            CREATE TABLE cms_faq_feedback (id INTEGER PRIMARY KEY, faq_id INTEGER);");
    }
}

$export = (string)file_get_contents(dirname(__DIR__) . '/admin/export.php');
foreach ([false, true] as $stringify) {
    $source = new FaqTransferDatabase($stringify);
    $target = new FaqTransferDatabase($stringify);
    $source->exec("INSERT INTO cms_faq_categories (id,name,slug,parent_id,sort_order) VALUES
        (1,'Účet','ucet',2,-3),(2,'Služby','sluzby',NULL,0),(3,'Kolize','kolize',NULL,0),
        (4,'Větev','vetev',3,0),(5,'Cyklus','a',6,0),(6,'Cyklus','b',5,0),(7,'Vazba','vazba',NULL,1);
        INSERT INTO cms_faqs (id,question,slug,answer,category_id,sort_order,deleted_at) VALUES
        (1,'Jak?','jak','Text',1,-2,NULL),(2,'Koš','kos','Text',2,1,'2026-03-05 10:00:00'),
        (3,'Konflikt','cizi','Text',3,0,NULL),(4,'Podřízená','podrizena','Text',4,0,NULL),
        (5,'V kruhu','kruh','Text',5,0,NULL),(6,'Hodnocení','hlas','Text',NULL,0,NULL),
        (7,'Bez kategorie','bez','Text',NULL,0,NULL)");
    $target->exec("INSERT INTO cms_faq_categories (id,name,slug) VALUES (3,'Místní','sluzby');
        INSERT INTO cms_faqs (id,category_id,question,slug,answer) VALUES (20,7,'Místní','jak','Odpověď');
        INSERT INTO cms_faq_feedback (faq_id) VALUES (6)");
    $data = [];
    foreach (['faq_categories', 'faqs'] as $key) {
        checkTransfer(preg_match("/'$key'\\s*=>\\s*\"(SELECT [^\"]+ FROM cms_$key)\"/", $export, $match) === 1, 'Export SQL: ' . $key);
        $data[$key] = $source->query($match[1])->fetchAll();
    }
    $data = json_decode(json_encode($data, JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR);
    $legacy = ['question' => 'Starší', 'answer' => 'Odpověď', 'is_published' => 1, 'status' => 'published'];
    $data['faqs'][] = ['id' => 8] + $legacy;
    $data['faqs'][] = ['id' => 9, 'category_id' => 'bad'] + $legacy;
    $data['faqs'][] = ['id' => 10, 'sort_order' => 2147483648] + $legacy;
    $data['faqs'][] = ['id' => 11] + $legacy;
    $data['faqs'][] = ['id' => 11] + $legacy;
    $target->beginTransaction();
    $report = importFaqCatalog($target, $data);
    $target->commit();
    $categories = $target->query('SELECT * FROM cms_faq_categories ORDER BY id')->fetchAll();
    checkTransfer(array_map('intval', array_column($categories, 'id')) === [1,2,3], 'Category conflicts, orphan or cycle');
    checkTransfer((int)$categories[0]['parent_id'] === 2 && (int)$categories[0]['sort_order'] === -3
        && $categories[1]['slug'] === 'sluzby-2', 'Reverse hierarchy, slug or order');
    $items = $target->query('SELECT * FROM cms_faqs ORDER BY id')->fetchAll();
    checkTransfer(array_map('intval', array_column($items, 'id')) === [1,2,7,8,20], 'Unrelated FAQ categories, duplicates or feedback');
    checkTransfer((int)$items[0]['category_id'] === 1 && (int)$items[0]['sort_order'] === -2
        && $items[0]['slug'] === 'jak-2' && $items[0]['status'] === 'published', 'FAQ round trip');
    checkTransfer($items[1]['deleted_at'] === '2026-03-05 10:00:00' && $items[3]['status'] === 'draft'
        && (int)$items[3]['is_published'] === 0 && str_contains($report[0], 'koncepty'), 'Trash or legacy publication');
    $target->beginTransaction();
    importFaqCatalog($target, $data);
    $target->commit();
    checkTransfer($items === $target->query('SELECT * FROM cms_faqs ORDER BY id')->fetchAll(), 'Import not idempotent');
    $before = faqCategoryImpacts($target)[1];
    $target->exec('UPDATE cms_faqs SET id = 16 WHERE id = 1');
    checkTransfer(faqCategoryReview($categories[0], $before) !== faqCategoryReview($categories[0], faqCategoryImpacts($target)[1]),
        'Category review failed to distinguish equal counts');
}
checkTransfer(faqListingContext(['q' => ' 0 ', 'kat' => '5', 'strana' => '2', 'zobrazeni' => 'inline', 'url' => '/'])
    === ['q' => '0', 'kat' => 5, 'strana' => 2, 'zobrazeni' => 'inline'], 'Listing context');
checkTransfer(faqListingContext(['q' => [], 'kat' => [], 'strana' => '1', 'zobrazeni' => []]) === [], 'Malformed filters');
echo "PASS rc_faq_transfer_selftest: hierarchy, visibility, legacy, isolation, reviews and filters\n";
