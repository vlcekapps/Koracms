<?php

declare(strict_types=1);

/** @return list<string> */
function rcLogoutHttpChecks(string $baseUrl, string $cookie, bool $admin): array
{
    $issues = [];
    $root = $baseUrl . BASE_URL;
    $endpoint = $admin ? '/admin/logout.php' : '/public_logout.php';
    $wrongEndpoint = $admin ? '/public_logout.php' : '/admin/logout.php';
    $account = $admin ? '/admin/index.php' : '/public_profile.php';
    $get = static fn (string $path): array => fetchUrl($root . $path, $cookie, 0);
    $submit = static fn (string $path, string $token): array => postRawUrl(
        $root . $path, http_build_query(['csrf_token' => $token, 'redirect' => '/search.php']),
        'application/x-www-form-urlencoded', $cookie, 0
    );
    $form = 'class="account-logout" method="post" action="' . BASE_URL . $endpoint . '"';
    foreach (['/index.php', $account] as $path) {
        $page = $get($path);
        if (httpIntegrationStatusCode($page) !== 200 || !str_contains($page['body'], $form)
            || str_contains($page['body'], 'href="' . BASE_URL . $endpoint . '"')) {
            $issues[] = $path . ': chybí tlačítko pro ' . $endpoint;
        }
        if ($path === '/index.php' && (!httpIntegrationHeaderContains($page, 'Cache-Control', 'private')
            || !httpIntegrationHeaderContains($page, 'Cache-Control', 'no-store'))) {
            $issues[] = 'Stránka s osobním formulářem nesmí být veřejně cachovaná.';
        }
        if ($admin && $path === '/index.php' && !preg_match('/class="skip-link".*id="admin-bar"/s', $page['body'])) {
            $issues[] = 'Lišta administrace musí jít přeskočit prvním odkazem.';
        }
    }
    $confirmation = $get($endpoint);
    $token = extractHiddenInputValue($confirmation['body'], 'csrf_token');
    if (httpIntegrationStatusCode($confirmation) !== 200 || $token === ''
        || !str_contains($confirmation['body'], $form) || !str_contains($confirmation['body'], 'Pokračovat bez odhlášení')
        || !httpIntegrationHeaderContains($confirmation, 'Cache-Control', 'no-store')
        || !httpIntegrationHeaderContains($confirmation, 'X-Robots-Tag', 'noindex')) {
        $issues[] = $endpoint . ': GET musí pouze nabídnout potvrzení bez ukládání do cache.';
    }
    foreach ([[$endpoint, ''], [$endpoint, 'expired'], [$wrongEndpoint, $token]] as [$path, $value]) {
        $rejected = $submit($path, $value);
        if (httpIntegrationStatusCode($rejected) !== 403 || !str_contains($rejected['body'], 'role="alert"')
            || !str_contains($rejected['body'], $form) || httpIntegrationStatusCode($get($account)) !== 200) {
            $issues[] = $endpoint . ': chybné ověření musí ponechat relaci a nabídnout nový pokus.';
        }
    }
    $done = $submit($endpoint, $token);
    if (httpIntegrationStatusCode($done) !== 303 || !responseHasLocationHeader($done['headers'], BASE_URL . '/index.php', $baseUrl)
        || !httpIntegrationHeaderContains($done, 'Clear-Site-Data', '"cache"')
        || httpIntegrationStatusCode($get($account)) !== 302) {
        $issues[] = $endpoint . ': platné odhlášení musí zrušit relaci, vyčistit cache a vrátit na úvod.';
    }
    return $issues;
}

