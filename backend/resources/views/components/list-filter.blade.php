{{-- Cherche et trie les lignes d'une liste, sans recharger la page. --}}
{{-- La zone porte « data-list », chaque ligne « data-list-row », avec « data-search » (les mots) et « data-groups » (ses groupes, séparés par « | »). --}}
{{-- Une partie « data-list-section » disparaît quand aucune de ses lignes n'est montrée. --}}
{{-- Les boutons de tri portent « app-button--filter » : sans ce nom, ils deviendraient marron comme un bouton principal. --}}
@push('styles')<style>body.pc-app .app-button--filter{min-height:38px;padding:6px 14px;display:inline-flex;align-items:center;gap:7px;border:1px solid var(--pc-color-control-border)!important;border-radius:999px!important;transition:none;background:var(--pc-color-surface);color:var(--pc-color-text);font:inherit;font-size:14px;font-weight:500;cursor:pointer}body.pc-app .app-button--filter:hover{background:var(--pc-color-surface-subtle)}body.pc-app .app-button--filter[aria-pressed=true]{border-color:var(--pc-color-primary-strong)!important;background:var(--pc-color-primary-strong);color:#fff}</style>@endpush
@push('scripts')<script nonce="{{ Vite::cspNonce() }}">
document.querySelectorAll('[data-list]').forEach(zone => {
    // Pas encore de liste publiée : rien à trier.
    if (!zone.querySelector('[data-list-count]')) return;
    const search = zone.querySelector('[data-list-search]');
    const buttons = [...zone.querySelectorAll('[data-list-group]')];
    const rows = [...zone.querySelectorAll('[data-list-row]')];
    // « Fièvre » et « fievre » sont le même mot.
    const plain = text => text.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '');
    let group = '';
    // Montre les bonnes lignes, cache les autres, et compte.
    const show = () => {
        const words = plain(search?.value.trim() ?? '');
        let shown = 0;
        rows.forEach(row => {
            row.hidden = !plain(row.dataset.search).includes(words) || (group !== '' && !row.dataset.groups.split('|').includes(group));
            if (!row.hidden) shown++;
        });
        zone.querySelectorAll('[data-list-section]').forEach(section => {
            section.hidden = !section.querySelector('[data-list-row]:not([hidden])');
        });
        zone.querySelector('[data-list-count]').textContent = shown;
        zone.querySelector('[data-list-empty]').hidden = shown > 0;
    };
    search?.addEventListener('input', show);
    buttons.forEach(button => button.addEventListener('click', () => {
        group = button.dataset.listGroup;
        buttons.forEach(other => other.setAttribute('aria-pressed', other === button));
        show();
    }));
    // En revenant en arrière, le navigateur garde parfois le mot cherché.
    show();
});
</script>@endpush
