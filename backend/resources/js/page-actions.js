/*
 * Les petits gestes des pages (lot F4, 24/12/2026).
 * Avant, ils étaient écrits dans les boutons. La règle de sécurité CSP l'interdit :
 * un pirate pourrait écrire son code au même endroit. On met une marque « data-… »
 * sur le bouton, et ce fichier sait quoi faire.
 */

/** Arrête tout : rien n'est envoyé, aucun autre script ne réagit. */
const stop = (event) => {
    event.preventDefault();
    event.stopImmediatePropagation();
};

/** Vide la fenêtre du motif, puis y met l'adresse, le sujet et les valeurs du bouton touché. */
const prepareReason = (button) => {
    const sheet = document.getElementById(button.dataset.sheetOpen);
    const form = sheet?.querySelector('form');
    if (!form) return;
    form.reset();
    form.action = button.dataset.reasonUrl;
    form.querySelector('[data-reason-subject]').textContent = button.dataset.reasonSubject ?? '';
    Object.entries(JSON.parse(button.dataset.reasonValues ?? '{}')).forEach(([name, value]) => {
        if (form.elements[name]) form.elements[name].value = value;
    });
    // data-reason-max : on ne peut pas rendre plus que ce qui a été remis.
    const quantity = form.querySelector('[data-reason-quantity]');
    if (quantity && button.dataset.reasonMax) quantity.max = button.dataset.reasonMax;
    sheet.dispatchEvent(new Event('sheet:filled'));
};

// La question dans la langue de la personne.
const t = (value) => window.pcTranslate?.(value) ?? value;

// data-confirm sur un formulaire : on demande avant d'envoyer.
document.addEventListener('submit', (event) => {
    const question = event.target.dataset.confirm;
    if (question && !window.confirm(t(question))) stop(event);
}, true);

document.addEventListener('click', (event) => {
    const button = event.target.closest?.('button, a');
    if (!button) return;

    // data-confirm sur un bouton : on demande avant de continuer.
    if (button.dataset.confirm && !window.confirm(t(button.dataset.confirm))) {
        stop(event);
        return;
    }
    // data-prompt : on demande un motif et on le range dans la case « data-prompt-field ».
    if (button.dataset.prompt) {
        const answer = window.prompt(t(button.dataset.prompt));
        if (!answer) {
            stop(event);
            return;
        }
        button.form.elements[button.dataset.promptField].value = answer;
    }
    // data-reason-url : prépare la fenêtre du motif (voir reason-sheet.blade.php) avant qu'elle s'ouvre.
    if (button.dataset.reasonUrl) prepareReason(button);
    // data-dialog-open : ouvre la fenêtre qui porte ce nom.
    if (button.dataset.dialogOpen) document.getElementById(button.dataset.dialogOpen)?.showModal();
    // data-pick-date : ouvre le calendrier de la case qui porte ce nom.
    if (button.dataset.pickDate) {
        const field = button.form.elements[button.dataset.pickDate];
        try {
            field.showPicker();
        } catch {
            field.focus();
        }
    }
}, true);

// data-auto-submit : choisir dans la liste envoie le formulaire. « filled » : seulement si la case est remplie.
document.addEventListener('change', (event) => {
    const mode = event.target.dataset?.autoSubmit;
    if (mode === undefined || (mode === 'filled' && !event.target.value)) return;
    event.target.form.submit();
});

/* Les onglets qui débordent : on montre tout de suite celui qui est choisi. */
document.addEventListener('DOMContentLoaded', () => {
    const chosen = document.querySelector('.project-config-tabs a.active');
    if (chosen) chosen.parentElement.scrollLeft = chosen.offsetLeft - chosen.parentElement.offsetLeft - 12;
});
