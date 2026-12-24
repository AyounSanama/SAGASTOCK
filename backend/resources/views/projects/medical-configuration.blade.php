@extends('layouts.portal')
@section('title', 'Configuration médicale · '.$project->name.' · PharmaCare')
@section('page-title', $canManage ? 'Configuration des projets' : 'Mon projet')
@section('content')
@php
    // Après une erreur, on remet exactement ce qui était coché.
    $retry = $errors->any() && session()->hasOldInput('_medical_form');
    $saved = collect($configuration['levels'])->keyBy('id');
    $levelOf = function (array $node) use ($retry, $saved): array {
        if ($retry) {
            $old = old('levels.'.$node['id'], []);
            return [! empty($old['selected']), $old['target_population_ids'] ?? [], $old['pathologies'] ?? []];
        }
        $level = $saved->get($node['id']);
        return [$level !== null, $level['target_population_ids'] ?? [], collect($level['pathologies'] ?? [])->mapWithKeys(fn ($row) => [$row['pathology_id'] => $row['target_population_ids']])->all()];
    };
    $populationNames = collect($configuration['target_populations'])->pluck('name', 'id');
    $pathologyNames = collect($configuration['pathologies'])->pluck('name', 'id');
@endphp
<x-app-page-header :title="'Configuration médicale — '.$project->name" :description="$project->code.' · Pour chaque niveau de soins : ses populations cibles, puis leurs pathologies.'">
 <x-slot:actions><a class="app-button app-button--secondary" href="{{ route('modules.projects') }}">Retour aux projets</a><a class="app-button app-button--secondary" href="{{ route('projects.standard-list.show', $project) }}">Liste Standard</a></x-slot:actions>
