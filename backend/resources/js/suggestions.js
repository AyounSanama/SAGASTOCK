// Les propositions pendant la saisie, dès la première lettre.
// 1) Une barre de recherche avec data-suggest="products" interroge le serveur.
// 2) Une longue liste à choisir (pays, fuseau horaire, produit…) reçoit une case pour écrire.

const LONG_LIST = 8;
let numbers = 0;

// « Médicament » et « medicament » doivent se trouver l'un l'autre.
const plain = text => text.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().trim();

// On range : d'abord les noms qui commencent par ces lettres, puis ceux dont un mot commence ainsi, puis les autres.
const rank = (name, term) => plain(name).startsWith(term) ? 0 : (plain(name).includes(` ${term}`) ? 1 : 2);
const matching = (items, term, text = item => item) => items.filter(item => plain(text(item)).includes(term))
    .sort((one, two) => rank(text(one), term) - rank(text(two), term));

// Fabrique la petite liste sous une case et s'occupe du clavier et de la souris.
function suggestionBox(input, onChoose) {
    const list = document.createElement('ul');
    list.className = 'pc-suggestions';
    list.id = `pc-suggestions-${++numbers}`;
    list.setAttribute('role', 'listbox');
    list.hidden = true;
    input.after(list);
    input.setAttribute('role', 'combobox');
    input.setAttribute('aria-autocomplete', 'list');
    input.setAttribute('aria-controls', list.id);
    input.setAttribute('aria-expanded', 'false');
    input.autocomplete = 'off';
    let choices = [];
    let active = -1;

    const close = () => {
        list.hidden = true;
        active = -1;
        input.setAttribute('aria-expanded', 'false');
        input.removeAttribute('aria-activedescendant');
    };
    const highlight = index => {
        active = index;
        [...list.children].forEach((item, position) => item.setAttribute('aria-selected', String(position === index)));
        const item = list.children[index];
        if (item) {
            input.setAttribute('aria-activedescendant', item.id);
            item.scrollIntoView({ block: 'nearest' });
        }
    };
    const choose = index => {
        const choice = choices[index];
        close();
        if (choice) onChoose(choice);
    };
    const show = (values, emptyText) => {
        choices = values;
        list.replaceChildren(...values.map((choice, index) => {
            const item = document.createElement('li');
            item.id = `${list.id}-${index}`;
            item.setAttribute('role', 'option');
            // textContent : un nom ne peut jamais devenir du code dans la page.
            item.textContent = choice.label;
            if (choice.detail) {
                const detail = document.createElement('small');
                detail.textContent = choice.detail;
                item.append(detail);
            }
            // « mousedown » arrive avant que la case ne perde le curseur.
            item.addEventListener('mousedown', event => { event.preventDefault(); choose(index); });
            return item;
        }));
        if (!values.length) {
            const item = document.createElement('li');
            item.className = 'is-empty';
            item.textContent = emptyText;
            list.append(item);
        }
        active = -1;
        list.hidden = false;
        input.setAttribute('aria-expanded', 'true');
    };

    input.addEventListener('keydown', event => {
        if (list.hidden) return;
        if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
            event.preventDefault();
            if (choices.length) highlight((active + (event.key === 'ArrowDown' ? 1 : -1) + choices.length) % choices.length);
        } else if (event.key === 'Enter' && active >= 0) {
            event.preventDefault();
            choose(active);
        } else if (event.key === 'Escape') {
            // On ferme la petite liste, pas toute la fenêtre.
            event.preventDefault();
            event.stopPropagation();
            close();
        }
    });
    input.addEventListener('blur', close);
    return { show, close };
}

// Une barre de recherche reliée au serveur.
function searchBar(input) {
    input.parentElement.classList.add('pc-suggest-host');
    const box = suggestionBox(input, choice => {
        input.value = choice.label;
        input.form?.requestSubmit();
    });
    let timer;
    let request;
    input.addEventListener('input', () => {
        clearTimeout(timer);
        request?.abort();
        const term = input.value.trim();
        if (!term) { box.close(); return; }
        // On attend une petite pause dans la saisie avant de demander.
        timer = setTimeout(async () => {
            request = new AbortController();
            try {
                const response = await fetch(`/suggestions/${input.dataset.suggest}?q=${encodeURIComponent(term)}`, {
                    headers: { Accept: 'application/json' },
                    signal: request.signal,
                });
                if (response.ok && document.activeElement === input) box.show((await response.json()).data, 'Aucun résultat');
            } catch {
                // Sans réseau, la recherche normale reste possible.
                box.close();
            }
        }, 250);
    });
}

