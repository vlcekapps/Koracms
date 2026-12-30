// Bez měření zůstane každá posuvná oblast dosažitelná z klávesnice.
(() => {
    if (!window.ResizeObserver) return;

    for (const box of document.querySelectorAll('main :is(.table-responsive, .table-shell)[tabindex="0"][aria-labelledby]')) {
        const table = box.querySelector(':scope > table');
        if (!table) continue;

        const update = () => {
            if (!box.clientWidth) return;
            if (box.scrollWidth > box.clientWidth) {
                box.tabIndex = 0;
            } else {
                box.removeAttribute('tabindex');
            }
        };
        const observer = new ResizeObserver(update);
        observer.observe(box);
        observer.observe(table);
        update();
    }
})();
