<?php

// UI komponenty – patička, cookie banner, SEO, admin bar, a11y, favicon, údržba, log – extrahováno z db.php

function showAdminNavigation(): bool
{
    return isLoggedIn() && !isPublicUser() && currentUserHasCapability('admin_access');
}

function accountLogoutForm(string $buttonClass = ''): string
{
    $target = BASE_URL . (isPublicUser() ? '/public_logout.php' : '/admin/logout.php');
    return '<form class="account-logout" method="post" action="' . h($target) . '">'
        . '<input type="hidden" name="csrf_token" value="' . h(csrfToken()) . '">'
        . '<fieldset><legend class="sr-only">Ukončení přihlášení</legend>'
        . '<button type="submit" class="' . h($buttonClass) . '">Odhlásit se</button></fieldset></form>';
}

/** @return never */
function handleAccountLogout(string $method, bool $adminRoute): void
{
    if (!isLoggedIn()) {
        header('Location: ' . BASE_URL . '/index.php', true, 303);
        exit;
    }

    $retry = $method === 'POST';
    if ($retry && $adminRoute === showAdminNavigation() && csrfTokenMatchesSession($_POST['csrf_token'] ?? null)) {
        logout();
        header('Location: ' . BASE_URL . '/index.php', true, 303);
        exit;
    }

    // Starý odkaz nebo formulář z jiné relace nesmí odhlásit aktuální účet.
    if ($retry) {
        http_response_code(403);
    }
    $title = isPublicUser() ? 'Odhlášení návštěvníka' : 'Odhlášení z administrace';
    $back = BASE_URL . (isPublicUser() ? '/public_profile.php' : '/admin/index.php');
    echo '<!DOCTYPE html><html lang="cs"><head><meta charset="utf-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<title>' . $title . '</title>' . adminLoginStylesheetTag() . '</head><body>'
        . '<a href="#obsah" class="skip-link">Přeskočit na obsah</a>'
        . '<main id="obsah" tabindex="-1"><h1>' . $title . '</h1>'
        . ($retry ? '<p class="error" role="alert">Odhlášení se nepodařilo ověřit. Přihlášení stále platí. Zkuste to znovu.</p>' : '')
        . '<p>Chcete se na tomto zařízení odhlásit?</p>'
        . accountLogoutForm()
        . '<p><a href="' . h($back) . '">Pokračovat bez odhlášení</a></p></main></body></html>';
    exit;
}

/** @return array{url:string,label:string}|null */
function visitorAccountLink(): ?array
{
    if (isLoggedIn()) {
        return isPublicUser() ? ['url' => BASE_URL . '/public_profile.php', 'label' => 'Můj profil'] : null;
    }

    if (!isModuleEnabled('reservations') && !isModuleEnabled('shop')) {
        return null;
    }

    return ['url' => BASE_URL . '/public_login.php', 'label' => 'Přihlášení pro návštěvníky'];
}

function siteFooter(bool $onVisitorLogin = false): string
{
    trackPageView();

    $year     = date('Y');
    $siteName = h(getSetting('site_name', 'Kora CMS'));
    $b        = BASE_URL;

    $version = KORA_VERSION;
    $versionHtml = h($version);

    $footerWidgets = renderZone('footer', 'footer-widgets');
    $footerHelpLinks = [];
    if (isModuleEnabled('contact')) {
        $footerHelpLinks[] = "<li><a href=\"{$b}/contact/index.php\">Kontakt</a></li>";
    }
    if (isModuleEnabled('chat')) {
        $footerHelpLinks[] = "<li><a href=\"{$b}/chat/index.php\">Chat</a></li>";
    }
    $footerHelpNavigation = '';
    if ($footerHelpLinks !== []) {
        $footerHelpNavigation = '  <nav class="footer-help-nav" aria-labelledby="site-footer-help-heading">' . "\n"
            . '    <h2 id="site-footer-help-heading">Pomoc a kontakt</h2>' . "\n"
            . "    <ul>\n"
            . '      ' . implode("\n      ", $footerHelpLinks) . "\n"
            . "    </ul>\n"
            . "  </nav>\n";
    }
    $accountLinks = [];
    $visitorLink = visitorAccountLink();
    if ($visitorLink !== null && !$onVisitorLogin) {
        if (isLoggedIn() && isModuleEnabled('reservations')) {
            $accountLinks[] = "<a href=\"{$b}/reservations/my.php\">Moje rezervace</a>";
        }
        if (isLoggedIn() && isModuleEnabled('shop')) {
            $accountLinks[] = "<a href=\"{$b}/shop/my.php\">Moje objednávky</a>";
        }
        $accountLinks[] = '<a href="' . h($visitorLink['url']) . '">' . h($visitorLink['label']) . '</a>';
        if (isLoggedIn()) {
            $accountLinks[] = accountLogoutForm();
        } elseif (publicRegistrationEnabled()) {
            $accountLinks[] = "<a href=\"{$b}/register.php\">Registrace</a>";
        }
    }
    if (!isLoggedIn() && !$onVisitorLogin) {
        $accountLinks[] = "<a href=\"{$b}/admin/login.php\">Přihlášení do administrace</a>";
    }

    return "<footer>\n"
         . $footerWidgets
         . $footerHelpNavigation
         . "  <p>&copy; {$year} {$siteName}</p>\n"
         . "  <p><a href=\"{$b}/feed.php\">RSS</a></p>\n"
         . ($accountLinks !== [] ? '  <div class="footer-account">' . implode(' &middot; ', $accountLinks) . "</div>\n" : '')
         . "  <p><small><a href=\"https://github.com/vlcekapps/Koracms\" rel=\"noopener noreferrer\" target=\"_blank\">Kora CMS {$versionHtml}" . newWindowLinkSrOnlySuffix() . "</a></small></p>\n"
         . "</footer>\n"
         . cookieBanner();
}

