<?php

declare(strict_types=1);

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
        $row = static fn (): array => $pdo->query("SELECT * FROM cms_users WHERE id = " . $id)->fetch(PDO::FETCH_ASSOC);
        $guest = koraPrimeTestSession([])['cookie'];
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
        $edit = 'admin/user_form.php?id=' . $id;
        $data = ['id' => $id, 'role' => 'editor', 'email' => $email, 'first_name' => 'Otakar', 'last_name' => 'Test',
            'author_slug' => $prefix, 'confirm_permission_change' => '1', 'author_public_enabled' => '1'];
        $submit('admin/user_save.php', $adminCookie, $get($edit, $adminCookie)['body'], ['new_pass' => 'short'] + $data);
        $createPage = $get('admin/user_form.php', $adminCookie);
        $retryPage = $get($edit, $adminCookie);
        if (str_contains($createPage['body'], 'value="Otakar"') || !str_contains($retryPage['body'], 'value="Otakar"')
            || !preg_match('/<input[^>]*id="author_public_enabled"[^>]*\bchecked\b/', $retryPage['body'])
            || preg_match('/<input[^>]*id="confirm_permission_change"[^>]*\bchecked\b/', $retryPage['body'])
            || $row()['role'] !== 'public') {
            $issues[] = 'Chyba účtu se má obnovit jen pro správný účet a bez potvrzení změny role.';
        }
        $pendingLink = publicPasswordResetRequest($pdo, $email);
        $roleChange = $submit('admin/user_save.php', $adminCookie, $retryPage['body'], $data);
        $invalid = $get($reset . '?token=' . $pendingLink['token'], $otherTab);
        if (httpIntegrationStatusCode($roleChange) !== 302 || $row()['role'] !== 'editor' || $row()['reset_token'] !== ''
            || !str_contains($invalid['body'], 'Požádat o nový odkaz') || publicPasswordResetRequest($pdo, $email) !== null) {
            $issues[] = 'Po změně role není možné obnovovat heslo veřejným formulářem.';
        }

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
