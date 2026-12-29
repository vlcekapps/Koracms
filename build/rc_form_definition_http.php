<?php

declare(strict_types=1);

/**
 * @param array{cookie:string,csrf:string} $adminSession
 * @return list<string>
 */
function rcFormDefinitionHttpChecks(PDO $pdo, string $baseUrl, array $adminSession): array
{
    $issues = [];
    $temporaryFiles = [];
    $admin = $baseUrl . BASE_URL . '/admin/';
    $slug = 'rc-forms-' . bin2hex(random_bytes(6));
    $secret = bin2hex(random_bytes(16));
    $cookie = $adminSession['cookie'];
    $csrf = ['csrf_token' => $adminSession['csrf']];
    $pdo->prepare("INSERT INTO cms_forms (title,slug,webhook_secret,notification_email,is_active)
        VALUES (?,?,?, ?,1)")->execute(['RC', $slug, $secret, $slug . '@example.test']);
    $id = (int)$pdo->lastInsertId();
    $editor = $admin . 'form_form.php?id=' . $id;
    $read = $pdo->prepare('SELECT * FROM cms_forms WHERE id = ?');
    $remove = static function () use ($pdo, $id, $slug): void {
        $pdo->prepare('DELETE c FROM cms_form_fields c JOIN cms_forms f ON f.id = c.form_id WHERE f.id = ? AND f.slug = ?')
            ->execute([$id, $slug]);
        $pdo->prepare('DELETE FROM cms_forms WHERE id = ? AND slug = ?')->execute([$id, $slug]);
    };
    try {
        $pdo->prepare("INSERT INTO cms_form_fields (form_id,label,name,field_type) VALUES (?, 'Dotaz', 'dotaz', 'text')")
            ->execute([$id]);
        $fieldId = (int)$pdo->lastInsertId();
        $html = fetchUrl($editor, $cookie, 0)['body'];
        $revision = extractHiddenInputValue($html, 'form_revision');
        if ($revision === '' || str_contains($html, $secret) || !str_contains($html, 'name="confirm_clear_webhook_secret"')) {
            $issues[] = 'Editor nezobrazil revizi a volbu odebrání klíče, nebo odhalil uložený klíč.';
        }
        $save = $csrf + ['id' => (string)$id, 'slug' => $slug, 'title' => 'Nový název', 'form_revision' => $revision,
            'form_complete' => '1', 'fields[0][id]' => (string)$fieldId, 'fields[0][label]' => 'Podrobnosti',
            'fields[0][field_type]' => 'text', 'fields[0][is_required]' => '1', 'webhook_secret' => '',
            'notification_email' => $slug . '@example.test', 'is_active' => '1', 'show_in_nav' => '1'];
        $invalid = array_replace($save, ['notification_email' => 'chybí', 'webhook_secret' => 'only-on-post',
            'fields[0][delete]' => '1', 'new_field_label' => 'Odkud nás znáte?', 'new_field_type' => 'radio', 'new_field_options' => 'Web|Známí']);
        $response = postUrl($admin . 'form_save.php', $invalid, $cookie, 0);
        $url = httpIntegrationHeaderValue($response, 'Location');
        if (!str_starts_with($url, BASE_URL . '/admin/form_form.php?err=notification_email&')) {
            return ['Po chybě adresy se editor nevrátil na opravu.'];
        }
        $draft = fetchUrl($baseUrl . $url, $cookie, 0)['body'];
        if (!str_contains($draft, 'value="Nový název"') || !str_contains($draft, 'value="Podrobnosti"')
            || !str_contains($draft, 'value="Odkud nás znáte?"') || !str_contains($draft, 'value="radio" selected')
            || !str_contains($draft, 'aria-invalid="true"') || str_contains($draft, $secret)
            || str_contains($draft, 'only-on-post') || preg_match('/name="fields\[0\]\[delete\]"[^>]*checked/', $draft)
            || str_contains(fetchUrl($baseUrl . $url, $cookie, 0)['body'], 'value="Odkud nás znáte?"')) {
            $issues[] = 'Oprava neobnovila jednorázově běžné hodnoty bez potvrzení a tajemství.';
        }
        $noOptions = array_replace($save, ['fields[0][field_type]' => 'select', 'fields[0][options]' => ' | ']);
        $url = httpIntegrationHeaderValue(postUrl($admin . 'form_save.php', $noOptions, $cookie, 0), 'Location');
        if (!str_starts_with($url, BASE_URL . '/admin/form_form.php?err=options&')
            || !httpIntegrationInputHasAttributes(fetchUrl($baseUrl . $url, $cookie, 0)['body'], 'field-options-0', [
                'aria-invalid' => 'true', 'aria-describedby' => 'field-options-help-0 form-error',
            ])) {
            $issues[] = 'Chybějící možnosti výběru nemají přístupnou chybu.';
        }
        $partial = $save;
        unset($partial['form_complete']);
        $response = postUrl($admin . 'form_save.php', $partial, $cookie, 0);
        if (!str_contains(httpIntegrationHeaderValue($response, 'Location'), 'err=incomplete')) {
            $issues[] = 'Zkrácený požadavek nebyl odmítnut.';
        }
        $pdo->prepare("UPDATE cms_form_fields SET label='Souběžná úprava' WHERE id=?")->execute([$fieldId]);
        $response = postUrl($admin . 'form_save.php', $save, $cookie, 0);
        $read->execute([$id]);
        $url = httpIntegrationHeaderValue($response, 'Location');
        if (!str_starts_with($url, BASE_URL . '/admin/form_form.php?err=changed&')
            || !str_contains(fetchUrl($baseUrl . $url, $cookie, 0)['body'], 'Popisek: Podrobnosti')
            || $read->fetch()['title'] !== 'RC') {
            $issues[] = 'Starší karta přepsala změnu pole.';
        }
        $back = BASE_URL . '/admin/forms.php?q=%23' . $id . '&status=active';
        foreach ([$editor, $admin . 'form_submissions.php?id=' . $id] as $target) {
            $page = fetchUrl($target . '&redirect=' . rawurlencode($back), $cookie, 0);
            if (!str_contains($page['body'], 'href="' . h($back) . '"')) {
                $issues[] = 'Návrat k formulářům ztratil filtr.';
            }
        }
        $save['form_revision'] = extractHiddenInputValue(fetchUrl($editor, $cookie, 0)['body'], 'form_revision');
        postUrl($admin . 'form_save.php', $save, $cookie, 0);
        $read->execute([$id]);
        $stored = $read->fetch();
        if ($stored['webhook_secret'] !== $secret || $stored['title'] !== $save['title']) {
            $issues[] = 'Běžná úprava se neuložila nebo vymazala podpisový klíč.';
        }

        $export = $csrf + ['confirm_json_export' => '1'];
        $plain = json_decode(postUrl($admin . 'export.php', $export, $cookie, 0)['body'], true);
        $data = json_decode(postUrl($admin . 'export.php', $export + ['confirm_export_forms' => '1'], $cookie, 0)['body'], true);
        $definition = array_column($data['forms'] ?? [], null, 'id')[$id] ?? [];
        $field = array_column($data['form_fields'] ?? [], null, 'id')[$fieldId] ?? [];
        if (!is_array($plain) || isset($plain['forms']) || isset($plain['form_fields']) || !$definition
            || ($field['label'] ?? '') !== 'Podrobnosti' || array_intersect(['webhook_secret', 'webhook_url', 'notification_email',
                'submitter_confirmation_subject', 'redirect_url'], array_keys($definition)) || isset($data['form_submissions'])) {
            return array_merge($issues, ['JSON přenos neoddělil přenosná pole a místní nastavení.']);
        }
        $save['form_revision'] = extractHiddenInputValue(fetchUrl($editor, $cookie, 0)['body'], 'form_revision');
        postUrl($admin . 'form_save.php', $save + ['confirm_clear_webhook_secret' => '1'], $cookie, 0);
        $read->execute([$id]);
        if ($read->fetch()['webhook_secret'] !== '') {
            $issues[] = 'Výslovné odebrání podpisového klíče nefunguje.';
        }
        $remove();
        $fixture = ['site' => 'cms', 'forms' => [$definition + ['is_active' => 1, 'webhook_secret' => $secret,
            'webhook_enabled' => 1, 'notification_email' => $slug . '@example.test']], 'form_fields' => [$field]];
        $path = httpIntegrationCreateTempFile('rc-form-', json_encode($fixture, JSON_THROW_ON_ERROR), $temporaryFiles);
        foreach ([false, true, true] as $include) {
            $post = $csrf + ['confirm_json_import' => '1'];
            if ($include) {
                $post['confirm_import_forms'] = '1';
            }
            $result = postMultipartUrl($admin . 'import.php', $post, [
                'import_file' => ['path' => $path, 'filename' => 'rc-form.json', 'type' => 'application/json'],
            ], $cookie, 0);
            $read->execute([$id]);
            $row = $read->fetch();
            if (!str_contains($result['body'], 'id="import-result-title"') || (bool)$row !== $include
                || ($row && ((int)$row['is_active'] || (int)$row['show_in_nav'] || (int)$row['webhook_enabled']
                    || $row['webhook_secret'] !== '' || $row['notification_email'] !== ''))) {
                $issues[] = 'Import nedodržel vybraný rozsah nebo bezpečné výchozí hodnoty.';
            }
        }
        $children = $pdo->prepare('SELECT name FROM cms_form_fields WHERE form_id = ?');
        $children->execute([$id]);
        if ($children->fetchAll(PDO::FETCH_COLUMN) !== ['dotaz']) {
            $issues[] = 'Opakovaný import ztratil nebo zdvojil pole.';
        }
    } finally {
        $remove();
        foreach ($temporaryFiles as $path) {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }
    return $issues;
}
