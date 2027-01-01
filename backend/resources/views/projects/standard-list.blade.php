{{-- La Liste Standard d'un projet : d'abord les produits en vigueur, ensuite le reste. --}}
@extends('layouts.portal')
@section('title','Liste standard · '.$project->name)
@section('page-title','Liste standard')
@section('content')
@php
    $readOnly = $readOnlyList ?? false;
    $published = $list?->versions->firstWhere('status', 'published');
    // Un brouillon attend seulement s'il est plus récent que la version en vigueur.
    $draft = $list?->versions->first()?->status === 'draft' ? $list->versions->first() : null;
    $products = $published?->products->sortBy('name') ?? collect();
    // La FOSA ne voit en vigueur que ses articles à elle. Avec plusieurs FOSA, un article retiré partout.
    $gone = $readOnly && $facilities->isNotEmpty() ? $facilities->map(fn ($row) => $row['removed']->pluck('product_id'))->reduce(fn ($all, $ids) => $all === null ? $ids : $all->intersect($ids)) : collect();
    $products = $products->whereNotIn('id', $gone);
    $levelsOf = fn ($product) => $product->standardLinks->pluck('careLevel.name')->filter()->unique()->sort()->values();
    $levels = $products->flatMap($levelsOf)->unique()->sort()->values();
    // Le volet de préparation s'ouvre sur demande, ou tout seul s'il n'y a encore aucune version.
    $preparing = $canManage && ($generated || request()->boolean('preparer') || ! $list?->versions->isNotEmpty() || $errors->any());