/**
 * Vrátí HTML cookie lišty – zobrazí se jen při první návštěvě.
 * Volbu uloží do cookie cms_cookie (1=přijato, 0=odmítnuto) na 365 dní.
 */
function cookieBanner(): string
{
    if (getSetting('cookie_consent_enabled', '0') !== '1') {
        return '';
    }
    $text = h(getSetting(
        'cookie_consent_text',
        'Tento web používá soubory cookies ke zlepšení vašeho zážitku z prohlížení.'
    ));
    $nonce = cspNonce();
    return '<div id="cookie-banner" role="dialog" aria-labelledby="cookie-heading" aria-modal="true" class="cookie-banner" hidden>' . "\n"
         . '  <p id="cookie-heading" class="cookie-banner__heading">' . "\n"
         . '    <strong>Soubory cookies</strong> &ndash; ' . $text . "\n"
         . '  </p>' . "\n"
         . '  <div class="cookie-banner__actions">' . "\n"
         . '    <button id="cookie-accept" type="button" class="cookie-banner__button cookie-banner__button--accept">Přijmout</button>' . "\n"
         . '    <button id="cookie-decline" type="button" class="cookie-banner__button cookie-banner__button--decline">Odmítnout</button>' . "\n"
         . '  </div>' . "\n"
         . '</div>' . "\n"
         . '<script nonce="' . $nonce . '">' . "\n"
         . '(function(){' . "\n"
         . '  function getCk(n){var v=\'; \'+document.cookie,p=v.split(\'; \'+n+\'=\');if(p.length===2)return p.pop().split(\';\').shift();}' . "\n"
         . '  function setCk(n,v,d){var e=new Date();e.setTime(e.getTime()+(d*864e5));document.cookie=n+\'=\'+v+\';expires=\'+e.toUTCString()+\';path=/;SameSite=Lax\';}' . "\n"
         . '  var b=document.getElementById(\'cookie-banner\');' . "\n"
         . '  var ac=document.getElementById(\'cookie-accept\');' . "\n"
         . '  var dc=document.getElementById(\'cookie-decline\');' . "\n"
         . '  if(!getCk(\'cms_cookie\')){b.hidden=false;setTimeout(function(){ac.focus();},50);}' . "\n"
         . '  function hide(v){setCk(\'cms_cookie\',v,365);b.hidden=true;}' . "\n"
         . '  ac.addEventListener(\'click\',function(){hide(\'1\');if(window._koraGa4Id){var s=document.createElement(\'script\');s.async=true;s.nonce=' . json_encode($nonce) . ';s.src=\'https://www.googletagmanager.com/gtag/js?id=\'+window._koraGa4Id;document.head.appendChild(s);window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments);}gtag(\'js\',new Date());gtag(\'config\',window._koraGa4Id);}});' . "\n"
         . '  dc.addEventListener(\'click\',function(){hide(\'0\');});' . "\n"
         . '  b.addEventListener(\'keydown\',function(e){' . "\n"
         . '    if(e.key!==\'Tab\')return;' . "\n"
         . '    var els=b.querySelectorAll(\'button\');' . "\n"
         . '    if(e.shiftKey&&document.activeElement===els[0]){e.preventDefault();els[els.length-1].focus();}' . "\n"
         . '    else if(!e.shiftKey&&document.activeElement===els[els.length-1]){e.preventDefault();els[0].focus();}' . "\n"
         . '  });' . "\n"
         . '})();' . "\n"
         . '</script>' . "\n";
}

/**
 * Vrátí HTML meta tagů pro SEO a Open Graph.
 *
 * @param array{title?:string,description?:string,image?:string,image_alt?:string,image_width?:int|string,image_height?:int|string,image_type?:string,url?:string,canonical?:string,type?:string,published_time?:string,modified_time?:string,updated_time?:string} $meta
 */