/** @return list<string> */
function rcUserDirectoryChecks(PDO $pdo, string $cookie, callable $get, callable $submit): array
{
    $issues = [];
    $prefix = 'rc-dir-' . bin2hex(random_bytes(6));
    $filters = ['q' => $prefix, 'filter_role' => 'public', 'filter_status' => 'active', 'strana' => 2];
    $list = 'admin/users.php?' . http_build_query($filters);
    $id = $bookingId = $submissionId = 0;
    try {
        $password = bin2hex(random_bytes(16));
        $find = $pdo->prepare('SELECT id, author_slug FROM cms_users WHERE email = ?');
        foreach (['a', 'b'] as $suffix) {
            $email = $prefix . $suffix . '@example.test';
            $form = $get('admin/user_form.php', $cookie)['body'];
            $submit('admin/user_save.php', $cookie, $form, [
                'role' => 'public', 'email' => $email, 'new_pass' => $password, 'new_pass2' => $password,
            ]);
            $find->execute([$email]);
            $created = $find->fetch(PDO::FETCH_ASSOC);
            if (!$created || $created['author_slug'] !== null) {
                return ['Více veřejných účtů bez autorského slugu nelze založit.'];
            }
        }
        $seed = $pdo->prepare("INSERT INTO cms_users (email,password,first_name,last_name,role,is_confirmed)
            VALUES (?, ?, 'Dana', 'Test', 'public', ?)");
        $hash = password_hash($password, PASSWORD_BCRYPT);
        for ($i = 1; $i <= 24; $i++) {
            $email = $prefix . $i . '@example.test';
            $seed->execute([$email, $hash, 1]);
        }
        $id = (int)$pdo->lastInsertId();
        $pending = $prefix . '-pending@example.test';
        $seed->execute([$pending, $hash, 0]);
        $page = $get($list, $cookie)['body'];
        if (!str_contains($page, 'role="search" aria-labelledby="accounts-search-title"')
            || !str_contains($page, 'id="accounts-search-title"') || !str_contains($page, 'Stránkování uživatelů')
            || !str_contains($page, 'účet ' . $email) || str_contains($page, $pending)
            || str_contains($page, $prefix . '1@example.test')
            || !str_contains($get('admin/users.php?q=' . $prefix . '&filter_status=pending', $cookie)['body'], $pending)) {
            $issues[] = 'Filtry účtů, stránkování a názvy ovládacích prvků musí odpovídat danému účtu.';
        }
        $edit = 'admin/user_form.php?id=' . $id . '&' . http_build_query($filters);
        $form = $get($edit, $cookie)['body'];
        $save = static fn (string $html): array => $submit('admin/user_save.php', $cookie, $html, [
            'id' => $id, 'email' => $email, 'role' => 'public', 'first_name' => 'Eva',
            'account_review' => extractHiddenInputValue($html, 'account_review'),
        ] + $filters);
        $pdo->prepare("UPDATE cms_users SET first_name = 'Hana' WHERE id = ?")->execute([$id]);
        $save($form);
        $fresh = $get($edit, $cookie)['body'];
        if (!str_contains($fresh, 'Účet se mezitím změnil') || !str_contains($fresh, 'value="Hana"')
            || extractHiddenInputValue($fresh, 'strana') !== '2') {
            $issues[] = 'Starší karta přepsala změnu účtu nebo editor ztratil výběr.';
        }
        $saved = $save($fresh);
        if (!httpIntegrationHeaderContains($saved, 'Location', $list)
            || $pdo->query("SELECT first_name FROM cms_users WHERE id = " . $id)->fetchColumn() !== 'Eva') {
            $issues[] = 'Čerstvá editace neuložila změnu nebo ztratila stránku a filtry.';
        }
        $delete = static fn (string $html): array => $submit('admin/user_delete.php', $cookie, $html, [
            'id' => $id, 'confirm_user_delete_' . $id => '1',
            'delete_review_' . $id => extractHiddenInputValue($html, 'delete_review_' . $id),
        ] + $filters);
        $page = $get($list, $cookie)['body'];
        $pdo->prepare("INSERT INTO cms_blog_members (blog_id,user_id,member_role) VALUES (0,?, 'author')")->execute([$id]);
        if (!httpIntegrationHeaderContains($delete($page), 'Location', 'delete_error=changed')) {
            return array_merge($issues, ['Změněné členství musí zneplatnit staré potvrzení smazání.']);
        }
        $pdo->prepare("INSERT INTO cms_admin_shortcuts (user_id,item_type,item_key) VALUES (?, 'screen', 'test')")->execute([$id]);
        $pdo->prepare("INSERT INTO cms_content_locks (entity_type,entity_id,user_id,expires_at) VALUES ('rc_account',?,?,NOW() + INTERVAL 1 HOUR)")->execute([$id, $id]);
        $pdo->prepare("INSERT INTO cms_form_submissions (form_id,assigned_user_id,data) VALUES (0,?,'{}')")->execute([$id]);
        $submissionId = (int)$pdo->lastInsertId();
        $pdo->prepare("INSERT INTO cms_res_bookings (resource_id,user_id,booking_date,start_time,end_time)
            VALUES (0,?,CURRENT_DATE + INTERVAL 1 DAY,'09:00','10:00')")->execute([$id]);
        $bookingId = (int)$pdo->lastInsertId();
        foreach (['pending', 'confirmed'] as $status) {
            $pdo->prepare('UPDATE cms_res_bookings SET status = ? WHERE id = ?')->execute([$status, $bookingId]);
            $blocked = $delete($get($list, $cookie)['body']);
            if (!httpIntegrationHeaderContains($blocked, 'Location', 'delete_error=bookings')
                || !$pdo->query('SELECT 1 FROM cms_admin_shortcuts WHERE user_id = ' . $id)->fetchColumn()
                || !$pdo->query('SELECT 1 FROM cms_blog_members WHERE user_id = ' . $id)->fetchColumn()) {
                return array_merge($issues, ['Aktivní rezervace musí zabránit smazání účtu i jeho vazeb.']);
            }
        }
        $pdo->prepare("UPDATE cms_res_bookings SET status = 'cancelled' WHERE id = ?")->execute([$bookingId]);
        $removed = $delete($get($list, $cookie)['body']);
        if (!httpIntegrationHeaderContains($removed, 'Location', $list . '&deleted=1')
            || $pdo->query('SELECT 1 FROM cms_users WHERE id = ' . $id)->fetchColumn()
            || $pdo->query('SELECT 1 FROM cms_admin_shortcuts WHERE user_id = ' . $id)->fetchColumn()
            || $pdo->query('SELECT 1 FROM cms_blog_members WHERE user_id = ' . $id)->fetchColumn()
            || $pdo->query('SELECT 1 FROM cms_content_locks WHERE user_id = ' . $id)->fetchColumn()
            || !$pdo->query('SELECT 1 FROM cms_res_bookings WHERE user_id IS NULL AND id = ' . $bookingId)->fetchColumn()
            || !$pdo->query('SELECT 1 FROM cms_form_submissions WHERE assigned_user_id IS NULL AND id = ' . $submissionId)->fetchColumn()) {
            $issues[] = 'Smazání musí odstranit pracovní vazby a zachovat rezervaci i odpověď bez účtu.';
        }
    } finally {
        if ($id > 0) {
            foreach (['cms_blog_members', 'cms_admin_shortcuts', 'cms_content_locks'] as $table) {
                $pdo->prepare("DELETE FROM {$table} WHERE user_id = ?")->execute([$id]);
            }
        }
        $pdo->prepare('DELETE FROM cms_form_submissions WHERE id = ?')->execute([$submissionId]);
        $pdo->prepare('DELETE FROM cms_res_bookings WHERE id = ?')->execute([$bookingId]);
        $pdo->prepare('DELETE FROM cms_users WHERE email LIKE ?')->execute([$prefix . '%@example.test']);
    }
    return $issues;
}

/** @return list<string> */
function rcAccountRecoveryHttpChecks(PDO $pdo, string $baseUrl): array
{
    $issues = [];
    $root = $baseUrl . BASE_URL . '/';
    $prefix = 'rc-accounts-' . bin2hex(random_bytes(6));
    $email = $prefix . '@example.test';
    $unknown = $prefix . '-unknown@example.test';
    $limits = ['password_reset', 'password_reset_review', 'public_login'];
    $settings = [
        'contact_email' => getSetting('contact_email', ''),
        'module_reservations' => getSetting('module_reservations', '0'),
        'module_shop' => getSetting('module_shop', '0'),
        'public_registration_enabled' => getSetting('public_registration_enabled', '1'),
    ];
    $get = static fn (string $path, string $cookie): array => fetchUrl($root . $path, $cookie, 0);
    $submit = static fn (string $path, string $cookie, string $html, array $data): array => postRawUrl(
        $root . $path,
        http_build_query($data + ['csrf_token' => extractHiddenInputValue($html, 'csrf_token')]),
        'application/x-www-form-urlencoded',
        $cookie,
        0
    );
    $id = $adminId = 0;
    $keys = [rateLimitKey('public_login_email', 'subject:' . $email)];
    foreach ([$email, $unknown] as $recipient) {
        $keys[] = rateLimitKey('password_reset_email', 'subject:' . $recipient);
    }
    try {
        httpIntegrationClearLocalRateLimits($pdo, $limits);
        saveSetting('module_reservations', '0');
        saveSetting('module_shop', '1');
        saveSetting('public_registration_enabled', '1');
        saveSetting('contact_email', 'from@example.test');
        $create = $pdo->prepare("INSERT INTO cms_users (email,password,first_name,last_name,role,is_confirmed,is_superadmin)
            VALUES (?,?,'Jan','Test',?,1,?)");
        $create->execute([$email, password_hash('First-Password-1', PASSWORD_BCRYPT), 'public', 0]);
        $id = (int)$pdo->lastInsertId();
        $visitorLogout = koraPrimeTestSession(['cms_logged_in' => true, 'cms_user_id' => $id,
            'cms_user_role' => 'public', 'cms_superadmin' => false, 'cms_user_name' => 'HTTP Logout Visitor']);
        $issues = array_merge($issues, rcLogoutHttpChecks($baseUrl, $visitorLogout['cookie'], false));
        $row = static fn (): array => $pdo->query("SELECT * FROM cms_users WHERE id = " . $id)->fetch(PDO::FETCH_ASSOC);
        $guest = koraPrimeTestSession([])['cookie'];
        $home = $get('index.php', $guest)['body'];
        if (!str_contains($home, '/public_login.php">Přihlášení pro návštěvníky</a>')
            || !str_contains($home, '/admin/login.php">Přihlášení do administrace</a>')
            || !str_contains($home, '/register.php">Registrace</a>')
            || str_contains($home, '/public_profile.php') || str_contains($home, 'id="admin-bar"')) {
            $issues[] = 'Host potřebuje rozlišitelné přihlášení pro návštěvníky a administraci, nikoli odkaz na profil.';
        }
        $registration = $get('register.php', $guest)['body'];
        if (!str_contains($registration, 'Telefon (nepovinné)') || str_contains($registration, 'Nutné pro rezervace')
            || preg_match('/<input[^>]*id="phone"[^>]*\brequired\b/', $registration)) {
            $issues[] = 'Registrace bez Rezervací nemá vyžadovat telefon.';
        }
        $request = static fn (string $address): string => $submit(
            'reset_password.php',
            $guest,
            $get('reset_password.php', $guest)['body'],
            ['email' => $address]
        )['body'];
        $accepted = $request($email);
        $pending = $row();
        $token = (string)$pending['reset_token'];
        $keys[] = rateLimitKey('password_reset_token', 'subject:' . $token);
        saveSetting('contact_email', 'invalid');
        $retry = $request($email);
        $other = $request($unknown);
        saveSetting('contact_email', 'from@example.test');
        if (strlen($token) !== 64 || $pending !== $row()) {
            $issues[] = 'Opakování žádosti změnilo dosud platný odkaz nebo jeho expiraci.';
        }
        foreach ([$accepted, $retry, $other] as $html) {
            if (!str_contains($html, 'id="reset-request-success-message"') || !str_contains($html, 'Žádost o obnovení hesla jsme přijali.')
                || str_contains($html, $email) || str_contains($html, $unknown)) {
                $issues[] = 'Žádost musí mít shodné neutrální potvrzení i pro neznámou adresu nebo selhání pošty.';
            }
        }
        $reset = 'reset_password.php';
        $link = $reset . '?token=' . rawurlencode($token);
        $review = $get($link, $guest);
        $second = $get($link, $guest);
        $fields = static fn (array $page): array => ['email_review' => extractHiddenInputValue($page['body'], 'email_review')];
        if ($pending !== $row() || $fields($review)['email_review'] === '' || $fields($review) === $fields($second)
            || str_contains($review['body'], $token) || str_contains($review['body'], 'name="token"')
            || !httpIntegrationHeaderContains($review, 'Cache-Control', 'no-store')
            || !httpIntegrationHeaderContains($review, 'Referrer-Policy', 'no-referrer')) {
            $issues[] = 'Otevření odkazu pro obnovu musí být soukromé, pouze pro čtení a samostatné pro každou kartu.';
        }
        $newPassword = 'Changed-Password-2';
        $valid = ['new_pass' => $newPassword, 'new_pass2' => $newPassword];
        $badCsrf = $submit($reset, $guest, $review['body'], ['csrf_token' => 'invalid'] + $fields($review) + $valid);
        $invalid = $submit($reset, $guest, $review['body'], $fields($review) + ['new_pass' => 'žluť', 'new_pass2' => 'other']);
        if (httpIntegrationStatusCode($badCsrf) !== 403 || $pending !== $row()
            || !str_contains($invalid['body'], 'aria-describedby="reset-password-help reset-new_pass-error"')
            || !str_contains($invalid['body'], 'id="reset-new_pass2-error"') || str_contains($invalid['body'], 'žluť')
            || $fields($invalid)['email_review'] === '') {
            $issues[] = 'Chyby obnovy hesla musí být přiřazeny k polím, bez uložení nebo vracení hesla.';
        }
        $complete = $submit($reset, $guest, $invalid['body'], $fields($invalid) + $valid);
        $saved = $row();
        $success = $get($reset, $guest);
        $stale = postUrl($root . $reset, $fields($second) + ['csrf_token' => '', 'new_pass' => 'Old-Tab-123', 'new_pass2' => 'Old-Tab-123'], $guest, 0);
        if (httpIntegrationStatusCode($complete) !== 303 || responseLocationHeaderValue($complete['headers']) !== BASE_URL . '/reset_password.php'
            || !str_contains($success['body'], 'id="reset-password-success-message"') || $saved['reset_token'] !== ''
            || $saved['reset_expires'] !== null || !password_verify($newPassword, $saved['password'])
            || !str_contains($stale['body'], 'Požádat o nový odkaz') || $saved !== $row()
            || str_contains($get($link, $guest)['body'], 'name="new_pass"')) {
            $issues[] = 'Obnova musí změnit heslo pouze jednou, včetně další otevřené karty.';
        }
        $login = $submit('public_login.php', $guest, $get('public_login.php', $guest)['body'], ['email' => $email, 'password' => $newPassword]);
        $cookie = responseMergeCookies($login['headers'], $guest);
        $profile = 'public_profile.php';
        $page = $get($profile, $cookie);
        if (httpIntegrationStatusCode($login) !== 302 || httpIntegrationStatusCode($page) !== 200
            || !httpIntegrationHeaderContains($page, 'Cache-Control', 'no-store')
            || substr_count($page['body'], '/shop/my.php">Moje objednávky') < 2 || str_contains($page['body'], '/reservations/my.php')) {
            $issues[] = 'Přihlášení po obnově nebo propojení obchodu s profilem a patičkou bez rezervací nefunguje.';
        }
        $visitorHome = $get('index.php', $cookie)['body'];
        if (!str_contains($visitorHome, '/public_profile.php">Můj profil</a>') || !str_contains($visitorHome, '/public_logout.php')
            || preg_match('~has-admin-bar|id="admin-bar"|/admin/|/public_login\.php|/register\.php~', $visitorHome)) {
            $issues[] = 'Návštěvník má vidět svůj profil a odhlášení bez administrace nebo dalšího přihlášení.';
        }
        saveSetting('module_shop', '0');
        $guestWithoutServices = $get('index.php', koraPrimeTestSession([])['cookie'])['body'];
        $visitorWithoutServices = $get('index.php', $cookie)['body'];
        if (!str_contains($guestWithoutServices, '/admin/login.php">Přihlášení do administrace</a>')
            || str_contains($guestWithoutServices, '/public_login.php') || str_contains($guestWithoutServices, '/register.php')
            || !str_contains($visitorWithoutServices, '/public_logout.php') || !str_contains($visitorWithoutServices, '/public_profile.php')) {
            $issues[] = 'Bez obchodu a rezervací musí zůstat dostupná administrace pro hosta a odhlášení pro návštěvníka.';
        }
        saveSetting('module_shop', '1');
        $input = ['action' => 'profile', 'first_name' => 'Jiří', 'last_name' => 'Test', 'phone' => ''];
        $badProfile = $submit($profile, $cookie, $page['body'], ['phone' => ['bad']] + $input);
        if (!str_contains($badProfile['body'], 'value="Jiří"') || !str_contains($badProfile['body'], 'aria-describedby="phone-hint profile-phone-error"')
            || !str_contains($badProfile['body'], 'id="profile-phone-error"') || $saved !== $row()) {
            $issues[] = 'Chybný profil musí zachovat jméno a popsat chybu u telefonu bez zápisu.';
        }
        $ok = $submit($profile, $cookie, $badProfile['body'], $input);
        if (!str_contains($ok['body'], 'id="profile-success-message"') || !str_contains($ok['body'], 'Telefon (nepovinné)')
            || $row()['first_name'] !== 'Jiří' || $row()['phone'] !== '') {
            $issues[] = 'Opravené kontaktní údaje se neuložily.';
        }
        saveSetting('module_reservations', '1');
        $required = $submit($profile, $cookie, $ok['body'], ['first_name' => 'Jan'] + $input);
        $withReservations = $get('register.php', $guest)['body'];
        foreach ([$required['body'], $withReservations] as $body) {
            if (!preg_match('/<input[^>]*id="phone"[^>]*\brequired\b/', $body) || !str_contains($body, 'Nutné pro rezervace')) {
                $issues[] = 'Zapnuté Rezervace vyžadují telefon v registraci i profilu.';
            }
        }
        if (!str_contains($required['body'], 'id="profile-phone-error"') || $row()['first_name'] !== 'Jiří') {
            $issues[] = 'Chybějící telefon při zapnutých Rezervacích nesmí vést k zápisu.';
        }
        saveSetting('module_reservations', '0');
        $pendingLink = publicPasswordResetRequest($pdo, $email);
        $otherTab = koraPrimeTestSession([])['cookie'];
        $previous = $get($reset . '?token=' . $pendingLink['token'], $otherTab);
        $change = ['action' => 'password', 'current_pass' => $newPassword, 'new_pass' => 'Profile-Password-3', 'new_pass2' => 'Profile-Password-3'];
        $badPassword = $submit($profile, $cookie, $required['body'], ['current_pass' => 'invalid'] + $change);
        if (!str_contains($badPassword['body'], 'aria-describedby="profile-current_pass-error"')
            || $row()['reset_token'] !== $pendingLink['token']) {
            $issues[] = 'Chybné současné heslo se musí oznámit bez změny účtu.';
        }
        $changed = $submit($profile, $cookie, $badPassword['body'], $change);
        $after = $get('public_login.php', responseMergeCookies($changed['headers'], $cookie));
        $stale = $submit($reset, $otherTab, $previous['body'], $fields($previous) + $valid);
        if (httpIntegrationStatusCode($changed) !== 303 || !str_contains($after['body'], 'id="password-success-message"')
            || !str_contains($stale['body'], 'Požádat o nový odkaz') || $row()['reset_token'] !== ''
            || !password_verify($change['new_pass'], $row()['password'])) {
            $issues[] = 'Změna v profilu musí vyžádat nové přihlášení a zrušit starou obnovu.';
        }
        $create->execute([$prefix . '-staff@example.test', password_hash(bin2hex(random_bytes(16)), PASSWORD_BCRYPT), 'admin', 1]);
        $adminId = (int)$pdo->lastInsertId();
        $adminCookie = koraPrimeTestSession(['cms_logged_in' => true, 'cms_user_id' => $adminId, 'cms_user_role' => 'admin', 'cms_superadmin' => true])['cookie'];
        $staffHome = $get('index.php', $adminCookie)['body'];
        if (!str_contains($staffHome, 'id="admin-bar"') || !str_contains($staffHome, 'has-admin-bar')
            || !str_contains($staffHome, '/admin/logout.php') || !str_contains($staffHome, '/admin/index.php">Administrace</a>')
            || preg_match('~/(?:admin/login|public_login|public_profile|register)\.php~', $staffHome)) {
            $issues[] = 'Správce má vidět administrační lištu s odhlášením, nikoli registraci nebo další přihlášení.';
        }
        $edit = 'admin/user_form.php?id=' . $id;
        $data = ['id' => $id, 'role' => 'editor', 'email' => $email, 'first_name' => 'Otakar', 'last_name' => 'Test',
            'author_slug' => $prefix, 'confirm_permission_change' => '1', 'author_public_enabled' => '1'];
        $firstPage = $get($edit, $adminCookie)['body'];
        $submit('admin/user_save.php', $adminCookie, $firstPage, [
            'new_pass' => 'short', 'account_review' => extractHiddenInputValue($firstPage, 'account_review'),
        ] + $data);
        $createPage = $get('admin/user_form.php', $adminCookie);
        $retryPage = $get($edit, $adminCookie);
        if (str_contains($createPage['body'], 'value="Otakar"') || !str_contains($retryPage['body'], 'value="Otakar"')
            || !preg_match('/<input[^>]*id="author_public_enabled"[^>]*\bchecked\b/', $retryPage['body'])
            || preg_match('/<input[^>]*id="confirm_permission_change"[^>]*\bchecked\b/', $retryPage['body'])
            || $row()['role'] !== 'public') {
            $issues[] = 'Chyba účtu se má obnovit jen pro správný účet a bez potvrzení změny role.';
        }
        $pendingLink = publicPasswordResetRequest($pdo, $email);
        $roleChange = $submit('admin/user_save.php', $adminCookie, $retryPage['body'], [
            'account_review' => extractHiddenInputValue($retryPage['body'], 'account_review'),
        ] + $data);
        $invalid = $get($reset . '?token=' . $pendingLink['token'], $otherTab);
        if (httpIntegrationStatusCode($roleChange) !== 302 || $row()['role'] !== 'editor' || $row()['reset_token'] !== ''
            || !str_contains($invalid['body'], 'Požádat o nový odkaz') || publicPasswordResetRequest($pdo, $email) !== null) {
            $issues[] = 'Po změně role není možné obnovovat heslo veřejným formulářem.';
        }

        $issues = array_merge($issues, rcUserDirectoryChecks($pdo, $adminCookie, $get, $submit));
        $profilePath = 'admin/profile.php';
        $staffPage = $get($profilePath, $adminCookie);
        if (!preg_match('/<code class="admin-code-break">([A-Z2-7]+)<\/code>/', $staffPage['body'], $keyMatch)) {
            $issues[] = 'Nastavení dvoufázového ověření nemá ručně použitelný klíč.';
        } else {
            if (!str_contains($staffPage['body'], 'src="data:image/png;base64,iVBOR')
                || !httpIntegrationHeaderContains($staffPage, 'Cache-Control', 'no-store')
                || str_contains($staffPage['body'], 'name="totp_secret"') || str_contains($staffPage['body'], 'chart.googleapis.com')) {
                $issues[] = 'Nastavení 2FA vyžaduje místní QR bez skrytého klíče a bez ukládání stránky do cache.';
            }
            $setup = [
                'email' => $prefix . '-staff@example.test', 'nickname' => $prefix . '-staff',
                'enable_2fa' => '1', 'totp_secret' => totpGenerateSecret(),
            ];
            do {
                $invalidCode = (string)random_int(100000, 999999);
            } while (totpVerify($keyMatch[1], $invalidCode, 2));
            $retry = $submit($profilePath, $adminCookie, $staffPage['body'], $setup + ['totp_verify' => $invalidCode])['body'];
            if (!str_contains($retry, 'Ověřovací kód pro 2FA nesouhlasí. U pole Ověřovací kód je konkrétní nápověda.')
                || !str_contains($retry, 'Zadejte aktuální šestimístný kód z autentizační aplikace bez mezer.')
                || !str_contains($retry, 'class="admin-profile-totp-panel" open')
                || !str_contains($retry, '>' . $keyMatch[1] . '</code>')
                || preg_match('/<input[^>]*name="enable_2fa"[^>]*\bchecked\b/', $retry)
                || str_contains($retry, 'value="' . $invalidCode . '"')
                || !preg_match('/id="totp_verify"[^>]*aria-invalid="true"[^>]*aria-describedby="([^"]+)"/', $retry, $errorLink)
                || !str_contains($retry, 'id="' . $errorLink[1] . '"')) {
                $issues[] = 'Můj profil neověřil 2FA field-level chybu s aria-invalid nebo obnovil potvrzení.';
            }
            $activation = $submit($profilePath, $adminCookie, $retry, $setup + ['totp_verify' => totpCalculate($keyMatch[1])]);
            $check = $pdo->prepare('SELECT totp_secret FROM cms_users WHERE id = ?');
            $check->execute([$adminId]);
            if ($check->fetchColumn() !== $keyMatch[1] || !str_contains($activation['body'], 'TOTP ověření je aktivní.')
                || str_contains($activation['body'], $keyMatch[1])) {
                $issues[] = 'Profil smí aktivovat jen klíč aktuální relace a po uložení ho nesmí znovu zobrazit.';
            }
        }
    } finally {
        foreach ($settings as $key => $value) {
            saveSetting($key, $value);
        }
        if ($adminId > 0) {
            $pdo->prepare('DELETE FROM cms_log WHERE user_id = ?')->execute([$adminId]);
        }
        foreach ([$id, $adminId] as $created) {
            if ($created > 0) {
                $pdo->prepare('DELETE FROM cms_users WHERE id = ?')->execute([$created]);
            }
        }
        foreach ($keys as $key) {
            $pdo->prepare('DELETE FROM cms_rate_limit WHERE id = ?')->execute([$key]);
        }
        httpIntegrationClearLocalRateLimits($pdo, $limits);
    }
    return $issues;
}

/** @return list<string> */
function rcSessionSecurityHttpChecks(PDO $pdo, string $baseUrl): array
{
    $issues = [];
    $ids = [];
    $secret = totpGenerateSecret();
    $create = $pdo->prepare("INSERT INTO cms_users
        (email, password, first_name, last_name, role, is_superadmin, is_confirmed, totp_secret)
        VALUES (?, ?, 'RC', 'Session', 'admin', 1, 1, ?)");
    $protectedUrl = $baseUrl . BASE_URL . '/admin/index.php';
    try {
        foreach (['unchanged', 'role', 'password', 'confirmation', 'deleted', 'missing_binding'] as $change) {
            $create->execute(['rc-session-' . bin2hex(random_bytes(6)) . '@example.test',
                password_hash('RC-session-test-123!', PASSWORD_DEFAULT), '']);
            $id = (int)$pdo->lastInsertId();
            $ids[] = $id;
            $data = ['cms_logged_in' => true, 'cms_user_id' => $id,
                'cms_superadmin' => true, 'cms_user_role' => 'admin'];
            if ($change === 'missing_binding') {
                $data['cms_auth_fingerprint'] = '';
            }
            $session = koraPrimeTestSession($data);
            if ($change === 'role') {
                $pdo->prepare("UPDATE cms_users SET role = 'public', is_superadmin = 0 WHERE id = ?")->execute([$id]);
            } elseif ($change === 'password') {
                $pdo->prepare('UPDATE cms_users SET password = ? WHERE id = ?')
                    ->execute([password_hash('Changed-session-test-123!', PASSWORD_DEFAULT), $id]);
            } elseif ($change === 'confirmation') {
                $pdo->prepare('UPDATE cms_users SET is_confirmed = 0 WHERE id = ?')->execute([$id]);
            } elseif ($change === 'deleted') {
                $pdo->prepare('DELETE FROM cms_users WHERE id = ?')->execute([$id]);
            }
            $response = fetchUrl($protectedUrl, $session['cookie'], 0);
            $expected = $change === 'unchanged' ? 200 : 302;
            if (httpIntegrationStatusCode($response) !== $expected
                || ($expected === 302 && !str_contains(responseLocationHeaderValue($response['headers']), '/admin/login.php'))) {
                $issues[] = 'Session ' . $change . ' did not enforce current account credentials.';
            }
        }

        foreach (['valid', 'expired', 'password_changed', 'role_changed', 'deleted'] as $change) {
            $create->execute(['rc-totp-' . bin2hex(random_bytes(6)) . '@example.test',
                password_hash('RC-totp-test-123!', PASSWORD_DEFAULT), $secret]);
            $id = (int)$pdo->lastInsertId();
            $ids[] = $id;
            $session = koraPrimeTestSession([
                '2fa_pending_user_id' => $id,
                '2fa_pending_redirect' => BASE_URL . '/admin/index.php',
                '2fa_pending_issued_at' => time() - ($change === 'expired' ? 601 : 1),
            ]);
            if ($change === 'password_changed') {
                $pdo->prepare('UPDATE cms_users SET password = ? WHERE id = ?')
                    ->execute([password_hash('Changed-totp-test-123!', PASSWORD_DEFAULT), $id]);
            } elseif ($change === 'role_changed') {
                $pdo->prepare("UPDATE cms_users SET role = 'public', is_superadmin = 0 WHERE id = ?")->execute([$id]);
            } elseif ($change === 'deleted') {
                $pdo->prepare('DELETE FROM cms_users WHERE id = ?')->execute([$id]);
            }
            $url = $baseUrl . BASE_URL . '/admin/login_2fa.php';
            $response = postUrl($url, ['csrf_token' => $session['csrf'], 'totp_code' => totpCalculate($secret)], $session['cookie'], 0);
            $location = responseLocationHeaderValue($response['headers']);
            if (httpIntegrationStatusCode($response) !== 302
                || !str_contains($location, $change === 'valid' ? '/admin/index.php' : '/admin/login.php')) {
                $issues[] = 'Pending 2FA ' . $change . ' did not enforce expiry/current credentials.';
            }
            $cookie = responseMergeCookies($response['headers'], $session['cookie']);
            $after = fetchUrl($protectedUrl, $cookie, 0);
            if (httpIntegrationStatusCode($after) !== ($change === 'valid' ? 200 : 302)) {
                $issues[] = 'Pending 2FA ' . $change . ' left an incorrect authenticated state.';
            }
        }
    } finally {
        foreach ($ids as $id) {
            $pdo->prepare('DELETE FROM cms_users WHERE id = ?')->execute([$id]);
            $pdo->prepare('DELETE FROM cms_rate_limit WHERE id = ?')
                ->execute([rateLimitKey('login_2fa_user', 'subject:' . $id)]);
        }
    }
    return $issues;
}