@endphp
<div class="std-page">
<x-app-page-header title="Liste standard du projet" :description="$project->name.' · '.$project->code"><x-slot:actions>@if(config('pharmacare_v1.features.kits') && auth()->user()->hasPermission('kits.manage'))<x-app-button :href="route('modules.kits')" variant="secondary" icon="deployed_code">Kits</x-app-button>@endif @if($canManage){{-- Le retour vers les projets ne sert qu'à la Coordination, qui en a plusieurs. --}}<x-app-button variant="secondary" :href="route('modules.standard-lists')">Tous les projets</x-app-button>@unless($preparing)<x-app-button icon="add" :href="route('projects.standard-list.show', [$project, 'preparer' => 1])">Préparer une version</x-app-button>@endunless @endif</x-slot:actions></x-app-page-header>
@if(session('status'))<div class="app-alert app-alert--success" role="status">{{ session('status') }}</div>@endif
@if($errors->any())<div class="app-alert app-alert--danger" role="alert">{{ $errors->first() }}</div>@endif

{{-- 1. L'état d'un coup d'œil. --}}
<p class="std-state">@if($published)<x-app-badge variant="success">En vigueur</x-app-badge> <span>Version {{ $published->version_number }}, publiée le {{ $published->published_at?->local()->format('d/m/Y') ?? '—' }}</span>@else<x-app-badge>Sans liste</x-app-badge>@endif</p>
@if($published)<div class="std-numbers">
 <div><small>Produits</small><strong>{{ $products->count() }}</strong></div>
 <div><small>Niveaux de soins</small><strong>{{ $readOnly ? $levels->count() : $configuration['levels']->count() }}</strong></div>
 @unless($readOnly)<div><small>Pathologies</small><strong>{{ $configuration['pathologies']->count() }}</strong></div>@endunless
</div>@endif
@if($needsRegeneration)<div class="std-card std-info" role="status"><strong>Liste à mettre à jour.</strong> <span>La configuration médicale du projet a changé depuis la publication de la version en vigueur. La liste publiée reste appliquée tant qu’une nouvelle version n’est pas validée.</span></div>@endif

{{-- 2. Le brouillon : ce qui change, puis le bouton pour valider. La FOSA ne le voit jamais. --}}
@if($draft && ! $readOnly)
@php
    $added = $draft->products->whereNotIn('id', $products->pluck('id'))->sortBy('name');
    $removed = $products->whereNotIn('id', $draft->products->pluck('id'));
@endphp
<section class="std-card std-draft" id="brouillon">
 <h2>Version {{ $draft->version_number }} en brouillon</h2>
 <p><span>Produits ajoutés : {{ $added->count() }}.</span> <span>Produits retirés : {{ $removed->count() }}.</span> @if($published)<span>Les FOSA gardent la version {{ $published->version_number }} pour le moment.</span>@else<span>Les FOSA n’ont encore aucune liste.</span>@endif</p>
 <details @if(request()->boolean('comparer')) open @endif><summary>{{ $canManage ? 'Comparer et valider' : 'Voir les changements' }}</summary>
  <div class="std-compare">
  @foreach(['Produits ajoutés' => $added, 'Produits retirés' => $removed] as $title => $changes)
   <div><h3>{{ $title }}</h3>@if($changes->isEmpty())<p>Aucun</p>@else<ul>@foreach($changes as $product)<li><span>{{ trim($product->name.' '.$product->strength) }}</span> <small>{{ $product->code }}</small></li>@endforeach</ul>@endif</div>
  @endforeach
  </div>
  <p>Produits gardés : {{ $draft->products->count() - $added->count() }}.</p>
  @if($canManage)<form method="post" action="{{ route('projects.standard-list.publish',[$project,$list]) }}" data-confirm="Valider cette version ?">@csrf<x-app-button type="submit" variant="success" icon="check">Valider la liste</x-app-button></form>@endif
 </details>
</section>
@endif

{{-- 3. La préparation d'une nouvelle version : seulement pour la Coordination. --}}
@if($preparing)
<section class="std-card" id="preparer">
 <div class="std-line"><h2>Préparer une version</h2>@if($list?->versions->isNotEmpty())<a href="{{ route('projects.standard-list.show',$project) }}">Fermer</a>@endif</div>
 @if($recommended->isNotEmpty())
 <form method="post" action="{{ route('projects.standard-list.save',$project) }}">@csrf @foreach($context as $key=>$value)@if(is_array($value))@foreach($value as $item)<input type="hidden" name="{{ $key }}[]" value="{{ $item }}">@endforeach @else<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endif @endforeach
  <h3>Produits recommandés</h3><p>Décochez ce que le projet ne doit pas utiliser. Rien ne change pour les FOSA avant votre validation.</p>
  <div class="std-fields"><label>Code *<input name="code" value="{{ $list?->code ?? $project->code.'_STD' }}" maxlength="60" pattern="[A-Za-z0-9_\-]+" title="Lettres, chiffres, tiret ou tiret bas" required></label><label>Nom *<input name="name" value="{{ $list?->name ?? 'Liste standard · '.$project->name }}" maxlength="190" required></label></div>
  @foreach($recommended as $product)<label class="std-choice"><input type="checkbox" name="product_ids[]" value="{{ $product->id }}" checked><strong>{{ $product->name }}</strong><span>{{ $product->strength }}</span><span>{{ $product->baseUnit?->name }}</span></label>@endforeach
  <p><x-app-button type="submit" icon="save">Enregistrer en brouillon</x-app-button></p></form>
 @elseif($configuration['levels']->isEmpty())
 <p><strong>Ce projet n’est pas encore configuré.</strong> <span>Choisissez d’abord ses niveaux de soins et ses populations.</span></p>
 <p><x-app-button :href="route('projects.medical-configuration',$project)">Configurer le projet</x-app-button></p>
 @else
 @if($generated)<p role="status"><strong>Aucun produit proposé.</strong> <span>Aucun produit du catalogue n’est encore relié à ces niveaux, populations et pathologies.</span></p>@endif
 <form method="post" action="{{ route('projects.standard-list.generate',$project) }}">@csrf
  <p>PharmaCare lit la <a href="{{ route('projects.medical-configuration',$project) }}">configuration médicale du projet</a> et propose les produits reliés à ces choix.</p>
  @if($options['laboratory_exam']->isNotEmpty())<h3>Examens de laboratoire</h3><div class="std-exams">@foreach($options['laboratory_exam'] as $o)<label><input type="checkbox" name="laboratory_exam_ids[]" value="{{ $o->id }}" @checked(in_array($o->id,$context['laboratory_exam_ids']??[]))><span>{{ $o->name }}</span></label>@endforeach</div>@endif
  <p><x-app-button type="submit" icon="auto_awesome">Proposer les produits</x-app-button></p></form>
 @endif
</section>
@endif

{{-- 4. Les produits en vigueur : ce que les FOSA peuvent utiliser. --}}
<section class="std-card" data-list><h2>Produits en vigueur</h2>
@if($published)
 <div class="std-line"><input type="search" data-list-search placeholder="Chercher un produit" aria-label="Chercher un produit">
 @if($levels->count() > 1)<div class="std-levels"><button class="app-button--filter" type="button" data-list-group="" aria-pressed="true">Tous les niveaux</button>@foreach($levels as $level)<button class="app-button--filter" type="button" data-list-group="{{ $level }}" aria-pressed="false">{{ $level }}</button>@endforeach</div>@endif</div>
 <table class="std-table"><thead><tr><th>Produit</th><th>Conditionnement</th><th>Niveaux de soins</th></tr></thead><tbody>
 @foreach($products as $product)<tr data-list-row data-search="{{ $product->name.' '.$product->strength.' '.$product->code }}" data-groups="{{ $levelsOf($product)->join('|') }}"><td><strong>{{ trim($product->name.' '.$product->strength) }}</strong><small>{{ $product->code }}</small></td><td>{{ $product->packaging ?: '—' }}</td><td>@forelse($levelsOf($product) as $level)<x-app-badge>{{ $level }}</x-app-badge> @empty — @endforelse</td></tr>@endforeach
 </tbody></table>
 <p class="std-muted" data-list-empty hidden>Aucun produit trouvé.</p>
 <p class="std-muted" aria-live="polite"><span>Produits affichés :</span> <span data-list-count>{{ $products->count() }}</span></p>
@else<p>Aucune liste n’est encore publiée pour ce projet.@unless($canManage) La Coordination doit la préparer puis la valider.@endunless</p>@endif
</section>

{{-- 5. Les articles retirés : la FOSA lit les siens, la Coordination ajuste chaque FOSA. --}}
@if($readOnly)
@foreach($facilities->filter(fn ($row) => $row['removed']->isNotEmpty()) as $row)
<section class="std-card"><h2>Articles retirés pour cette FOSA</h2><p><span>{{ $row['name'] }}</span> · <span>La Coordination les a retirés. Vous pouvez finir ce qui reste en stock, mais plus en recevoir.</span></p>
 @foreach($row['removed'] as $item)<p class="std-removed"><strong>{{ $item['name'] }}</strong> <small>{{ $item['code'] }}</small><br><span>Motif :</span> <span>{{ $item['reason'] }}</span>@if((((array) $row['stock'])[$item['product_id']] ?? 0) > 0)<br><span>En stock :</span> <span>{{ \App\Support\Display::quantity(((array) $row['stock'])[$item['product_id']]) }}</span>@endif</p>@endforeach
</section>
@endforeach
@elseif($published)
<section class="std-card" id="fosa"><h2>Par FOSA</h2>
 <p>Chaque FOSA utilise la liste du projet. Un article peut être retiré pour une seule FOSA.</p>
 @forelse($facilities as $row)<div class="std-fosa"><div><strong>{{ $row['name'] }}</strong><small>{{ $row['code'] }}</small></div><div>@if($row['removed']->isEmpty())<span class="std-muted">Toute la liste</span>@else<x-app-badge variant="warning">{{ $row['removed']->count() }} article(s) retiré(s)</x-app-badge>@endif</div><x-app-button variant="secondary" :href="route('projects.standard-list.facility', [$project, $row['id']])">{{ $canManage ? 'Ajuster' : 'Voir' }}</x-app-button></div>
 @empty<p>Aucune FOSA dans ce projet.</p>@endforelse
</section>
@endif

{{-- 6. Le reste, replié. --}}
@unless($readOnly)
<details class="std-card"><summary>D’où vient cette liste</summary>
 <p>PharmaCare propose les produits reliés à la configuration médicale du projet, telle qu’elle est aujourd’hui.</p>
 @forelse($configuration['levels'] as $level)
 <p><strong>{{ $level['name'] }}</strong><br><span>{{ $configuration['target_populations']->whereIn('id', $level['target_population_ids'])->pluck('name')->join(', ') ?: 'Aucune population' }}</span><br><span>{{ $configuration['pathologies']->whereIn('id', collect($level['pathologies'])->pluck('pathology_id'))->pluck('name')->join(', ') ?: 'Aucune pathologie' }}</span></p>
 @empty<p>Ce projet n’est pas encore configuré.</p>@endforelse
</details>
@if($list?->versions->isNotEmpty())<details class="std-card"><summary>Historique des versions</summary>
 @foreach($list->versions as $version)<p class="std-version"><strong>Version {{ $version->version_number }}</strong> <x-app-badge :variant="match($version->status) { 'published' => 'success', 'draft' => 'warning', default => 'neutral' }">{{ match($version->status) { 'published' => 'En vigueur', 'draft' => 'Brouillon', default => 'Remplacée' } }}</x-app-badge> <span>{{ $version->products->count() }} produit(s)</span></p>@endforeach
</details>@endif
@endunless
</div>
<x-list-filter />
@endsection
@push('styles')<style>.std-page{display:grid;gap:16px}.std-page [hidden]{display:none!important}.std-page .app-page-header{margin-bottom:0}.std-page p{margin:0 0 12px}.std-page h2{margin:0 0 8px;font-size:18px}.std-page h3{margin:12px 0 8px;font-size:15px}.std-page .std-state{margin:0}.std-page>*{min-width:0}.std-card{background:var(--pc-color-surface);border:1px solid var(--pc-color-border);border-radius:16px;padding:18px 20px}.std-info{background:var(--pc-status-info-bg);color:var(--pc-status-info-text)}.std-draft{border-color:var(--pc-status-warning-text);background:var(--pc-status-warning-bg)}.std-draft h2{color:var(--pc-status-warning-text)}.std-page summary{cursor:pointer;font-weight:700}.std-page details[open]>summary{margin-bottom:12px}.std-numbers{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px}.std-numbers>div{background:var(--pc-color-surface);border:1px solid var(--pc-color-border);border-radius:14px;padding:12px 16px}.std-numbers small,.std-muted,.std-table small,.std-compare small{color:var(--pc-color-text-muted)}.std-numbers strong{display:block;font-size:22px}.std-line{display:flex;flex-wrap:wrap;gap:12px;align-items:center;justify-content:space-between;margin-bottom:12px}.std-line input{width:100%;max-width:300px}.std-levels{display:flex;flex-wrap:wrap;gap:8px}.std-compare{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:16px}.std-compare ul{margin:0 0 12px;padding-left:18px}.std-fields{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px;margin-bottom:12px}.std-fields input{width:100%}.std-choice{display:grid;grid-template-columns:30px minmax(0,1fr) 120px 120px;gap:12px;padding:12px 0;border-bottom:1px solid var(--pc-color-border);align-items:center}.std-exams{max-height:190px;overflow:auto;border:1px solid var(--pc-color-border);border-radius:12px;padding:10px;margin-bottom:12px}.std-exams label{display:flex;gap:9px;padding:7px}.std-table{width:100%;min-width:520px;border-collapse:collapse}.std-table th{font-size:12px;text-align:left;color:var(--pc-color-text-muted);background:var(--pc-color-surface-subtle)}.std-table th,.std-table td{padding:11px 12px;border-bottom:1px solid var(--pc-color-border)}.std-table small{display:block}.std-muted{font-size:13px}.std-fosa{display:grid;grid-template-columns:minmax(0,1.5fr) minmax(0,1fr) auto;gap:14px;align-items:center;padding:12px 0;border-top:1px solid var(--pc-color-border)}.std-fosa small{display:block;color:var(--pc-color-text-muted)}.std-removed{padding-top:10px;border-top:1px solid var(--pc-color-border)}.std-page .std-card>p:last-child{margin-bottom:0}@media(max-width:700px){.std-fosa{grid-template-columns:minmax(0,1fr) auto}.std-fosa>div:nth-child(2){grid-row:2;grid-column:1/-1}.std-fields,.std-compare{grid-template-columns:1fr}.std-choice{grid-template-columns:30px minmax(0,1fr)}}</style>@endpush
