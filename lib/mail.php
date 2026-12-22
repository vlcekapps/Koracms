<?php

// E-mailové odesílání – SMTP s podporou AUTH/TLS – extrahováno z db.php

/**
 * Vrátí absolutní URL včetně schématu a domény – pro použití v e-mailech.
 */
function siteUrl(string $path = ''): string
{
    $base = BASE_URL;
    if ($base === '' || !str_starts_with($base, 'http')) {
        $configuredUrl = function_exists('getSetting') ? getSetting('site_url', '') : '';
        if ($configuredUrl !== '') {
            $base = rtrim($configuredUrl, '/') . $base;
        } else {
            $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
            $host   = $_SERVER['HTTP_HOST'] ?? 'localhost';
            $base   = $scheme . '://' . $host . $base;
        }
    }
    return $base . $path;
}

function sendChatReply(string $recipient, string $authorName, string $subject, string $message): bool
{
    $normalizedRecipient = trim($recipient);
    $normalizedAuthorName = trim($authorName);
    $normalizedSubject = trim($subject);
    $normalizedMessage = trim($message);

    if (!filter_var($normalizedRecipient, FILTER_VALIDATE_EMAIL)) {
        return false;
    }
    if ($normalizedSubject === '' || $normalizedMessage === '') {
        return false;
    }

    $siteName = getSetting('site_name', 'Kora CMS');
    $greeting = $normalizedAuthorName !== ''
        ? 'Dobrý den, ' . $normalizedAuthorName . ",\n\n"
        : "Dobrý den,\n\n";
    $body = $greeting
        . $normalizedMessage . "\n\n"
        . "S pozdravem\n"
        . $siteName;

    return sendMail(
        $normalizedRecipient,
        $normalizedSubject,
        $body,
        [
            'reply_to' => mailSanitizeHeaderValue(getSetting('contact_email', '')),
            'reply_to_name' => $siteName,
        ]
    );
}

function sendContactReply(string $recipient, string $senderName, string $referenceCode, string $subject, string $message): bool
{
    $normalizedRecipient = trim($recipient);
    $normalizedSenderName = trim($senderName);
    $normalizedReferenceCode = trim($referenceCode);
    $normalizedSubject = trim($subject);
    $normalizedMessage = trim($message);

    if (!filter_var($normalizedRecipient, FILTER_VALIDATE_EMAIL)) {
        return false;
    }
    if ($normalizedSubject === '' || $normalizedMessage === '') {
        return false;
    }

    $siteName = getSetting('site_name', 'Kora CMS');
    $greeting = $normalizedSenderName !== ''
        ? 'Dobrý den, ' . $normalizedSenderName . ",\n\n"
        : "Dobrý den,\n\n";
    $referenceLine = $normalizedReferenceCode !== ''
        ? "Referenční kód zprávy: {$normalizedReferenceCode}\n\n"
        : '';
    $body = $greeting
        . $normalizedMessage . "\n\n"
        . $referenceLine
        . "S pozdravem\n"
        . $siteName;

    return sendMail(
        $normalizedRecipient,
        $normalizedSubject,
        $body,
        [
            'reply_to' => mailSanitizeHeaderValue(getSetting('contact_email', '')),
            'reply_to_name' => $siteName,
        ]
    );
}

function mailSanitizeHeaderValue(string $value): string
{
    return trim((string)preg_replace('/[\r\n]+/', ' ', $value));
}

function mailEmailDomain(string $email): string
{
    $email = trim($email);
    $atPos = strrpos($email, '@');
    if ($atPos === false) {
        return '';
    }

    return strtolower(substr($email, $atPos + 1));
}

function mailSmtpResponseCode(string $response): string
{
    if (preg_match('/^\s*(\d{3})\b/m', $response, $match) === 1) {
        return $match[1];
    }

    return '';
}

/**
 * @param array<string,mixed> $context
 */
