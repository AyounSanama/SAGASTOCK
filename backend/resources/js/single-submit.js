/*
 * Un seul envoi par formulaire (lot F2, 23/12/2026).
 * Deux clics rapides sur « Créer » envoyaient deux fois le même compte.
 * On marque un formulaire avec « data-single-submit » : le deuxième clic ne fait rien.
 */

/** Les boutons d'envoi du formulaire, même ceux rangés en bas de la fenêtre. */
const submitButtons = form => [...form.elements].filter(field => field.type === 'submit');

document.addEventListener('submit', (event) => {
    const form = event.target;
    // Un autre script a déjà arrêté l'envoi (il manque quelque chose) : on ne bloque rien.
    if (event.defaultPrevented || !form.matches('[data-single-submit]')) return;
    if (form.dataset.sending) {
        event.preventDefault();
        return;
    }
    form.dataset.sending = '1';
    submitButtons(form).forEach(button => button.setAttribute('aria-busy', 'true'));
});

// Retour en arrière dans le navigateur : le formulaire marche de nouveau.
window.addEventListener('pageshow', () => document.querySelectorAll('form[data-sending]').forEach((form) => {
    delete form.dataset.sending;
    submitButtons(form).forEach(button => button.removeAttribute('aria-busy'));
}));
