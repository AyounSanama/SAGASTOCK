{{-- Le choix des produits : une case à cocher par produit, et tous les produits de l'organisation.
     $withQuantity ajoute une quantité à côté de chaque produit (pour les kits). --}}
<fieldset class="product-picker" data-product-picker>
<legend>Produits *</legend>
<input type="search" data-picker-search placeholder="Chercher un produit…" aria-label="Chercher un produit">
<div class="product-picker-rows">
@forelse($productOptions as $product)
<div class="product-picker-row" data-picker-row="{{ $product->id }}">
<label class="check"><input type="checkbox" name="product_ids[]" value="{{ $product->id }}"> <span>{{ $product->name }} <small class="muted">{{ $product->code }}</small></span></label>
@if($withQuantity ?? false)<input type="number" name="quantities[{{ $product->id }}]" min="0.0001" step="0.0001" value="1" aria-label="Quantité de {{ $product->name }}" required disabled>@endif
</div>
@empty
<p class="muted">Aucun produit : ajoutez d’abord un produit au catalogue.</p>
@endforelse
</div>
<p class="muted" data-picker-count aria-live="polite">0 produit choisi</p>
</fieldset>