function seoMeta(array $meta = []): string
{
    $siteName = h(getSetting('site_name', 'Kora CMS'));
    $title = isset($meta['title']) ? h($meta['title']) : $siteName;
    $desc  = isset($meta['description']) ? h($meta['description']) : h(getSetting('site_description', ''));
    $image = trim((string)($meta['image'] ?? ''));
    $imageAlt = trim((string)($meta['image_alt'] ?? ''));
    $url = isset($meta['url']) ? seoCanonicalUrl((string)$meta['url']) : '';
    $canonical = isset($meta['canonical'])
        ? seoCanonicalUrl((string)$meta['canonical'])
        : seoCanonicalUrl((string)($meta['url'] ?? ''));
    $type  = isset($meta['type']) ? h($meta['type']) : 'website';

    if ($image === '') {
        $def = getSetting('og_image_default', '');
        if ($def !== '') {
            $image = '/uploads/' . ltrim($def, '/');
        }
    }
    $image = $image !== '' ? seoCanonicalUrl($image) : '';
    $imageDetails = $image !== '' ? seoImageDetails($image) : [];
    $imageWidth = seoPositiveInt($meta['image_width'] ?? ($imageDetails['width'] ?? 0));
    $imageHeight = seoPositiveInt($meta['image_height'] ?? ($imageDetails['height'] ?? 0));
    $imageType = trim((string)($meta['image_type'] ?? ($imageDetails['type'] ?? '')));
    if ($imageAlt === '') {
        $imageAlt = isset($meta['title']) ? trim((string)$meta['title']) : getSetting('site_name', 'Kora CMS');
    }
    $twitterCard = $image !== '' ? 'summary_large_image' : 'summary';
    $publishedTime = seoDateTime((string)($meta['published_time'] ?? ''));
    $modifiedTime = seoDateTime((string)($meta['modified_time'] ?? ($meta['updated_time'] ?? '')));
    $updatedTime = seoDateTime((string)($meta['updated_time'] ?? ($meta['modified_time'] ?? '')));

    $out  = "  <meta name=\"description\" content=\"{$desc}\">\n";
    if ($canonical !== '') {
        $out .= '  <link rel="canonical" href="' . h($canonical) . "\">\n";
    }
    $out .= "  <meta property=\"og:type\" content=\"{$type}\">\n";
    $out .= "  <meta property=\"og:title\" content=\"{$title}\">\n";
    $out .= "  <meta property=\"og:site_name\" content=\"{$siteName}\">\n";
    $out .= "  <meta property=\"og:locale\" content=\"cs_CZ\">\n";
    if ($desc  !== '') {
        $out .= "  <meta property=\"og:description\" content=\"{$desc}\">\n";
    }
    if ($image !== '') {
        $out .= '  <meta property="og:image" content="' . h($image) . "\">\n";
        $out .= '  <meta property="og:image:secure_url" content="' . h($image) . "\">\n";
        if ($imageType !== '') {
            $out .= '  <meta property="og:image:type" content="' . h($imageType) . "\">\n";
        }
        if ($imageWidth > 0) {
            $out .= '  <meta property="og:image:width" content="' . $imageWidth . "\">\n";
        }
        if ($imageHeight > 0) {
            $out .= '  <meta property="og:image:height" content="' . $imageHeight . "\">\n";
        }
        if ($imageAlt !== '') {
            $out .= '  <meta property="og:image:alt" content="' . h($imageAlt) . "\">\n";
        }
    }
    if ($url !== '') {
        $out .= '  <meta property="og:url" content="' . h($url) . "\">\n";
    }
    if ($publishedTime !== '') {
        $out .= '  <meta property="article:published_time" content="' . h($publishedTime) . "\">\n";
    }
    if ($modifiedTime !== '') {
        $out .= '  <meta property="article:modified_time" content="' . h($modifiedTime) . "\">\n";
    }
    if ($updatedTime !== '') {
        $out .= '  <meta property="og:updated_time" content="' . h($updatedTime) . "\">\n";
    }
    $out .= '  <meta name="twitter:card" content="' . h($twitterCard) . "\">\n";
    $out .= "  <meta name=\"twitter:title\" content=\"{$title}\">\n";
    if ($desc !== '') {
        $out .= "  <meta name=\"twitter:description\" content=\"{$desc}\">\n";
    }
    if ($image !== '') {
        $out .= '  <meta name="twitter:image" content="' . h($image) . "\">\n";
    }
    return $out;
}

function seoPositiveInt(mixed $value): int
{
    if (is_int($value)) {
        return max(0, $value);
    }

    if (is_string($value) && preg_match('/^\d+$/', $value)) {
        return max(0, (int)$value);
    }

    return 0;
}

function seoDateTime(string $value): string
{
    $value = trim($value);
    if ($value === '') {
        return '';
    }

    $timestamp = strtotime($value);
    if ($timestamp === false) {
        return '';
    }

    return date(DATE_ATOM, $timestamp);
}

/**
 * @return array{width?:int,height?:int,type?:string}
 */
function seoImageDetails(string $imageUrl): array
{
    $path = (string)(parse_url($imageUrl, PHP_URL_PATH) ?? '');
    if ($path === '') {
        return [];
    }

    $basePath = trim((string)(parse_url(siteUrl('/'), PHP_URL_PATH) ?? ''), '/');
    $decodedPath = rawurldecode($path);
    if ($basePath !== '' && str_starts_with(ltrim($decodedPath, '/'), $basePath . '/')) {
        $decodedPath = '/' . substr(ltrim($decodedPath, '/'), strlen($basePath) + 1);
    }
    if (!str_starts_with($decodedPath, '/uploads/') || str_contains($decodedPath, '..')) {
        return [];
    }

    $filePath = dirname(__DIR__) . str_replace('/', DIRECTORY_SEPARATOR, $decodedPath);
    if (!is_file($filePath)) {
        return [];
    }

    $imageInfo = @getimagesize($filePath);
    if (!is_array($imageInfo)) {
        return [];
    }

    return [
        'width' => (int)$imageInfo[0],
        'height' => (int)$imageInfo[1],
        'type' => trim((string)$imageInfo['mime']),
    ];
}

