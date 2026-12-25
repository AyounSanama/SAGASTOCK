{{-- Les filtres communs aux deux onglets : le projet, la FOSA, l'origine et la période de la moyenne. --}}
@if($projects->count() > 1)
    <label>Projet<select name="project_id" data-auto-submit><option value="">Tous mes projets</option>@foreach($projects as $project)<option value="{{ $project->id }}" @selected($project->id === $filters['project_id'])>{{ $project->name }}</option>@endforeach</select></label>
@endif
@if($sites->count() > 1)
    <label>FOSA<select name="site_id" data-auto-submit><option value="">Toutes mes FOSA</option>@foreach($sites as $site)<option value="{{ $site->id }}" @selected($site->id === $filters['site_id'])>{{ $sites->where('health_facility_id', $site->health_facility_id)->count() > 1 ? $site->placeLabel() : ($site->healthFacility?->name ?? $site->name) }}</option>@endforeach</select></label>
@endif
@if($origins->isNotEmpty())
    <label>ONG/Bailleur<select name="origin_id" data-auto-submit><option value="">Toutes les origines</option>@foreach($origins as $origin)<option value="{{ $origin['id'] }}" @selected($origin['id'] === $filters['origin_id'])>{{ $origin['label'] }}</option>@endforeach</select></label>
@endif
<label>Période de la moyenne<select name="months" data-auto-submit>@foreach(\App\Services\StockAnalysisService::PERIODS as $length)<option value="{{ $length }}" @selected($length === ($filters['months'] ?? \App\Services\StockAnalysisService::MONTHS))>{{ $length }} mois</option>@endforeach</select></label>
