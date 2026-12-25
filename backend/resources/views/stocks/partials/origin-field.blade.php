{{--
    « Origine (ONG/Bailleur) » : d'où viennent les boîtes qui entrent.
    La liste suit le site choisi. S'il n'y a qu'une origine, elle est déjà mise.
    Si le projet n'a pas de bailleur, une phrase dit quoi faire.
    Variables : $origins (les choix de chaque site), $prefix (pour un id unique).
--}}
<label for="{{ $prefix }}-origin">Origine (ONG/Bailleur) *</label>
<select id="{{ $prefix }}-origin" name="origin_id" data-origin-field data-origins="{{ json_encode((object) $origins) }}" data-chosen="{{ old('origin_id') }}" required aria-describedby="{{ $prefix }}-origin-help">
    <option value="">Choisissez d’abord le site</option>
</select>
<small class="hint" id="{{ $prefix }}-origin-help" data-origin-problem role="status"></small>
@once
    @push('scripts')
        <script nonce="{{ Vite::cspNonce() }}">
            document.querySelectorAll('[data-origin-field]').forEach((select) => {
                const site = select.closest('form').querySelector('[name="site_id"]');
                const origins = JSON.parse(select.dataset.origins);
                const problem = select.parentElement.querySelector('[data-origin-problem]');
                // Les mots écrits après l'ouverture de la page : on les traduit ici.
                const word = (text) => window.PC_I18N?.texts?.[text] ?? text;
                // Écrit la liste du site choisi.
                const refresh = () => {
                    const choice = origins[site.value];
                    const list = choice?.origins ?? [];
                    select.replaceChildren(
                        new Option(word(choice ? (list.length ? 'Sélectionner une origine' : 'Aucune origine') : 'Choisissez d’abord le site'), ''),
                        ...list.map((origin) => new Option(origin.label, origin.id)),
                    );
                    // Après un refus du serveur, on remet le choix déjà fait.
                    const wanted = [select.dataset.chosen, choice?.default].find((id) => list.some((origin) => origin.id === id));
                    select.value = wanted ?? '';
                    problem.textContent = word(choice?.problem ?? '');
                };
                site.addEventListener('change', () => { select.dataset.chosen = ''; refresh(); });
                refresh();
            });
        </script>
    @endpush
@endonce