function seoCanonicalUrl(string $target): string
{
    $target = trim($target);
    if ($target === '') {
        return '';
    }

    if (preg_match('/[\x00-\x1F\x7F]/', $target)) {
        return '';
    }

    $parts = parse_url($target);
    if ($parts === false) {
        return '';
    }

    if (isset($parts['scheme']) || isset($parts['host'])) {
        $scheme = strtolower((string)($parts['scheme'] ?? ''));
        $host = (string)($parts['host'] ?? '');
        if (!in_array($scheme, ['http', 'https'], true) || $host === '' || isset($parts['user']) || isset($parts['pass'])) {
            return '';
        }

        $port = isset($parts['port']) ? ':' . (int)$parts['port'] : '';
        $path = (string)($parts['path'] ?? '/');
        $query = isset($parts['query']) ? '?' . $parts['query'] : '';
        return $scheme . '://' . $host . $port . $path . $query;
    }

    $safeTarget = internalRedirectTarget($target, '');
    if ($safeTarget === '') {
        return '';
    }

    if (BASE_URL !== '' && ($safeTarget === BASE_URL || str_starts_with($safeTarget, BASE_URL . '/'))) {
        $safeTarget = substr($safeTarget, strlen(BASE_URL));
        if ($safeTarget === '') {
            $safeTarget = '/';
        }
    }

    return siteUrl($safeTarget);
}

/**
 * @param array<int, int|string> $ids
 * @return array<int, true>
 */
function publicEditableArticleIds(array $ids): array
{
    if ($ids === [] || !showAdminNavigation() || !currentUserHasCapability('blog_manage_own')) {
        return [];
    }
    $ids = array_values(array_unique(array_map('intval', $ids)));
    if (canManageOwnBlogOnly()) {
        // Stejná omezení autora a členství v týmu jako v editoru, najednou pro celý výpis.
        $scope = adminEditableArticleScope();
        $slots = implode(',', array_fill(0, count($ids), '?'));
        $stmt = db_connect()->prepare("SELECT a.id FROM cms_articles a WHERE a.id IN ($slots) AND {$scope['sql']}");
        $stmt->execute([...$ids, ...$scope['params']]);
        $ids = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    }
    return array_fill_keys($ids, true);
}

function publicAdminEditUrl(string $target): string
{
    $target = internalRedirectTarget($target);
    $path = (string)parse_url($target, PHP_URL_PATH);
    if (!showAdminNavigation() || dirname($path) !== BASE_URL . '/admin') {
        return '';
    }
    $capability = adminRouteCapability($path);
    $requirement = adminRouteModuleRequirement($path);
    if ($capability === null || !currentUserHasCapability($capability)
        || ($requirement !== null && !isModuleEnabled($requirement['module']))) {
        return '';
    }
    $file = basename($path);
    if ($file === 'blog_form.php' || $file === 'news_form.php') {
        parse_str((string)parse_url($target, PHP_URL_QUERY), $params);
        $id = filter_var($params['id'] ?? null, FILTER_VALIDATE_INT);
        if (!$id || $id < 1) {
            return '';
        }
        if ($file === 'blog_form.php' && !isset(publicEditableArticleIds([$id])[$id])) {
            return '';
        }
        if ($file === 'news_form.php' && canManageOwnNewsOnly()) {
            $stmt = db_connect()->prepare('SELECT 1 FROM cms_news WHERE id = ? AND author_id = ? AND deleted_at IS NULL');
            $stmt->execute([$id, currentUserId()]);
            if (!$stmt->fetchColumn()) {
                return '';
            }
        }
    }
    return $target;
}

/**
 * Vrátí HTML administrátorské lišty (viditelné jen přihlášeným uživatelům).
 *
 * @param string $editUrl URL tlačítka "Upravit" – prázdné = pouze odkaz na admin
 */
function adminBar(string $editUrl = ''): string
{
    if (!showAdminNavigation()) {
        return '';
    }
    $b   = BASE_URL;
    $out = '<div id="admin-bar" role="navigation" aria-labelledby="public-admin-bar-heading" class="public-admin-bar">'
         . '<h2 id="public-admin-bar-heading" class="sr-only">Administrace webu</h2>'
         . '<a href="' . $b . '/admin/index.php" class="public-admin-bar__link"><span aria-hidden="true">&#9881;</span> Admin</a>';
    $editUrl = publicAdminEditUrl($editUrl);
    if ($editUrl !== '') {
        $out .= ' <a href="' . h($editUrl) . '" class="public-admin-bar__link public-admin-bar__link--edit"><span aria-hidden="true">&#9998;</span> Upravit</a>';
    }
    $out .= '<div class="public-admin-bar__spacer">'
          . accountLogoutForm('public-admin-bar__link')
          . '</div>';
    $out .= '</div>';
    return $out;
}

/**
 * Vrátí odkaz na sdílené styly pro samostatné administrační přihlašovací obrazovky.
 */
function adminLoginStylesheetTag(): string
{
    return '  <link rel="stylesheet" href="' . h(BASE_URL . '/admin/assets/login.css') . '">' . "\n";
}

/**
 * Vrátí odkaz na sdílené styly pro administrační content/media picker.
 */
function adminContentReferencePickerStylesheetTag(): string
{
    return '  <link rel="stylesheet" href="' . h(BASE_URL . '/admin/assets/content-reference-picker.css') . '">' . "\n";
}

/**
 * Vrátí odkaz na sdílené styly pro samostatné systémové obrazovky.
 */
function standaloneStylesheetTag(): string
{
    return '  <link rel="stylesheet" href="' . h(BASE_URL . '/assets/standalone.css') . '">' . "\n";
}

/**
 * Vrátí HTML tagu <link rel="icon"> pro favicon (pokud je nastaven).
 */
function faviconTag(): string
{
    $favicon = getSetting('site_favicon', '');
    if ($favicon === '') {
        return '';
    }
    $url = h(BASE_URL . '/uploads/site/' . $favicon);
    return "  <link rel=\"icon\" href=\"{$url}\">\n"
         . "  <link rel=\"apple-touch-icon\" href=\"{$url}\">\n";
}

