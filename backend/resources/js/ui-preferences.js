// Les phrases à trous : « Page {} sur {} » marche pour « Page 2 sur 7 ».
let sentences;
function translateSentence(value) {
    sentences ??= Object.entries(window.PC_TEXTS)
        .filter(([french]) => french.includes('{}'))
        // La phrase la plus précise d'abord.
        .sort(([a], [b]) => b.length - a.length)
        .map(([french, english]) => ({
            shape: new RegExp(`^${french.split('{}').map(part => part.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')).join('(.*?)')}$`, 's'),
            // « le 12/05 », « 3 utilisateurs » : il faut un nombre, jamais un nom.
            numberOnly: /^(le|au|du) \{\}$/.test(french) ? /^\d/ : /^\{\} \p{L}+\{\}$/u.test(french) ? /^[\d\s.,]+$/ : null,
            english,
        }));
    for (const { shape, numberOnly, english } of sentences) {
        const found = value.match(shape);
        if (!found || (numberOnly && !numberOnly.test(found[1]))) continue;
        let hole = 0;
        return english.replace(/\{\}/g, () => window.pcTranslate(found[++hole]));
    }
    return translateParts(value);
}

const MONTHS = {
    janvier: 'January', février: 'February', mars: 'March', avril: 'April', mai: 'May', juin: 'June',
    juillet: 'July', août: 'August', septembre: 'September', octobre: 'October', novembre: 'November', décembre: 'December',
};

// Les textes faits de morceaux : « ＋ Ajouter », « Comptes · Création », « Pays couverts : 3 », « 25 décembre 2026 ».
function translateParts(value) {
    const t = window.pcTranslate;
    const sign = value.match(/^([+＋✎⌑↻←✓·]\s*|\d+\. )(.+)$/s);
    if (sign) return sign[1] + t(sign[2]);
    for (const separator of [' · ', ' • ', ' — ']) {
        if (value.includes(separator)) return value.split(separator).map(part => t(part)).join(separator);
    }
    const count = value.match(/^(.+?) : ([\d\s.,%]+)$/);
    if (count) return `${t(count[1])}: ${count[2]}`;
    const brackets = value.match(/^(.+) \((\d+)\)$/);
    if (brackets) return `${t(brackets[1])} (${brackets[2]})`;
    const required = value.match(/^(.+) \*$/);
    if (required) return `${t(required[1])} *`;
    return value.replace(/(?<!\p{L})(\p{L}+)(?= \d{4}(?!\d))/gu, word => MONTHS[word.toLowerCase()] ?? word)
        .replace(/(?<=\d) à (?=\d\d?[:h])/g, ' at ');
}

// Donne l'anglais d'un texte. Sans anglais connu, le français reste.
window.pcTranslate = value => {
    if (window.PC_I18N?.locale !== 'en' || !window.PC_TEXTS || !value) return value;
    const text = value.trim().replace(/\s+/g, ' ');
    // Un nombre ou un signe seul n'a pas de langue.
    if (!/\p{L}{2}| à /u.test(text)) return value;
    if (Object.hasOwn(window.PC_TEXTS, text)) return window.PC_TEXTS[text];
    const english = translateSentence(text);
    return english === text ? value : english;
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

// Les textes cachés dans les cases et les boutons.
function translateAttributes(element) {
    for (const attribute of ['placeholder', 'aria-label', 'title']) {
        const original = element.getAttribute(attribute);
        const translated = original && window.pcTranslate(original);
        if (original && translated !== original) element.setAttribute(attribute, translated);
    }
}

function translateText(root) {
    if (window.PC_I18N?.locale !== 'en' || !window.PC_TEXTS) return;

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

    if (root.nodeType === Node.ELEMENT_NODE) translateAttributes(root);
    root.querySelectorAll?.('[placeholder],[aria-label],[title]').forEach(translateAttributes);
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
    // La page est prête : on la montre.
    document.documentElement.classList.remove('pc-translating');
    new MutationObserver(records => {
        for (const record of records) {
            // Un bouton change de nom (« Afficher », « Masquer »).
            if (record.type === 'attributes') translateAttributes(record.target);
            record.addedNodes.forEach(node => {
                if (node.nodeType === Node.ELEMENT_NODE) translateText(node);
                else if (node.nodeType === Node.TEXT_NODE && window.PC_I18N?.locale === 'en') {
                    const original = node.nodeValue.trim();
                    const translation = window.pcTranslate(original);
                    if (translation !== original) node.nodeValue = node.nodeValue.replace(original, translation);
                }
            });
        }
    }).observe(document.body, { childList: true, subtree: true, attributes: true, attributeFilter: ['placeholder', 'aria-label', 'title'] });
});