</x-app-page-header>
@if(session('status'))<div class="mc-alert success">{{ session('status') }}</div>@endif
@if($errors->any())<div class="mc-alert error" role="alert"><ul>@foreach(array_unique($errors->all()) as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
@unless($configuration['is_configured'])<div class="mc-alert warning">Configuration incomplète : cochez au moins un niveau de soins, puis au moins une population pour ce niveau.</div>@endunless

@if($canManage)
<form method="post" action="{{ route('projects.medical-configuration.update', $project) }}" data-medical-form>@csrf @method('PUT')
 <input type="hidden" name="_medical_form" value="1">
 {{-- Même si rien n'est coché, le serveur reçoit « levels » et peut l'expliquer. --}}
 <input type="hidden" name="levels[none][selected]" value="">
 <div class="mc-head-row">
  <p class="mc-muted">Cochez les niveaux couverts par le projet. Chaque niveau coché s’ouvre pour choisir ses populations et leurs pathologies.</p>
  @if(auth()->user()->hasPermission('standard_lists.manage'))<x-app-button variant="outline" icon="add" :href="route('projects.medical-references').'#ajouter-un-service'">Ajouter un service</x-app-button>@endif
 </div>
 @foreach($options['care_level_tree'] as $node)
 @php([$checked, $populationIds, $links] = $levelOf($node))
 <section class="mc-level" data-level>
  <label class="mc-level-title"><input type="checkbox" name="levels[{{ $node['id'] }}][selected]" value="1" data-level-toggle @checked($checked)> {{ $node['name'] }}@if($node['organization_id']) <small>Propre à votre organisation</small>@endif</label>
  <div class="mc-level-body" data-level-body @if(! $checked) hidden @endif>
   <h3 class="mc-title">Populations cibles</h3>
   <div class="mc-options">
    @forelse($options['target_populations'] as $population)
    <label class="mc-check"><input type="checkbox" name="levels[{{ $node['id'] }}][target_population_ids][]" value="{{ $population->id }}" data-population @checked(in_array($population->id, $populationIds))> {{ $population->name }}</label>
    @empty<p class="mc-muted">Aucune population cible. <a href="{{ route('projects.medical-references') }}">En ajouter</a></p>@endforelse
   </div>
   <h3 class="mc-title">Pathologies de chaque population</h3>
   @if($options['pathologies']->isEmpty())<p class="mc-muted">Aucune pathologie. <a href="{{ route('projects.medical-references') }}">En ajouter</a></p>@else
   <p class="mc-muted" data-no-population>Cochez d’abord une population.</p>
   <div class="mc-table-wrap" data-pathologies><table class="mc-table"><thead><tr><th>Pathologie</th>@foreach($options['target_populations'] as $population)<th data-column="{{ $population->id }}">{{ $population->name }}</th>@endforeach</tr></thead><tbody>
   @foreach($options['pathologies'] as $pathology)<tr><td>{{ $pathology->name }}</td>@foreach($options['target_populations'] as $population)<td data-column="{{ $population->id }}"><input type="checkbox" aria-label="{{ $node['name'] }} — {{ $pathology->name }} — {{ $population->name }}" name="levels[{{ $node['id'] }}][pathologies][{{ $pathology->id }}][]" value="{{ $population->id }}" @checked(in_array($population->id, $links[$pathology->id] ?? []))></td>@endforeach</tr>@endforeach
   </tbody></table></div>
   @endif
  </div>
 </section>
 @endforeach
 <div class="mc-actions"><x-app-button type="submit" icon="save">Enregistrer la configuration médicale</x-app-button></div>
</form>
@else
@forelse($configuration['levels'] as $level)
<section class="mc-level">
 <div class="mc-level-title">{{ $level['name'] }}</div>
 <div class="mc-level-body">
  @forelse($level['target_population_ids'] as $populationId)
  <div class="mc-row"><strong>{{ $populationNames[$populationId] ?? '' }}</strong><span>{{ collect($level['pathologies'])->filter(fn ($row) => in_array($populationId, $row['target_population_ids']))->map(fn ($row) => $pathologyNames[$row['pathology_id']] ?? '')->filter()->join(', ') ?: 'Aucune pathologie' }}</span></div>
  @empty<p class="mc-muted">Aucune population.</p>@endforelse
 </div>
</section>
@empty<x-app-card><p class="mc-muted">Aucun niveau de soins n’est encore choisi.</p></x-app-card>@endforelse
<p class="mc-muted">Cette configuration est définie par la Coordination.</p>
@endif
@endsection

@push('styles')<style>
.mc-alert{margin:0 0 14px;padding:12px 14px;border-radius:12px;border:1px solid;font-size:13px}.mc-alert.success{background:var(--pc-status-success-bg);border-color:var(--pc-status-success-bg);color:var(--pc-status-success-text)}.mc-alert.error{background:var(--pc-status-danger-bg);border-color:var(--pc-status-danger-bg);color:var(--pc-status-danger-text)}.mc-alert.warning{background:var(--pc-status-info-bg);border-color:var(--pc-color-border);color:var(--pc-status-info-text)}.mc-alert ul{margin:0;padding-left:18px}
.mc-head-row{display:flex;align-items:center;justify-content:space-between;gap:16px;margin-bottom:12px}.mc-head-row .mc-muted{margin:0}
.mc-level{margin-bottom:12px;border:1px solid var(--pc-color-border);border-radius:14px;background:var(--pc-color-surface);overflow:hidden}
.mc-level-title{display:flex;align-items:center;gap:10px;min-height:48px;padding:10px 16px;font-size:15px;font-weight:700}label.mc-level-title{cursor:pointer}.mc-level-title small{color:var(--pc-color-text-muted);font-size:12px;font-weight:400}
.mc-level-body{padding:14px 16px 16px;border-top:1px solid var(--pc-color-border)}.mc-level-body[hidden]{display:none}
.mc-title{margin:0 0 8px;font-size:14px}.mc-muted{margin:0 0 10px;color:var(--pc-color-text-muted);font-size:13px}
.mc-options{display:flex;flex-wrap:wrap;gap:6px 20px;margin-bottom:16px}.mc-check{display:flex;align-items:center;gap:8px;min-height:36px;font-size:13px;cursor:pointer}
.mc-level input[type=checkbox]{flex:0 0 auto;width:17px;height:17px;margin:0;accent-color:var(--pc-color-primary)}
.mc-table-wrap{overflow-x:auto}.mc-table{width:100%;border-collapse:collapse;font-size:13px}.mc-table th,.mc-table td{padding:8px 10px;border-bottom:1px solid var(--pc-color-border);text-align:center;vertical-align:middle}.mc-table th:first-child,.mc-table td:first-child{text-align:left}.mc-table th{font-size:12px;color:var(--pc-color-text-muted);background:var(--pc-color-background)}.mc-table [hidden]{display:none}
.mc-actions{display:flex;justify-content:flex-end;margin-top:16px}
.mc-row{display:flex;justify-content:space-between;gap:12px;padding:8px 0;border-bottom:1px solid var(--pc-color-border);font-size:13px}.mc-row:last-child{border-bottom:0}.mc-row span{color:var(--pc-color-text-muted);text-align:right}
@media(max-width:700px){.mc-head-row{flex-direction:column;align-items:stretch}}
</style>@endpush

@if($canManage)
@push('scripts')<script nonce="{{ Vite::cspNonce() }}">
// Un niveau coché s'ouvre. Une population cochée ouvre sa colonne de pathologies.
document.querySelectorAll('[data-medical-form] [data-level]').forEach(level => {
    const toggle = level.querySelector('[data-level-toggle]');
    const body = level.querySelector('[data-level-body]');
    const table = level.querySelector('[data-pathologies]');
    const hint = level.querySelector('[data-no-population]');
    const refresh = () => {
        body.hidden = !toggle.checked;
        // Niveau décoché : toutes ses cases sont désactivées, pour qu'elles ne partent pas au serveur.
        level.querySelectorAll('[data-population]').forEach(population => { population.disabled = !toggle.checked; });
        let count = 0;
        level.querySelectorAll('[data-population]').forEach(population => {
            const shown = toggle.checked && population.checked;
            if (shown) count++;
            level.querySelectorAll(`[data-column="${population.value}"]`).forEach(cell => {
                cell.hidden = !population.checked;
                const box = cell.querySelector('input');
                // Une case cachée (ou d'un niveau décoché) n'est pas envoyée au serveur.
                if (box) box.disabled = !shown;
            });
        });
        if (table) table.hidden = count === 0;
        if (hint) hint.hidden = count > 0;
    };
    level.addEventListener('change', refresh);
    refresh();
});
</script>@endpush
@endif
