window.pcTranslate = value => {
    const translations = window.PC_I18N?.texts;
    return window.PC_I18N?.locale === 'en' && translations?.[value]
        ? translations[value]
        : value;
};

// Mettre la page en clair ou en sombre (le calcul est dans components/appearance).
function applyTheme(theme) {
    const isDark = window.pcApplyTheme(theme) === 'dark';

    const toggle = document.querySelector('[data-theme-toggle]');
    if (toggle) {
        const icon = toggle.querySelector('[data-theme-icon]');
        const label = isDark
            ? (window.PC_I18N?.locale === 'en' ? 'Enable light mode' : 'Activer le mode clair')
            : (window.PC_I18N?.locale === 'en' ? 'Enable dark mode' : 'Activer le mode sombre');
        if (icon) icon.textContent = isDark ? 'light_mode' : 'dark_mode';
        toggle.setAttribute('aria-label', label);
        toggle.title = label;
    }
}

function translateText(root) {
    const translations = window.PC_I18N?.texts;
    if (window.PC_I18N?.locale !== 'en' || !translations) return;

    const walker = document.createTreeWalker(root, NodeFilter.SHOW_TEXT, {
        acceptNode(node) {
            if (!node.nodeValue.trim()) return NodeFilter.FILTER_REJECT;
            if (node.parentElement?.closest('script,style,noscript,textarea,pre,code,.material-symbols-outlined,[data-no-i18n]')) {
                return NodeFilter.FILTER_REJECT;
            }
            return NodeFilter.FILTER_ACCEPT;
        },
    });

    const nodes = [];
    while (walker.nextNode()) nodes.push(walker.currentNode);
    for (const node of nodes) {
        const original = node.nodeValue;
        const translated = window.pcTranslate(original.trim());
        if (translated !== original.trim()) node.nodeValue = original.replace(original.trim(), translated);
    }

    root.querySelectorAll?.('[placeholder],[aria-label],[title]').forEach(element => {
        for (const attribute of ['placeholder', 'aria-label', 'title']) {
            const original = element.getAttribute(attribute);
            if (original) element.setAttribute(attribute, window.pcTranslate(original));
        }
    });
}

document.addEventListener('DOMContentLoaded', () => {
    // On montre l'apparence choisie par la personne.
    applyTheme(window.PC_THEME || 'light');
    // « Comme l'appareil » : si l'ordinateur passe en sombre le soir, la page suit.
    window.matchMedia('(prefers-color-scheme: dark)').addEventListener('change', () => applyTheme(window.PC_THEME));

    // Le bouton lune / soleil de la barre du haut.
    document.querySelector('[data-theme-toggle]')?.addEventListener('click', event => {
        const button = event.currentTarget;
        window.PC_THEME = document.documentElement.dataset.theme === 'dark' ? 'light' : 'dark';
        applyTheme(window.PC_THEME);
        // Sur la page Paramètres, la bonne case se coche aussi.
        const choice = document.querySelector(`.settings-choice input[value="${window.PC_THEME}"]`);
        if (choice) choice.checked = true;
        // On enregistre le choix sur le serveur : il suivra la personne sur tous ses appareils.
        fetch(button.dataset.url, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': button.dataset.token },
            body: JSON.stringify({ theme: window.PC_THEME }),
        }).catch(() => {});
    });

    translateText(document.body);
    document.title = window.pcTranslate(document.title);
    new MutationObserver(records => {
        for (const record of records) {
            record.addedNodes.forEach(node => {
                if (node.nodeType === Node.ELEMENT_NODE) translateText(node);
                else if (node.nodeType === Node.TEXT_NODE && window.PC_I18N?.locale === 'en') {
                    const original = node.nodeValue.trim();
                    const translation = window.pcTranslate(original);
                    if (translation !== original) node.nodeValue = node.nodeValue.replace(original, translation);
                }
            });
        }
    }).observe(document.body, { childList: true, subtree: true });
});