/**
 * Pokud je zapnut režim údržby, zobrazí stránku údržby a ukončí skript.
 * Redakce může web zkontrolovat, veřejný účet údržbu neobchází.
 */
function checkMaintenanceMode(string $format = 'html'): void
{
    if (getSetting('maintenance_mode', '0') !== '1') {
        return;
    }
    if (isLoggedIn() && currentUserHasCapability('admin_access')) {
        // I soubory a kanály, které později nastavují vlastní cache, jsou nyní jen náhled.
        sendNoStoreNoIndexHeaders();
        header_register_callback('sendNoStoreNoIndexHeaders');
        return;
    }
    if ($format === 'html') {
        require dirname(__DIR__) . '/maintenance.php';
        exit;
    }

    sendMaintenanceHeaders();
    $isHead = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'HEAD';
    if ($format === 'json') {
        sendOperationalJsonHeaders();
        if (!$isHead) {
            echo jsonResponsePayload(['error' => 'maintenance'], false);
        }
    } else {
        sendContentTypeNoSniffHeaders('text/plain; charset=UTF-8');
        if (!$isHead) {
            echo 'Probíhá údržba webu. Zkuste to prosím později.';
        }
    }
    exit;
}

function sendMaintenanceHeaders(): void
{
    http_response_code(503);
    header('Retry-After: 3600');
    sendNoStoreNoIndexHeaders();
    sendNoSniffHeader();
}

/**
 * @param list<string> $errorFields
 */
function adminReplyFlashStore(
    string $scope,
    int $entityId,
    string $subject,
    string $message,
    array $errorFields = []
): void {
    $normalizedScope = strtolower(trim($scope));
    if ($normalizedScope === '' || $entityId <= 0) {
        return;
    }
    $key = $normalizedScope . ':' . $entityId;

    if (!isset($_SESSION['admin_reply_flash']) || !is_array($_SESSION['admin_reply_flash'])) {
        $_SESSION['admin_reply_flash'] = [];
    }

    $_SESSION['admin_reply_flash'][$key] = [
        'subject' => $subject,
        'message' => $message,
        'error_fields' => array_values(array_unique(array_map('strval', $errorFields))),
    ];
}

/**
 * @return array{subject:string,message:string,error_fields:list<string>}|array{}
 */
function adminReplyFlashPull(string $scope, int $entityId): array
{
    $normalizedScope = strtolower(trim($scope));
    if ($normalizedScope === '' || $entityId <= 0) {
        return [];
    }
    if (!isset($_SESSION['admin_reply_flash']) || !is_array($_SESSION['admin_reply_flash'])) {
        unset($_SESSION['admin_reply_flash']);
        return [];
    }
    $key = $normalizedScope . ':' . $entityId;
    $flash = $_SESSION['admin_reply_flash'][$key] ?? null;
    unset($_SESSION['admin_reply_flash'][$key]);
    if ($_SESSION['admin_reply_flash'] === []) {
        unset($_SESSION['admin_reply_flash']);
    }

    if (!is_array($flash)) {
        return [];
    }

    $errorFields = is_array($flash['error_fields'] ?? null)
        ? array_values(array_unique(array_map('strval', $flash['error_fields'])))
        : [];

    return [
        'subject' => (string)($flash['subject'] ?? ''),
        'message' => (string)($flash['message'] ?? ''),
        'error_fields' => $errorFields,
    ];
}

/**
 * @return list<string>
 */
function adminReplyValidationErrorFields(
    string $subject,
    string $message,
    string $confirmField,
    bool $confirmed
): array {
    return array_values(array_filter([
        trim($subject) === '' ? 'reply_subject' : null,
        trim($message) === '' ? 'reply_message' : null,
        !$confirmed ? $confirmField : null,
    ]));
}

/**
 * Zapíše záznam do audit logu (cms_log).
 */
function logAction(string $action, string $detail = ''): void
{
    try {
        $userId = function_exists('currentUserId') ? currentUserId() : null;
        db_connect()->prepare("INSERT INTO cms_log (action, detail, user_id) VALUES (?, ?, ?)")
            ->execute([$action, $detail, $userId]);
    } catch (\PDOException $e) {
        // Tabulka ještě neexistuje
    }
}

function adminBulkUsesTrash(string $module): bool
{
    return in_array($module, ['news', 'faq', 'pages', 'events', 'board', 'food', 'downloads', 'polls', 'gallery_albums', 'gallery_photos'], true);
}

/**
 * Vrátí kompletní bulk akce fieldset + form (sjednocený vzor).
 * Form se zavře hned za fieldsetem – checkboxy v tabulce mají form="bulk-form".
 *
 * @param string $module   Identifikátor modulu pro bulk.php
 * @param string $redirect URL pro redirect po akci
 * @param string $legend   Popisek fieldset legendy
 * @param string $itemLabel Jednotné číslo položky pro status text (např. "článek", "album")
 * @param bool   $showPublish Zobrazit tlačítka publikovat/skrýt
 */