function mailLogFailure(string $reason, array $context = []): void
{
    koraLog('warning', 'mail delivery failed', array_merge(['reason' => $reason], $context));
}

function mailNormalizeEol(string $value): string
{
    return str_replace(["\r\n", "\r"], "\n", $value);
}

function mailEncodeHeaderValue(string $value): string
{
    $sanitized = mailSanitizeHeaderValue($value);
    if ($sanitized === '') {
        return '';
    }
    if (preg_match('/^[\x20-\x7E]*$/', $sanitized)) {
        return $sanitized;
    }
    return '=?UTF-8?B?' . base64_encode($sanitized) . '?=';
}

function mailFormatMailboxHeader(string $email, string $name = ''): string
{
    $safeEmail = mailSanitizeHeaderValue($email);
    $safeName = mailEncodeHeaderValue($name);
    if ($safeName === '') {
        return $safeEmail;
    }
    return $safeName . ' <' . $safeEmail . '>';
}

function mailIdentityHost(string $fallbackEmail = ''): string
{
    $siteHost = (string)parse_url(siteUrl('/'), PHP_URL_HOST);
    if ($siteHost !== '' && $siteHost !== 'localhost') {
        return strtolower($siteHost);
    }
    if ($fallbackEmail !== '' && preg_match('/@([a-z0-9.-]+)/i', $fallbackEmail, $match)) {
        return strtolower($match[1]);
    }
    $serverHost = mailSanitizeHeaderValue((string)($_SERVER['SERVER_NAME'] ?? ''));
    if ($serverHost !== '') {
        return strtolower($serverHost);
    }
    return 'localhost';
}

function mailBuildMessageId(string $fallbackEmail = ''): string
{
    return sprintf(
        '<%s.%s@%s>',
        date('YmdHis'),
        bin2hex(random_bytes(8)),
        mailIdentityHost($fallbackEmail)
    );
}

/**
 * @return array{0:string, 1:string}
 */
function mailEncodeBody(string $body): array
{
    $normalizedBody = mailNormalizeEol($body);
    if (function_exists('quoted_printable_encode')) {
        $encodedBody = quoted_printable_encode($normalizedBody);
        $transferEncoding = 'quoted-printable';
    } else {
        $encodedBody = rtrim(chunk_split(base64_encode($normalizedBody), 76, "\n"));
        $transferEncoding = 'base64';
    }

    $normalizedEncodedBody = mailNormalizeEol($encodedBody);
    $dotStuffedBody = preg_replace('/(?m)^\./', '..', $normalizedEncodedBody);
    if (!is_string($dotStuffedBody)) {
        $dotStuffedBody = $normalizedEncodedBody;
    }

    return [
        str_replace("\n", "\r\n", $dotStuffedBody),
        $transferEncoding,
    ];
}

function sendNewsletterSubscriptionConfirmation(string $recipient, string $token): bool
{
    $siteName = getSetting('site_name', 'Kora CMS');
    $confirmUrl = siteUrl('/subscribe_confirm.php?token=' . rawurlencode($token));
    $subject = 'Potvrďte přihlášení k odběru – ' . $siteName;
    $body = "Dobrý den,\n\n"
        . "pro odběr novinek webu {$siteName} otevřete odkaz a na stránce zvolte „Potvrdit odběr novinek“:\n"
        . $confirmUrl . "\n\n"
        . "Pokud jste se k odběru nepřihlásili, tento email ignorujte.\n\n"
        . "— " . $siteName;

    return sendMail($recipient, $subject, $body);
}

function sendBoardSubscriptionConfirmation(string $recipient, string $token): bool
{
    $siteName = getSetting('site_name', 'Kora CMS');
    $boardLabel = boardModulePublicLabel();
    $confirmUrl = siteUrl('/board/subscribe_confirm.php?token=' . rawurlencode($token));
    $subject = 'Potvrďte odběr sekce ' . $boardLabel . ' – ' . $siteName;
    $body = "Dobrý den,\n\n"
        . "pro odběr nových položek sekce {$boardLabel} na webu {$siteName} otevřete odkaz a na stránce zvolte „Potvrdit odběr vývěsky“:\n"
        . $confirmUrl . "\n\n"
        . "Pokud jste se k odběru nepřihlásili, tento e-mail ignorujte.\n\n"
        . "— " . $siteName;

    return sendMail($recipient, $subject, $body);
}