// Les propositions prises dans la page elle-même (liste déjà affichée).
function localBar(input) {
    input.parentElement.classList.add('pc-suggest-host');
    const box = suggestionBox(input, choice => {
        input.value = choice.label;
        input.dispatchEvent(new Event('input', { bubbles: true }));
        box.close();
    });
    input.addEventListener('input', () => {
        const term = plain(input.value);
        if (!term) { box.close(); return; }
        const names = [...new Set([...document.querySelectorAll(input.dataset.suggestLocal)].map(item => (item.dataset.name ?? item.textContent).trim()))];
        const found = matching(names, term).slice(0, LONG_LIST);
        // Le nom est déjà écrit en entier : rien à proposer.
        if (found.length === 1 && plain(found[0]) === term) { box.close(); return; }
        box.show(found.map(label => ({ label })), 'Aucun résultat');
    });
}

// Une longue liste à choisir : on peut écrire dedans. La vraie liste reste cachée derrière.
function longSelect(select) {
    if (select.multiple || select.size > 1 || select.dataset.combo || select.options.length <= LONG_LIST) return;
    select.dataset.combo = '1';
    const host = document.createElement('span');
    host.className = 'pc-combo';
    const input = document.createElement('input');
    input.type = 'text';
    // Le nom de la case, pour les lecteurs d'écran.
    const label = select.getAttribute('aria-label') || select.labels?.[0]?.firstChild?.textContent?.trim() || 'Choisir';
    input.setAttribute('aria-label', label);
    select.before(host);
    host.append(input, select);
    select.classList.add('pc-combo-select');
    select.tabIndex = -1;
    select.setAttribute('aria-hidden', 'true');

    const current = () => select.selectedOptions[0];
    // Une première ligne vide (« Choisir… ») devient le texte gris de la case.
    const sync = () => {
        const option = current();
        input.value = option && option.value !== '' ? option.textContent.trim() : '';
        input.placeholder = [...select.options].find(item => item.value === '')?.textContent.trim() || 'Écrire pour chercher';
        input.disabled = select.disabled;
    };
    const box = suggestionBox(input, choice => {
        select.value = choice.value;
        sync();
        select.dispatchEvent(new Event('input', { bubbles: true }));
        select.dispatchEvent(new Event('change', { bubbles: true }));
    });
    const open = term => {
        const usable = [...select.options].filter(option => !option.disabled && !option.hidden);
        const wanted = plain(term);
        // La ligne vide (« Choisir… ») n'est pas un résultat.
        const found = wanted ? matching(usable.filter(option => option.value !== ''), wanted, option => option.textContent) : usable;
        box.show(found.map(option => ({ value: option.value, label: option.textContent.trim() })), 'Aucun résultat');
    };
    input.addEventListener('focus', () => { sync(); input.select(); open(''); });
    input.addEventListener('click', () => open(''));
    input.addEventListener('input', event => { event.stopPropagation(); open(input.value); });
    // Le texte écrit sans choisir ne compte pas : on remet le vrai choix.
    input.addEventListener('blur', sync);
    input.addEventListener('change', event => event.stopPropagation());
    select.addEventListener('change', sync);
    // Un message « champ obligatoire » doit mener à la case visible.
    select.addEventListener('invalid', () => setTimeout(() => input.focus()));
    select.form?.addEventListener('reset', () => setTimeout(sync));
    // Un bouton « Réinitialiser » change la liste sans prévenir : on vérifie après chaque clic.
    document.addEventListener('click', () => setTimeout(() => { if (document.activeElement !== input) sync(); }));
    // Un autre script peut changer les choix de la liste ou la bloquer.
    new MutationObserver(sync).observe(select, { childList: true, attributes: true, attributeFilter: ['disabled'] });
    sync();
}

function prepare(root) {
    root.querySelectorAll('input[data-suggest]').forEach(input => {
        if (!input.dataset.ready) { input.dataset.ready = '1'; searchBar(input); }
    });
    root.querySelectorAll('input[data-suggest-local]').forEach(input => {
        if (!input.dataset.ready) { input.dataset.ready = '1'; localBar(input); }
    });
    root.querySelectorAll('select').forEach(longSelect);
}

document.addEventListener('DOMContentLoaded', () => {
    prepare(document);
    // Une ligne ajoutée plus tard dans un formulaire reçoit la même aide.
    new MutationObserver(changes => changes.forEach(change => change.addedNodes.forEach(node => {
        if (node.nodeType !== Node.ELEMENT_NODE || node.closest('.pc-combo, .pc-suggestions')) return;
        if (node.matches('select')) longSelect(node); else prepare(node);
    }))).observe(document.body, { childList: true, subtree: true });
});
