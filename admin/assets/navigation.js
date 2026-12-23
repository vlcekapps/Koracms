'use strict';

document.querySelectorAll('[data-navigation-order]').forEach(function setupOrder(form) {
    const list = form.dataset.list ? document.getElementById(form.dataset.list) : form.querySelector('ol');
    if (!list || list.children.length < 2) return;
    const order = form.querySelector('input[name="order"]');
    const status = form.querySelector('[data-order-status]');
    const initial = order.value;
    let dragged = null;
    let beforeDrag = [];
    let timer;

    function sync(item, focus) {
        const items = Array.from(list.children);
        const previous = order.value;
        order.value = items.map(row => row.dataset.sortId).join(',');
        items.forEach((row, i) => {
            for (const button of row.querySelectorAll('[data-move]')) {
                button.disabled = button.dataset.move === 'up' ? i === 0 : i === items.length - 1;
                button.setAttribute('aria-disabled', String(button.disabled));
            }
        });
        if (!item || order.value === previous) return;
        if (focus) {
            const alternative = item.querySelector('[data-move]:not([disabled])');
            (focus.disabled ? alternative || item : focus).focus();
        }
        // Announce the final position, not every intermediate key repeat.
        clearTimeout(timer);
        timer = setTimeout(() => {
            const name = item.querySelector('strong').textContent;
            const state = order.value === initial ? 'Původní pořadí.' : 'Změnu potvrďte tlačítkem Uložit pořadí.';
            status.textContent = name + ': pozice ' + (items.indexOf(item) + 1) + ' z ' + items.length + '. ' + state;
        }, 180);
    }

    function move(item, up, focus) {
        const sibling = up ? item.previousElementSibling : item.nextElementSibling;
        if (!sibling || dragged) return;
        list.insertBefore(item, up ? sibling : sibling.nextElementSibling);
        sync(item, focus);
    }

    list.addEventListener('click', event => {
        const button = event.target.closest('[data-move]');
        if (!button || button.disabled) return;
        event.preventDefault();
        move(button.closest('[data-sort-id]'), button.dataset.move === 'up', button);
    });
    list.addEventListener('keydown', event => {
        if (!event.ctrlKey || event.altKey || event.metaKey || event.shiftKey || !['ArrowUp', 'ArrowDown'].includes(event.key)) return;
        const item = event.target.closest('[data-sort-id]');
        if (!item) return;
        event.preventDefault();
        move(item, event.key === 'ArrowUp', event.target);
    });

    for (const row of list.children) row.draggable = true;
    list.addEventListener('dragstart', event => {
        if (!event.dataTransfer || event.target.closest('a,button,input,label,textarea,select')) return;
        dragged = event.target.closest('[data-sort-id]');
        if (!dragged) return;
        beforeDrag = Array.from(list.children);
        dragged.classList.add('admin-sort-item--dragging');
        event.dataTransfer.effectAllowed = 'move';
        event.dataTransfer.setData('text/plain', dragged.dataset.sortId);
    });
    list.addEventListener('dragover', event => {
        if (!dragged) return;
        event.preventDefault();
        const item = event.target.closest('[data-sort-id]');
        if (!item || item === dragged) return;
        const rect = item.getBoundingClientRect();
        list.insertBefore(dragged, event.clientY < rect.top + rect.height / 2 ? item : item.nextElementSibling);
    });
    list.addEventListener('drop', event => {
        if (!dragged) return;
        event.preventDefault();
        dragged.classList.remove('admin-sort-item--dragging');
        sync(dragged, dragged);
        dragged = null;
        beforeDrag = [];
    });
    list.addEventListener('dragend', () => {
        if (!dragged) return;
        dragged.classList.remove('admin-sort-item--dragging');
        beforeDrag.forEach(row => list.appendChild(row));
        dragged = null;
        beforeDrag = [];
        sync();
    });
    sync();
});
