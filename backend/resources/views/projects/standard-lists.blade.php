{{-- Les Listes Standard : une ligne par projet, avec son état et ce qu'il faut faire. --}}
@extends('layouts.portal')
@section('title', 'Listes standard · PharmaCare')
@section('page-title', 'Listes standard')
@section('content')
<x-app-page-header title="Listes standard" :description="$readOnly || $rows->isEmpty() ? 'Une liste par projet : les produits que ses FOSA peuvent utiliser.' : null"><x-slot:actions>@if(config('pharmacare_v1.features.kits') && auth()->user()->hasPermission('kits.manage'))<x-app-button :href="route('modules.kits')" variant="secondary" icon="deployed_code">Kits</x-app-button>@endif</x-slot:actions></x-app-page-header>
@if($rows->isEmpty())
<x-app-card><x-app-empty-state icon="format_list_bulleted" title="Aucun projet" description="Une liste standard appartient toujours à un projet." /></x-app-card>
@else
<div class="lists" data-list>
 @if(!$readOnly)
 {{-- Combien de projets ont déjà une liste en vigueur. --}}
 @php($ready = $rows->whereNotNull('version')->count())
 <p class="lists-summary">@if($ready > 1)<span>{{ $ready }} projets sur {{ $rows->count() }} ont une liste en vigueur.</span>@else<span>{{ $ready }} projet sur {{ $rows->count() }} a une liste en vigueur.</span>@endif</p>
 @endif
 <div class="lists-bar">
  <input type="search" data-list-search placeholder="Chercher un projet" aria-label="Chercher un projet">
  {{-- Un clic montre seulement ces projets. La FOSA n'en a pas besoin. --}}
  @if(!$readOnly)<div class="lists-filters">
   <button class="app-button--filter" type="button" data-list-group="" aria-pressed="true"><span>Tous</span> <span>{{ $rows->count() }}</span></button>
   @foreach(['todo' => 'À revoir', 'none' => 'Sans liste', 'current' => 'À jour'] as $group => $label)
   <button class="app-button--filter" type="button" data-list-group="{{ $group }}" aria-pressed="false"><span>{{ $label }}</span> <span>{{ $rows->where('group', $group)->count() }}</span></button>
   @endforeach
  </div>@endif
 </div>
 {{-- Une carte par état : ce qui demande une action passe en premier. --}}
 @foreach(['todo' => ['À revoir', 'La Coordination doit valider ou mettre à jour ces listes', 'sync_problem'], 'none' => ['Sans liste', 'Leurs FOSA n’ont encore aucun produit', 'playlist_add'], 'current' => [$readOnly ? 'Publiée' : 'À jour', 'Leurs FOSA utilisent cette liste', 'check_circle']] as $group => [$title, $reason, $icon])
 @continue($rows->where('group', $group)->isEmpty())
 <section class="lists-card" data-list-section>
  <h2 class="lists-title is-{{ $group }}"><span class="material-symbols-outlined" aria-hidden="true">{{ $icon }}</span><span>{{ $title }}</span><small>{{ $reason }}</small></h2>
  @foreach($rows->where('group', $group) as $row)
  @php($version = $row['version'])
  @php($facilities = $readOnly ? null : $row['project']->health_facilities_count)
  @php($count = $version?->products_count ?? 0)
  <div class="lists-row" data-list-row data-search="{{ $row['project']->name.' '.$row['project']->code }}" data-groups="{{ $group }}">
   <div class="lists-name"><strong>{{ $row['project']->name }}</strong><small>{{ $row['project']->code }}</small></div>
   <div class="lists-state">
   @switch($row['state'])
    @case('draft')<x-app-badge variant="warning">Brouillon à valider</x-app-badge><small>@if($version)<span>Version {{ $version->version_number }} en vigueur</span>@else<span>Aucune version en vigueur</span>@endif</small>@break
    @case('outdated')<x-app-badge variant="info">À mettre à jour</x-app-badge><small>La configuration du projet a changé</small>@break
    @case('current')<small>Version {{ $version->version_number }}, le {{ $version->published_at?->local()->format('d/m/Y') ?? '—' }}</small>@break
    @case('unconfigured')<small>Projet pas encore configuré</small>@break
   @endswitch
   </div>
   <div class="lists-number">@if($facilities !== null)<strong>{{ $facilities }}</strong><small>FOSA</small>@endif</div>
   <div class="lists-number"><strong>{{ $count }}</strong><small>{{ $count > 1 ? 'produits' : 'produit' }}</small></div>
   {{-- Le bouton dit l'action. Il ouvre la page du projet : rien n'est validé d'ici. --}}
   <div class="lists-action">@if($row['canManage'] && $row['state'] === 'draft')<x-app-button :href="route('projects.standard-list.show', [$row['project'], 'comparer' => 1]).'#brouillon'">Valider</x-app-button>
   @elseif($row['canManage'] && $row['state'] === 'outdated')<x-app-button :href="route('projects.standard-list.show', [$row['project'], 'preparer' => 1])">Mettre à jour</x-app-button>
   @elseif($row['canManage'] && $row['state'] === 'none')<x-app-button variant="secondary" :href="route('projects.standard-list.show', [$row['project'], 'preparer' => 1])">Préparer</x-app-button>
   @elseif($row['canManage'] && $row['state'] === 'unconfigured')<x-app-button variant="secondary" :href="route('projects.medical-configuration', $row['project'])">Configurer</x-app-button>
   @else<x-app-button variant="secondary" :href="route('projects.standard-list.show', $row['project'])">Ouvrir</x-app-button>@endif</div>
  </div>
  @endforeach
 </section>
 @endforeach
 <p class="lists-empty" data-list-empty hidden>Aucun projet dans cette partie.</p>
 <p class="lists-shown" aria-live="polite"><span>Projets affichés :</span> <span data-list-count>{{ $rows->count() }}</span></p>
</div>
<x-list-filter />
@endif
@endsection
@push('styles')<style>
.lists{display:grid;gap:16px;container-type:inline-size}.lists>*{min-width:0}.lists [hidden]{display:none!important}
.lists p{margin:0}.lists-summary{margin-top:-14px!important;color:var(--pc-color-text-muted)}
.lists-bar{display:flex;flex-wrap:wrap;align-items:center;gap:12px}.lists-bar input{flex:1 1 220px;max-width:360px;min-width:0}.lists-filters{display:flex;flex-wrap:wrap;gap:8px}
.lists-card{overflow:hidden;border:1px solid var(--pc-color-border);border-radius:16px;background:var(--pc-color-surface)}
.lists-title{display:flex;flex-wrap:wrap;align-items:center;gap:4px 9px;margin:0;padding:13px 20px;background:var(--pc-color-surface-subtle);font-size:16px}.lists-title small{font-size:14px;font-weight:400;color:var(--pc-color-text-muted)}
.lists-title .material-symbols-outlined{font-size:21px}.is-todo .material-symbols-outlined{color:var(--pc-status-info-text)}.is-none .material-symbols-outlined{color:var(--pc-status-warning-text)}.is-current .material-symbols-outlined{color:var(--pc-status-success-text)}
.lists-row{display:grid;grid-template-columns:minmax(0,1.4fr) minmax(0,1.3fr) 70px 80px 150px;gap:16px;align-items:center;padding:13px 20px;border-top:1px solid var(--pc-color-border)}
.lists-row strong{overflow-wrap:anywhere}.lists-row small{display:block;margin-top:2px;font-size:13px;color:var(--pc-color-text-muted)}.lists-row .app-button{width:100%}
.lists .app-pagination{padding:12px 20px;border-top:1px solid var(--pc-color-border)}.lists-shown,.lists-empty{font-size:14px;color:var(--pc-color-text-muted)}
/* C’est la place de la liste qui compte : le menu ouvert ou fermé la change. */
@container (max-width:620px){.lists-row{grid-template-columns:repeat(2,minmax(0,1fr));gap:10px 14px}.lists-name,.lists-state,.lists-action{grid-column:1/-1}.lists-row>div:empty{display:none}}
</style>@endpush