/**
 * @param array<string, mixed> $document
 */
function sendBoardItemNotification(string $recipient, string $token, array $document): bool
{
    $siteName = getSetting('site_name', 'Kora CMS');
    $boardLabel = boardModulePublicLabel();
    $title = trim((string)($document['title'] ?? ''));
    if ($title === '') {
        return false;
    }

    $documentUrl = boardPublicUrl($document);
    $unsubscribeUrl = siteUrl('/board/unsubscribe.php?token=' . rawurlencode($token));
    $summary = boardExcerpt($document, 220);
    $subject = 'Nová položka v sekci ' . $boardLabel . ': ' . $title;
    $body = "Dobrý den,\n\n"
        . "v sekci {$boardLabel} byla zveřejněna nová položka:\n\n"
        . $title . "\n"
        . $documentUrl . "\n\n";
    if ($summary !== '') {
        $body .= $summary . "\n\n";
    }
    $body .= "Pro odhlášení otevřete odkaz a na stránce zvolte „Odhlásit odběr vývěsky“:\n"
        . $unsubscribeUrl . "\n\n"
        . "— " . $siteName;

    return sendMail($recipient, $subject, $body);
}

/**
 * @param array<string, mixed> $attachment
 * @return array{filename:string, content_type:string, content:string}|null
 */
function mailNormalizeAttachment(array $attachment): ?array
{
    $filename = mailSanitizeHeaderValue((string)($attachment['filename'] ?? ''));
    $contentType = mailSanitizeHeaderValue((string)($attachment['content_type'] ?? ''));
    $content = (string)($attachment['content'] ?? '');

    if ($filename === '' || $content === '') {
        return null;
    }
    if ($contentType === '' || preg_match('/^[a-z0-9.+-]+\/[a-z0-9.+-]+(?:;\s*[a-z0-9.+-]+=[^;\r\n]+)*$/i', $contentType) !== 1) {
        $contentType = 'application/octet-stream';
    }

    return [
        'filename' => preg_replace('/[^A-Za-z0-9._ -]+/', '_', $filename) ?: 'attachment.bin',
        'content_type' => $contentType,
        'content' => $content,
    ];
}

/**
 * @param mixed $attachments
 * @return list<array{filename:string, content_type:string, content:string}>
 */
function mailNormalizeAttachments(mixed $attachments): array
{
    if (!is_array($attachments)) {
        return [];
    }

    $normalized = [];
    foreach ($attachments as $attachment) {
        if (!is_array($attachment)) {
            continue;
        }
        $normalizedAttachment = mailNormalizeAttachment($attachment);
        if ($normalizedAttachment !== null) {
            $normalized[] = $normalizedAttachment;
        }
    }

    return $normalized;
}

/**
 * @param list<array{filename:string, content_type:string, content:string}> $attachments
 * @return array{0:string, 1:string}
 */
