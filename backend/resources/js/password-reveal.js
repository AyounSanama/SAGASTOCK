/*
 * L'œil des mots de passe (décision du porteur, 22/12/2026).
 * Chaque champ mot de passe reçoit un bouton « œil » : on voit ce qu'on écrit,
 * puis on le cache de nouveau. Par défaut, le mot de passe reste caché.
 * Les champs qui ont déjà leur propre œil ne sont pas touchés.
 */

/** Ajoute l'œil à un champ, s'il n'en a pas déjà un. */
function addEye(input) {
    if (input.dataset.revealReady) return;
    input.dataset.revealReady = '1';
    const holder = input.parentElement;
    if (holder?.querySelector('[data-password-toggle], .auth-password-toggle, [data-password-reveal]')) return;

    // Le champ a déjà un cadre (avec un cadenas) : l'œil se pose dedans.
    // Sinon : une petite boîte autour du champ, pour poser l'œil à droite.
    let box = holder;
    if (!holder || getComputedStyle(holder).position === 'static') {
        box = document.createElement('span');
        box.className = 'pc-password-reveal';
        input.before(box);
        box.append(input);
    } else {
        input.classList.add('pc-password-reveal__input');
    }

    const button = document.createElement('button');
    button.type = 'button';
    button.className = 'pc-password-reveal__eye';
    button.dataset.passwordReveal = '';
    button.setAttribute('aria-label', 'Afficher le mot de passe');
    button.innerHTML = '<span class="material-symbols-outlined" aria-hidden="true">visibility</span>';
    box.append(button);
}

/** Cherche tous les champs mot de passe de la page. */
function addEyes(root = document) {
    root.querySelectorAll('input[type="password"]').forEach(addEye);
}

// Un clic sur l'œil : montre ou cache le mot de passe.
document.addEventListener('click', (event) => {
    const button = event.target.closest('[data-password-reveal]');
    if (!button) return;
    const input = button.parentElement.querySelector('input');
    const visible = input.type === 'text';
    input.type = visible ? 'password' : 'text';
    button.querySelector('span').textContent = visible ? 'visibility' : 'visibility_off';
    button.setAttribute('aria-label', visible ? 'Afficher le mot de passe' : 'Cacher le mot de passe');
    input.focus();
});

// Avant d'envoyer un formulaire, on recache tout (le navigateur ne retient pas le texte en clair).
document.addEventListener('submit', (event) => {
    event.target.querySelectorAll('[data-password-reveal]').forEach((button) => {
        const input = button.parentElement.querySelector('input');
        if (input.type === 'text') input.type = 'password';
    });
}, true);

addEyes();
document.addEventListener('DOMContentLoaded', () => addEyes());
document.addEventListener('livewire:navigated', () => addEyes());
// Les fenêtres ajoutées plus tard (formulaires ouverts au clic) reçoivent aussi leur œil.
new MutationObserver(() => addEyes()).observe(document.documentElement, { childList: true, subtree: true });
