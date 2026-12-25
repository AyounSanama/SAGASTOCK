{{-- La fenêtre « Modifier le lot ». Il n'y en a qu'une : le bouton la remplit avec le lot choisi.
     Si le serveur refuse, elle se rouvre avec ce que la personne avait écrit. --}}
@php($editedBatch = old('_batch') ? $batches->firstWhere('id', old('_batch')) : null)
@php($typed = \Illuminate\Support\Arr::except(old() ?: [], ['_token', '_method']))
<x-form-sheet id="batch-edit-sheet" title="Modifier le lot" description="Un lot déjà utilisé garde son médicament, et un lot partagé avec une autre FOSA ne se modifie pas." :auto-open="$editedBatch && $errors->any()">
<form method="post" action="{{ $editedBatch ? route('organizations.catalog.batches.update', [$organization, $editedBatch]) : '' }}" data-batch-form>@csrf @method('PUT')
<input type="hidden" name="_batch" value="{{ $editedBatch?->id }}">
@if($editedBatch && $errors->any())<p class="message error" role="alert" data-batch-error>{{ $errors->first() }}</p>@endif
<div class="grid two">
<div><label for="batch-edit-product">Produit *</label><select id="batch-edit-product" name="product_id" required>@foreach($productOptions as $product)<option value="{{ $product->id }}">{{ $product->name }}</option>@endforeach</select></div>
<div><label for="batch-edit-number">Numéro de lot *</label><input id="batch-edit-number" name="batch_number" maxlength="100" required></div>
<div><label for="batch-edit-supplier">Fournisseur</label><select id="batch-edit-supplier" name="supplier_id"><option value="">—</option>@foreach($suppliers as $supplier)<option value="{{ $supplier->id }}">{{ $supplier->name }}</option>@endforeach</select></div>
<div><label for="batch-edit-status">Statut *</label><select id="batch-edit-status" name="status" required><option value="available">Disponible</option><option value="quarantine">Quarantaine</option><option value="expired">Périmé</option><option value="destroyed">Détruit</option></select></div>
<div><label for="batch-edit-made">Fabrication</label><input id="batch-edit-made" type="date" name="manufactured_on"></div>
<div><label for="batch-edit-expiry">Expiration *</label><input id="batch-edit-expiry" type="date" name="expires_on" required></div>
<div><label for="batch-edit-cost">Coût unitaire</label><input id="batch-edit-cost" type="number" name="unit_cost" min="0" step="0.0001"></div>
<div><label for="batch-edit-currency">Devise</label><input id="batch-edit-currency" name="currency" maxlength="3"></div>
<div>@include('catalog.partials.origin-field', ['id' => 'batch-edit-origin-id', 'required' => false])</div>
<div><label for="batch-edit-origin">Origine</label><input id="batch-edit-origin" name="origin" maxlength="190"></div>
</div>
<div class="form-sheet-actions"><button class="secondary" type="button" data-sheet-close="batch-edit-sheet">Annuler</button><button type="submit">Enregistrer</button></div>
</form>
</x-form-sheet>
<script nonce="{{ Vite::cspNonce() }}">
document.addEventListener('DOMContentLoaded', () => {
  const sheet = document.getElementById('batch-edit-sheet');
  const form = sheet.querySelector('[data-batch-form]');
  // Remplit chaque case. Un médicament ou un fournisseur archivé est ajouté au choix, pour ne pas le perdre.
  const fill = values => {
    form.querySelectorAll('[data-archived-choice]').forEach(option => option.remove());
    Object.entries(values).forEach(([name, value]) => {
      const field = form.elements[name];
      if (!field) return;
      if (field.tagName === 'SELECT' && value && ![...field.options].some(option => option.value === value)) {
        const option = new Option(name === 'origin_id' ? 'Origine actuelle' : 'Archivé (choix actuel)', value);
        option.dataset.archivedChoice = '';
        field.add(option);
      }
      field.value = value ?? '';
    });
    sheet.dispatchEvent(new Event('sheet:filled'));
  };
  document.querySelectorAll('[data-batch-edit]').forEach(button => button.addEventListener('click', () => {
    form.querySelector('[data-batch-error]')?.remove();
    form.action = button.dataset.batchUrl;
    fill(JSON.parse(button.dataset.batchEdit));
  }));
  @if($editedBatch)
  fill(@json($typed));
  @endif
});
</script>