function mailBuildMimeBody(string $body, array $attachments): array
{
    [$encodedBody, $transferEncoding] = mailEncodeBody($body);
    if ($attachments === []) {
        return [
            "Content-Type: text/plain; charset=UTF-8\r\n"
            . "Content-Transfer-Encoding: {$transferEncoding}\r\n",
            $encodedBody,
        ];
    }

    $boundary = '=_KoraCMS_' . bin2hex(random_bytes(12));
    $messageBody = "This is a multi-part message in MIME format.\r\n\r\n"
        . "--{$boundary}\r\n"
        . "Content-Type: text/plain; charset=UTF-8\r\n"
        . "Content-Transfer-Encoding: {$transferEncoding}\r\n\r\n"
        . $encodedBody . "\r\n";

    foreach ($attachments as $attachment) {
        $encodedFilename = mailEncodeHeaderValue($attachment['filename']);
        $encodedAttachment = rtrim(chunk_split(base64_encode($attachment['content']), 76, "\r\n"));
        $messageBody .= "--{$boundary}\r\n"
            . "Content-Type: {$attachment['content_type']}; name=\"{$encodedFilename}\"\r\n"
            . "Content-Transfer-Encoding: base64\r\n"
            . "Content-Disposition: attachment; filename=\"{$encodedFilename}\"\r\n\r\n"
            . $encodedAttachment . "\r\n";
    }

    $messageBody .= "--{$boundary}--";

    return [
        "Content-Type: multipart/mixed; boundary=\"{$boundary}\"\r\n",
        $messageBody,
    ];
}

/**
 * Odešle e-mail v UTF-8 přes SMTP. Vrátí true při úspěchu.
 *
 * Konfigurace přes konstanty v config.php (SMTP_HOST, SMTP_PORT,
 * SMTP_USER, SMTP_PASS, SMTP_SECURE). Pokud nejsou definovány,
 * použije se localhost:25 bez autentizace.
 *
 * @param array{reply_to?:string, reply_to_name?:string, attachments?:mixed} $options
 */
