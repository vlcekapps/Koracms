<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/test_sqlite.php';
require_once __DIR__ . '/../lib/presentation.php';
require_once __DIR__ . '/../lib/json_transfer.php';
require_once __DIR__ . '/../lib/shop_invoice.php';
require_once __DIR__ . '/../lib/shop.php';

$check = static function (bool $ok, string $message): void {
    if (!$ok) {
        throw new RuntimeException($message);
    }
};
$pdo = new class ('sqlite::memory:') extends KoraTestSqlite {
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        return parent::prepare(str_replace(['INSERT IGNORE', ' FOR UPDATE'], ['INSERT OR IGNORE', ''], $query), $options);
    }
};
$pdo->exec("CREATE TABLE cms_settings (key TEXT PRIMARY KEY, value TEXT);
    INSERT INTO cms_settings VALUES ('site_name','Český web'), ('site_url','local'), ('shop_ready','1'),
        ('unknown_key','local'), ('admin_password','local'), ('admin_email','local'), ('blog_per_page','15');
    CREATE TABLE cms_shop_categories (id INTEGER PRIMARY KEY, name TEXT,slug TEXT UNIQUE,description TEXT,is_active INTEGER,sort_order INTEGER);
    INSERT INTO cms_shop_categories VALUES (1,'Místní','local','',1,0);
    CREATE TABLE cms_shop_products (category_id INTEGER,title TEXT,slug TEXT UNIQUE,description TEXT,requirements TEXT,
        license_text TEXT,update_policy TEXT,price_cents INTEGER,tax_class TEXT,is_active INTEGER);
    CREATE TABLE cms_shop_tax_rules (country_code TEXT UNIQUE,country_name TEXT,general_rate_bp INTEGER,
        publication_rate_bp INTEGER,tax_note TEXT,is_active INTEGER);
    CREATE TABLE cms_shop_payment_methods (id INTEGER PRIMARY KEY,name TEXT,account_number TEXT,iban TEXT,is_active INTEGER);
    CREATE TABLE cms_subscribers (id INTEGER PRIMARY KEY,email TEXT UNIQUE,confirmed INTEGER,token TEXT,created_at TEXT);
    INSERT INTO cms_subscribers VALUES (1,'keep@example.test',0,'local','2026-03-01 10:00:00');");
$settings = jsonTransferSettings(jsonExportSettings($pdo));
$check(count($settings) === 2 && $settings['site_name'] === 'Český web' && $settings['blog_per_page'] === '15', 'Settings allowlist');
$check(jsonTransferSettings([
    ['key' => 'site_name', 'value' => 'first'], ['key' => 'site_name', 'value' => 'last'],
    ['key' => 'blog_per_page', 'value' => '1000'], ['key' => 'site_description', 'value' => ['x']],
    ['key' => 'shop_ready', 'value' => '0'], ['key' => 'custom_html', 'value' => 'foreign'],
]) === [], 'Ambiguous, malformed and operational settings');
$audience = ['subscribers' => [
    ['id' => 1, 'email' => 'collision@example.test', 'confirmed' => 1],
    ['id' => 2, 'email' => 'keep@example.test', 'confirmed' => 1],
    ['id' => 3, 'email' => 'duplicate@example.test', 'confirmed' => 1],
    ['id' => 4, 'email' => 'Duplicate@example.test', 'confirmed' => 0],
    ['id' => 5, 'email' => 'new@example.test', 'confirmed' => '1', 'token' => 'old'],
    ['id' => 6, 'email' => 'pending@example.test', 'confirmed' => '0'],
    ['id' => 7, 'email' => "bad@example.test\n", 'confirmed' => 1],
    ['id' => 8, 'email' => 'invalid@example.test', 'confirmed' => true],
]];
importNewsletterData($pdo, $audience);
$first = $pdo->query('SELECT id,token FROM cms_subscribers ORDER BY id')->fetchAll(PDO::FETCH_KEY_PAIR);
importNewsletterData($pdo, $audience);
$check(
    array_keys($first) === [1,5] && $first[1] === 'local' && strlen($first[5]) === 64
    && (int)$pdo->query('SELECT confirmed FROM cms_subscribers WHERE id=1')->fetchColumn() === 0
    && $pdo->query('SELECT id,token FROM cms_subscribers ORDER BY id')->fetchAll(PDO::FETCH_KEY_PAIR) === $first,
    'Subscribers must retain local state and reject ambiguous addresses'
);

$iban = 'CZ6508000000192000145399';
$check(shopAccountLabelMatchesIban('Hlavní účet', $iban) && shopAccountLabelMatchesIban('19-2000145399/0800', $iban)
    && !shopAccountLabelMatchesIban('2000145399/0800', $iban)
    && !shopAccountLabelMatchesIban('DE89 3704 0044 0532 0130 00', $iban), 'Payment destination must agree with account label');
$catalog = [
    'shop_categories' => [['id' => 2, 'name' => 'Cizí', 'slug' => 'local'], ['id' => 8, 'name' => 'Nová']],
    'shop_products' => [
        ['id' => 1, 'category_id' => 2, 'title' => 'Orphan', 'price_cents' => '100'],
        ['id' => 2, 'category_id' => 8, 'title' => 'Produkt', 'price_cents' => '1500', 'is_active' => 1],
        ['id' => 3, 'category_id' => 8, 'title' => 'Neplatný', 'price_cents' => true],
    ],
    'shop_tax_rules' => [['country_code' => 'CZ', 'general_rate_bp' => '2100', 'publication_rate_bp' => '0']],
    'shop_payment_methods' => [
        ['iban' => $iban, 'account_number' => '2000145399/0800'],
        ['iban' => $iban, 'account_number' => '19-2000145399/0800'],
    ],
];
$check(shopImportCatalog($pdo, ['shop_categories' => []]) === [], 'Empty shop section must be inert');
$pdo->beginTransaction();
shopImportCatalog($pdo, $catalog);
shopImportCatalog($pdo, $catalog);
$pdo->commit();
$check(
    (int)$pdo->query('SELECT COUNT(*) FROM cms_shop_products')->fetchColumn() === 1
    && (int)$pdo->query("SELECT COUNT(*) FROM cms_shop_products p JOIN cms_shop_categories c ON c.id=p.category_id
        WHERE c.slug='nova' AND c.is_active=0 AND p.is_active=0 AND p.price_cents=1500")->fetchColumn() === 1,
    'Import products only into new categories and never publish'
);
$check((int)$pdo->query('SELECT COUNT(*) FROM cms_shop_tax_rules WHERE is_active=0')->fetchColumn() === 1
    && $pdo->query('SELECT account_number FROM cms_shop_payment_methods WHERE is_active=0')->fetchAll(PDO::FETCH_COLUMN) === ['19-2000145399/0800']
    && $pdo->query("SELECT value FROM cms_settings WHERE key='shop_ready'")->fetchColumn() === '1', 'Preserve shop readiness and reject mismatched accounts');
echo "JSON transfer selftest: OK\n";
