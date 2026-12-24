{{-- AM-162 (lot c1) — Champs de la FOSA pour l'Admin Projet : choix limités à la
     configuration validée par la Coordination. Mise en page définitive au lot c2. --}}
@php
    $current = $facility ?? null;
    // $useOld : reprendre la saisie refusée seulement dans la fenêtre d'où venait l'envoi.
    $useOld = $useOld ?? true;
    $previous = fn (string $field, $default) => $useOld ? old($field, $default) : $default;
    $selectedLevels = collect($previous('care_level_ids', $current?->careLevels->pluck('id')->all() ?? []));
    $selectedCategory = $previous('facility_category_id', $current?->facility_category_id);
    $selectedPopulations = collect($previous('target_population_ids', $current?->targetPopulations->pluck('id')->all() ?? []));
    $selectedPathologies = collect($previous('pathology_ids', $current?->pathologies->pluck('id')->all() ?? []));
    $defaults = $facilityOptions['supply_defaults'];
    $value = fn (string $field) => $previous($field, $current?->{$field} ?? ($defaults[$field] ?? null));
    $date = fn (string $field) => $previous($field, $current?->{$field}?->format('Y-m-d'));
@endphp
{{-- Le détail par niveau sert au petit script du bas : il montre seulement les choix possibles. --}}
{{-- data-required-choice : le script refuse de quitter l'étape si aucune case de ce bloc n'est cochée. --}}
<fieldset class="field full" data-facility-levels data-required-choice="Cochez au moins un niveau de soins." data-levels="{{ json_encode($facilityOptions['levels']) }}"><legend>Niveaux de soins *</legend>@forelse($facilityOptions['care_levels'] as $level)<label class="check"><input type="checkbox" name="care_level_ids[]" value="{{ $level->id }}" @checked($selectedLevels->contains($level->id))> {{ $level->name }}</label>@empty<p class="muted">Aucun niveau de soins configuré pour ce projet : la Coordination doit d’abord compléter la configuration médicale.</p>@endforelse</fieldset>
<label class="field">Catégorie de FOSA *<select name="facility_category_id" required><option value="">Sélectionner</option>@foreach($facilityOptions['facility_categories'] as $category)<option value="{{ $category->id }}" @selected($selectedCategory === $category->id)>{{ $category->name }}</option>@endforeach</select></label>
<fieldset class="field full" data-required-choice="Cochez au moins une population cible."><legend>Population cible *</legend>@forelse($facilityOptions['target_populations'] as $population)<label class="check"><input type="checkbox" name="target_population_ids[]" value="{{ $population['id'] }}" @checked($selectedPopulations->contains($population['id']))> {{ $population['name'] }}</label>@empty<p class="muted">Aucune population configurée pour ce projet : la Coordination doit d’abord compléter la configuration médicale.</p>@endforelse</fieldset>
<fieldset class="field full" data-required-choice="Cochez au moins une pathologie ou activité."><legend>Pathologies / activités *</legend>@forelse($facilityOptions['pathologies'] as $pathology)<label class="check"><input type="checkbox" name="pathology_ids[]" value="{{ $pathology['id'] }}" @checked($selectedPathologies->contains($pathology['id']))> {{ $pathology['name'] }}</label>@empty<p class="muted">Aucune pathologie configurée pour ce projet.</p>@endforelse</fieldset>
<fieldset class="field full"><legend>Paramètres d’approvisionnement (Pharmacie du projet → FOSA)</legend><p class="muted">Préremplis avec les valeurs du projet, modifiables pour cette FOSA (historisés).</p>
<div class="form-grid">
<label class="field">Périodicité de commande<select name="order_period_months"><option value="">Non renseigné</option>@foreach(range(1, 12) as $month)<option value="{{ $month }}" @selected((int) $value('order_period_months') === $month)>{{ $month }} mois</option>@endforeach</select></label>
<label class="field">Délai de livraison (DL)<select name="delivery_lead_time_months"><option value="">Non renseigné</option>@foreach(range(1, 12) as $month)<option value="{{ $month }}" @selected((int) $value('delivery_lead_time_months') === $month)>{{ $month }} mois</option>@endforeach</select></label>
<label class="field">Stock de sécurité<select name="safety_stock_months"><option value="">Non renseigné</option>@foreach(\App\Models\HealthFacility::SAFETY_STOCK_OPTIONS as $months)<option value="{{ $months }}" @selected((string) (float) $value('safety_stock_months') === (string) (float) $months && $value('safety_stock_months') !== null)>{{ str_replace('.', ',', (string) $months) }} mois</option>@endforeach</select></label>
<label class="field">Date d’inventaire<input type="date" name="inventory_date" value="{{ $date('inventory_date') }}"></label>
<label class="field">Date de soumission de commande<input type="date" name="order_submission_date" value="{{ $date('order_submission_date') }}"></label>
<label class="field">Date de réception de commande<input type="date" name="order_receipt_date" value="{{ $date('order_receipt_date') }}"></label>
</div></fieldset>
@once
<script nonce="{{ Vite::cspNonce() }}">
// Une FOSA ne voit que les populations de ses niveaux, puis les pathologies de ces populations.
document.addEventListener('DOMContentLoaded', () => document.querySelectorAll('[data-facility-levels]').forEach(box => {
    const form = box.closest('form');
    const levels = JSON.parse(box.dataset.levels);
    const checked = name => [...form.querySelectorAll(`[name="${name}[]"]:checked:not(:disabled)`)].map(input => input.value);
    const only = (name, allowed) => form.querySelectorAll(`[name="${name}[]"]`).forEach(input => {
        const possible = allowed.includes(input.value);
        input.disabled = !possible;
        input.closest('label').hidden = !possible;
        input.closest('label').style.display = possible ? '' : 'none';
    });
    const refresh = () => {
        const chosen = levels.filter(level => checked('care_level_ids').includes(level.id));
        only('target_population_ids', chosen.flatMap(level => level.target_population_ids));
        const populations = checked('target_population_ids');
        only('pathology_ids', chosen.flatMap(level => level.pathologies)
            .filter(row => row.target_population_ids.some(id => populations.includes(id))).map(row => row.pathology_id));
    };
    form.addEventListener('change', refresh);
    refresh();
}));
</script>
@endonce
