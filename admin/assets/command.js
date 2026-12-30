(function () {
  'use strict';

  var dialog = document.getElementById('admin-command-dialog');
  var overlay = document.getElementById('admin-command-overlay');
  var openButton = document.getElementById('admin-command-open');
  var closeButton = document.getElementById('admin-command-close');
  var input = document.getElementById('admin-command-dialog-q');
  var form = dialog ? dialog.querySelector('.admin-command-dialog__search') : null;
  var resultsList = document.getElementById('admin-command-results');
  var status = document.getElementById('admin-command-status');
  var lastFocused = null;
  var searchTimer = null;
  var activeRequest = null;
  var pendingPin = false;
  var dialogSession = 0;
  var resultNodes = new WeakMap();
  var shortcutFeedback = '';
  var partialWarning = '';

  if (!dialog || !overlay || !openButton || !closeButton || !input || !form || !resultsList || !status) {
    return;
  }

  function isTypingTarget(target) {
    if (!target || target === document.body) {
      return false;
    }
    return target.isContentEditable || target.matches('input, textarea, select');
  }

  // An older search or lock refresh must not undo a token rotation from a POST.
  function syncCsrfToken(token, expected) {
    if (typeof token !== 'string' || !token || !expected || dialog.dataset.csrfToken !== expected || token === expected) {
      return;
    }
    dialog.dataset.csrfToken = token;
    document.querySelectorAll('input[type="hidden"][name="csrf_token"]').forEach(function (field) {
      if (field.value === expected) {
        field.value = token;
      }
    });
  }
  window.koraSyncAdminCsrfToken = syncCsrfToken;

  function reportSearch(message, visible) {
    if (visible || shortcutFeedback) {
      status.classList.remove('sr-only');
    } else {
      status.classList.add('sr-only');
    }
    status.textContent = shortcutFeedback + message;
    shortcutFeedback = '';
  }

  function updatePinButton(button, pinned) {
    button.dataset.commandShortcutAction = pinned ? 'unpin' : 'pin';
    button.textContent = pinned ? 'Odepnout' : 'Připnout';
    button.setAttribute('aria-label', button.textContent + ' zkratku ' + button.dataset.commandLabel);
  }

  function usableResult(item) {
    if (!item || typeof item.key !== 'string' || !item.key || typeof item.label !== 'string' || !item.label.trim() ||
        typeof item.url !== 'string' || !item.url || !['screen', 'action', 'content'].includes(item.type)) {
      return false;
    }
    try {
      var base = new URL('.', new URL(dialog.dataset.searchUrl, window.location.origin));
      var target = new URL(item.url, window.location.origin);
      return target.origin === window.location.origin && target.pathname.startsWith(base.pathname) &&
        target.pathname.endsWith('.php');
    } catch (error) {
      return false;
    }
  }

  function setTarget(nodes, item) {
    nodes.link.href = item.url;
    nodes.link.textContent = item.label + (item.context ? ', ' + item.context : '');
    nodes.meta.textContent = item.description || '';
  }

  function renderResults(items, partial, shortcutsAvailable) {
    resultsList.innerHTML = '';
    var valid = items.filter(usableResult);
    partial = partial || valid.length !== items.length;
    partialWarning = partial ? 'Některé části administrace se nepodařilo prohledat. Zkuste hledání později.' : '';
    if (shortcutsAvailable === false) {
      partialWarning += (partialWarning ? ' ' : '') + 'Osobní zkratky nejsou nyní dostupné.';
    }
    if (!valid.length) {
      reportSearch(((partial ? '' : 'Žádné výsledky. ') + partialWarning).trim(), true);
      return;
    }

    valid.forEach(function (item) {
      var row = document.createElement('li');
      row.className = 'admin-command-result';

      var body = document.createElement('div');
      body.className = 'admin-command-result__body';

      var link = document.createElement('a');
      link.className = 'admin-command-result__link';
      body.appendChild(link);

      var meta = document.createElement('p');
      meta.className = 'admin-command-result__meta';
      var nodes = {link: link, meta: meta};
      setTarget(nodes, item);
      body.appendChild(meta);

      if (item.badge && !item.context) {
        var badge = document.createElement('span');
        badge.className = 'admin-command-result__badge';
        badge.textContent = item.badge;
        body.appendChild(badge);
      }

      row.appendChild(body);

      if (shortcutsAvailable !== false && item.pin_available) {
        var button = document.createElement('button');
        button.type = 'button';
        button.className = 'btn btn-muted admin-command-result__pin';
        button.dataset.commandLabel = link.textContent;
        button.dataset.commandItemType = item.type || '';
        button.dataset.commandItemKey = item.key || '';
        resultNodes.set(button, nodes);
        updatePinButton(button, item.pinned);
        row.appendChild(button);
      }

      resultsList.appendChild(row);
    });

    reportSearch('Počet zobrazených výsledků: ' + valid.length + '.' + (partialWarning ? ' ' + partialWarning : ''), !!partialWarning);
  }

  function cancelSearch() {
    window.clearTimeout(searchTimer);
    if (activeRequest) {
      activeRequest.abort();
      activeRequest = null;
    }
    resultsList.removeAttribute('aria-busy');
  }

  function runSearch() {
    cancelSearch();
    if (dialog.hidden) {
      return;
    }
    if (pendingPin) {
      status.textContent = 'Čekám na uložení zkratky…';
      return;
    }
    var query = input.value.trim();
    var request = new AbortController();
    var initialToken = dialog.dataset.csrfToken;
    activeRequest = request;
    resultsList.setAttribute('aria-busy', 'true');
    status.textContent = 'Hledám…';

    var url = new URL(dialog.dataset.searchUrl || '', window.location.origin);
    url.searchParams.set('q', query);
    url.searchParams.set('limit', '20');

    fetch(url.toString(), {
      credentials: 'same-origin',
      headers: {'Accept': 'application/json'},
      signal: request.signal
    }).then(function (response) {
      if (response.status === 422) {
        return response.json().then(function (payload) {
          var invalid = new Error(payload.message || 'Zkontrolujte hledaný výraz.');
          invalid.status = 422;
          throw invalid;
        });
      }
      if (!response.ok) {
        var failure = new Error('search failed');
        failure.status = response.status;
        throw failure;
      }
      return response.json();
    }).then(function (payload) {
      if (activeRequest !== request || dialog.hidden) {
        return;
      }
      if (!payload || !Array.isArray(payload.results)) {
        throw new Error('invalid search results');
      }
      syncCsrfToken(payload.csrf_token, initialToken);
      renderResults(payload.results, payload.partial, payload.shortcuts_available);
      activeRequest = null;
      resultsList.removeAttribute('aria-busy');
    }).catch(function (error) {
      if (activeRequest !== request || dialog.hidden || error.name === 'AbortError') {
        return;
      }
      activeRequest = null;
      resultsList.removeAttribute('aria-busy');
      resultsList.innerHTML = '';
      if (error.status === 401) {
        reportSearch('Přihlášení vypršelo. Zavřete hledání klávesou Escape a přihlaste se znovu v jiné kartě.', true);
      } else if (error.status === 403) {
        reportSearch('Pro hledání v administraci nemáte oprávnění.', true);
      } else if (error.status === 422) {
        input.setAttribute('aria-invalid', 'true');
        input.setAttribute('aria-describedby', 'admin-command-dialog-help admin-command-status');
        reportSearch(error.message, true);
      } else {
        reportSearch('Hledání se nepodařilo. Klávesou Enter otevřete stránku výsledků.', true);
      }
    });
  }

  function clearSearch() {
    cancelSearch();
    input.removeAttribute('aria-invalid');
    input.setAttribute('aria-describedby', 'admin-command-dialog-help');
    resultsList.innerHTML = '';
    partialWarning = '';
    status.classList.add('sr-only');
    status.textContent = '';
  }

  function scheduleSearch() {
    clearSearch();
    searchTimer = window.setTimeout(runSearch, 350);
  }

  function getFocusable() {
    return Array.prototype.slice.call(dialog.querySelectorAll('a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])'))
      .filter(function (element) {
        return element.offsetParent !== null || element === input;
      });
  }

  function openDialog(seed) {
    if (!dialog.hidden) {
      input.focus();
      return;
    }
    lastFocused = document.activeElement;
    dialogSession++;
    status.classList.add('sr-only');
    resultsList.innerHTML = '';
    overlay.hidden = false;
    dialog.hidden = false;
    openButton.setAttribute('aria-expanded', 'true');
    document.body.classList.add('admin-command-open');
    if (typeof seed === 'string') {
      input.value = seed;
    }
    input.focus();
    input.select();
    runSearch();
  }

  function closeDialog() {
    overlay.hidden = true;
    dialog.hidden = true;
    openButton.setAttribute('aria-expanded', 'false');
    document.body.classList.remove('admin-command-open');
    input.value = '';
    shortcutFeedback = '';
    clearSearch();
    if (lastFocused && lastFocused !== document.body && lastFocused.isConnected !== false && typeof lastFocused.focus === 'function') {
      lastFocused.focus();
    } else {
      openButton.focus();
    }
  }

  openButton.addEventListener('click', function () {
    var navInput = document.getElementById('admin-command-nav-q');
    openDialog(navInput ? navInput.value : '');
  });

  closeButton.addEventListener('click', closeDialog);
  overlay.addEventListener('click', closeDialog);

  input.addEventListener('input', scheduleSearch);

  resultsList.addEventListener('click', function (event) {
    var button = event.target.closest('[data-command-shortcut-action]');
    if (!button || pendingPin) {
      return;
    }
    pendingPin = true;
    var session = dialogSession;
    var responseStatus = 0;
    var stale = false;
    var pinning = button.dataset.commandShortcutAction === 'pin';
    var feedback = '';
    var formData = new FormData();
    formData.append('csrf_token', dialog.dataset.csrfToken || '');
    formData.append('json', '1');
    formData.append('action', button.dataset.commandShortcutAction || '');
    formData.append('item_type', button.dataset.commandItemType || '');
    formData.append('item_key', button.dataset.commandItemKey || '');
    status.classList.remove('sr-only');
    status.textContent = 'Ukládám změnu zkratky…';
    var pinButtons = resultsList.querySelectorAll('[data-command-shortcut-action]');
    pinButtons.forEach(function (item) { item.setAttribute('aria-disabled', 'true'); });

    fetch(dialog.dataset.shortcutUrl || '', {
      method: 'POST',
      credentials: 'same-origin',
      headers: {'Accept': 'application/json'},
      body: formData
    }).then(function (response) {
      responseStatus = response.status;
      return response.json().then(function (payload) {
        if (!response.ok || !payload.success) {
          throw payload;
        }
        return payload;
      });
    }).then(function (payload) {
      syncCsrfToken(payload.csrf_token, dialog.dataset.csrfToken);
      if (payload.item && usableResult(payload.item) && payload.item.key === button.dataset.commandItemKey &&
          payload.item.type === button.dataset.commandItemType) {
        var nodes = resultNodes.get(button);
        setTarget(nodes, payload.item);
        button.dataset.commandLabel = nodes.link.textContent;
      }
      updatePinButton(button, pinning);
      feedback = payload.message || 'Zkratka upravena.';
    }).catch(function (payload) {
      if (payload && payload.csrf_token) {
        syncCsrfToken(payload.csrf_token, dialog.dataset.csrfToken);
      }
      if (payload && payload.item && payload.item.pinned === false) {
        updatePinButton(button, false);
      }
      feedback = payload && payload.success === false && payload.message
        ? payload.message : 'Zkratku se nepodařilo upravit. Zkontrolujte přihlášení.';
      stale = responseStatus === 401 || responseStatus === 403 || (responseStatus === 422 && !(payload && payload.item));
      if (responseStatus === 401) {
        feedback = 'Přihlášení vypršelo. Zavřete hledání klávesou Escape a přihlaste se znovu v jiné kartě.';
      }
    }).finally(function () {
      pendingPin = false;
      pinButtons.forEach(function (item) { item.removeAttribute('aria-disabled'); });
      if (dialog.hidden) {
        return;
      }
      if (session !== dialogSession) {
        runSearch();
      } else if (resultsList.contains(button)) {
        if (stale) {
          if (resultsList.contains(document.activeElement)) {
            input.focus();
          }
          clearSearch();
        }
        status.classList.remove('sr-only');
        status.textContent = feedback + (partialWarning ? ' ' + partialWarning : '');
      } else {
        // The user changed the query while the POST was in flight.
        shortcutFeedback = (stale ? '' : button.dataset.commandLabel + ': ') + feedback + ' ';
        runSearch();
      }
    });
  });

  document.addEventListener('keydown', function (event) {
    if (event.defaultPrevented || event.isComposing) {
      return;
    }
    if ((event.ctrlKey || event.metaKey) && !event.altKey && !event.shiftKey &&
        event.key.toLowerCase() === 'k' && !isTypingTarget(event.target)) {
      if (dialog.hidden && event.target !== document.body && event.target.closest('dialog[open], [aria-modal="true"]')) {
        return;
      }
      event.preventDefault();
      openDialog('');
      return;
    }
    if (dialog.hidden) {
      return;
    }
    if (event.key === 'Escape') {
      event.preventDefault();
      closeDialog();
      return;
    }
    if (event.key !== 'Tab') {
      return;
    }
    var focusable = getFocusable();
    if (!focusable.length) {
      event.preventDefault();
      input.focus();
      return;
    }
    var first = focusable[0];
    var last = focusable[focusable.length - 1];
    if (focusable.indexOf(document.activeElement) === -1) {
      event.preventDefault();
      input.focus();
    } else if (event.shiftKey && document.activeElement === first) {
      event.preventDefault();
      last.focus();
    } else if (!event.shiftKey && document.activeElement === last) {
      event.preventDefault();
      first.focus();
    }
  });
})();
