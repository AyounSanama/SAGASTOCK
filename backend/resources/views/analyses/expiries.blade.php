{{--
    L'onglet « Péremptions » des analyses : les lots qui périment bientôt et la
    quantité qu'on n'aura sans doute pas le temps d'utiliser.
    Les chiffres viennent de StockAnalysisService.
--}}
@extends('layouts.portal')
@section('title')
Péremptions · PharmaCare
@endsection
@section('page-title')
Analyses
@endsection
@section('content')
<div class="analysis-page">
<x-app-page-header title="Analyses" description="Les lots qui périment bientôt et ce qui risque d’être perdu." />
@include('analyses.partials.top', ['tab' => 'expiries'])

{{-- 1. Les grands chiffres. --}}
<section class="app-kpi-grid" aria-label="Chiffres clés">
    <x-app-kpi-card label="Lots bientôt périmés" :value="$stats['soon']" icon="event" caption="Dans les 90 prochains jours" />
    <x-app-kpi-card label="Unités dans ces lots" :value="\App\Support\Display::quantity($stats['soon_units'])" icon="medication" caption="Encore en stock" />
    <x-app-kpi-card label="Lots à risque" :value="$stats['risk']" icon="warning" tone="red" caption="Trop de stock pour la date" />
    <x-app-kpi-card label="Unités à risque" :value="\App\Support\Display::quantity($stats['risk_units'])" icon="delete_history" tone="red" caption="Sans doute pas utilisées à temps" />
</section>

{{-- 2. Les filtres. --}}
<x-app-filter-bar id="liste" action="{{ route('modules.analyses.expiries') }}" class="analysis-filters" style="margin-top:16px">
    @include('analyses.partials.filters')
    <label>Lots à montrer<select name="status" data-auto-submit><option value="">Tous</option><option value="soon" @selected($filters['status'] === 'soon')>Bientôt périmés</option><option value="risk" @selected($filters['status'] === 'risk')>À risque</option></select></label>
    <label>Produit, code ou lot<input type="search" name="search" data-suggest="stock" value="{{ $filters['search'] }}" maxlength="100"></label>
    <x-slot:actions>
        <x-app-button type="submit" variant="primary" icon="search">Rechercher</x-app-button>
        @if(array_filter($filters))<x-app-button variant="outline" :href="route('modules.analyses.expiries')">Effacer</x-app-button>@endif
    </x-slot:actions>
</x-app-filter-bar>

<p class="analysis-help"><span>Le lot qui périme en premier est utilisé en premier. La quantité à risque est ce qui devrait rester à la date de péremption, avec la consommation moyenne d’aujourd’hui.</span></p>

{{-- 3. Le tableau : la date la plus proche en haut. --}}
@if($rows->isEmpty())
    <x-app-empty-state icon="event_available" :title="array_filter($filters) ? 'Aucun lot trouvé' : 'Aucun lot à surveiller'" :description="array_filter($filters) ? 'Changez ou effacez les filtres.' : 'Aucun lot ne périme bientôt et aucun n’est à risque.'" />
@else
<x-app-data-table label="Lots bientôt périmés ou à risque" min-width="860px">
    <thead><tr><th>Produit</th><th>État</th>@if($manySites)<th>FOSA</th>@endif<th>Lot</th><th>Péremption</th><th class="num">Jours restants</th><th class="num">Quantité</th><th class="num">Quantité à risque</th></tr></thead>
    <tbody>
    @foreach($rows as $row)
        <tr>
            <td><strong>{{ $row['product'] }}</strong><small>{{ $row['code'] }}</small></td>
            <td><span class="analysis-missing">@if($row['at_risk'] > 0)<x-app-badge variant="danger" icon="warning">À risque</x-app-badge>@endif @if($row['soon'])<x-app-badge variant="warning">Bientôt périmé</x-app-badge>@endif @if(! $row['usable'])<x-app-badge>Mis de côté</x-app-badge>@endif</span></td>
            @if($manySites)<td>{{ $row['site'] }}</td>@endif
            <td>{{ $row['batch'] }}@if($row['origin'])<small>{{ $row['origin'] }}</small>@endif</td>
            <td>{{ \Carbon\CarbonImmutable::parse($row['expires_on'])->format('d/m/Y') }}</td>
            <td class="num">{{ $row['days'] }}</td>
            <td class="num">{{ \App\Support\Display::quantity($row['quantity']) }}</td>
            <td class="num">@if($row['at_risk'] !== null){{ \App\Support\Display::quantity($row['at_risk']) }}@else—@if($row['usable'])<small>Pas encore connue</small>@endif @endif</td>
        </tr>
    @endforeach
    </tbody>
</x-app-data-table>
<div class="analysis-foot"><x-app-pagination :paginator="$rows" /></div>
@endif
</div>
@endsection
