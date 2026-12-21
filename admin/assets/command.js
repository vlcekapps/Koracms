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

  function clearResults(message) {
    resultsList.innerHTML = '';
    var item = document.createElement('li');
    item.className = 'admin-command-empty';
    item.textContent = message;
    resultsList.appendChild(item);
  }

  function updatePinButton(button, pinned) {
    button.dataset.commandShortcutAction = pinned ? 'unpin' : 'pin';
    button.textContent = pinned ? 'Odepnout' : 'Připnout';
    button.setAttribute('aria-label', button.textContent + ' zkratku ' + button.dataset.commandLabel);
  }

  function renderResults(items, partial) {
    resultsList.innerHTML = '';
    var warning = 'Některé části administrace se nepodařilo prohledat. Zkuste hledání později.';
    if (!items.length) {
      status.textContent = partial ? warning : 'Žádné výsledky.';
      clearResults(status.textContent);
      return;
    }
    if (partial) {
      clearResults(warning);
    }

    items.forEach(function (item) {
      var row = document.createElement('li');
      row.className = 'admin-command-result';

      var body = document.createElement('div');
      body.className = 'admin-command-result__body';

      var link = document.createElement('a');
      link.className = 'admin-command-result__link';
      link.href = item.url || '#';
      link.textContent = item.label || 'Položka';
      body.appendChild(link);

      var meta = document.createElement('p');
      meta.className = 'admin-command-result__meta';
      meta.textContent = item.description || '';
      body.appendChild(meta);

      if (item.badge) {
        var badge = document.createElement('span');
        badge.className = 'admin-command-result__badge';
        badge.textContent = item.badge;
        body.appendChild(badge);
      }

      row.appendChild(body);

      if (item.pin_available) {
        var button = document.createElement('button');
        button.type = 'button';
        button.className = 'btn btn-muted admin-command-result__pin';
        button.dataset.commandLabel = link.textContent;
        button.dataset.commandItemType = item.type || '';
        button.dataset.commandItemKey = item.key || '';
        updatePinButton(button, item.pinned);
        row.appendChild(button);
      }

      resultsList.appendChild(row);
    });

    status.textContent = 'Počet zobrazených výsledků: ' + items.length + '.' + (partial ? ' ' + warning : '');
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
    if (dialog.hidden || pendingPin) {
      return;
    }
    var query = input.value.trim();
    var request = new AbortController();
    var initialToken = dialog.dataset.csrfToken;
    activeRequest = request;
    resultsList.setAttribute('aria-busy', 'true');

    var url = new URL(dialog.dataset.searchUrl || '', window.location.origin);
    url.searchParams.set('q', query);
    url.searchParams.set('limit', '20');

    fetch(url.toString(), {
      credentials: 'same-origin',
      headers: {'Accept': 'application/json'},
      signal: request.signal
    }).then(function (response) {
      if (!response.ok) {
        throw new Error('search failed');
      }
      return response.json();
    }).then(function (payload) {
      if (activeRequest !== request || dialog.hidden) {
        return;
      }
      activeRequest = null;
      resultsList.removeAttribute('aria-busy');
      syncCsrfToken(payload.csrf_token, initialToken);
      renderResults(Array.isArray(payload.results) ? payload.results : [], payload.partial);
    }).catch(function (error) {
      if (activeRequest !== request || dialog.hidden || error.name === 'AbortError') {
        return;
      }
      activeRequest = null;
      resultsList.removeAttribute('aria-busy');
      clearResults('Hledání se nepodařilo. Zkuste běžnou stránku výsledků.');
      status.textContent = 'Hledání se nepodařilo.';
    });
  }

  function scheduleSearch() {
    cancelSearch();
    resultsList.innerHTML = '';
    status.classList.add('sr-only');
    status.textContent = '';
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
    status.textContent = '';
    cancelSearch();
    if (lastFocused && typeof lastFocused.focus === 'function') {
      lastFocused.focus();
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
    var pinning = button.dataset.commandShortcutAction === 'pin';
    var formData = new FormData();
    formData.append('csrf_token', dialog.dataset.csrfToken || '');
    formData.append('json', '1');
    formData.append('action', button.dataset.commandShortcutAction || '');
    formData.append('item_type', button.dataset.commandItemType || '');
    formData.append('item_key', button.dataset.commandItemKey || '');
    status.classList.add('sr-only');
    status.textContent = '';
    var pinButtons = resultsList.querySelectorAll('[data-command-shortcut-action]');
    pinButtons.forEach(function (item) { item.setAttribute('aria-disabled', 'true'); });

    fetch(dialog.dataset.shortcutUrl || '', {
      method: 'POST',
      credentials: 'same-origin',
      headers: {'Accept': 'application/json'},
      body: formData
    }).then(function (response) {
      return response.json().then(function (payload) {
        if (!response.ok || !payload.success) {
          throw payload;
        }
        return payload;
      });
    }).then(function (payload) {
      syncCsrfToken(payload.csrf_token, dialog.dataset.csrfToken);
      updatePinButton(button, pinning);
      if (!dialog.hidden && resultsList.contains(button)) {
        status.textContent = payload.message || 'Zkratka upravena.';
      }
    }).catch(function (payload) {
      if (payload && payload.csrf_token) {
        syncCsrfToken(payload.csrf_token, dialog.dataset.csrfToken);
      }
      if (!dialog.hidden && resultsList.contains(button)) {
        status.textContent = payload && payload.success === false ? payload.message : 'Zkratku se nepodařilo upravit. Zkontrolujte přihlášení.';
        status.classList.remove('sr-only');
      }
    }).finally(function () {
      pendingPin = false;
      pinButtons.forEach(function (item) { item.removeAttribute('aria-disabled'); });
      if (!dialog.hidden && !resultsList.contains(button)) {
        runSearch();
      }
    });
  });

  document.addEventListener('keydown', function (event) {
    if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 'k' && !isTypingTarget(event.target)) {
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
    if (event.shiftKey && document.activeElement === first) {
      event.preventDefault();
      last.focus();
    } else if (!event.shiftKey && document.activeElement === last) {
      event.preventDefault();
      first.focus();
    }
  });
})();
