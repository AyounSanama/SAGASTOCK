@extends('layouts.portal')
@section('title', 'Produits · PharmaCare')
@section('page-title', 'Configuration des projets')
@section('content')
@php
    $archived = ($filters['status'] ?? '') === 'archived';
    // Après une erreur, on rouvre la fiche avec ce qui avait été écrit.
    $retry = $errors->any() && session()->hasOldInput('_product_form');
@endphp
<x-app-page-header title="Produits" description="Les produits, et les niveaux de soins, populations et pathologies auxquels ils servent. Ils sont communs à toutes vos coordinations.">
 <x-slot:actions>
  <x-app-button variant="secondary" icon="download" :href="route('projects.products.export')">Télécharger en Excel</x-app-button>
  @if($canManage)
  <x-app-button variant="secondary" icon="upload_file" :href="route('projects.products.import')">Importer un fichier Excel</x-app-button>
  <x-app-button icon="add" data-sheet-open="product-create">Ajouter un produit</x-app-button>
  @endif
 </x-slot:actions>
</x-app-page-header>
@include('projects.partials.configuration-tabs', ['activeTab' => 'products'])
@if(session('status'))<div class="app-alert success" role="status">{{ session('status') }}</div>@endif
@if($errors->any() && ! $retry)<div class="app-alert error" role="alert">{{ $errors->first() }}</div>@endif

@if($withoutLink > 0 && ! $archived)
<div class="app-alert info">{{ $withoutLink }} produit(s) ne sont reliés à aucun niveau de soins : aucune Liste Standard ne les proposera. <a href="{{ route('projects.products.index', ['level' => 'none']) }}">Les voir</a></div>
@endif

<x-app-card>
 <form class="pr-filters" method="get">
  <input type="search" name="search" value="{{ $filters['search'] ?? '' }}" placeholder="Nom, DCI, code ou code-barres" aria-label="Rechercher un produit" data-suggest="products">
  <select name="level" aria-label="Niveau de soins">
   <option value="">Tous les niveaux de soins</option>
   @foreach($choices['care_level'] as $level)<option value="{{ $level->id }}" @selected(($filters['level'] ?? '') === $level->id)>{{ $level->name }}</option>@endforeach
   <option value="none" @selected(($filters['level'] ?? '') === 'none')>Sans niveau de soins</option>
  </select>
  <select name="status" aria-label="Statut"><option value="">Produits en service</option><option value="archived" @selected($archived)>Archives</option></select>
  <x-app-button type="submit" variant="secondary" icon="search">Rechercher</x-app-button>
 </form>

 @if($products->isEmpty())
  <x-app-empty-state icon="medication" title="Aucun produit" description="Ajoutez un produit, ou importez votre fichier Excel." />
 @else
 <div class="pr-table-wrap"><table class="pr-table">
  <thead><tr><th>Produit</th><th>Type</th><th>Sert à</th><th>Codes-barres</th>@if($canManage)<th class="pr-actions">Actions</th>@endif</tr></thead>
  <tbody>
  @foreach($products as $product)
   <tr>
    <td><strong>{{ $product->name }}</strong><small>{{ collect([$product->code, $product->strength, $product->packaging])->filter()->join(' · ') }}</small></td>
    <td>{{ $types[$product->product_type] ?? $product->product_type }}</td>
    <td>
     @forelse($product->standardLinks->take(3) as $link)
      <span class="pr-link">{{ $link->careLevel?->name }}<small>{{ $link->targetPopulation?->name ?? 'Toutes les populations' }} · {{ $link->pathology?->name ?? 'Toutes les pathologies' }}</small></span>
     @empty<x-app-badge variant="warning">Non relié</x-app-badge>@endforelse
     @if($product->standardLinks->count() > 3)<small>et {{ $product->standardLinks->count() - 3 }} autre(s)</small>@endif
    </td>
    <td>{{ $product->codes->where('code_type', 'barcode')->pluck('value')->join(', ') ?: '—' }}</td>
    @if($canManage)
    <td class="pr-actions">
     @if($archived)
     <form method="post" action="{{ route('projects.products.restore', $product->id) }}">@csrf<x-app-button type="submit" variant="secondary" icon="unarchive">Restaurer</x-app-button></form>
     @else
     <a class="app-icon-button" href="{{ route('projects.products.index', [...$filters, 'page' => $products->currentPage(), 'edit' => $product->id]) }}" title="Modifier" aria-label="Modifier {{ $product->name }}"><span class="material-symbols-outlined">edit</span></a>
     <form method="post" action="{{ route('projects.products.archive', $product) }}" data-confirm="Archiver ce produit ? Les nouvelles Listes Standard ne le proposeront plus.">@csrf @method('DELETE')<button type="submit" class="app-icon-button danger" title="Archiver" aria-label="Archiver {{ $product->name }}"><span class="material-symbols-outlined">archive</span></button></form>
     @endif
    </td>
    @endif
   </tr>
  @endforeach
  </tbody>
 </table></div>
 <x-app-pagination :paginator="$products" />
 @endif
</x-app-card>

@if($canManage)
 <x-form-sheet id="product-create" title="Ajouter un produit" width="860px" :auto-open="$retry && ! $editing">@include('projects.partials.product-form', ['product' => null, 'retry' => $retry && ! $editing, 'sheet' => 'product-create'])</x-form-sheet>
 @if($editing)<x-form-sheet id="product-edit" title="Modifier le produit" width="860px" :auto-open="true">@include('projects.partials.product-form', ['product' => $editing, 'retry' => $retry, 'sheet' => 'product-edit'])</x-form-sheet>@endif
@endif
@endsection

@push('styles')<style>
.pr-filters{display:grid;grid-template-columns:minmax(0,1fr) 240px 190px auto;gap:10px;margin-bottom:16px}.pr-filters input,.pr-filters select{width:100%;min-height:42px;border:1px solid var(--pc-color-border);border-radius:10px;padding:8px 12px;font:inherit;font-size:13px;background:var(--pc-color-surface);color:var(--pc-color-text)}
.pr-table-wrap{overflow-x:auto}.pr-table{width:100%;border-collapse:collapse;font-size:13px}.pr-table th{text-align:left;padding:10px 12px;background:var(--pc-color-background);color:var(--pc-color-text-muted);font-size:12px;white-space:nowrap}.pr-table td{padding:12px;border-top:1px solid var(--pc-color-border);vertical-align:top}
.pr-table small{display:block;margin-top:2px;color:var(--pc-color-text-muted);font-size:12px}.pr-link{display:block}.pr-link+.pr-link{margin-top:8px}
.pr-table .pr-actions{text-align:right;white-space:nowrap}.pr-table td.pr-actions .app-icon-button{display:inline-flex;align-items:center;justify-content:center;padding:0}.pr-table td.pr-actions>*{display:inline-flex;vertical-align:middle;margin:0 0 0 4px}
@media(max-width:900px){.pr-filters{grid-template-columns:1fr}}
</style>@endpush
