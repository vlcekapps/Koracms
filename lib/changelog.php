<?php

declare(strict_types=1);

function normalizeChangelogMarkdown(string|false $markdown): ?string
{
    if ($markdown === false || !mb_check_encoding($markdown, 'UTF-8')) {
        return null;
    }
    if (str_starts_with($markdown, "\xEF\xBB\xBF")) {
        $markdown = substr($markdown, 3);
    }
    return trim($markdown) === '' ? null : $markdown;
}

/**
 * Accept only the HTML returned by renderProjectMarkdown(). Keep the full
 * document available to themes that do not use the version index.
 *
 * @return array{
 *   changelogHtml:string,
 *   changelogIntroHtml:string,
 *   changelogVersions:list<array{id:string,label:string,headingHtml:string,bodyHtml:string}>
 * }|null
 */
function buildChangelogViewData(string $html): ?array
{
    $html = preg_replace('~\A\s*<h1>Changelog</h1>\s*~i', '', $html) ?? $html;
    $html = str_replace(['<h1>', '</h1>'], ['<h2>', '</h2>'], $html);
    if (preg_match('/[^\p{Z}\p{C}]/u', normalizePlainText($html)) !== 1) {
        return null;
    }

    // Without a blank line after a bullet, Parsedown attaches the next version
    // to the end of that bullet (e.g. 3.3.1). Close the list before the heading.
    $html = preg_replace('~\n(<h2>\[[^\n]*</h2>)(</li>\n</ul>)~', "$2\n$1", $html) ?? $html;

    // Parsedown escapes code. Ignore headings inside quoted examples and lists
    // as well, so splitting at a release never breaks those containers.
    preg_match_all('~</?(?:blockquote|li)>|<h2>(.*?)</h2>~', $html, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
    $depth = 0;
    $versions = [];
    $usedIds = [];
    $intro = $html;
    $offset = 0;
    $pattern = '/^\[?(Unreleased|\d+(?:\.\d+)+(?:[-+][\w.+-]+)?)\]?(?:\s|$)/i';
    foreach ($matches as $match) {
        [$tag, $position] = $match[0];
        if (!isset($match[1])) {
            $depth += str_starts_with($tag, '</') ? -1 : 1;
            continue;
        }
        $heading = $match[1][0];
        if ($depth !== 0 || !preg_match($pattern, normalizePlainText($heading), $version)) {
            continue;
        }

        $body = substr($html, $offset, $position - $offset);
        if ($versions === []) {
            $intro = $body;
        } else {
            $versions[count($versions) - 1]['bodyHtml'] = $body;
        }
        $offset = $position + strlen($tag);
        $base = 'changelog-' . slugify($version[1]);
        $id = $base;
        for ($suffix = 2; isset($usedIds[$id]); $suffix++) {
            $id = $base . '-' . $suffix;
        }
        $usedIds[$id] = true;
        $versions[] = [
            'id' => $id,
            'label' => $version[1],
            'headingHtml' => $heading,
            'bodyHtml' => '',
        ];
    }
    if ($versions !== []) {
        $versions[count($versions) - 1]['bodyHtml'] = substr($html, $offset);
    }

    return ['changelogHtml' => $html, 'changelogIntroHtml' => $intro, 'changelogVersions' => $versions];
}