function sendMail(string $to, string $subject, string $body, array $options = []): bool
{
    $from = mailSanitizeHeaderValue(getSetting('contact_email', 'noreply@localhost'));
    $siteName = trim((string)getSetting('site_name', 'Kora CMS'));
    $safeSubject = mailSanitizeHeaderValue($subject);
    $safeFrom = mailSanitizeHeaderValue($from);
    $safeTo = mailSanitizeHeaderValue($to);
    $safeReplyTo = mailSanitizeHeaderValue((string)($options['reply_to'] ?? $safeFrom));
    $safeReplyToName = mailSanitizeHeaderValue((string)($options['reply_to_name'] ?? ''));

    if (!filter_var($safeFrom, FILTER_VALIDATE_EMAIL) || !filter_var($safeTo, FILTER_VALIDATE_EMAIL)) {
        mailLogFailure('invalid_address', [
            'from_domain' => mailEmailDomain($safeFrom),
            'to_domain' => mailEmailDomain($safeTo),
        ]);
        return false;
    }
    if ($safeReplyTo !== '' && !filter_var($safeReplyTo, FILTER_VALIDATE_EMAIL)) {
        $safeReplyTo = $safeFrom;
        $safeReplyToName = $siteName;
    }

    if (getenv('KORA_DISABLE_OUTBOUND_MAIL') === '1') {
        return true;
    }
    $safeToDomain = mailEmailDomain($safeTo);
    if (
        in_array($safeToDomain, ['example.com', 'example.net', 'example.org', 'example.test', 'localhost'], true)
        || str_ends_with($safeToDomain, '.test')
        || str_ends_with($safeToDomain, '.invalid')
        || str_ends_with($safeToDomain, '.localhost')
    ) {
        return true;
    }

    $attachments = mailNormalizeAttachments($options['attachments'] ?? []);
    [$contentHeaders, $encodedBody] = mailBuildMimeBody($body, $attachments);
    $messageId = mailBuildMessageId($safeFrom);
    $mailHost = mailIdentityHost($safeFrom);
    $encodedSubject = mailEncodeHeaderValue($safeSubject);
    $fromHeader = mailFormatMailboxHeader($safeFrom, $siteName);
    $toHeader = mailFormatMailboxHeader($safeTo);
    $replyToHeader = ($safeReplyTo !== '')
        ? mailFormatMailboxHeader($safeReplyTo, $safeReplyTo === $safeFrom ? $siteName : $safeReplyToName)
        : $fromHeader;

    $smtpHost   = defined('SMTP_HOST') ? SMTP_HOST : (ini_get('SMTP') ?: 'localhost');
    $smtpPort   = defined('SMTP_PORT') ? (int) SMTP_PORT : (int)(ini_get('smtp_port') ?: 25);
    $smtpUser   = defined('SMTP_USER') ? SMTP_USER : '';
    $smtpPass   = defined('SMTP_PASS') ? SMTP_PASS : '';
    $smtpSecure = defined('SMTP_SECURE') ? SMTP_SECURE : '';

    // SSL – připojení přes ssl:// wrapper
    $target = ($smtpSecure === 'ssl') ? 'ssl://' . $smtpHost : $smtpHost;
    $smtp = @fsockopen($target, $smtpPort, $errno, $errstr, 5);
    if (!$smtp) {
        mailLogFailure('smtp_connect', [
            'smtp_host' => mailSanitizeHeaderValue((string)$smtpHost),
            'smtp_port' => $smtpPort,
            'smtp_secure' => (string)$smtpSecure,
            'error_no' => $errno,
        ]);
        return false;
    }

    // Čtení SMTP odpovědi (včetně víceřádkových)
    $read = function () use ($smtp): string {
        $response = '';
        while (($line = fgets($smtp, 512)) !== false) {
            $response .= $line;
            if (isset($line[3]) && $line[3] === ' ') {
                break;
            }
        }
        return $response;
    };

    $expect = function (string $prefix) use ($read, &$smtp, $smtpHost, $smtpPort, $smtpSecure): ?string {
        $resp = $read();
        if (!str_starts_with(trim($resp), $prefix)) {
            mailLogFailure('smtp_unexpected_response', [
                'expected_prefix' => $prefix,
                'smtp_code' => mailSmtpResponseCode($resp),
                'smtp_host' => mailSanitizeHeaderValue((string)$smtpHost),
                'smtp_port' => $smtpPort,
                'smtp_secure' => (string)$smtpSecure,
                'response_present' => trim($resp) !== '',
            ]);
            fwrite($smtp, "QUIT\r\n");
            fclose($smtp);
            return null;
        }
        return $resp;
    };

    if ($expect('220') === null) {
        return false;
    }

    fwrite($smtp, "EHLO {$mailHost}\r\n");
    if ($expect('250') === null) {
        return false;
    }

    // STARTTLS
    if ($smtpSecure === 'tls') {
        fwrite($smtp, "STARTTLS\r\n");
        if ($expect('220') === null) {
            return false;
        }
        if (!stream_socket_enable_crypto($smtp, true, STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT)) {
            mailLogFailure('starttls_handshake', [
                'smtp_host' => mailSanitizeHeaderValue((string)$smtpHost),
                'smtp_port' => $smtpPort,
                'smtp_secure' => (string)$smtpSecure,
            ]);
            fclose($smtp);
            return false;
        }
        // Po STARTTLS je nutný nový EHLO
        fwrite($smtp, "EHLO {$mailHost}\r\n");
        if ($expect('250') === null) {
            return false;
        }
    }

    // Autentizace (AUTH LOGIN)
    if ($smtpUser !== '' && $smtpPass !== '') {
        fwrite($smtp, "AUTH LOGIN\r\n");
        if ($expect('334') === null) {
            return false;
        }
        fwrite($smtp, base64_encode($smtpUser) . "\r\n");
        if ($expect('334') === null) {
            return false;
        }
        fwrite($smtp, base64_encode($smtpPass) . "\r\n");
        if ($expect('235') === null) {
            return false;
        }
    }

    fwrite($smtp, "MAIL FROM:<{$safeFrom}>\r\n");
    if ($expect('250') === null) {
        return false;
    }
    fwrite($smtp, "RCPT TO:<{$safeTo}>\r\n");
    if ($expect('250') === null) {
        return false;
    }
    fwrite($smtp, "DATA\r\n");
    if ($expect('354') === null) {
        return false;
    }

    $msg = "Date: " . date(DATE_RFC2822) . "\r\n"
         . "Message-ID: {$messageId}\r\n"
         . "From: {$fromHeader}\r\n"
         . "To: {$toHeader}\r\n"
         . "Subject: {$encodedSubject}\r\n"
         . "Reply-To: {$replyToHeader}\r\n"
         . $contentHeaders
         . "MIME-Version: 1.0\r\n"
         . "X-Mailer: Kora CMS SMTP\r\n"
         . "\r\n"
         . $encodedBody . "\r\n.\r\n";

    fwrite($smtp, $msg);
    $dataResp = $read();
    fwrite($smtp, "QUIT\r\n");
    fclose($smtp);

    $ok = str_starts_with(trim($dataResp), '250');
    if (!$ok) {
        mailLogFailure('smtp_data_response', [
            'smtp_code' => mailSmtpResponseCode($dataResp),
            'smtp_host' => mailSanitizeHeaderValue((string)$smtpHost),
            'smtp_port' => $smtpPort,
            'smtp_secure' => (string)$smtpSecure,
            'response_present' => trim($dataResp) !== '',
        ]);
    }
    return $ok;
}