function bulkActions(string $module, string $redirect, string $legend, string $itemLabel = 'položka', bool $showPublish = true): string
{
    $useTrash = adminBulkUsesTrash($module);
    $showPublish = $showPublish && !in_array($module, ['polls', 'blog_categories'], true)
        && currentUserHasCapability(adminContentApprovalCapability($module));
    $bulkDeleteConfirmError = ($_GET['error'] ?? '') === 'bulk_delete_confirm_required';
    $bulkDeleteErrorFields = $bulkDeleteConfirmError ? ['confirm_bulk_delete'] : [];
    $bulkIdPrefix = strtolower((string)preg_replace('/[^a-z0-9_-]+/i', '-', $module));
    $bulkIdPrefix = trim($bulkIdPrefix, '-');
    if ($bulkIdPrefix === '') {
        $bulkIdPrefix = 'bulk';
    }
    $bulkDeleteFormErrorId = $bulkIdPrefix . '-bulk-delete-form-error';
    $bulkDeleteReviewHelpId = $bulkIdPrefix . '-bulk-delete-review-help';
    $bulkDeleteCheckboxId = $bulkIdPrefix . '-confirm-bulk-delete';
    $bulkDeleteFieldErrorId = $bulkIdPrefix . '-confirm-bulk-delete-error';
    $bulkDeleteErrorMessage = $useTrash
        ? 'Položky nebyly přesunuty do Koše. Vyberte je znovu a potvrďte přesun.'
        : 'Sdílené hromadné smazání nejde provést bez potvrzení kontroly vybraných položek a dopadu smazání.';

    $out = '<form method="post" action="' . BASE_URL . '/admin/bulk.php" id="bulk-form"'
         . ($bulkDeleteConfirmError ? ' aria-describedby="' . h($bulkDeleteFormErrorId) . '"' : '') . '>'
         . '<input type="hidden" name="csrf_token" value="' . h(csrfToken()) . '">'
         . '<input type="hidden" name="module" value="' . h($module) . '">'
         . '<input type="hidden" name="redirect" value="' . h($redirect) . '">';
    if ($bulkDeleteConfirmError) {
        $out .= '<p id="' . h($bulkDeleteFormErrorId) . '" class="error" role="alert" aria-atomic="true">'
              . h($bulkDeleteErrorMessage)
              . '</p>';
    }
    $out .= '<fieldset class="admin-fieldset-card">'
         . '<legend>' . h($legend) . '</legend>'
         . '<p id="bulk-status" data-selection-status="bulk" class="field-help field-help--flush" aria-live="polite">Zatím není vybraná žádná ' . h($itemLabel) . '.</p>'
         . '<p id="' . h($bulkDeleteReviewHelpId) . '" class="field-help field-help--flush">'
         . ($useTrash ? 'Zkontrolujte vybrané položky. Po přesunu do Koše je může správce obnovit.'
             : 'Před smazáním zkontrolujte vybrané položky. Podle modulu může smazání odstranit také související soubory, metadata, revize, hlasy, objednávky nebo vazby.')
         . '</p>'
         . '<label for="' . h($bulkDeleteCheckboxId) . '" class="admin-checkbox-label">'
         . '<input type="checkbox" id="' . h($bulkDeleteCheckboxId) . '" name="confirm_bulk_delete" value="1"'
         . adminFieldAttributes('confirm_bulk_delete', $bulkDeleteErrorFields, [], [$bulkDeleteReviewHelpId], $bulkDeleteFieldErrorId)
         . ($useTrash ? '> Potvrzuji přesun vybraných položek do Koše.' : '> Zkontroloval(a) jsem vybrané položky a chci je smazat.')
         . '</label>';
    if ($bulkDeleteConfirmError) {
        $out .= '<small id="' . h($bulkDeleteFieldErrorId) . '" class="field-help field-error">'
              . ($useTrash ? 'Zaškrtněte potvrzení přesunu vybraných položek do Koše.'
                  : 'Před hromadným smazáním zaškrtněte potvrzení kontroly vybraných položek a dopadu smazání.')
              . '</small>';
    }
    $out .= '<div class="button-row">'
         . '<button type="submit" name="action" value="delete" class="btn btn-danger bulk-action-btn" disabled'
         . ($useTrash ? '>Přesunout vybrané do Koše' : ' data-confirm="Smazat vybrané?">Smazat vybrané') . '</button>';
    if ($showPublish) {
        $out .= '<button type="submit" name="action" value="publish" class="btn bulk-action-btn" disabled>Publikovat vybrané</button>'
              . '<button type="submit" name="action" value="hide" class="btn bulk-action-btn" disabled>'
              . ($module === 'news' ? 'Převést publikované novinky na koncept' : 'Skrýt vybrané') . '</button>';
    }
    $out .= '</div></fieldset></form>';
    return $out;
}

// Zachováme zpětnou kompatibilitu pro soubory, které ještě používají starý vzor
function bulkFormOpen(string $module, string $redirectPage): string
{
    return bulkActions($module, BASE_URL . '/admin/' . $redirectPage, 'Hromadné akce', 'položka', true);
}
function bulkFormClose(): string
{
    return '';
}
function bulkActionBar(bool $showPublish = true): string
{
    return '';
}

/**
 * Výběr v záhlaví patří tabulce, počet a akce celému formuláři.
 * Řádky jsou mimo formulář a odkazují na něj přes form="bulk-form".
 */
