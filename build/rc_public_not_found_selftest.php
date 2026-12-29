<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}

function notFoundCheck(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

// Skutečný renderer končí přes exit. Každý požadavek proto běží ve vlastním CLI.
function notFoundResponse(string $scenario): string
{
    $command = [PHP_BINARY];
    $ini = php_ini_loaded_file();
    if ($ini !== false) {
        $command[] = '-c';
        $command[] = $ini;
    }
    $command[] = __FILE__;
    $command[] = $scenario;
    $process = proc_open($command, [1 => ['pipe', 'w'], 2 => STDERR], $pipes);
    if (!is_resource($process)) {
        throw new RuntimeException('Nepodařilo se spustit PHP CLI.');
    }
    $output = stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    $code = proc_close($process);
    if ($code !== 0 || !is_string($output)) {
        throw new RuntimeException($scenario . ': ' . $output);
    }
    return $output;
}

function h(?string $value): string
{
    return htmlspecialchars($value ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function getSetting(string $key, string $default = ''): string
{
    return match ($key) {
        'site_name' => 'Ukázka & web',
        'active_theme' => BASE_URL === '' ? 'default' : 'civic',
        'ga4_measurement_id' => 'G-FIXTURE',
        'custom_head_code', 'custom_footer_code' => 'Měření obsahu',
        default => $default,
    };
}

function isLoggedIn(): bool
{
    return false;
}

function isModuleEnabled(string $module): bool
{
    return $module === 'contact' && BASE_URL !== '';
}

function siteNav(string $current = ''): string
{
    notFoundCheck($current === '', 'Na 404 nesmí být označena běžná stránka jako aktuální.');
    return '<nav aria-label="Hlavní navigace"><a href="' . h(BASE_URL . '/index.php') . '">Domů</a></nav>';
}

function sendNoStoreNoIndexHeaders(): void
{
    $GLOBALS['noStoreNoIndex'] = true;
}

function sendNoSniffHeader(): void
{
    $GLOBALS['noSniff'] = true;
}

function trackPageView(string $pageType = 'other', ?int $refId = null): void
{
    throw new RuntimeException('404 nesmí zapisovat návštěvu běžného obsahu.');
}

function siteFooter(bool $onVisitorLogin = false): string
{
    trackPageView();
    return '';
}

if (isset($argv[1])) {
    require_once dirname(__DIR__) . '/lib/theme.php';
    set_error_handler(static function (int $severity, string $message, string $file, int $line): void {
        throw new ErrorException($message, 0, $severity, $file, $line);
    });
    $custom = $argv[1] === 'module';
    if ($custom) {
        $_SESSION = ['cms_theme_preview' => ['theme' => 'default'], 'cms_theme_preview_expired' => true, 'other' => 'keep'];
    } else {
        unset($_SESSION);
    }
    define('BASE_URL', $custom ? '/kora' : '');
    $_SERVER['REQUEST_METHOD'] = $argv[1] === 'head' ? 'HEAD' : 'GET';
    $_SERVER['REQUEST_URI'] = BASE_URL . '/page.php?slug=chybejici-obsah&preview=nevracet-parametr';
    register_shutdown_function(static function () use ($custom): void {
        if ($custom) {
            notFoundCheck($_SESSION === ['other' => 'keep'], 'Anonymní požadavek má vyčistit jen náhled.');
        } else {
            notFoundCheck(!isset($_SESSION), 'Chybová stránka nesmí zakládat relaci kvůli náhledu.');
        }
        notFoundCheck(http_response_code() === 404, 'Chybí HTTP 404.');
        notFoundCheck(!empty($GLOBALS['noStoreNoIndex']) && !empty($GLOBALS['noSniff']), 'Chybí volání helperů hlaviček.');
    });
    renderPublicNotFoundPage([
        'title' => $custom ? 'Článek nenalezen' : ' ',
        'current_nav' => 'blog',
        'page_kind' => 'home',
        'body_class' => $custom ? 'page-blog-article-not-found' : [],
        'meta' => [
            'url' => $_SERVER['REQUEST_URI'],
            'canonical' => '/chybejici-obsah',
            'title' => 'nevracet-parametr',
        ],
        'view_data' => $custom
            ? ['message' => 'Článek „Jaro & léto“ už není dostupný.']
            : ['title' => [], 'message' => ' '],
    ]);
    throw new RuntimeException('Po odpovědi nesmí pokračovat běžný controller.');
}

notFoundCheck(notFoundResponse('head') === '', 'HEAD musí skončit bez těla.');
foreach (['default' => '', 'module' => '/kora'] as $scenario => $base) {
    $html = notFoundResponse($scenario);
    $doc = new DOMDocument();
    notFoundCheck($doc->loadHTML($html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING), 'Neplatný dokument.');
    $xpath = new DOMXPath($doc);
    $title = $base === '' ? 'Stránka nenalezena' : 'Článek nenalezen';
    $message = $base === '' ? 'Požadovaný obsah se nepodařilo najít nebo už není veřejně dostupný.' : 'Článek „Jaro & léto“ už není dostupný.';
    notFoundCheck($xpath->evaluate('string(/html/@lang)') === 'cs', 'Chybí jazyk dokumentu.');
    notFoundCheck($xpath->evaluate('string(//title)') === '404: ' . $title . ' – Ukázka & web', 'Chybné pojmenování stránky.');
    notFoundCheck($xpath->evaluate('count(//h1)') === 1.0 && $xpath->evaluate('string(//main//h1)') === $title, 'Nadpis chyby.');
    notFoundCheck(str_contains((string)$xpath->evaluate('string(//main)'), $message), 'Chybí vysvětlení chyby.');
    notFoundCheck($xpath->evaluate('count(//body/a[@class="skip-link" and @href="#obsah"])') === 1.0
        && $xpath->evaluate('count(//main[@id="obsah" and @tabindex="-1"])') === 1.0, 'Neplatný cíl přeskočení.');
    notFoundCheck($xpath->evaluate('count(//main//nav[@aria-labelledby="not-found-links"])') === 1.0
        && $xpath->evaluate('count(//*[@id="not-found-links" and normalize-space()!=""])') === 1.0, 'Chybí název navigace.');
    notFoundCheck($xpath->evaluate('count(//meta[@name="robots" and contains(@content,"noindex")])') === 1.0
        && $xpath->evaluate('count(//link[@rel="canonical"] | //meta[@property="og:url"] | //script | //form)') === 0.0,
        '404 nesmí publikovat metadata obsahu, formulář nebo měření.');
    foreach (['nevracet-parametr', 'chybejici-obsah', 'G-FIXTURE', 'Měření obsahu'] as $marker) {
        notFoundCheck(!str_contains($html, $marker), 'Na stránce zůstal údaj: ' . $marker);
    }
    $theme = $base === '' ? 'default' : 'civic';
    notFoundCheck(str_contains($html, $base . '/themes/default/assets/public-core.css')
        && str_contains($html, $base . '/themes/' . $theme . '/assets/public.css')
        && str_contains($html, 'page-not-found') && ($base === '' || str_contains($html, 'page-blog-article-not-found')),
        'Chybí sdílené styly, aktivní šablona nebo třída modulu.');

    $targets = [];
    foreach ($doc->getElementsByTagName('a') as $link) {
        notFoundCheck(trim($link->textContent) !== '', 'Nepojmenovaný odkaz.');
        $targets[] = $link->getAttribute('href');
    }
    $expected = ['#obsah', $base . '/index.php', $base . '/search.php'];
    if ($base !== '') {
        $expected[] = $base . '/contact/index.php';
    }
    notFoundCheck(array_values(array_unique($targets)) === $expected, 'Neplatné odkazy nebo odkaz na vypnutý modul.');
}
echo "OK: veřejná 404, HEAD, metadata, navigace a přístupnost.\n";
