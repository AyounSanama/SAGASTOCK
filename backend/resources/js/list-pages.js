/*
 * Coupe les longues listes en pages de 20 lignes.
 * Les listes déjà coupées par le serveur (25 lignes au plus) ne changent pas.
 * Une recherche continue de chercher dans toute la liste.
 */
const SIZE = 20;
const FROM = 25;

/** Un bouton rond avec une flèche. */
function arrow(icon, label, onClick) {
    const button = document.createElement('button');
    button.type = 'button';
    button.className = 'app-pagination__button secondary';
    button.setAttribute('aria-label', label);
    const image = document.createElement('span');
    image.className = 'material-symbols-outlined';
    image.setAttribute('aria-hidden', 'true');
    image.textContent = icon;
    button.append(image);
    button.addEventListener('click', onClick);
    return button;
}

/** Coupe cette liste. « after » : l'élément sous lequel on pose les boutons. */
function cut(rows, after) {
    if (rows.length <= FROM) return;
    let page = 1;
    const summary = document.createElement('span');
    summary.className = 'app-pagination__summary';
    summary.setAttribute('aria-live', 'polite');
    const go = step => { page += step; show(); };
    const previous = arrow('chevron_left', 'Page précédente', () => go(-1));
    const next = arrow('chevron_right', 'Page suivante', () => go(1));
    const bar = document.createElement('nav');
    bar.className = 'app-pagination';
    bar.setAttribute('aria-label', 'Pagination');
    bar.append(previous, summary, next);
    after.after(bar);

    const show = () => {
        // Les lignes cachées par une recherche ne comptent pas.
        const found = rows.filter(row => !row.hidden && row.style.display !== 'none');
        const last = Math.max(1, Math.ceil(found.length / SIZE));
        page = Math.min(Math.max(page, 1), last);
        const from = (page - 1) * SIZE;
        rows.forEach(row => row.classList.remove('is-other-page'));
        found.forEach((row, index) => row.classList.toggle('is-other-page', index < from || index >= from + SIZE));
        summary.textContent = `Page ${page} sur ${last}`;
        previous.disabled = page === 1;
        next.disabled = page === last;
        bar.hidden = last === 1;
        bar.style.display = last === 1 ? 'none' : '';
    };
    // Une recherche a changé les lignes : on revient à la première page.
    const watcher = new MutationObserver(() => { page = 1; show(); });
    rows.forEach(row => watcher.observe(row, { attributes: true, attributeFilter: ['hidden', 'style'] }));
    show();
}

document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('tbody').forEach(body => {
        // Un rapport se lit en entier. Une case obligatoire cachée bloquerait son formulaire.
        if (!body.closest('main') || body.closest('[data-all-rows]') || body.querySelector('input:not([type=hidden]), textarea')) return;
        const table = body.parentElement;
        const rows = [...body.children];
        // Des cases étirées sur plusieurs lignes seraient coupées en deux.
        if (body.querySelector('[rowspan]')) return;
        cut(rows, table.parentElement.matches('.table-wrap, .app-data-table__scroll, .dashboard-table-wrap, .pc-table-scroll, .project-table-wrap, .cd-scroll') ? table.parentElement : table);
    });
    // Les listes sans tableau : chaque ligne porte « data-list-row » ou « data-page-row ».
    new Set([...document.querySelectorAll('[data-list-row], [data-page-row]')].map(row => row.parentElement)).forEach(parent => {
        if (parent.matches('tbody')) return;
        const rows = [...parent.children].filter(row => row.matches('[data-list-row], [data-page-row]'));
        cut(rows, rows.at(-1));
    });
});