// ──────────────── Notifikační e-mail pro správce ─────────────────────────────

/**
 * Vrátí e-mail příjemce notifikací (admin_email → contact_email fallback).
 */
function notificationRecipient(): string
{
    $email = trim(getSetting('admin_email', ''));
    if ($email === '') {
        $email = trim(getSetting('contact_email', ''));
    }
    return $email;
}

/**
 * Notifikace: nový formulář odeslán.
 *
 * @param array<string, string> $data
 */
function notifyFormSubmission(
    string $formTitle,
    array $data,
    string $recipientOverride = '',
    string $subjectOverride = '',
    string $referenceCode = '',
    string $detailUrl = ''
): void {
    if (getSetting('notify_form_submission', '1') !== '1') {
        return;
    }
    $recipient = trim($recipientOverride);
    if ($recipient === '') {
        $recipient = notificationRecipient();
    }
    if ($recipient === '') {
        return;
    }

    $siteName = getSetting('site_name', 'Kora CMS');
    $adminUrl = siteUrl('/admin/forms.php');
    $body = 'Na webu ' . $siteName . ' byl odeslán formulář „' . $formTitle . "\".\n\n";

    if ($referenceCode !== '') {
        $body .= "Referenční kód: {$referenceCode}\n\n";
    }

    foreach ($data as $key => $value) {
        $body .= $key . ': ' . $value . "\n";
    }

    $body .= "\nSprávce formulářů: " . $adminUrl . "\n";
    if ($detailUrl !== '') {
        $body .= "Detail odpovědi: " . $detailUrl . "\n";
    }

    $subject = trim($subjectOverride);
    if ($subject === '') {
        $subject = 'Nové odeslání formuláře „' . $formTitle . '" – ' . $siteName;
    }

    if (!sendMail($recipient, $subject, $body)) {
        mailLogFailure('notification_failed', [
            'notification' => 'form_submission',
            'recipient_domain' => mailEmailDomain($recipient),
        ]);
    }
}

/**
 * @param array<string, mixed> $form
 * @param array<string, array<string, mixed>> $fieldsByName
 * @param array<string, mixed> $submissionData
 * @param array<string, string> $extraPlaceholders
 */
