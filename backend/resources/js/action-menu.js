// Le menu à trois points. Le navigateur l'ouvre et le ferme lui-même ; ici on le place à côté de son bouton.
const place = menu => {
    const button = document.querySelector(`[popovertarget="${menu.id}"]`);
    if (!button) return;
    const box = button.getBoundingClientRect();
    const margin = 8;
    // Le bord droit du menu suit le bord droit du bouton, sans sortir de l'écran.
    const left = Math.min(Math.max(margin, box.right - menu.offsetWidth), document.documentElement.clientWidth - menu.offsetWidth - margin);
    // En dessous s'il y a la place, sinon au-dessus.
    const below = box.bottom + 4;
    const top = below + menu.offsetHeight + margin > window.innerHeight ? Math.max(margin, box.top - menu.offsetHeight - 4) : below;
    menu.style.left = `${left}px`;
    menu.style.top = `${top}px`;
};
const items = menu => [...menu.querySelectorAll('a[href], button:not(:disabled)')];

document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('[data-action-menu]').forEach(menu => {
        menu.addEventListener('toggle', event => {
            if (event.newState !== 'open') return;
            place(menu);
            items(menu)[0]?.focus({ preventScroll: true });
        });
        // Les flèches du clavier passent d'une action à l'autre.
        menu.addEventListener('keydown', event => {
            if (!['ArrowDown', 'ArrowUp'].includes(event.key)) return;
            event.preventDefault();
            const list = items(menu);
            const step = event.key === 'ArrowDown' ? 1 : -1;
            list[(list.indexOf(document.activeElement) + step + list.length) % list.length]?.focus();
        });
        // Une action choisie ferme le menu.
        menu.addEventListener('click', event => {
            if (event.target.closest('a, button')) menu.hidePopover();
        });
    });
    // Si la page bouge, le menu se ferme au lieu de rester au mauvais endroit.
    const closeAll = event => document.querySelectorAll('[data-action-menu]:popover-open').forEach(menu => {
        if (!(event.target instanceof Node && menu.contains(event.target))) menu.hidePopover();
    });
    window.addEventListener('scroll', closeAll, { capture: true, passive: true });
    window.addEventListener('resize', closeAll);
});
