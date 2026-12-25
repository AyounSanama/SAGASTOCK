{{--
    Le choix du médicament et du lot d'un mouvement de stock.
    On choisit d'abord le médicament, puis un de ses lots. Si le lot n'existe
    pas encore (premier stock, nouvelle livraison), « Nouveau lot » permet de
    saisir son numéro et sa date d'expiration : seulement pour une entrée.
    L'origine (ONG/Bailleur) se choisit pour un nouveau lot, ou un ancien lot qui n'en a pas.
    Variables : $products (avec leurs lots), $origins (par site), $prefix (pour des id uniques).
--}}
@php($entryTypes = ['opening', 'receipt', 'entry', 'return_in', 'adjustment_in'])
<div data-movement-picker data-entry-types="{{ implode(',', $entryTypes) }}" style="display:contents">
    <div>
        <label for="{{ $prefix }}-product">Médicament / produit médical *</label>
        <select id="{{ $prefix }}-product" name="product_id" required data-movement-product>
            <option value="">Sélectionner un médicament</option>
            @foreach($products as $product)
                <option value="{{ $product->id }}" @selected(old('product_id') === $product->id)>{{ $product->name }} · {{ $product->code }}</option>
            @endforeach
        </select>
    </div>
    <div>
        <label for="{{ $prefix }}-batch">Lot *</label>
        <select id="{{ $prefix }}-batch" name="batch_id" data-movement-batch>
            <option value="">Choisissez d'abord le médicament</option>
            @foreach($products as $product)
                @foreach($product->batches as $batch)
                    <option value="{{ $batch->id }}" data-product="{{ $product->id }}" data-origin="{{ $batch->origin_id }}" @selected(old('batch_id') === $batch->id)>{{ $batch->fullName() }} · expire le {{ $batch->expires_on?->format('d/m/Y') }}</option>
                @endforeach
            @endforeach
            <option value="new" data-new-batch @selected(old('batch_id') === 'new')>＋ Nouveau lot</option>
        </select>
        <small class="hint">Lots classés par date d'expiration : le premier de la liste sort d'abord.</small>
    </div>
    <div data-movement-origin hidden>
        @include('stocks.partials.origin-field')
    </div>
    <div data-new-batch-field hidden>
        <label for="{{ $prefix }}-batch-number">Numéro du nouveau lot *</label>
        <input id="{{ $prefix }}-batch-number" name="new_batch_number" maxlength="100" value="{{ old('new_batch_number') }}" placeholder="Ex. LOT-2026-001">
    </div>
    <div data-new-batch-field hidden>
        <label for="{{ $prefix }}-batch-expiry">Date d'expiration *</label>
        <input id="{{ $prefix }}-batch-expiry" type="date" name="new_batch_expires_on" value="{{ old('new_batch_expires_on') }}">
    </div>
</div>
@once
    @push('scripts')
        <script nonce="{{ Vite::cspNonce() }}">
            // Montre seulement les lots du médicament choisi, et les cases du
            // nouveau lot quand on le demande (seulement pour une entrée).
            document.querySelectorAll('[data-movement-picker]').forEach((picker) => {
                const form = picker.closest('form');
                const product = picker.querySelector('[data-movement-product]');
                const batch = picker.querySelector('[data-movement-batch]');
                const type = form.querySelector('[name="movement_type"]');
                const entries = picker.dataset.entryTypes.split(',');
                const newFields = picker.querySelectorAll('[data-new-batch-field]');
                const origin = picker.querySelector('[data-movement-origin]');
                const refresh = () => {
                    const isEntry = !type || entries.includes(type.value);
                    batch.disabled = !product.value;
                    batch.required = !!product.value;
                    batch.options[0].textContent = product.value ? 'Sélectionner un lot' : 'Choisissez d’abord le médicament';
                    for (const option of batch.options) {
                        if (!option.value) continue;
                        const visible = option.hasAttribute('data-new-batch') ? isEntry : option.dataset.product === product.value;
                        option.hidden = !visible;
                        option.disabled = !visible;
                        if (!visible && option.selected) batch.value = '';
                    }
                    const creating = batch.value === 'new';
                    newFields.forEach((field) => {
                        field.hidden = !creating;
                        field.querySelector('input').required = creating;
                    });
                    // Un lot connu a déjà son origine : on ne la demande pas deux fois.
                    const asked = isEntry && !!batch.value && !batch.selectedOptions[0]?.dataset.origin;
                    origin.hidden = !asked;
                    origin.querySelector('select').disabled = !asked;
                };
                product.addEventListener('change', () => { batch.value = ''; refresh(); });
                batch.addEventListener('change', refresh);
                type?.addEventListener('change', refresh);
                refresh();
            });
        </script>
    @endpush
@endonce
