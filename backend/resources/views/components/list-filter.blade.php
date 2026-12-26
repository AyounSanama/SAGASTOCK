{{-- Cherche et trie les lignes d'une liste, sans recharger la page. --}}
{{-- La zone porte « data-list », chaque ligne « data-list-row », avec « data-search » (les mots) et « data-groups » (ses groupes, séparés par « | »). --}}
@push('scripts')<script nonce="{{ Vite::cspNonce() }}">
document.querySelectorAll('[data-list]').forEach(zone => {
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
