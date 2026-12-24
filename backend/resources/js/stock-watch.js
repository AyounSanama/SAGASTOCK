/*
 * Le stock a bougé ? La page ouverte se met à jour toute seule.
 *
 * Toutes les 30 secondes, on demande au serveur : combien de messages à lire,
 * et quel est le numéro du stock. Si le numéro a changé, on recharge la page.
 * Si la personne est en train d'écrire, on ne recharge pas : on lui propose un bouton.
 */
document.addEventListener('DOMContentLoaded', () => {
    const center = document.querySelector('[data-news-url]');
    if (!center) return;
    const EVERY = 30_000;
    // Personne ne touche la page depuis 15 minutes : on arrête de demander.
    // Sinon, la session resterait ouverte pour toujours.
    const ASLEEP = 15 * 60_000;
    const version = center.dataset.stockVersion;
    const t = value => window.pcTranslate?.(value) ?? value;
    let lastGesture = Date.now();
    let writing = false;
    let asking = false;

    // Vrai si un rechargement ferait perdre quelque chose à la personne.
    const busy = () => writing
        || document.querySelector('dialog[open], details[open].notification-center, details[open].profile-menu, .app-action-menu[open]')
        || document.activeElement?.matches('input, select, textarea')
        || String(window.getSelection?.() ?? '') !== '';

    // Un petit bandeau : la personne recharge quand elle veut.
    const propose = () => {
        if (document.querySelector('[data-stock-changed]')) return;
        const bar = document.createElement('div');
        bar.className = 'stock-changed';
        bar.dataset.stockChanged = '';
        bar.setAttribute('role', 'status');
        const text = document.createElement('span');
        text.textContent = t('Le stock a changé.');
        const button = document.createElement('button');
        button.type = 'button';
        button.textContent = t('Actualiser la page');
        button.addEventListener('click', () => location.reload());
        bar.append(text, button);
        document.body.append(bar);
    };

    const ask = async () => {
        if (asking || document.hidden || Date.now() - lastGesture > ASLEEP) return;
        asking = true;
        try {
            const response = await fetch(center.dataset.newsUrl, {
                credentials: 'same-origin',
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            });
            if (!response.ok) return;
            const news = await response.json();
            center.dispatchEvent(new CustomEvent('notifications:count', { detail: news.unread_count }));
            if (version === undefined || news.stock_version === version) return;
            if (busy()) propose(); else location.reload();
        } catch { /* Pas de réseau : on redemandera plus tard. */ }
        finally { asking = false; }
    };

    ['pointerdown', 'keydown', 'wheel', 'touchstart'].forEach(name => document.addEventListener(name, () => {
        const wasAsleep = Date.now() - lastGesture > ASLEEP;
        lastGesture = Date.now();
        if (wasAsleep) ask();
    }, { passive: true, capture: true }));
    document.addEventListener('input', () => { writing = true; }, true);
    document.addEventListener('visibilitychange', () => { if (!document.hidden) { lastGesture = Date.now(); ask(); } });
    setInterval(ask, EVERY);
});
