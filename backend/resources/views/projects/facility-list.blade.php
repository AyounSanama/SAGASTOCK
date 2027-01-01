{{-- La Liste Standard d'une seule FOSA : on décoche ce qu'elle ne doit pas utiliser. --}}
@extends('layouts.portal')
@section('title', 'Liste standard · '.$facility['name'])
@section('page-title', 'Liste standard')
@section('content')
@php
    $removed = $facility['removed']->keyBy('product_id');
    $stock = (array) $facility['stock'];
@endphp
<div class="fac-page">
<x-app-page-header :title="$facility['name']" :description="'Liste standard du projet '.$project->name"><x-slot:actions><x-app-button variant="secondary" :href="route('projects.standard-list.show', $project).'#fosa'">Retour à la liste du projet</x-app-button></x-slot:actions></x-app-page-header>
@if(session('status'))<div class="app-alert app-alert--success" role="status">{{ session('status') }}</div>@endif
@if($errors->any())<div class="app-alert app-alert--danger" role="alert">{{ $errors->first() }}</div>@endif
@if($products->isEmpty())
<x-app-card><p>Aucune liste n’est encore publiée pour ce projet.</p></x-app-card>
@else
<form method="post" action="{{ route('projects.standard-list.facility.update', [$project, $facility['id']]) }}" data-facility-list data-single-submit>@csrf @method('PUT')
<x-app-card>
 @if($canManage)<p>Décochez ce que cette FOSA ne doit pas utiliser. Les autres FOSA ne changent pas. Ce qui reste en stock peut encore être donné, mais elle n’en reçoit plus.</p>@endif
 <div data-list>
 <input class="fac-search" type="search" data-list-search placeholder="Chercher un produit" aria-label="Chercher un produit">
 @foreach($products as $product)
 @php($out = $removed->get($product->id))
 <label class="fac-row" data-list-row data-search="{{ $product->name.' '.$product->strength.' '.$product->code }}">
  <input type="checkbox" data-product="{{ $product->id }}" @checked(! $out) @disabled(! $canManage)>
  <span><strong>{{ trim($product->name.' '.$product->strength) }}</strong><small>{{ $product->code }}</small>@if($out)<small><span>Motif :</span> <span>{{ $out['reason'] }}</span></small>@endif</span>
  <span>@if($out)<x-app-badge variant="warning">Retiré</x-app-badge>@endif @if(($stock[$product->id] ?? 0) > 0)<small><span>En stock :</span> <span>{{ \App\Support\Display::quantity($stock[$product->id]) }}</span></small>@endif</span>
 </label>
 @endforeach
 <p class="fac-muted" data-list-empty hidden>Aucun produit trouvé.</p>
 <p class="fac-muted" aria-live="polite"><span>Produits affichés :</span> <span data-list-count>{{ $products->count() }}</span></p>
 </div>
</x-app-card>
@if($canManage)<x-app-card>
 <p aria-live="polite"><span>Articles à retirer :</span> <strong data-remove-count>0</strong> · <span>Articles à remettre :</span> <strong data-restore-count>0</strong></p>
 <label class="fac-reason">Motif *<textarea name="reason" rows="3" required minlength="5" maxlength="2000">{{ old('reason') }}</textarea></label>
 <p><x-app-button type="submit" icon="save" data-facility-save>Enregistrer</x-app-button></p>
</x-app-card>@endif
</form>
<x-list-filter />
@endif
</div>
@endsection
@push('scripts')<script nonce="{{ Vite::cspNonce() }}">
// On envoie seulement ce qui a changé : les articles à retirer et ceux à remettre.
document.querySelectorAll('[data-facility-list]').forEach(form => {
    const save = form.querySelector('[data-facility-save]');
    if (!save) return;
    const boxes = [...form.querySelectorAll('[data-product]')];
    const show = () => {
        form.querySelectorAll('[data-change]').forEach(field => field.remove());
        const count = { remove: 0, restore: 0 };
        boxes.filter(box => box.checked !== box.defaultChecked).forEach(box => {
            const kind = box.checked ? 'restore' : 'remove';
            count[kind]++;
            const field = document.createElement('input');
            Object.assign(field, { type: 'hidden', name: kind + '[]', value: box.dataset.product });
            field.dataset.change = '';
            form.append(field);
        });
        form.querySelector('[data-remove-count]').textContent = count.remove;
        form.querySelector('[data-restore-count]').textContent = count.restore;
        save.disabled = count.remove + count.restore === 0;
    };
    boxes.forEach(box => box.addEventListener('change', show));
    show();
    // En revenant en arrière, le navigateur garde parfois les cases.
    addEventListener('pageshow', show);
});
</script>@endpush
@push('styles')<style>.fac-page,.fac-page form{display:grid;gap:16px}.fac-page>*,.fac-page form>*{min-width:0}.fac-page [hidden]{display:none!important}.fac-page .app-page-header{margin-bottom:0}.fac-page p{margin:0 0 12px}.fac-search{width:100%;max-width:320px;margin-bottom:12px}.fac-row{display:grid;grid-template-columns:30px minmax(0,1fr) auto;gap:12px;align-items:center;padding:12px 0;border-top:1px solid var(--pc-color-border);cursor:pointer}.fac-row small{display:block;color:var(--pc-color-text-muted)}.fac-row>span:last-child{text-align:right}.fac-row strong{overflow-wrap:anywhere}.fac-row input{width:20px;height:20px}.fac-muted{font-size:13px;color:var(--pc-color-text-muted)}.fac-reason{display:grid;gap:6px;margin-bottom:12px;font-weight:600}.fac-reason textarea{width:100%}</style>@endpush
