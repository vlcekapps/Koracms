<?php
declare(strict_types=1);

/**
 * @return array<string, string>
 */
function adminContentReferencePickerTypes(): array
{
    $types = [
        'all' => 'Všechen obsah',
    ];
    $moduleTypeLabels = moduleContentReferenceTypeLabels();
    $orderedModuleKeys = [
        'blog',
        'news',
        'events',
        'faq',
        'gallery',
        'podcast',
        'downloads',
        'recipes',
        'forms',
        'places',
        'board',
        'polls',
    ];

    $appendModuleTypes = static function (string $moduleKey) use (&$types, $moduleTypeLabels): void {
        if (!isset($moduleTypeLabels[$moduleKey]) || !isModuleEnabled($moduleKey)) {
            return;
        }

        foreach ($moduleTypeLabels[$moduleKey] as $type => $label) {
            $types[$type] = $label;
        }
    };

    $appendModuleTypes('blog');
    $types['page'] = 'Statické stránky';
    foreach (['news', 'events', 'faq', 'gallery', 'podcast', 'downloads', 'recipes'] as $moduleKey) {
        $appendModuleTypes($moduleKey);
    }
    $types['media'] = 'Knihovna médií';
    foreach (['forms', 'places', 'board', 'polls'] as $moduleKey) {
        $appendModuleTypes($moduleKey);
    }
    foreach (array_keys($moduleTypeLabels) as $moduleKey) {
        if (!in_array($moduleKey, $orderedModuleKeys, true)) {
            $appendModuleTypes($moduleKey);
        }
    }

    return $types;
}

function adminHtmlSnippetSupportMarkup(): string
{
    $snippets = [
        '<code>[audio]https://example.test/audio.mp3[/audio]</code>',
        '<code>[video]https://example.test/video.mp4[/video]</code>',
        '<code>[video]https://www.youtube.com/watch?v=ID_VIDEA[/video]</code>',
    ];

    if (isModuleEnabled('gallery')) {
        $snippets[] = '<code>[gallery]slug-alba[/gallery]</code>';
    }
    if (isModuleEnabled('forms')) {
        $snippets[] = '<code>[form]slug-formulare[/form]</code>';
    }
    if (isModuleEnabled('polls')) {
        $snippets[] = '<code>[poll]slug-ankety[/poll]</code>';
    }
    if (isModuleEnabled('downloads')) {
        $snippets[] = '<code>[download]slug-polozky[/download]</code>';
    }
    if (isModuleEnabled('podcast')) {
        $snippets[] = '<code>[podcast]slug-poradu[/podcast]</code>';
        $snippets[] = '<code>[podcast_episode]slug-poradu/slug-epizody[/podcast_episode]</code>';
    }
    if (isModuleEnabled('places')) {
        $snippets[] = '<code>[place]slug-mista[/place]</code>';
    }
    if (isModuleEnabled('events')) {
        $snippets[] = '<code>[event]slug-udalosti[/event]</code>';
    }
    if (isModuleEnabled('board')) {
        $snippets[] = '<code>[board]slug-oznameni[/board]</code>';
    }
    if (isModuleEnabled('recipes')) {
        $snippets[] = '<code>[recipe]slug-receptu[/recipe]</code>';
    }

    $last = (string) array_pop($snippets);
    $body = implode(', ', $snippets) . ' a ' . $last;

    return 'Můžete použít HTML, Markdown nebo snippety jako ' . $body . '. Cizojazyčný úsek označte atributem jazyka, například <code>&lt;span lang="en"&gt;open source&lt;/span&gt;</code>.';
}

