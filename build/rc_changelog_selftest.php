<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../lib/content.php';
require_once __DIR__ . '/../lib/presentation.php';
require_once __DIR__ . '/../lib/changelog.php';

// Only the view's escaping helper is needed from the database bootstrap.
function h(?string $s): string
{
    return htmlspecialchars($s ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function changelogCheck(bool $ok, string $message): void
{
    if (!$ok) {
        throw new RuntimeException($message);
    }
}

function changelogTestView(string $source): DOMXPath
{
    $markdown = normalizeChangelogMarkdown($source);
    $data = $markdown === null ? null : buildChangelogViewData(renderProjectMarkdown($markdown));
    if ($data === null) {
        throw new RuntimeException('Unexpected empty changelog');
    }

    extract($data, EXTR_SKIP);
    ob_start();
    require __DIR__ . '/../themes/default/views/changelog.php';
    $html = (string)ob_get_clean();
    $document = new DOMDocument();
    $document->loadHTML('<meta charset="UTF-8">' . $html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
    $xpath = new DOMXPath($document);
    changelogCheck($xpath->evaluate('count(//h1)') === 1.0 && $xpath->evaluate('string(//h1/@id)') === 'changelog-title', 'Expected one page heading');
    changelogCheck($xpath->evaluate('count(//script | //*[@hidden or @aria-hidden="true"] | //details//h2)') === 0.0, 'Notes must be visible without JS');
    return $xpath;
}

foreach ([false, '', "\xEF\xBB\xBF \r\n", "\xFF"] as $invalid) {
    changelogCheck(normalizeChangelogMarkdown($invalid) === null, 'Failed read or invalid input accepted');
}
foreach (["# Changelog", "# Changelog\n\n---", "[ref]: /index.php", "&nbsp;\u{200B}"] as $empty) {
    changelogCheck(buildChangelogViewData(renderProjectMarkdown($empty)) === null, 'No visible text after rendering');
}

$plain = changelogTestView("# Poznámky\n\nZměny bez číslování.");
changelogCheck($plain->evaluate('count(//nav | //details)') === 0.0, 'Unexpected empty navigation');
changelogCheck($plain->evaluate('string(//h2)') === 'Poznámky', 'Non-duplicate heading lost');
changelogCheck(str_contains($plain->evaluate('string(//article)'), 'Změny bez číslování.'), 'Plain text lost');

$fixture = <<<'MD'
# Changelog

## [Unreleased]

## [1.2.3-rc.1] – 2026-03-19

### Opraveno

- Původní text & popis
## [1.2.3-rc.1] – 2026-03-18

> ## [2.0.0]

    ## [3.0.0]

## Poznámky

Konec dokumentu.
MD;
$sample = changelogTestView("\xEF\xBB\xBF" . str_replace("\n", "\r\n", $fixture));
changelogCheck($sample->evaluate('count(//nav//a[starts-with(@class,"chip-link")])') === 3.0, 'Example or non-version indexed');
changelogCheck($sample->evaluate('count(//details | //li//h2)') === 0.0, 'Short index or adjacent list boundary broken');
changelogCheck($sample->evaluate('count(//h2[@id="changelog-1-2-3-rc-1-2"])') === 1.0, 'Duplicate version id not disambiguated');
changelogCheck($sample->evaluate('string(//h2[@id="changelog-unreleased"]/following-sibling::*[1])') === 'Pro tuto verzi nejsou uvedeny žádné změny.', 'Empty release unclear');
changelogCheck($sample->evaluate('string(//h3)') === 'Opraveno' && $sample->evaluate('string(//code)') === '## [3.0.0]', 'Category or code lost');
changelogCheck(str_contains($sample->evaluate('string(//article)'), 'Konec dokumentu.'), 'Last section truncated');

$source = file_get_contents(__DIR__ . '/../CHANGELOG.md');
if ($source === false) {
    throw new RuntimeException('Missing project changelog');
}
$page = changelogTestView($source);
preg_match_all('/^## \[([^\]\r\n]+)\]/m', $source, $expected);
$links = $page->query('//nav[@aria-labelledby="changelog-versions"]//li/a');
if ($links === false || $links->length !== count($expected[1]) || $links->length <= 4) {
    throw new RuntimeException('Incomplete version index');
}
$ids = [];
foreach ($links as $i => $link) {
    $label = $expected[1][$i];
    $fragment = $page->evaluate('string(@href)', $link);
    changelogCheck($link->textContent === $label && preg_match('/^#changelog-[a-z0-9-]+$/D', $fragment) === 1, 'Wrong version link: ' . $label);
    $id = substr($fragment, 1);
    $target = $page->document->getElementById($id);
    changelogCheck(!isset($ids[$id]) && $target !== null && $target->tagName === 'h2' && $target->getAttribute('tabindex') === '-1'
        && str_contains($target->textContent, $label), 'Missing or duplicate heading: ' . $label);
    $ids[$id] = true;
}
changelogCheck($page->evaluate('count(//nav/details//li/a)') === (float)($links->length - 4), 'Older links missing');
changelogCheck($page->evaluate('count(//a[@href="#changelog-versions"])') === (float)$links->length, 'Missing return links');
changelogCheck($page->evaluate('count(//h2[@id="changelog-versions" and @tabindex="-1"])') === 1.0, 'Missing index heading');
changelogCheck($page->evaluate('count(//nav/a[@href="#changelog-content"])') === 1.0, 'Missing index skip link');
changelogCheck($page->evaluate('count(//*[@id="changelog-content" and @tabindex="-1"])') === 1.0, 'Missing skip target');

// Compare all notes, not just the first and last releases.
$original = renderProjectMarkdown($source);
$items = $page->query('//*[@id="changelog-content"]//li');
if ($items === false || $items->length !== substr_count($original, '<li>')) {
    throw new RuntimeException('Missing changelog entries');
}
changelogCheck($page->evaluate('count(//*[@id="changelog-content"]//code)') === (float)substr_count($original, '<code>'), 'Inline code missing');
changelogCheck($page->evaluate('count(//ul[@class="timeline-list"]//code)') > 0, 'Missing code wrapping class');
changelogCheck($page->evaluate('count(//*[@id="changelog-content"]//a[.="Keep a Changelog" or .="Semantic Versioning"])') === 2.0, 'Introduction links lost');
$notes = str_replace(
    ['Zpět na přehled verzí', 'Pro tuto verzi nejsou uvedeny žádné změny.'],
    '',
    $page->evaluate('string(//*[@id="changelog-content"])')
);
$text = $page->evaluate('string(//h1)') . ' ' . trim($notes);
changelogCheck(preg_replace('/\s+/u', ' ', $text) === normalizePlainText($original), 'Original text missing or reordered');

echo "Changelog OK: {$links->length} versions, {$items->length} entries.\n";
