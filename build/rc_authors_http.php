<?php

declare(strict_types=1);

/** @return list<string> */
function rcAuthorsHttpChecks(
    string $baseUrl,
    string $slug,
    string $articleTitle,
    string $newsTitle,
    string $privateSlug
): array {
    $issues = [];
    $check = static function (bool $ok, string $message) use (&$issues): void {
        if (!$ok) {
            $issues[] = $message;
        }
    };
    $read = static function (string $path) use ($baseUrl, $check): DOMXPath {
        $response = fetchUrl($baseUrl . $path, '', 0);
        $check(httpIntegrationStatusCode($response) === 200, 'Autorský výpis nevrátil 200: ' . $path);
        $doc = new DOMDocument();
        $doc->loadHTML('<?xml encoding="UTF-8">' . $response['body'], LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($doc);
        foreach ($xpath->query('//*[@aria-labelledby or @aria-describedby]') as $node) {
            foreach (['aria-labelledby', 'aria-describedby'] as $attr) {
                foreach (preg_split('/\s+/', trim($node->getAttribute($attr)), -1, PREG_SPLIT_NO_EMPTY) as $id) {
                    if (str_starts_with($id, 'author-') || $id === 'authors-title') {
                        $check($xpath->evaluate("count(//*[@id='$id'])") === 1.0, 'Nejednoznačný cíl popisu: ' . $id);
                    }
                }
            }
        }
        return $xpath;
    };

    $account = ['role' => 'author', 'author_public_enabled' => 1, 'author_slug' => $slug];
    $check(authorPublicPath(['is_confirmed' => 0] + $account) === '',
        'Nepotvrzený účet získal veřejný odkaz.');
    $check(authorPublicPath(['author_slug' => null, 'slug' => 'clanek'] + $account) === '',
        'Chybějící slug autora převzal adresu článku.');

    $profile = BASE_URL . '/author/' . rawurlencode($slug);
    $listing = $read(BASE_URL . '/authors/');
    $card = "//article[@aria-labelledby='author-card-title-$slug']";
    $check($listing->evaluate("count($card)") === 1.0, 'Veřejný autor nemá právě jednu kartu.');
    $check($listing->evaluate("count(//article[@aria-labelledby='author-card-title-$privateSlug'])") === 0.0,
        'Přehled ukazuje účet s rolí public.');
    $name = $listing->evaluate("normalize-space($card//h2)");
    $articles = $profile . '?typ=clanky#author-content-title';
    foreach ([
        'Profil autora' => $profile,
        'Články autora' => $articles,
        'Novinky autora' => BASE_URL . '/news/index.php?autor=' . rawurlencode($slug),
    ] as $action => $href) {
        $label = $listing->evaluate("normalize-space($card//a[@href='$href' and starts-with(normalize-space(.), '$action')])");
        $check($name !== '' && str_contains($label, $name), 'Chybný cíl nebo chybějící jméno u odkazu: ' . $action);
    }

    foreach ([
        'clanky' => [$articleTitle, $newsTitle, 'Číst článek'],
        'novinky' => [$newsTitle, $articleTitle, 'Zobrazit novinku'],
    ] as $type => [$wanted, $excluded, $action]) {
        $path = $profile . '?typ=' . $type;
        $detail = $read($path);
        $check($detail->evaluate("count(//h2[@id='author-content-title' and @tabindex='-1'])") === 1.0,
            'Chybí cíl přesunu na obsah autora: ' . $type);
        $filter = "//nav[@aria-labelledby='author-content-filter-heading']//a[@aria-current='page']";
        $check($detail->evaluate("count($filter)") === 1.0
            && $detail->evaluate("string($filter/@href)") === $path . '#author-content-title'
            && str_contains($detail->evaluate("normalize-space($filter)"), 'vybráno'),
            'Filtr nemá jedinou aktuální a textově označenou volbu: ' . $type);
        $section = "//section[@aria-labelledby='author-content-title']";
        $text = $detail->evaluate("normalize-space($section)");
        $label = $detail->evaluate("normalize-space($section//a[starts-with(normalize-space(.), '$action')])");
        $check(str_contains($label, $wanted) && !str_contains($text, $excluded),
            'Odkaz na příspěvek postrádá název nebo filtr míchá typy: ' . $type);
    }

    $fallback = $read($profile . '?typ%5B%5D=novinky&strana%5B%5D=2');
    $text = $fallback->evaluate("normalize-space(//section[@aria-labelledby='author-content-title'])");
    $check(str_contains($text, $articleTitle) && str_contains($text, $newsTitle),
        'Vícenásobný parametr filtru nevrátil všechen obsah.');
    $invalid = fetchUrl($baseUrl . BASE_URL . '/author.php?slug%5B%5D=' . rawurlencode($slug), '', 0);
    $check(httpIntegrationStatusCode($invalid) === 404, 'Pole místo slugu autora musí vrátit 404.');
    return $issues;
}