function renderAdminContentReferencePicker(string $textareaId): void
{
    static $stylesPrinted = false;

    $pickerId = preg_replace('/[^a-z0-9_-]+/i', '-', $textareaId) ?: 'content';
    $endpoint = BASE_URL . '/admin/content_reference_search.php';
    $contentPickerTypes = adminContentReferencePickerTypes();

    if (!$stylesPrinted) {
        $stylesPrinted = true;
        echo adminContentReferencePickerStylesheetTag();
    }
    ?>
    <div class="content-reference-picker-launch">
      <button type="button"
              class="btn"
              id="<?= h($pickerId) ?>-picker-open"
              aria-haspopup="dialog"
              aria-controls="<?= h($pickerId) ?>-picker-dialog"
              aria-expanded="false"
              aria-describedby="<?= h($pickerId) ?>-picker-launch-help">
        Vložit odkaz nebo HTML z webu
      </button>
      <small id="<?= h($pickerId) ?>-picker-launch-help" class="field-help">Vyhledejte existující článek, stránku, formulář, anketu, médium nebo jiný veřejný obsah a vložte ho rovnou do textu jako odkaz, HTML blok, fotogalerii, obrázek, přehrávač nebo obsahový snippet.</small>
    </div>

    <fieldset class="content-language-helper" aria-describedby="<?= h($pickerId) ?>-language-help">
      <legend>Jazyk části textu</legend>
      <div class="content-language-helper__controls">
        <div>
          <label for="<?= h($pickerId) ?>-language-code">Kód jazyka</label>
          <input type="text"
                 id="<?= h($pickerId) ?>-language-code"
                 value="en"
                 autocomplete="off"
                 autocapitalize="none"
                 spellcheck="false"
                 pattern="[A-Za-z]{2,3}(-[A-Za-z0-9]{2,8})*"
                 list="<?= h($pickerId) ?>-language-options">
          <datalist id="<?= h($pickerId) ?>-language-options">
            <option value="en" label="angličtina"></option>
            <option value="de" label="němčina"></option>
            <option value="sk" label="slovenština"></option>
            <option value="pl" label="polština"></option>
            <option value="fr" label="francouzština"></option>
            <option value="es" label="španělština"></option>
          </datalist>
        </div>
        <button type="button" class="btn" id="<?= h($pickerId) ?>-language-insert">Označit vybraný text</button>
      </div>
      <small id="<?= h($pickerId) ?>-language-help" class="field-help">Vyberte v HTML editoru cizojazyčný text a nástroj ho obalí značkou <code>&lt;span lang="en"&gt;</code>. Bez výběru vloží ukázkový text.</small>
      <p id="<?= h($pickerId) ?>-language-status" class="content-language-helper__status" aria-live="polite" aria-atomic="true"></p>
    </fieldset>

    <div id="<?= h($pickerId) ?>-picker-overlay" class="content-reference-picker-overlay" hidden></div>
    <section id="<?= h($pickerId) ?>-picker-dialog"
             class="content-reference-picker-dialog"
             role="dialog"
             aria-modal="true"
             aria-labelledby="<?= h($pickerId) ?>-picker-title"
             aria-describedby="<?= h($pickerId) ?>-picker-description"
             hidden>
      <div class="content-reference-picker-dialog__header">
        <div>
          <h2 id="<?= h($pickerId) ?>-picker-title" class="content-reference-picker-dialog__title">Vložit odkaz nebo HTML z webu</h2>
          <p id="<?= h($pickerId) ?>-picker-description" class="field-help content-reference-picker-dialog__description">Tento nástroj je dostupný v režimu čistého HTML editoru. Vyhledaný obsah můžete vložit jako inline odkaz, HTML blok a podle typu výsledku i jako fotogalerii, obrázek, přehrávač, formulář, anketu nebo obsahovou kartu.</p>
        </div>
        <button type="button" class="btn" id="<?= h($pickerId) ?>-picker-close">Zavřít</button>
      </div>

      <fieldset class="content-reference-picker-fieldset">
        <legend>Vyhledání obsahu</legend>
        <div class="content-reference-picker-toolbar">
          <div>
            <label for="<?= h($pickerId) ?>-picker-query">Hledat obsah webu</label>
            <input type="text"
                   id="<?= h($pickerId) ?>-picker-query"
                   autocomplete="off"
                   aria-describedby="<?= h($pickerId) ?>-picker-query-help <?= h($pickerId) ?>-picker-selection-help">
          </div>
          <div>
            <label for="<?= h($pickerId) ?>-picker-type">Typ obsahu</label>
            <select id="<?= h($pickerId) ?>-picker-type">
              <?php foreach ($contentPickerTypes as $pickerTypeValue => $pickerTypeLabel): ?>
                <option value="<?= h($pickerTypeValue) ?>"><?= h($pickerTypeLabel) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div>
            <button type="button" class="btn" id="<?= h($pickerId) ?>-picker-submit">Vyhledat</button>
          </div>
        </div>
        <small id="<?= h($pickerId) ?>-picker-query-help" class="field-help">Hledání prochází veřejně dostupný obsah webu, formuláře, ankety i knihovnu médií.</small>
        <small id="<?= h($pickerId) ?>-picker-selection-help" class="field-help">Pokud máte v editoru označený text, při vložení odkazu se použije jako text odkazu. Jinak se vloží název nalezené položky.</small>
      </fieldset>

      <p id="<?= h($pickerId) ?>-picker-status" class="content-reference-picker-status" aria-live="polite" aria-atomic="true"></p>
      <div id="<?= h($pickerId) ?>-picker-results" class="content-reference-picker-results" aria-live="polite"></div>
    </section>

    <script nonce="<?= cspNonce() ?>">
    (function () {
        const textarea = document.getElementById(<?= json_encode($textareaId, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>);
        const openButton = document.getElementById(<?= json_encode($pickerId . '-picker-open', JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>);
        const closeButton = document.getElementById(<?= json_encode($pickerId . '-picker-close', JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>);
        const overlay = document.getElementById(<?= json_encode($pickerId . '-picker-overlay', JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>);
        const dialog = document.getElementById(<?= json_encode($pickerId . '-picker-dialog', JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>);
        const queryInput = document.getElementById(<?= json_encode($pickerId . '-picker-query', JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>);
        const typeSelect = document.getElementById(<?= json_encode($pickerId . '-picker-type', JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>);
        const searchButton = document.getElementById(<?= json_encode($pickerId . '-picker-submit', JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>);
        const statusNode = document.getElementById(<?= json_encode($pickerId . '-picker-status', JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>);
        const resultsNode = document.getElementById(<?= json_encode($pickerId . '-picker-results', JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>);
        const languageCodeInput = document.getElementById(<?= json_encode($pickerId . '-language-code', JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>);
        const languageInsertButton = document.getElementById(<?= json_encode($pickerId . '-language-insert', JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>);
        const languageStatusNode = document.getElementById(<?= json_encode($pickerId . '-language-status', JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>);
        const liveRegion = document.getElementById('a11y-live');
        const endpoint = <?= json_encode($endpoint, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
        const focusableSelector = 'a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])';
        let lastTrigger = null;
        let savedSelection = { start: 0, end: 0, text: '' };
        let isSearching = false;

        if (!textarea || !openButton || !dialog || !overlay || !queryInput || !typeSelect || !searchButton || !statusNode || !resultsNode || !languageCodeInput || !languageInsertButton || !languageStatusNode) {
            return;
        }

        const isVisible = (element) => !element.hasAttribute('hidden') && element.getClientRects().length > 0;
        const visibleFocusableNodes = () => Array.from(dialog.querySelectorAll(focusableSelector)).filter(isVisible);

        const setStatus = (message) => {
            statusNode.textContent = message;
            if (liveRegion && message) {
                liveRegion.textContent = message;
            }
        };

        const setLanguageStatus = (message) => {
            languageStatusNode.textContent = message;
            if (liveRegion && message) {
                liveRegion.textContent = message;
            }
        };

        const rememberSelection = () => {
            savedSelection = {
                start: textarea.selectionStart ?? 0,
                end: textarea.selectionEnd ?? 0,
                text: textarea.value.slice(textarea.selectionStart ?? 0, textarea.selectionEnd ?? 0),
            };
        };

        const countLabel = (count) => {
            if (count === 1) {
                return 'Nalezena 1 položka.';
            }
            if (count >= 2 && count <= 4) {
                return 'Nalezeny ' + count + ' položky.';
            }
            return 'Nalezeno ' + count + ' položek.';
        };

        const escapeHtml = (value) => String(value ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');

        const normalizeLanguageCode = (value) => {
            const normalized = String(value ?? '').trim().replace(/_/g, '-').toLowerCase();
            return /^[a-z]{2,3}(?:-[a-z0-9]{2,8})*$/.test(normalized) ? normalized : 'en';
        };

        const insertLanguageSnippet = () => {
            const languageCode = normalizeLanguageCode(languageCodeInput.value);
            languageCodeInput.value = languageCode;
            const selectedText = savedSelection.text !== '' ? savedSelection.text : 'text v cizím jazyce';
            insertSnippet('<span lang="' + escapeHtml(languageCode) + '">' + selectedText + '</span>', false);
            setLanguageStatus('Vybraný text byl označen jazykem ' + languageCode + '.');
        };

        const insertSnippet = (snippet, blockMode) => {
            const start = Number.isInteger(savedSelection.start) ? savedSelection.start : (textarea.selectionStart ?? textarea.value.length);
            const end = Number.isInteger(savedSelection.end) ? savedSelection.end : (textarea.selectionEnd ?? start);
            const before = textarea.value.slice(0, start);
            const after = textarea.value.slice(end);
            let insertion = snippet;

            if (blockMode) {
                const needsLeadingBreak = before !== '' && !before.endsWith('\n\n');
                const needsTrailingBreak = after !== '' && !after.startsWith('\n\n');
                insertion = (needsLeadingBreak ? (before.endsWith('\n') ? '\n' : '\n\n') : '')
                    + snippet
                    + (needsTrailingBreak ? (after.startsWith('\n') ? '\n' : '\n\n') : '');
            }

            textarea.value = before + insertion + after;

            const caretPosition = (before + insertion).length;
            textarea.focus();
            textarea.setSelectionRange(caretPosition, caretPosition);
            rememberSelection();
        };

        const buildInlineLink = (item) => {
            const linkText = savedSelection.text.trim() !== '' ? savedSelection.text : item.title;
            return '<a href="' + escapeHtml(item.url) + '">' + escapeHtml(linkText) + '</a>';
        };

        const buildHtmlBlock = (item) => {
            const lines = [
                '<aside class="content-reference">',
                '  <p class="content-reference__eyebrow">' + escapeHtml(item.kind_label) + '</p>',
                '  <p class="content-reference__title"><a href="' + escapeHtml(item.url) + '">' + escapeHtml(item.title) + '</a></p>',
            ];

            if (item.excerpt) {
                lines.push('  <p class="content-reference__excerpt">' + escapeHtml(item.excerpt) + '</p>');
            }

            lines.push('</aside>');
            return lines.join('\n');
        };

        const buildImageBlock = (item, imageUrlOverride = '') => {
            const imageUrl = typeof imageUrlOverride === 'string' && imageUrlOverride.trim() !== ''
                ? imageUrlOverride
                : (typeof item.url === 'string' ? item.url : '');
            if (!imageUrl) {
                return '';
            }

            const altText = typeof item.media_alt === 'string' && item.media_alt.trim() !== ''
                ? item.media_alt.trim()
                : '';
            const lines = [
                '<figure class="content-media content-media--image">',
                '  <img src="' + escapeHtml(imageUrl) + '" alt="' + escapeHtml(altText) + '" loading="lazy">',
            ];

            lines.push('</figure>');
            return lines.join('\n');
        };

        const buildActionSnippet = (action, item) => {
            switch (action.kind) {
                case 'link':
                    return buildInlineLink(item);
                case 'html_block':
                    return buildHtmlBlock(item);
                case 'image_html':
                    return buildImageBlock(item, typeof action.url === 'string' ? action.url : '');
                default:
                    return typeof action.snippet === 'string' ? action.snippet : '';
            }
        };

        const buildActionStatus = (action) => {
            if (typeof action.status === 'string' && action.status.trim() !== '') {
                return action.status;
            }
            return 'Do textu byl vložen obsah.';
        };

        const clearResults = () => {
            resultsNode.innerHTML = '';
            resultsNode.removeAttribute('aria-busy');
        };

        const setSearchPending = (pending) => {
            isSearching = pending;
            searchButton.setAttribute('aria-disabled', pending ? 'true' : 'false');
        };

        // A transformed parent dialog would clip the fixed picker and handle its Escape.
        const ownerDialog = openButton.closest('[role="dialog"]');
        if (ownerDialog) {
            document.body.append(overlay, dialog);
        }

        const closeDialog = (restoreFocus = true) => {
            dialog.hidden = true;
            overlay.hidden = true;
            openButton.setAttribute('aria-expanded', 'false');
            if (ownerDialog) {
                ownerDialog.inert = false;
            } else {
                document.body.classList.remove('admin-modal-open');
            }
            if (restoreFocus) {
                (lastTrigger || openButton).focus();
            }
        };

        const openDialog = () => {
            rememberSelection();
            lastTrigger = document.activeElement;
            if (ownerDialog) ownerDialog.inert = true;
            document.body.classList.add('admin-modal-open');
            overlay.hidden = false;
            dialog.hidden = false;
            openButton.setAttribute('aria-expanded', 'true');
            if (!statusNode.textContent.trim()) {
                setStatus('Zadejte alespoň 2 znaky a vyhledejte obsah.');
            }
            queryInput.focus();
            queryInput.select();
        };

        const renderResults = (items) => {
            clearResults();

            if (!items.length) {
                return;
            }

            const list = document.createElement('ul');
            list.className = 'content-reference-picker-results__list';

            items.forEach((item) => {
                const listItem = document.createElement('li');
                const article = document.createElement('article');
                article.className = 'content-reference-picker-result';
                let contentRoot = article;

                if (typeof item.thumbnail_url === 'string' && item.thumbnail_url.trim() !== '') {
                    article.classList.add('content-reference-picker-result--with-thumb');

                    const thumb = document.createElement('div');
                    thumb.className = 'content-reference-picker-result__thumb';
                    const thumbImage = document.createElement('img');
                    thumbImage.src = item.thumbnail_url;
                    thumbImage.alt = '';
                    thumbImage.loading = 'lazy';
                    thumb.appendChild(thumbImage);
                    article.appendChild(thumb);

                    contentRoot = document.createElement('div');
                    article.appendChild(contentRoot);
                }

                const meta = document.createElement('p');
                meta.className = 'content-reference-picker-result__meta';
                meta.textContent = item.kind_label;
                contentRoot.appendChild(meta);

                const heading = document.createElement('h3');
                heading.className = 'content-reference-picker-result__title';
                heading.textContent = item.title;
                contentRoot.appendChild(heading);

                const path = document.createElement('code');
                path.className = 'content-reference-picker-result__path';
                path.textContent = item.path;
                contentRoot.appendChild(path);

                if (item.excerpt) {
                    const excerpt = document.createElement('p');
                    excerpt.className = 'content-reference-picker-result__excerpt';
                    excerpt.textContent = item.excerpt;
                    contentRoot.appendChild(excerpt);
                }

                const actions = document.createElement('div');
                actions.className = 'content-reference-picker-result__actions';

                const availableActions = Array.isArray(item.insert_actions) && item.insert_actions.length
                    ? item.insert_actions
                    : [
                        { kind: 'link', label: 'Vložit jako odkaz', status: 'Do textu byl vložen odkaz.', block: false },
                        { kind: 'html_block', label: 'Vložit jako HTML blok', status: 'Do textu byl vložen HTML blok.', block: true },
                    ];

                availableActions.forEach((action) => {
                    const snippet = buildActionSnippet(action, item);
                    if (!snippet) {
                        return;
                    }

                    const button = document.createElement('button');
                    button.type = 'button';
                    button.className = 'btn';
                    button.textContent = action.label || 'Vložit';
                    const buttonContext = document.createElement('span');
                    buttonContext.className = 'sr-only';
                    buttonContext.textContent = ': ' + item.title;
                    button.appendChild(buttonContext);
                    button.addEventListener('click', () => {
                        insertSnippet(snippet, !!action.block);
                        closeDialog(false);
                        setStatus(buildActionStatus(action));
                    });
                    actions.appendChild(button);
                });

                const previewLink = document.createElement('a');
                previewLink.href = item.url;
                previewLink.target = '_blank';
                previewLink.rel = 'noopener noreferrer';
                previewLink.textContent = 'Zobrazit na webu';
                const previewContext = document.createElement('span');
                previewContext.className = 'sr-only';
                previewContext.textContent = ': ' + item.title + ' – otevře se v novém okně';
                previewLink.appendChild(previewContext);
                actions.appendChild(previewLink);

                contentRoot.appendChild(actions);
                listItem.appendChild(article);
                list.appendChild(listItem);
            });

            resultsNode.appendChild(list);
        };

        const runSearch = async () => {
            if (isSearching) {
                return;
            }

            const query = queryInput.value.trim();

            if (query.length < 2) {
                clearResults();
                setStatus('Zadejte alespoň 2 znaky.');
                return;
            }

            resultsNode.innerHTML = '';
            resultsNode.setAttribute('aria-busy', 'true');
            setStatus('Hledám obsah…');
            setSearchPending(true);

            try {
                const url = endpoint + '?q=' + encodeURIComponent(query) + '&type=' + encodeURIComponent(typeSelect.value);
                const response = await fetch(url, {
                    headers: {
                        'Accept': 'application/json'
                    }
                });

                let payload = null;
                try {
                    payload = await response.json();
                } catch (error) {
                    payload = null;
                }

                if (!response.ok || !payload || payload.ok === false) {
                    throw new Error(payload && payload.message ? payload.message : 'Vyhledávání se nepodařilo dokončit.');
                }

                const items = Array.isArray(payload.results) ? payload.results : [];
                renderResults(items);
                setStatus(items.length ? countLabel(items.length) : (payload.message || 'Žádný veřejný obsah neodpovídá hledání.'));
            } catch (error) {
                clearResults();
                setStatus(error instanceof Error ? error.message : 'Vyhledávání se nepodařilo dokončit.');
            } finally {
                resultsNode.removeAttribute('aria-busy');
                setSearchPending(false);
                if (!dialog.hidden && !dialog.contains(document.activeElement)) {
                    searchButton.focus();
                }
            }
        };

        openButton.addEventListener('mousedown', rememberSelection);
        openButton.addEventListener('click', openDialog);
        languageCodeInput.addEventListener('focus', rememberSelection);
        languageInsertButton.addEventListener('mousedown', rememberSelection);
        languageInsertButton.addEventListener('click', insertLanguageSnippet);
        if (closeButton) {
            closeButton.addEventListener('click', () => closeDialog());
        }
        overlay.addEventListener('click', () => closeDialog());
        searchButton.addEventListener('click', runSearch);
        typeSelect.addEventListener('change', () => {
            if (queryInput.value.trim().length >= 2) {
                runSearch();
            }
        });

        queryInput.addEventListener('keydown', (event) => {
            if (event.key === 'Enter') {
                event.preventDefault();
                runSearch();
            }
        });

        textarea.addEventListener('keyup', rememberSelection);
        textarea.addEventListener('click', rememberSelection);
        textarea.addEventListener('select', rememberSelection);

        dialog.addEventListener('keydown', (event) => {
            if (event.key === 'Escape') {
                event.preventDefault();
                closeDialog();
                return;
            }

            if (event.key !== 'Tab') {
                return;
            }

            const focusable = visibleFocusableNodes();
            if (!focusable.length) {
                return;
            }

            const first = focusable[0];
            const last = focusable[focusable.length - 1];

            if (event.shiftKey && document.activeElement === first) {
                event.preventDefault();
                last.focus();
            } else if (!event.shiftKey && document.activeElement === last) {
                event.preventDefault();
                first.focus();
            }
        });
    })();
    </script>
    <?php
}
