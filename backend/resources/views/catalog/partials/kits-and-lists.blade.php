{{-- Les fenêtres des kits et des versions de liste. Il y en a une de chaque : le bouton la remplit.
     Si le serveur refuse, le formulaire revient avec ce que la personne avait choisi. --}}
<style>.product-picker{border:1px solid var(--line);border-radius:10px;padding:12px;margin:12px 0;min-width:0}.product-picker-rows{max-height:320px;overflow-y:auto;margin-top:8px}.product-picker-row{display:flex;align-items:center;justify-content:space-between;gap:12px;padding:6px 4px;border-bottom:1px solid var(--line)}.product-picker-row[hidden]{display:none}.product-picker-row .check{display:flex;align-items:center;gap:8px;margin:0;flex:1;min-width:0}.product-picker-row input[type=checkbox]{flex:none}.product-picker-row input[type=number]{width:110px!important;min-width:0!important;flex:0 0 110px}.product-picker-row input[type=number]:disabled{visibility:hidden}.product-picker-row small{display:block}.kit-actions{display:flex;flex-wrap:wrap;gap:10px;margin-top:12px}</style>
@if($canManageKits)
<x-form-sheet id="kit-sheet" title="Composer un kit" description="Cochez les produits du kit, puis donnez la quantité de chacun.">
<form method="post" action="{{ route('organizations.catalog.kits.store', $organization) }}" data-catalog-form="kit">@csrf
<input type="hidden" name="_method" value="PUT" disabled>
<input type="hidden" name="_catalog_form" value="kit"><input type="hidden" name="_catalog_id">
<div class="grid two">
<div><label for="kit-code">Code *</label><input id="kit-code" name="code" maxlength="60" required></div>
<div><label for="kit-name">Nom *</label><input id="kit-name" name="name" maxlength="190" required></div>
<div><label for="kit-description">Description</label><input id="kit-description" name="description" maxlength="3000"></div>
<label class="check"><input type="checkbox" name="is_active" value="1" checked> Actif</label>
</div>
@include('catalog.partials.product-picker', ['withQuantity' => true])
<div class="form-sheet-actions"><button class="secondary" type="button" data-sheet-close="kit-sheet">Annuler</button><button type="submit">Enregistrer</button></div>
</form>
</x-form-sheet>
@endif
@if($canManageCatalog)
<x-form-sheet id="list-version-sheet" title="Nouvelle version de la liste" description="Les produits de la dernière version sont déjà cochés. Ajoutez ou enlevez ce qui change.">
<form method="post" action="" data-catalog-form="version">@csrf
<input type="hidden" name="_catalog_form" value="version"><input type="hidden" name="_catalog_id">
@include('catalog.partials.product-picker', ['withQuantity' => false])
<div><label for="version-notes">Notes de modification</label><input id="version-notes" name="change_notes" maxlength="3000"></div>
<div class="form-sheet-actions"><button class="secondary" type="button" data-sheet-close="list-version-sheet">Annuler</button><button type="submit">Créer la version</button></div>
</form>
</x-form-sheet>
@endif
@php
    $typed = \Illuminate\Support\Arr::except(old() ?: [], ['_token']);
    // L'adresse est refaite par le serveur, à partir d'un kit ou d'une liste de cette organisation.
    $typedKit = $kits->firstWhere('id', $typed['_catalog_id'] ?? null);
    $typedList = $lists->firstWhere('id', $typed['_catalog_id'] ?? null);
    $typedUrl = match ($typed['_catalog_form'] ?? null) {
        'kit' => $typedKit ? route('organizations.catalog.kits.update', [$organization, $typedKit]) : route('organizations.catalog.kits.store', $organization),
        'version' => $typedList ? route('organizations.catalog.lists.versions.store', [$organization, $typedList]) : '',
        'list' => route('organizations.catalog.lists.store', $organization),
        default => '',
    };
@endphp
<script nonce="{{ Vite::cspNonce() }}">
document.addEventListener('DOMContentLoaded', () => {
  const rows = picker => [...picker.querySelectorAll('[data-picker-row]')];
  // Une quantité ne part au serveur que si son produit est coché.
  const refresh = picker => {
    let chosen = 0;
    rows(picker).forEach(row => {
      const box = row.querySelector('[type=checkbox]');
      const quantity = row.querySelector('[type=number]');
      if (quantity) quantity.disabled = !box.checked;
      if (box.checked) chosen++;
    });
    picker.querySelector('[data-picker-count]').textContent = `${chosen} ${chosen > 1 ? 'produits choisis' : 'produit choisi'}`;
  };
  // Coche les produits donnés, avec leur quantité.
  const choose = (picker, quantities) => {
    const search = picker.querySelector('[data-picker-search]');
    search.value = '';
    rows(picker).forEach(row => {
      const id = row.dataset.pickerRow;
      row.hidden = false;
      row.querySelector('[type=checkbox]').checked = id in quantities;
      const quantity = row.querySelector('[type=number]');
      if (quantity) quantity.value = quantities[id] ?? 1;
    });
    refresh(picker);
  };
  document.querySelectorAll('[data-product-picker]').forEach(picker => {
    picker.addEventListener('change', () => refresh(picker));
    const search = picker.querySelector('[data-picker-search]');
    const plain = text => text.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
    search.addEventListener('input', () => rows(picker).forEach(row => { row.hidden = !plain(row.textContent).includes(plain(search.value)); }));
    search.addEventListener('keydown', event => { if (event.key === 'Enter') event.preventDefault(); });
  });
  // Remplit un formulaire : son adresse, ses cases et ses produits.
  const fill = (form, values) => {
    form.action = values.url;
    const method = form.elements._method;
    if (method) method.disabled = !values.edit;
    ['_catalog_id', 'code', 'name', 'description', 'change_notes', 'scope'].forEach(name => { if (form.elements[name]) form.elements[name].value = values[name] ?? (name === 'scope' ? form.elements[name].value : ''); });
    ['is_active', 'allow_outside_list'].forEach(name => { if (form.elements[name]) form.elements[name].checked = !!values[name]; });
    choose(form.querySelector('[data-product-picker]'), values.products);
    form.closest('.form-sheet')?.dispatchEvent(new Event('sheet:filled'));
  };
  document.querySelectorAll('[data-catalog-fill]').forEach(button => button.addEventListener('click', () => {
    const form = document.getElementById(button.dataset.sheetOpen).querySelector('form');
    form.closest('.form-sheet').querySelector('[data-catalog-error]')?.remove();
    fill(form, JSON.parse(button.dataset.catalogFill));
  }));
  // Après un refus : on remet ce qui était écrit, avec la raison du refus.
  const typed = @json($typed);
  const form = document.querySelector(`[data-catalog-form="${typed._catalog_form ?? ''}"]`);
  if (form && @json($errors->any())) {
    const products = Object.fromEntries((typed.product_ids ?? []).map(id => [id, typed.quantities?.[id] ?? 1]));
    fill(form, { ...typed, products, edit: typed._method === 'PUT', url: @json($typedUrl) });
    const error = document.createElement('p');
    error.className = 'message error';
    error.setAttribute('role', 'alert');
    error.dataset.catalogError = '';
    error.textContent = @json($errors->first());
    form.prepend(error);
    form.closest('.form-sheet')?.showModal();
  }
});
</script>
