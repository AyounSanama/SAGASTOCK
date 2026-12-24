{{-- Import Excel : on choisit le fichier, on regarde l'aperçu, on confirme. --}}
@extends('layouts.portal')
@section('title', 'Importer des produits · PharmaCare')
@section('page-title', 'Configuration des projets')
@section('content')
<x-app-page-header title="Importer des produits" description="Vous voyez d’abord un aperçu. Rien n’est enregistré avant votre confirmation.">
 <x-slot:actions><x-app-button variant="secondary" :href="route('projects.products.index')">Retour aux produits</x-app-button></x-slot:actions>
</x-app-page-header>
@if(session('status'))<div class="app-alert success" role="status">{{ session('status') }}</div>@endif
@if($errors->any())<div class="app-alert error" role="alert">{{ $errors->first() }}</div>@endif

<div class="im-grid">
<x-app-card>
 <h2 class="im-title">1. Préparer le fichier</h2>
 <ul class="im-list">
  <li>Une ligne par produit et par niveau de soins. Un produit utile à deux niveaux est écrit sur deux lignes.</li>
  <li>« Population » ou « Pathologie » vide veut dire « toutes ».</li>
  <li>La feuille « Choix possibles » du modèle montre les mots acceptés.</li>
  <li>{{ number_format(\App\Services\ProductSpreadsheetService::MAX_ROWS, 0, ',', \App\Support\Display::THOUSANDS) }} lignes et 5 Mo au maximum, sans formule.</li>
  <li>Un produit déjà connu (même code) est mis à jour. Rien n’est jamais supprimé.</li>
 </ul>
 <x-app-button variant="secondary" icon="download" :href="route('projects.products.export', ['modele' => 1])">Télécharger le modèle</x-app-button>
</x-app-card>
<x-app-card>
 <h2 class="im-title">2. Choisir le fichier</h2>
 <form method="post" action="{{ route('projects.products.import.preview') }}" enctype="multipart/form-data" class="im-form">@csrf
  <label>Fichier Excel (.xlsx)<input type="file" name="file" accept=".xlsx" required></label>
  <x-app-button type="submit" icon="visibility">Voir l’aperçu</x-app-button>
 </form>
</x-app-card>
</div>

@if($preview)
<x-app-card class="im-preview">
 <h2 class="im-title">3. Aperçu de « {{ $fileName }} »</h2>
 @if($preview['errors'])
  <div class="app-alert error" role="alert">{{ count($preview['errors']) }} erreur(s) à corriger dans le fichier. Rien ne sera enregistré tant qu’il en reste une.</div>
  <div class="im-table-wrap"><table class="im-table"><thead><tr><th>Ligne</th><th>À corriger</th></tr></thead><tbody>
  @foreach(array_slice($preview['errors'], 0, 100) as $error)<tr><td>{{ $error['row'] }}</td><td>{{ $error['message'] }}</td></tr>@endforeach
  </tbody></table></div>
  @if(count($preview['errors']) > 100)<p class="im-muted">Les 100 premières erreurs sont affichées.</p>@endif
 @else
  <p><strong>{{ $preview['created'] }}</strong> produit(s) à ajouter, <strong>{{ $preview['updated'] }}</strong> à mettre à jour, <strong>{{ $preview['links'] }}</strong> lien(s) lus.</p>
  <div class="im-table-wrap"><table class="im-table"><thead><tr><th>Code</th><th>Produit</th><th>Liens</th><th>Ce qui se passera</th></tr></thead><tbody>
  @foreach($preview['products']->take(50) as $line)<tr><td>{{ $line['data']['code'] }}</td><td>{{ $line['data']['name'] ?? $line['product']?->name }}</td><td>{{ $line['links']->count() }}</td><td>{{ $line['product'] ? 'Mise à jour' : 'Ajout' }}</td></tr>@endforeach
  </tbody></table></div>
  @if($preview['products']->count() > 50)<p class="im-muted">Les 50 premiers produits sont affichés, sur {{ $preview['products']->count() }}.</p>@endif
 @endif
 <div class="im-actions">
  <form method="post" action="{{ route('projects.products.import.cancel') }}">@csrf @method('DELETE')<x-app-button type="submit" variant="secondary">Annuler</x-app-button></form>
  @unless($preview['errors'])<form method="post" action="{{ route('projects.products.import.confirm') }}">@csrf<x-app-button type="submit" icon="check">Confirmer l’import</x-app-button></form>@endunless
 </div>
</x-app-card>
@endif
@endsection

@push('styles')<style>
.im-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:16px;align-items:start}.im-title{margin:0 0 12px;font-size:16px}.im-list{margin:0 0 16px;padding-left:18px;display:grid;gap:6px;font-size:13px}
.im-form{display:grid;gap:14px;justify-items:start}.im-form label{display:grid;gap:6px;width:100%;font-size:13px;font-weight:600}.im-form input{width:100%;border:1px solid var(--pc-color-border);border-radius:10px;padding:10px;font:inherit;background:var(--pc-color-surface);color:var(--pc-color-text)}
.im-preview{margin-top:16px}.im-muted{color:var(--pc-color-text-muted);font-size:12px}.im-table-wrap{overflow-x:auto;margin-top:12px}.im-table{width:100%;border-collapse:collapse;font-size:13px}.im-table th{text-align:left;padding:9px 12px;background:var(--pc-color-background);color:var(--pc-color-text-muted)}.im-table td{padding:10px 12px;border-top:1px solid var(--pc-color-border)}
.im-actions{display:flex;justify-content:flex-end;gap:10px;margin-top:16px}.im-actions form{margin:0}
@media(max-width:900px){.im-grid{grid-template-columns:1fr}}
</style>@endpush
