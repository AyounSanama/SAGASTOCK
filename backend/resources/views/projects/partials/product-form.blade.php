{{-- La fiche d'un produit : la même pour ajouter et pour modifier. --}}
@php
    // Après une erreur : ce qui était écrit. Sinon : ce qui est enregistré.
    $value = fn (string $field, $default = null) => $retry ? old($field) : ($product?->{$field} ?? $default);
    $barcodes = $retry ? old('barcodes') : $product?->codes->where('code_type', 'barcode')->pluck('value')->join("\n");
    $rows = $retry ? array_values(old('links', [])) : ($product?->standardLinks->map->only(['care_level_id', 'target_population_id', 'pathology_id'])->all() ?? []);
    if ($rows === [] && ! $product && ! $retry) {
        $rows = [[]];
    }
    $lists = [
        'category_id' => ['Catégorie', 'category'], 'therapeutic_family_id' => ['Famille thérapeutique', 'therapeutic_family'],
        'base_unit_id' => ['Unité de base', 'unit'], 'dosage_form_id' => ['Forme pharmaceutique', 'dosage_form'],
        'administration_route_id' => ['Voie d’administration', 'administration_route'],
    ];
@endphp
<form method="post" class="pf-form" action="{{ $product ? route('projects.products.update', $product) : route('projects.products.store') }}">@csrf @if($product) @method('PUT') @endif
 <input type="hidden" name="_product_form" value="1">
 @if($retry)<div class="app-alert error" role="alert"><ul>@foreach(array_unique($errors->all()) as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
 <div class="pf-grid">
  <label>Code *<input name="code" value="{{ $value('code') }}" required maxlength="60"></label>
  <label>Désignation *<input name="name" value="{{ $value('name') }}" required maxlength="190"></label>
  <label>DCI (nom générique)<input name="generic_name" value="{{ $value('generic_name') }}" maxlength="190"></label>
  <label>Type *<select name="product_type" required>@foreach($types as $code => $label)<option value="{{ $code }}" @selected($value('product_type', 'medicine') === $code)>{{ $label }}</option>@endforeach</select></label>
  <label>Dosage<input name="strength" value="{{ $value('strength') }}" maxlength="100" placeholder="Ex. 500 mg"></label>
  <label>Conditionnement<input name="packaging" value="{{ $value('packaging') }}" maxlength="190" placeholder="Ex. Boîte de 100 comprimés"></label>
  {{-- Sans choix dans le référentiel, une liste vide ne sert à rien. --}}
  @foreach($lists as $field => [$label, $type])
  @continue(collect($choices[$type] ?? [])->isEmpty())
  <label>{{ $label }}<select name="{{ $field }}"><option value="">Non renseigné</option>@foreach($choices[$type] ?? [] as $choice)<option value="{{ $choice->id }}" @selected($value($field) === $choice->id)>{{ $choice->name }}</option>@endforeach</select></label>
  @endforeach
  <label>Codes-barres (un par ligne)<textarea name="barcodes" rows="2" maxlength="4000">{{ $barcodes }}</textarea></label>
 </div>

 <fieldset class="pf-links" data-product-links>
  <legend>À quoi sert ce produit ?</legend>
  <p>Une ligne par niveau de soins. « Toutes » veut dire que le produit convient à tout le monde dans ce niveau.</p>
  <div data-link-rows>
   @foreach($rows as $index => $row)@include('projects.partials.product-link-row', ['index' => $index, 'row' => $row])@endforeach
  </div>
  {{-- Le modèle d'une ligne vide : le bouton « Ajouter une ligne » en fait une copie. --}}
  <template data-link-template>@include('projects.partials.product-link-row', ['index' => '__N__', 'row' => []])</template>
  <x-app-button variant="secondary" icon="add" data-link-add>Ajouter une ligne</x-app-button>
 </fieldset>

 <label class="pf-check"><input type="checkbox" name="is_controlled" value="1" @checked($value('is_controlled'))> Produit sous contrôle particulier</label>
 <label class="pf-check"><input type="checkbox" name="is_active" value="1" @checked($retry ? old('is_active') : ($product?->is_active ?? true))> Produit en service</label>
 <label>Description<textarea name="description" rows="2" maxlength="3000">{{ $value('description') }}</textarea></label>
 <div class="sheet-actions"><button type="button" class="app-button app-button--secondary" data-sheet-close="{{ $sheet }}">Annuler</button><x-app-button type="submit" icon="save">Enregistrer</x-app-button></div>
</form>

@once
@push('styles')<style>
.pf-form{display:grid;gap:16px}.pf-form label{display:grid;align-content:start;gap:6px;font-size:13px;font-weight:600}.pf-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px}
.pf-form input:not([type=checkbox]),.pf-form select,.pf-form textarea{width:100%;min-height:42px;border:1px solid var(--pc-color-border);border-radius:10px;padding:8px 12px;font:inherit;font-size:13px;font-weight:400;background:var(--pc-color-surface);color:var(--pc-color-text)}
.pf-links{border:1px solid var(--pc-color-border);border-radius:14px;padding:14px 16px 16px;margin:0}.pf-links legend{padding:0 6px;font-weight:700;font-size:14px}.pf-links>p{margin:0 0 12px;color:var(--pc-color-text-muted);font-size:12px}
.pf-row{display:grid;grid-template-columns:repeat(3,minmax(0,1fr)) auto;gap:10px;align-items:end;margin-bottom:12px}
.pf-form label.pf-check{display:flex;align-items:center;gap:8px;font-weight:500}
@media(max-width:700px){.pf-grid,.pf-row{grid-template-columns:1fr}.pf-row{padding-bottom:12px;border-bottom:1px solid var(--pc-color-border)}}
</style>@endpush
@push('scripts')<script nonce="{{ Vite::cspNonce() }}">
// Les lignes « À quoi sert ce produit ? » : en ajouter une, en retirer une.
document.querySelectorAll('[data-product-links]').forEach(box => {
    const rows = box.querySelector('[data-link-rows]');
    const template = box.querySelector('[data-link-template]');
    let next = rows.children.length;
    box.addEventListener('click', event => {
        if (event.target.closest('[data-link-add]')) {
            // Chaque ligne reçoit son propre numéro.
            rows.insertAdjacentHTML('beforeend', template.innerHTML.replaceAll('__N__', next++));
            rows.lastElementChild.querySelector('select').focus();
        }
        event.target.closest('[data-link-remove]')?.closest('[data-link-row]').remove();
    });
});
</script>@endpush
@endonce