function sendFormSubmitterConfirmation(array $form, array $fieldsByName, array $submissionData, array $extraPlaceholders = []): bool
{
    if ((int)($form['submitter_confirmation_enabled'] ?? 0) !== 1) {
        return false;
    }

    $emailField = trim((string)($form['submitter_email_field'] ?? ''));
    if ($emailField === '') {
        return false;
    }

    $recipient = trim((string)($submissionData[$emailField] ?? ''));
    if ($recipient === '' || !filter_var($recipient, FILTER_VALIDATE_EMAIL)) {
        return false;
    }

    $siteName = getSetting('site_name', 'Kora CMS');
    $subject = trim((string)($form['submitter_confirmation_subject'] ?? ''));
    if ($subject === '') {
        $subject = formRenderTemplate(defaultFormSubmitterConfirmationSubjectTemplate(), [
            '{{form_title}}' => trim((string)($form['title'] ?? 'Formulář')),
            '{{site_name}}' => $siteName,
        ]);
    }

    $bodyTemplate = trim((string)($form['submitter_confirmation_message'] ?? ''));
    if ($bodyTemplate === '') {
        $bodyTemplate = defaultFormSubmitterConfirmationMessageTemplate();
    }

    $body = formRenderTemplate($bodyTemplate, formTemplatePlaceholderMap($form, $fieldsByName, $submissionData, $extraPlaceholders));

    if (!sendMail($recipient, $subject, $body)) {
        mailLogFailure('notification_failed', [
            'notification' => 'form_submitter_confirmation',
            'form_id' => (int)($form['id'] ?? 0),
            'recipient_domain' => mailEmailDomain($recipient),
        ]);
        return false;
    }

    return true;
}

function sendFormSubmissionReply(string $recipient, string $subject, string $message): bool
{
    $normalizedRecipient = trim($recipient);
    $normalizedSubject = trim($subject);
    $normalizedMessage = trim($message);

    if ($normalizedRecipient === '' || !filter_var($normalizedRecipient, FILTER_VALIDATE_EMAIL)) {
        return false;
    }
    if ($normalizedSubject === '' || $normalizedMessage === '') {
        return false;
    }

    if (!sendMail($normalizedRecipient, $normalizedSubject, $normalizedMessage)) {
        mailLogFailure('notification_failed', [
            'notification' => 'form_submission_reply',
            'recipient_domain' => mailEmailDomain($normalizedRecipient),
        ]);
        return false;
    }

    return true;
}

/**
 * Notifikace: obsah čeká na schválení.
 */
function notifyPendingContent(string $moduleLabel, string $title, string $adminPath): void
{
    if (getSetting('notify_pending_content', '1') !== '1') {
        return;
    }
    $recipient = notificationRecipient();
    if ($recipient === '') {
        return;
    }

    $siteName = getSetting('site_name', 'Kora CMS');
    $adminUrl = siteUrl($adminPath);
    $body = "Na webu {$siteName} čeká nový obsah na schválení.\n\n"
        . "Typ: {$moduleLabel}\n"
        . "Název: {$title}\n\n"
        . "Ke schválení: {$adminUrl}\n";

    if (!sendMail($recipient, "Obsah čeká na schválení: {$title} – {$siteName}", $body)) {
        mailLogFailure('notification_failed', [
            'notification' => 'pending_content',
            'recipient_domain' => mailEmailDomain($recipient),
        ]);
    }
}

/**
 * Notifikace: nová zpráva v chatu (volitelné, výchozí vypnuto).
 */
function notifyChatMessage(string $authorName, string $message): void
{
    if (getSetting('notify_chat_message', '0') !== '1') {
        return;
    }
    $recipient = notificationRecipient();
    if ($recipient === '') {
        return;
    }

    $siteName = getSetting('site_name', 'Kora CMS');
    $adminUrl = siteUrl('/admin/chat.php');
    $preview = mb_substr($message, 0, 200, 'UTF-8');
    $body = "Na webu {$siteName} přibyla nová zpráva v chatu.\n\n"
        . "Autor: {$authorName}\n"
        . "Zpráva: {$preview}\n\n"
        . "Správa chatu: {$adminUrl}\n";

    if (!sendMail($recipient, "Nová zpráva v chatu – {$siteName}", $body)) {
        mailLogFailure('notification_failed', [
            'notification' => 'chat_message',
            'recipient_domain' => mailEmailDomain($recipient),
        ]);
    }
}
