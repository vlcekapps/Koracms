<?php

declare(strict_types=1);

/** @return list<string> */
function rcCommentPrivacyHttpChecks(
    PDO $pdo,
    string $root,
    string $articleUrl,
    int $articleId,
    string $moderatorCookie,
    int $readerId,
    string $readerEmail
): array {
    $settings = [
        'comment_moderation_mode' => 'known',
        'comment_notify_admin' => '0',
        'comment_blocked_emails' => '',
        'comment_spam_words' => '',
    ];
    $original = $pdo->query("SELECT `key`, value FROM cms_settings WHERE `key` IN
        ('comment_moderation_mode','comment_notify_admin','comment_blocked_emails','comment_spam_words')")->fetchAll(PDO::FETCH_KEY_PAIR);
    $name = 'Čtenář ' . bin2hex(random_bytes(5));
    $otherEmail = 'other-' . bin2hex(random_bytes(5)) . '@example.test';
    $issues = [];
    try {
        foreach ($settings as $key => $value) {
            saveSetting($key, $value);
        }
        httpIntegrationClearLocalRateLimits($pdo, ['comment']);
        $seed = $pdo->prepare("INSERT INTO cms_comments (article_id, author_name, author_email, content, status, is_approved)
            VALUES (?, ?, ?, ?, 'approved', 1)");
        foreach ([$readerEmail, $otherEmail] as $email) {
            $seed->execute([$articleId, $name, $email, 'Schválená zpráva ' . $name]);
        }
        $public = fetchUrl($articleUrl, '', 0);
        if (httpIntegrationStatusCode($public) !== 200 || !str_contains($public['body'], 'Schválená zpráva ' . $name)
            || str_contains($public['body'], $readerEmail) || str_contains($public['body'], $otherEmail)) {
            $issues[] = 'Veřejný komentář musí zobrazit obsah, ale ne kontaktní e-mail.';
        }
        $admin = fetchUrl($root . '/admin/comments.php?filter=approved&q=' . rawurlencode($name), $moderatorCookie, 0);
        if (httpIntegrationStatusCode($admin) !== 200 || !str_contains($admin['body'], 'mailto:' . $readerEmail)) {
            $issues[] = 'Moderátor nevidí kontakt u schváleného komentáře.';
        }
        $account = ['cms_logged_in' => true, 'cms_user_id' => $readerId, 'cms_user_role' => 'public'];
        $lookup = $pdo->prepare('SELECT status FROM cms_comments WHERE article_id = ? AND author_name = ? AND content = ?');
        foreach ([
            ['host', [], $readerEmail, 'pending'],
            ['jiná adresa', $account, $otherEmail, 'pending'],
            ['vlastní účet', $account, $readerEmail, 'approved'],
        ] as [$case, $identity, $email, $expected]) {
            $session = koraPrimeTestSession($identity);
            $form = fetchUrl($articleUrl, $session['cookie'], 0);
            $content = $name . ': ' . $case;
            $response = postUrl($articleUrl, [
                'csrf_token' => $session['csrf'], 'author_name' => $name,
                'captcha_id' => extractHiddenInputValue($form['body'], 'captcha_id'),
                'captcha' => httpIntegrationExtractCaptchaAnswer($form['body']),
                'author_email' => $email, 'comment' => $content,
            ], $session['cookie'], 0);
            $lookup->execute([$articleId, $name, $content]);
            if (httpIntegrationStatusCode($response) !== 302 || $lookup->fetchAll(PDO::FETCH_COLUMN) !== [$expected]) {
                $issues[] = 'Chybné schvalování známého komentujícího: ' . $case;
            }
            $target = (string)parse_url($articleUrl, PHP_URL_PATH) . '?komentar=' . $expected . '#komentare-nadpis';
            if (!responseHasLocationHeader($response['headers'], $target, $root)) {
                $issues[] = 'Po odeslání komentáře chybí návrat k diskusi: ' . $case;
            }
        }
        $session = koraPrimeTestSession([]);
        $form = fetchUrl($articleUrl, $session['cookie'], 0);
        $longComment = str_repeat('ř', 10001);
        $invalid = postUrl($articleUrl, [
            'csrf_token' => $session['csrf'], 'author_name' => $name,
            'captcha_id' => extractHiddenInputValue($form['body'], 'captcha_id'),
            'captcha' => httpIntegrationExtractCaptchaAnswer($form['body']),
            'comment' => $longComment,
        ], $session['cookie'], 0);
        $lookup->execute([$articleId, $name, $longComment]);
        if ($lookup->fetchColumn() !== false || !str_contains($invalid['body'], $longComment)
            || !str_contains($invalid['body'], 'id="comment-body-error"')
            || !str_contains($invalid['body'], 'aria-describedby="comment-length-help comment-body-error"')) {
            $issues[] = 'Příliš dlouhý komentář musí zůstat k opravě s chybou navázanou na pole, bez zápisu.';
        }
    } finally {
        httpIntegrationClearLocalRateLimits($pdo, ['comment']);
        $pdo->prepare('DELETE FROM cms_comments WHERE article_id = ? AND author_name = ?')->execute([$articleId, $name]);
        foreach (array_keys($settings) as $key) {
            if (array_key_exists($key, $original)) {
                saveSetting($key, (string)$original[$key]);
            } else {
                $pdo->prepare('DELETE FROM cms_settings WHERE `key` = ?')->execute([$key]);
            }
        }
        clearSettingsCache();
    }
    return $issues;
}
