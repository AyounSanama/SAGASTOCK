{{-- La page des réceptions. --}}
@extends('layouts.portal')
@section('title')
Entrées en stock · PharmaCare
@endsection
@section('page-title')
Entrées en stock
@endsection
{{-- Les styles de la page restent rangés sous « receipts-page ». --}}
@push('styles')<style>.receipts-page{.page-head{display:flex;justify-content:space-between;align-items:flex-start;gap:20px;margin-bottom:22px}.page-head h1{margin:0}.page-head p{margin:7px 0 0;color:var(--pc-muted)}.stats{display:grid;grid-template-columns:repeat(4,1fr);gap:14px;margin-bottom:20px}.stat{background:var(--pc-color-surface);border:1px solid var(--pc-border);border-radius:16px;padding:18px}.stat span{display:block;color:var(--pc-muted);font-size:12px}.stat strong{display:block;margin-top:8px;font-size:27px;color:var(--pc-ink)}.stat:nth-child(2) strong{color:var(--pc-color-primary-text)}.stat:nth-child(3) strong{color:var(--pc-green)}.filters{display:grid;grid-template-columns:2fr 1fr 1fr auto;gap:10px;align-items:end;margin-bottom:18px}.receipt-list{display:grid;gap:12px}.receipt{display:grid;grid-template-columns:minmax(180px,1.2fr) 1fr .8fr .8fr auto;gap:15px;align-items:center;background:var(--pc-color-surface);border:1px solid var(--pc-border);border-radius:16px;padding:17px}.receipt h3{margin:0 0 4px;font-size:15px}.receipt strong,.receipt small{display:block}.receipt p,.receipt small{margin:3px 0 0;color:var(--pc-muted);font-size:12px}.label{display:block;color:var(--pc-muted);font-size:12px;margin-bottom:4px}.status{display:inline-flex;padding:6px 9px;border-radius:999px;font-size:12px;font-weight:800}.status.draft{color:var(--pc-status-info-text);background:var(--pc-status-info-bg)}.status.validated{color:var(--pc-green);background:var(--pc-status-success-bg)}.status.refused{color:var(--pc-status-danger-text);background:var(--pc-status-danger-bg)}.receipt .refusal{grid-column:1/-1;margin:0;color:var(--pc-status-danger-text)}.empty-state{text-align:center;padding:38px}.empty-state strong{display:block;margin-bottom:6px}.receipt-form-grid{display:grid;grid-template-columns:1fr 1fr;gap:14px}.receipt-form-grid .wide{grid-column:1/-1}.items-head{display:flex;justify-content:space-between;align-items:center;margin:24px 0 12px}.items-head h3{margin:0}.receipt-item{position:relative;border:1px solid var(--pc-border);border-radius:15px;padding:16px;margin-bottom:12px;background:var(--pc-color-surface-subtle)}.item-title{display:flex;justify-content:space-between;align-items:center;margin-bottom:13px}.item-title strong{font-size:13px}.remove-item{min-height:36px!important;padding:7px 10px!important;background:var(--pc-color-surface)!important;color:var(--pc-red)!important;border:1px solid var(--pc-red)!important;box-shadow:none!important}.item-grid{display:grid;grid-template-columns:2fr 1fr 1fr;gap:11px}.item-grid .wide{grid-column:1/-1}.form-help{margin:7px 0 0;color:var(--pc-muted);font-size:12px}.sheet-actions{display:flex;justify-content:flex-end;gap:10px;margin-top:18px}.origin-cell{display:grid;align-content:start}.sheet-actions .secondary{background:var(--pc-color-surface)!important}.notice{margin-bottom:16px}.pagination{margin-top:18px}@media(max-width:1050px){.stats{grid-template-columns:repeat(2,1fr)}.receipt{grid-template-columns:1fr 1fr}.receipt .actions{grid-column:1/-1}.filters{grid-template-columns:1fr 1fr}.filters .search{grid-column:1/-1}}@media(max-width:650px){.page-head{display:block}.page-head button{margin-top:14px;width:100%}.stats{grid-template-columns:1fr 1fr}.receipt{grid-template-columns:1fr}.receipt .actions{grid-column:auto}.receipt-form-grid,.item-grid{grid-template-columns:1fr}.receipt-form-grid .wide,.item-grid .wide{grid-column:auto}}}</style>@endpush
@section('content')
<div class="receipts-page">
<x-app-page-header title="Entrées en stock" description="Contrôlez les livraisons, les lots, les écarts et leur intégration au stock."><x-slot:actions>@if($canManage)<button type="button" data-sheet-open="receipt-create-sheet">＋ Nouvelle réception</button>@endif</x-slot:actions></x-app-page-header>
@if(session('status'))<div class="notice">{{ session('status') }}</div>@endif
{{-- L'erreur vient-elle du formulaire « Nouvelle réception » ? Sinon, elle vient du bouton « Valider » de la liste. --}}
@php($createFailed = $errors->any() && old('form_context') === 'receipt-create')
@if($errors->any() && ! $createFailed)<div class="notice error" role="alert"><strong>{{ $errors->has('reason') ? 'La réception n’a pas été refusée.' : 'La réception n’a pas été validée.' }}</strong> {{ $errors->first() }}</div>@endif

<section class="stats">
<article class="stat"><span>Réceptions visibles</span><strong>{{ \App\Support\Display::number($stats['total']) }}</strong></article>
<article class="stat"><span>Brouillons à valider</span><strong>{{ \App\Support\Display::number($stats['draft']) }}</strong></article>
<article class="stat"><span>Réceptions validées</span><strong>{{ \App\Support\Display::number($stats['validated']) }}</strong></article>
<article class="stat"><span>Quantité totale reçue</span><strong>{{ \App\Support\Display::quantity($stats['received']) }}</strong></article>
</section>
<section class="card">
<form class="filters" method="get">
<label class="search">Recherche<input name="search" data-suggest="receipts" value="{{ request('search') }}" placeholder="Référence, commande ou fournisseur"></label>
<label>Site<select name="site_id"><option value="">Tous les sites</option>@foreach($sites as $site)<option value="{{ $site->id }}" @selected(request('site_id')===$site->id)>{{ $site->name }}</option>@endforeach</select></label>
<label>Statut<select name="status"><option value="">Tous</option><option value="draft" @selected(request('status')==='draft')>Brouillon</option><option value="validated" @selected(request('status')==='validated')>Validée</option><option value="refused" @selected(request('status')==='refused')>Refusée</option></select></label>
<button class="secondary" type="submit">Filtrer</button>
</form>
<div class="receipt-list">
@forelse($receipts as $receipt)
<article class="receipt">
<div><h3>{{ $receipt->reference }}</h3>@if($receipt->order_reference)<p>Commande : {{ $receipt->order_reference }}</p>@endif</div>
<div><span class="label">Destination</span><strong>{{ $receipt->site?->name }}</strong><small>{{ $receipt->site?->healthFacility?->name }}</small></div>
<div><span class="label">Origine (ONG/Bailleur)</span><strong>{{ $receipt->items->map(fn ($item) => $item->batch?->stockOrigin?->label)->filter()->unique()->implode(', ') ?: 'Non renseignée' }}</strong>@if($receipt->supplier)<small>Fournisseur : {{ $receipt->supplier->name }}</small>@endif</div>
<div><span class="label">Réception</span><strong>{{ $receipt->received_on?->format('d/m/Y') }}</strong><small>{{ $receipt->items->count() }} ligne(s)</small></div>
<div class="actions"><span class="status {{ $receipt->status }}">{{ ['validated' => 'Validée', 'refused' => 'Refusée'][$receipt->status] ?? 'Brouillon' }}</span><a class="button secondary btn-sm" href="{{ route('organizations.receipts.show',[$organization,$receipt]) }}">Voir le rapport</a>@if($canManage && $receipt->status==='draft')<x-app-button variant="danger" class="btn-sm" data-sheet-open="receipt-refuse" data-reason-url="{{ route('organizations.receipts.refuse',[$organization,$receipt]) }}" data-reason-subject="{{ $receipt->reference }} · {{ $receipt->site?->name }}">Refuser</x-app-button><form method="post" action="{{ route('organizations.receipts.validate',[$organization,$receipt]) }}" data-confirm="Valider cette réception et créditer définitivement le stock ?">@csrf<button class="success btn-sm">Valider</button></form>@endif</div>
{{-- Refusée : qui, quand et pourquoi, pour toute la FOSA. --}}
@if($receipt->status==='refused')<p class="refusal"><strong>Refusée par {{ $receipt->refuser?->name ?? '—' }}, le {{ $receipt->refused_at?->local()->format('d/m/Y') }}</strong><br><span>Motif du refus :</span> <span>{{ $receipt->refusal_reason }}</span></p>@endif
</article>
@empty
<div class="empty-state"><strong>Aucune réception enregistrée</strong><span>Créez la première réception pharmaceutique de cette organisation.</span></div>
@endforelse
</div>
<div class="pagination"><x-app-pagination :paginator="$receipts" /></div>
</section>
{{-- « Refuser » : le motif se tape dans une fenêtre, jamais à côté du bouton. --}}
@if($canManage)<x-reason-sheet id="receipt-refuse" title="Refuser la réception" description="Le stock ne changera pas. La personne qui l’a saisie sera prévenue." submit="Refuser la réception" label="Motif du refus" />@endif
{{-- La fenêtre reste dans « receipts-page » : dehors, elle perdrait ses colonnes et l'alignement des boutons. --}}
@if($canManage)
<x-form-sheet id="receipt-create-sheet" title="Nouvelle réception pharmaceutique" description="Enregistrez la livraison comme brouillon. Le stock sera crédité uniquement après validation." width="980px">
<form method="post" action="{{ route('organizations.receipts.store',$organization) }}" id="receipt-form">@csrf<input type="hidden" name="form_context" value="receipt-create">
{{-- Dans la fenêtre : derrière elle, personne ne verrait le message. --}}
@if($createFailed)<div class="notice error"><strong>La réception n’a pas été enregistrée.</strong><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
<div class="receipt-form-grid">
<label>Référence de réception<input name="reference" value="{{ old('reference','REC-'.\App\Support\LocalTime::now()->format('Ymd-His')) }}" required></label>
<label>Référence du bon de commande<input name="order_reference" value="{{ old('order_reference') }}"></label>
<label>Site destinataire<select name="site_id" required><option value="">Sélectionner</option>@foreach($sites as $site)<option value="{{ $site->id }}" @selected(old('site_id')===$site->id)>{{ $site->name }} · {{ $site->healthFacility?->name }}</option>@endforeach</select></label>
<div class="origin-cell">@include('stocks.partials.origin-field', ['prefix' => 'receipt'])</div>
<label>Fournisseur<select name="supplier_id"><option value="">Non renseigné</option>@foreach($suppliers as $supplier)<option value="{{ $supplier->id }}" @selected(old('supplier_id')===$supplier->id)>{{ $supplier->name }}</option>@endforeach</select></label>
<label>Date de réception<input type="date" name="received_on" value="{{ old('received_on',\App\Support\LocalTime::now()->toDateString()) }}" max="{{ \App\Support\LocalTime::now()->toDateString() }}" required></label>
<label class="wide">Observations<textarea name="notes" placeholder="État de la livraison, document associé, remarques…">{{ old('notes') }}</textarea></label>
</div>
<div class="items-head"><div><h3>Produits et lots reçus</h3><p class="form-help">Ajoutez une ligne par produit et par lot. Un même produit peut apparaître plusieurs fois.</p></div><button type="button" class="secondary btn-sm" id="add-receipt-item">＋ Ajouter une ligne</button></div>
<div id="receipt-items"></div>
<div class="sheet-actions"><button type="button" class="secondary" data-sheet-close="receipt-create-sheet">Annuler</button><button type="submit">Enregistrer le brouillon</button></div>
</form>
<template id="receipt-item-template">
<article class="receipt-item">
<div class="item-title"><strong>Ligne <span data-line-number></span></strong><button type="button" class="secondary remove-item">Retirer</button></div>
<div class="item-grid">
<label class="wide">Médicament / produit<select data-field="product_id" required><option value="">Sélectionner un produit</option>@foreach($products as $product)<option value="{{ $product->id }}">{{ $product->code }} · {{ $product->name }}</option>@endforeach</select></label>
<label>Numéro de lot<input data-field="batch_number" required></label>
<label>Date de péremption<input type="date" data-field="expires_on" min="{{ \App\Support\LocalTime::now()->addDay()->toDateString() }}" required></label>
<label>Quantité commandée<input type="number" step="0.0001" min="0" data-field="quantity_ordered" value="0"></label>
<label>Quantité reçue<input type="number" step="0.0001" min="0.0001" data-field="quantity_received" required></label>
<label>Quantité acceptée<input type="number" step="0.0001" min="0" data-field="quantity_accepted" required></label>
<label>Quantité rejetée<input type="number" step="0.0001" min="0" data-field="quantity_rejected" value="0"></label>
<label>Coût unitaire<input type="number" step="0.0001" min="0" data-field="unit_cost"></label>
<label class="wide">Justification de l’écart ou du rejet<textarea data-field="discrepancy_reason" placeholder="Obligatoire si quantité reçue différente de la commande ou si une quantité est rejetée"></textarea></label>
</div>
</article>
</template>
{{-- Les lignes produit déjà saisies, renvoyées après un refus du serveur (vide la première fois). --}}
<script type="application/json" id="receipt-old-items">@json(array_values((array) old('items', [])))</script>
<script nonce="{{ Vite::cspNonce() }}">
document.addEventListener('DOMContentLoaded',()=>{
 const list=document.getElementById('receipt-items'),template=document.getElementById('receipt-item-template'),add=document.getElementById('add-receipt-item');
 const renumber=()=>[...list.children].forEach((item,index)=>{item.querySelector('[data-line-number]').textContent=index+1;item.querySelectorAll('[data-field]').forEach(field=>field.name=`items[${index}][${field.dataset.field}]`)});
 const append=(values={})=>{const item=template.content.firstElementChild.cloneNode(true);
 // Remet dans la nouvelle ligne les valeurs déjà saisies (cas d'une erreur du serveur).
 item.querySelectorAll('[data-field]').forEach(field=>{const saved=values[field.dataset.field];if(saved!==undefined&&saved!==null)field.value=saved});
 if(values.quantity_accepted!==undefined&&values.quantity_accepted!==values.quantity_received)item.querySelector('[data-field="quantity_accepted"]').dataset.edited='true';
 item.querySelector('.remove-item').addEventListener('click',()=>{if(list.children.length>1){item.remove();renumber()}});const received=item.querySelector('[data-field="quantity_received"]'),accepted=item.querySelector('[data-field="quantity_accepted"]');received.addEventListener('input',()=>{if(!accepted.dataset.edited)accepted.value=received.value});accepted.addEventListener('input',()=>accepted.dataset.edited='true');list.appendChild(item);renumber()};
 add.addEventListener('click',()=>append());
 // Après une erreur : on recrée toutes les lignes envoyées. Sinon : une ligne vide.
 const oldItems=JSON.parse(document.getElementById('receipt-old-items')?.textContent||'[]');
 if(oldItems.length)oldItems.forEach(values=>append(values));else append();
 @if($createFailed) document.getElementById('receipt-create-sheet')?.showModal(); @endif
});
</script>
</x-form-sheet>
@endif
</div>
@endsection