function bulkCheckboxJs(): string
{
    return '<script nonce="' . cspNonce() . '">' . <<<'JS'
(() => {
    const form = document.getElementById('bulk-form');
    if (!form) return;

    const controls = Array.from(form.elements);
    const rows = controls.filter(el => el.type === 'checkbox' && el.name === 'ids[]');
    const confirmations = controls.filter(el => el.type === 'checkbox'
        && (el.name === 'confirm_bulk_delete' || el.name === 'confirm_place_bulk_delete'));
    const buttons = controls.filter(el => el.matches('.bulk-action-btn'));
    const status = form.querySelector('[data-selection-status], #bulk-status');
    const emptyText = status?.textContent;
    const headers = Array.from(document.querySelectorAll(
        'input[data-check-all="bulk-form"], input#check-all:not([data-check-all]), input.bulk-select-all:not([data-check-all])'
    )).filter(el => el.type === 'checkbox' && (el.form === form || (!el.form && !el.hasAttribute('form'))));

    function selectable(row) {
        return row.form === form && !row.matches(':disabled');
    }

    function tableRows(header) {
        const table = header.closest('table');
        return table ? rows.filter(row => selectable(row) && row.closest('table') === table) : [];
    }

    function update(clearConfirmation = true) {
        const count = rows.filter(row => selectable(row) && row.checked).length;
        const reset = clearConfirmation && confirmations.some(el => el.checked);
        if (reset) confirmations.forEach(el => { el.checked = false; });
        buttons.forEach(button => { button.disabled = count === 0; });
        headers.forEach(header => {
            const group = tableRows(header);
            const selected = group.filter(row => row.checked).length;
            header.disabled = group.length === 0;
            header.checked = selected > 0 && selected === group.length;
            header.indeterminate = selected > 0 && selected < group.length;
        });
        if (status) {
            const message = (count ? 'Vybráno celkem: ' + count + '.' : emptyText)
                + (reset ? ' Potvrzení hromadné akce bylo zrušeno.' : '');
            if (status.textContent !== message) status.textContent = message;
        }
    }

    headers.forEach(header => header.addEventListener('change', () => {
        if (header.matches(':disabled')) return;
        tableRows(header).forEach(row => { row.checked = header.checked; });
        update();
    }));
    rows.forEach(row => row.addEventListener('change', () => {
        if (selectable(row)) update();
    }));
    confirmations.forEach(el => el.addEventListener('change', () => update(false)));

    // Při návratu historií neobnovovat ani souhlas v samostatném formuláři řádku.
    window.addEventListener('pageshow', () => {
        rows.forEach(row => {
            if (row.form !== form) return;
            row.closest('tr')?.querySelectorAll('input[type="checkbox"][name^="confirm_"]').forEach(el => {
                if (el.form && el.form === el.closest('form') && el.name.endsWith('_delete_' + row.value)) {
                    el.checked = false;
                }
            });
        });
        update();
    });

    // Dialog patří až k odeslání, ne také k obecnému click handleru v adminFooter().
    const prompts = new Map();
    buttons.forEach(button => {
        if (button.dataset.confirm) {
            prompts.set(button, button.dataset.confirm);
            delete button.dataset.confirm;
        }
    });
    form.addEventListener('submit', event => {
        const prompt = prompts.get(event.submitter || document.activeElement);
        if (prompt && !confirm(prompt)) event.preventDefault();
    });
    update();
})();
</script>
JS;
}

function adminOrderButtons(string $formId, string $key, string $title, int $index, int $total): void
{
    ?>
    <span class="admin-sort-controls">
      <?php foreach (['up' => 'Nahoru', 'down' => 'Dolů'] as $direction => $label): ?>
        <button type="submit" class="btn admin-sort-control" form="<?= h($formId) ?>"
                name="move" value="<?= h($direction . ':' . $key) ?>" data-move="<?= h($direction) ?>"
                <?= ($direction === 'up' ? $index === 0 : $index === $total - 1) ? 'disabled' : '' ?>>
          <?= h($label) ?><span class="sr-only"> v pořadí: <?= h($title) ?></span>
        </button>
      <?php endforeach; ?>
    </span>
    <?php
}

/**
 * Vrátí relativní čas v češtině (např. "před 5 minutami", "včera").
 */
function relativeTime(?string $datetime): string
{
    if ($datetime === null || trim($datetime) === '') {
        return '–';
    }
    try {
        $then = new \DateTimeImmutable($datetime);
    } catch (\Exception $e) {
        return '–';
    }
    $now  = new \DateTimeImmutable('now');
    $diff = $now->getTimestamp() - $then->getTimestamp();

    if ($diff < 0) {
        return 'právě teď';
    }

    if ($diff < 60) {
        return 'právě teď';
    }

    $minutes = (int)floor($diff / 60);
    if ($minutes < 60) {
        if ($minutes === 1) {
            return 'před 1 minutou';
        }
        if ($minutes >= 2 && $minutes <= 4) {
            return "před {$minutes} minutami";
        }
        return "před {$minutes} minutami";
    }

    $hours = (int)floor($diff / 3600);
    if ($hours < 24) {
        if ($hours === 1) {
            return 'před 1 hodinou';
        }
        if ($hours >= 2 && $hours <= 4) {
            return "před {$hours} hodinami";
        }
        return "před {$hours} hodinami";
    }

    $days = (int)floor($diff / 86400);
    if ($days === 1) {
        return 'včera';
    }
    if ($days >= 2 && $days <= 4) {
        return "před {$days} dny";
    }
    if ($days < 7) {
        return "před {$days} dny";
    }
    if ($days < 30) {
        $weeks = (int)floor($days / 7);
        if ($weeks === 1) {
            return 'před 1 týdnem';
        }
        return "před {$weeks} týdny";
    }

    $months = (int)floor($days / 30);
    if ($months < 12) {
        if ($months === 1) {
            return 'před 1 měsícem';
        }
        if ($months >= 2 && $months <= 4) {
            return "před {$months} měsíci";
        }
        return "před {$months} měsíci";
    }

    $years = (int)floor($days / 365);
    if ($years === 1) {
        return 'před 1 rokem';
    }
    if ($years >= 2 && $years <= 4) {
        return "před {$years} roky";
    }
    return "před {$years} lety";
}

