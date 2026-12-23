<?php

declare(strict_types=1);

/** @param array<string,mixed> $row */
function widgetReview(array $row): string
{
    // Reordering a zone alone does not invalidate a settings edit.
    return hash('sha256', serialize([
        (int)$row['id'], (string)$row['zone'], (string)$row['widget_type'],
        (string)$row['title'], (string)$row['settings'], (int)$row['is_active'], (string)$row['created_at'],
    ]));
}

/** @return array<string,mixed> */
function lockedWidget(PDO $pdo, int $id, mixed $review): array
{
    $stmt = $pdo->prepare('SELECT * FROM cms_widgets WHERE id = ? FOR UPDATE');
    $stmt->execute([$id]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$row || !is_string($review) || !hash_equals(widgetReview($row), $review)) {
        throw new DomainException('Widget se mezitím změnil nebo už neexistuje. Nic se neuložilo.');
    }
    return $row;
}

function nextWidgetPosition(PDO $pdo, string $zone): int
{
    $stmt = $pdo->prepare('SELECT sort_order FROM cms_widgets WHERE zone = ? ORDER BY sort_order DESC, id DESC LIMIT 1 FOR UPDATE');
    $stmt->execute([$zone]);
    return (int)$stmt->fetchColumn() + 1;
}

/** @return list<string> */
function widgetEditorFields(string $type): array
{
    return match ($type) {
        'intro', 'custom_html' => ['content'],
        'latest_articles' => ['count', 'blog_id'],
        'latest_podcast_episodes' => ['count', 'show_id'],
        'latest_news', 'board', 'upcoming_events', 'latest_downloads', 'latest_faq', 'latest_places' => ['count'],
        'featured_article' => ['source'],
        'search', 'newsletter' => ['cta_text'],
        'selected_form' => ['form_id'],
        'gallery_preview' => ['album_id'],
        'social_links' => array_keys(widgetSocialLinkDefinitions()),
        default => [],
    };
}

/** @return array<string,string> */
function widgetFeaturedSources(): array
{
    $options = [];
    foreach (['blog' => 'Blog (nejčtenější)', 'board' => 'Vývěska (nejnovější)', 'poll' => 'Anketa', 'newsletter' => 'Newsletter'] as $key => $label) {
        if (isModuleEnabled($key === 'poll' ? 'polls' : $key)) {
            $options[$key] = $label;
        }
    }
    return $options;
}

/**
 * @param array<string,mixed> $widget
 * @return array<string,string>
 */
function widgetEditorValues(array $widget): array
{
    $settings = widgetSettings($widget);
    $values = ['title' => (string)$widget['title'], 'zone' => (string)$widget['zone'], 'is_active' => (string)(int)$widget['is_active']];
    foreach (widgetEditorFields((string)$widget['widget_type']) as $field) {
        $value = $settings[$field] ?? match ($field) {
            'count' => 5,
            'blog_id', 'show_id', 'album_id', 'form_id' => 0,
            'source' => 'blog',
            'content' => $settings['text'] ?? '',
            default => '',
        };
        $values['widget_' . $field] = is_scalar($value) ? (string)$value : '';
    }
    return $values;
}

/**
 * @param array<string,mixed> $widget
 * @param array<string,mixed> $post
 * @param callable(string,int):bool $exists
 * @param array<string,string> $sources
 * @return array{values:array<string,string>,errors:array<string,string>,settings:array<string,mixed>}
 */
function widgetEditInput(array $widget, array $post, callable $exists, array $sources): array
{
    $original = widgetEditorValues($widget);
    $values = $original;
    $settings = widgetSettings($widget);
    $errors = [];
    foreach ($original as $name => $old) {
        if (!array_key_exists($name, $post) && str_starts_with($name, 'widget_')) {
            continue; // Never widen an existing selection because a control was not submitted.
        }
        $value = $post[$name] ?? ($name === 'is_active' ? '0' : null);
        if (!is_string($value) || !mb_check_encoding($value, 'UTF-8') || str_contains($value, "\0")) {
            $errors[$name] = 'Zkontrolujte formát hodnoty.';
            continue;
        }
        $value = $name === 'widget_content' ? $value : trim($value);
        $values[$name] = $value;
        if ($name === 'title' || $name === 'widget_cta_text') {
            $limit = $name === 'title' ? 255 : 500;
            if (mb_strlen($value) > $limit || preg_match('/[\x00-\x1f\x7f]/', $value)) {
                $errors[$name] = 'Zadejte jeden řádek textu, nejvýše ' . $limit . ' znaků.';
            }
            if ($name === 'widget_cta_text') {
                $settings['cta_text'] = $value;
            }
        } elseif ($name === 'zone') {
            if (!isset(widgetZoneDefinitions()[$value])) {
                $errors[$name] = 'Vyberte platnou zónu.';
            }
        } elseif ($name === 'is_active') {
            if (!in_array($value, ['0', '1'], true)) {
                $errors[$name] = 'Zkontrolujte aktivaci widgetu.';
            }
        } elseif ($name === 'widget_count') {
            if (!preg_match('/^(?:[1-9]|[1-4][0-9]|50)$/D', $value)) {
                $errors[$name] = 'Zadejte celé číslo od 1 do 50.';
            } else {
                $settings['count'] = (int)$value;
            }
        } elseif ($name === 'widget_content') {
            $settings['content'] = $value;
            unset($settings['text']);
        } elseif ($name === 'widget_source') {
            if (!isset($sources[$value]) && $value !== $old) {
                $errors[$name] = 'Vyberte dostupný zdroj.';
            } else {
                $settings['source'] = $value;
            }
        } elseif (str_starts_with($name, 'widget_social_')) {
            $url = normalizeWidgetExternalUrl($value);
            if ($value !== '' && ($url === '' || strlen($url) > 2048)) {
                $errors[$name] = 'Zadejte platný odkaz HTTP nebo HTTPS bez přihlašovacích údajů, případně pole vyprázdněte.';
            }
            $settings[substr($name, 7)] = $url;
        } else {
            $field = substr($name, 7);
            $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($value === '0') {
                $settings[$field] = $field === 'blog_id' ? null : 0;
            } elseif ($field === 'blog_id' && $value === '-1') {
                $settings[$field] = -1;
            } elseif ($id !== false && ($value === $old || $exists($field, $id))) {
                $settings[$field] = $id;
            } else {
                $errors[$name] = 'Vyberte položku z nabídky.';
            }
        }
    }
    return ['values' => $values, 'errors' => $errors, 'settings' => $settings];
}
