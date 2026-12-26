{{-- Les Listes Standard : une ligne par projet, avec son état et ce qu'il faut faire. --}}
@extends('layouts.portal')
@section('title', 'Listes standard · PharmaCare')
@section('page-title', 'Listes standard')
@section('content')
<x-app-page-header title="Listes standard" description="Une liste par projet : les produits que ses FOSA peuvent utiliser."><x-slot:actions>@if(config('pharmacare_v1.features.kits') && auth()->user()->hasPermission('kits.manage'))<x-app-button :href="route('modules.kits')" variant="secondary" icon="deployed_code">Kits</x-app-button>@endif</x-slot:actions></x-app-page-header>
@if($rows->isEmpty())
<x-app-card><x-app-empty-state icon="format_list_bulleted" title="Aucun projet" description="Une liste standard appartient toujours à un projet." /></x-app-card>
@else
<div data-list>
 {{-- Les compteurs : un clic montre seulement ces projets. La FOSA n'en a pas besoin. --}}
 @if(!$readOnly)<div class="list-counts">
  <button type="button" data-list-group="" aria-pressed="true"><strong>{{ $rows->count() }}</strong><span>Tous les projets</span></button>
  @foreach(['current' => 'À jour', 'todo' => 'À valider ou à revoir', 'none' => 'Sans liste'] as $group => $label)
  <button type="button" data-list-group="{{ $group }}" aria-pressed="false"><strong>{{ $rows->where('group', $group)->count() }}</strong><span>{{ $label }}</span></button>
  @endforeach
 </div>@endif
 <x-app-card>
  <input class="list-search" type="search" data-list-search placeholder="Chercher un projet" aria-label="Chercher un projet">
  @foreach($rows as $row)
  @php($version = $row['version'])
  <div class="list-row" data-list-row data-search="{{ $row['project']->name.' '.$row['project']->code }}" data-groups="{{ $row['group'] }}">
   <div><strong>{{ $row['project']->name }}</strong><small>{{ $row['project']->code }}</small>@if(!$readOnly)<small>{{ $row['project']->health_facilities_count }} FOSA</small>@endif</div>
   <div>
   @switch($row['state'])
    @case('draft')<x-app-badge variant="warning">Brouillon à valider</x-app-badge><small>@if($version)<span>Version {{ $version->version_number }} en vigueur</span>@else<span>Aucune version en vigueur</span>@endif</small>@break
    @case('outdated')<x-app-badge variant="info">À mettre à jour</x-app-badge><small>La configuration du projet a changé</small>@break
    @case('current')<x-app-badge variant="success">{{ $readOnly ? 'Publiée' : 'À jour' }}</x-app-badge><small>Version {{ $version->version_number }}, le {{ $version->published_at?->local()->format('d/m/Y') ?? '—' }}</small>@break
    @case('unconfigured')<x-app-badge>Sans liste</x-app-badge><small>Projet pas encore configuré</small>@break
    @default<x-app-badge>Sans liste</x-app-badge><small>Ses FOSA n’ont encore aucun produit</small>
   @endswitch
   </div>
   @php($count = $version?->products_count ?? 0)
   <div>@if($count > 1)<span>{{ $count }} produits</span>@else<span>{{ $count }} produit</span>@endif</div>
   {{-- Le bouton dit l'action. Il ouvre la page du projet : rien n'est validé d'ici. --}}
   <div>@if($row['canManage'] && $row['state'] === 'draft')<x-app-button :href="route('projects.standard-list.show', [$row['project'], 'comparer' => 1]).'#brouillon'">Valider</x-app-button>
   @elseif($row['canManage'] && $row['state'] === 'outdated')<x-app-button variant="secondary" :href="route('projects.standard-list.show', [$row['project'], 'preparer' => 1])">Mettre à jour</x-app-button>
   @elseif($row['canManage'] && $row['state'] === 'none')<x-app-button variant="secondary" :href="route('projects.standard-list.show', [$row['project'], 'preparer' => 1])">Préparer</x-app-button>
   @elseif($row['canManage'] && $row['state'] === 'unconfigured')<x-app-button variant="secondary" :href="route('projects.medical-configuration', $row['project'])">Configurer</x-app-button>
   @else<x-app-button variant="secondary" :href="route('projects.standard-list.show', $row['project'])">Ouvrir</x-app-button>@endif</div>
  </div>
  @endforeach
  <p class="list-empty" data-list-empty hidden>Aucun projet trouvé.</p>
  <p class="list-shown" aria-live="polite"><span>Projets affichés :</span> <span data-list-count>{{ $rows->count() }}</span></p>
 </x-app-card>
</div>
<x-list-filter />
@endif
@endsection
@push('styles')<style>[data-list] [hidden]{display:none!important}.list-counts{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:12px;margin-bottom:16px}.list-counts button{text-align:left;padding:14px 16px;border:1px solid var(--pc-color-border);border-radius:14px;background:var(--pc-color-surface);color:var(--pc-color-text);cursor:pointer}.list-counts button[aria-pressed=true]{border-color:var(--pc-color-primary);background:var(--pc-color-primary-soft)}.list-counts strong{display:block;font-size:24px}.list-counts span{font-size:13px;color:var(--pc-color-text-muted)}.list-search{width:100%;max-width:320px;margin-bottom:12px}.list-row{display:grid;grid-template-columns:minmax(0,1.5fr) minmax(0,1.5fr) 110px 150px;gap:14px;align-items:center;padding:13px 0;border-top:1px solid var(--pc-color-border)}.list-row strong{overflow-wrap:anywhere}.list-row small{display:block;margin-top:3px;color:var(--pc-color-text-muted)}.list-row .app-button{width:100%;justify-content:center}.list-shown,.list-empty{margin:12px 0 0;font-size:13px;color:var(--pc-color-text-muted)}@media(max-width:760px){.list-counts{grid-template-columns:repeat(2,minmax(0,1fr))}.list-row{grid-template-columns:minmax(0,1fr) minmax(0,1fr)}}</style>@endpush