// ──────────────────────── Content locking ────────────────────────────────

/**
 * Zapíše technickou chybu práce se zámkem obsahu.
 */
function contentLockLogError(string $operation, string $entityType, int $entityId, \Throwable $e): void
{
    koraLog('warning', 'content lock operation failed', [
        'operation' => $operation,
        'entity_type' => $entityType,
        'entity_id' => $entityId,
        'exception' => $e,
    ]);
}

/**
 * Pokusí se získat zámek obsahu. Pokud zámek drží jiný uživatel
 * a ještě nevypršel, vrátí informace o něm. Jinak zámek získá/obnoví a vrátí null.
 *
 * @return array{locked_by:string, locked_at:string}|null null = zámek získán; pole = zamčeno jiným uživatelem
 */
function acquireContentLock(string $entityType, int $entityId): ?array
{
    $userId = currentUserId();
    if ($userId === null) {
        return null;
    }

    $pdo = db_connect();
    $expiresAt = date('Y-m-d H:i:s', time() + 900); // 15 minut

    // Zkontrolujeme existující zámek
    try {
        $stmt = $pdo->prepare(
            "SELECT cl.user_id, cl.locked_at, cl.expires_at,
                    COALESCE(NULLIF(u.nickname,''), NULLIF(TRIM(CONCAT(u.first_name,' ',u.last_name)),''), u.email) AS user_name
             FROM cms_content_locks cl
             LEFT JOIN cms_users u ON u.id = cl.user_id
             WHERE cl.entity_type = ? AND cl.entity_id = ?"
        );
        $stmt->execute([$entityType, $entityId]);
        $existing = $stmt->fetch();

        if ($existing) {
            $lockUserId = (int)$existing['user_id'];
            $lockExpired = strtotime((string)$existing['expires_at']) <= time();

            if ($lockUserId !== $userId && !$lockExpired) {
                // Zamčeno jiným uživatelem a ještě nevypršelo
                return [
                    'locked_by' => (string)($existing['user_name'] ?? '–'),
                    'locked_at' => (string)$existing['locked_at'],
                ];
            }

            // Zámek pro stejného uživatele nebo expirovaný – aktualizujeme
            $pdo->prepare(
                "UPDATE cms_content_locks SET user_id = ?, locked_at = NOW(), expires_at = ? WHERE entity_type = ? AND entity_id = ?"
            )->execute([$userId, $expiresAt, $entityType, $entityId]);

            return null;
        }

        // Žádný zámek – vytvoříme nový (atomicky přes ON DUPLICATE KEY UPDATE pro případ race condition)
        $pdo->prepare(
            "INSERT INTO cms_content_locks (entity_type, entity_id, user_id, locked_at, expires_at)
             VALUES (?, ?, ?, NOW(), ?)
             ON DUPLICATE KEY UPDATE user_id = VALUES(user_id), locked_at = NOW(), expires_at = VALUES(expires_at)"
        )->execute([$entityType, $entityId, $userId, $expiresAt]);

        return null;
    } catch (\PDOException $e) {
        contentLockLogError('acquire', $entityType, $entityId, $e);
        return null;
    }
}

/**
 * Uvolní zámek obsahu pro aktuálního uživatele.
 */
function releaseContentLock(string $entityType, int $entityId): void
{
    $userId = currentUserId();
    if ($userId === null) {
        return;
    }

    try {
        db_connect()->prepare(
            "DELETE FROM cms_content_locks WHERE entity_type = ? AND entity_id = ? AND user_id = ?"
        )->execute([$entityType, $entityId, $userId]);
    } catch (\PDOException $e) {
        contentLockLogError('release', $entityType, $entityId, $e);
    }
}

/**
 * Obnoví expiraci zámku pro aktuálního uživatele. Vrací true, pokud byl zámek obnoven.
 */
function refreshContentLock(string $entityType, int $entityId): bool
{
    $userId = currentUserId();
    if ($userId === null) {
        return false;
    }

    $expiresAt = date('Y-m-d H:i:s', time() + 900);
    try {
        $stmt = db_connect()->prepare(
            "UPDATE cms_content_locks SET expires_at = ? WHERE entity_type = ? AND entity_id = ? AND user_id = ?"
        );
        $stmt->execute([$expiresAt, $entityType, $entityId, $userId]);
        return $stmt->rowCount() > 0;
    } catch (\PDOException $e) {
        contentLockLogError('refresh', $entityType, $entityId, $e);
        return false;
    }
}

/**
 * Validuje datetime-local vstup (formát Y-m-d\TH:i).
 * Vrátí SQL datetime string (Y-m-d H:i:s) nebo null při chybě.
 */
function validateDateTimeLocal(string $input): ?string
{
    $input = trim($input);
    if ($input === '' || str_contains($input, "\0")) {
        return null;
    }
    $dt = \DateTimeImmutable::createFromFormat('Y-m-d\TH:i', $input);
    if ($dt === false || $dt->format('Y-m-d\TH:i') !== $input) {
        return null;
    }
    return $dt->format('Y-m-d H:i:s');
}
