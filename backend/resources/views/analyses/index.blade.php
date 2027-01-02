{{--
    La page « Analyses » : pour chaque produit, combien on en donne par mois,
    pour combien de mois il en reste, ce qui manque, ce qui est en trop, et
    quand arrive la prochaine livraison.
    Les chiffres viennent de StockAnalysisService.
--}}
@extends('layouts.portal')
@section('title')
Analyses · PharmaCare
@endsection
@section('page-title')
Analyses
@endsection
@section('content')
@php
    // La couleur de chaque état.
    $colors = ['stockout' => 'danger', 'low' => 'danger', 'empty' => 'neutral', 'overstock' => 'info', 'dormant' => 'info', 'waiting' => 'neutral', 'unused' => 'neutral', 'ok' => 'success'];
    // Le nom d'un mois, dans la langue de la personne.
    $monthName = fn ($month) => $month->locale(app()->getLocale())->isoFormat('MMMM YYYY');
    // Une date écrite comme ici : 22/12/2026.
    $day = fn (?string $date) => $date ? \Carbon\CarbonImmutable::parse($date)->format('d/m/Y') : '—';
    // Où en est la commande : le mot et sa couleur.
    $deliveryStates = ['late' => ['Livraison en retard', 'danger'], 'waiting' => ['Commande en route', 'success'], 'planned' => ['Commande prévue', 'neutral'], 'received' => ['Commande arrivée', 'success'], 'unknown' => ['Date de commande à renseigner', 'warning']];
    $toFill = $deliveries->filter(fn ($plan) => $plan['missing'] !== [])->count();
@endphp
<div class="analysis-page">
<x-app-page-header title="Analyses" description="Ce que vous donnez par mois, ce qu’il reste, ce qui manque et ce qui est en trop." />
@include('analyses.partials.top', ['tab' => 'stock'])

{{-- 1. Les grands chiffres. --}}
<section class="app-kpi-grid" aria-label="Chiffres clés">
    <x-app-kpi-card label="Produits suivis" :value="$stats['products']" icon="medication" :caption="$manySites ? 'Comptés dans chaque FOSA' : null" />
    <x-app-kpi-card label="Produits en rupture" :value="$stats['stockouts']" icon="error" tone="red" caption="Produits remis, plus rien en stock" />
    <x-app-kpi-card label="Pré-ruptures" :value="$stats['low']" icon="warning" caption="Le stock finira avant la livraison" />
    <x-app-kpi-card label="Livraisons en retard" :value="$stats['late']" icon="local_shipping" tone="red" caption="Commandes toujours attendues" />
    <x-app-kpi-card label="Surstocks" :value="$stats['overstock']" icon="inventory_2" tone="blue" caption="Plus de stock que nécessaire" />
    <x-app-kpi-card label="Produits dormants" :value="$stats['dormant']" icon="bedtime" tone="blue" caption="En stock, aucune remise depuis 3 mois" />
    <x-app-kpi-card label="Autres stocks vides" :value="$stats['empty']" icon="inbox" caption="Sans consommation moyenne" />
    <x-app-kpi-card label="Moyennes pas encore connues" :value="$stats['waiting']" icon="hourglass_empty" tone="blue" caption="Il faut un mois entier" />
</section>

{{-- 2. Les livraisons. Beaucoup de FOSA : la liste reste fermée, sauf s'il y a un retard. --}}
@if($deliveries->isNotEmpty())
<details class="analysis-deliveries" @if($deliveries->count() <= 5 || $stats['late'] > 0) open @endif>
<summary>Prochaines livraisons</summary>
<x-app-data-table label="Prochaines livraisons" min-width="860px">
    <thead><tr><th>FOSA</th><th>Dernière commande</th><th>Livraison prévue</th><th>Commande</th><th>À renseigner</th></tr></thead>
    <tbody>
    @foreach($deliveries as $plan)
        <tr>
            <td><strong>{{ $plan['facility']?->name ?? '—' }}</strong></td>
            <td>{{ $plan['state'] === 'planned' ? '—' : $day($plan['ordered_on']) }}@if($plan['received_on'])<small><span>Arrivée le</span> {{ $day($plan['received_on']) }}</small>@endif</td>
            <td>{{ $day($plan['expected_on']) }}@if($plan['state'] !== 'waiting' && $plan['state'] !== 'late' && $plan['next_order_on'])<small><span>Prochaine commande le</span> {{ $day($plan['next_order_on']) }}</small>@endif</td>
            <td>
                <x-app-badge :variant="$deliveryStates[$plan['state']][1]">{{ $deliveryStates[$plan['state']][0] }}</x-app-badge>
                @if($plan['late_days'] > 0)<small><span>En retard de</span> {{ $plan['late_days'] }} <span>{{ $plan['late_days'] > 1 ? 'jours' : 'jour' }}</span></small>@endif
                @if($plan['order_overdue_days'] > 0)<small><span>Commande suivante à faire depuis</span> {{ $plan['order_overdue_days'] }} <span>{{ $plan['order_overdue_days'] > 1 ? 'jours' : 'jour' }}</span></small>@endif
            </td>
            <td>@if($plan['missing'] === [])<span>Rien à compléter</span>@else<span class="analysis-missing">@foreach($plan['missing'] as $label)<span>{{ $label }}</span>@endforeach</span>@endif</td>
        </tr>
    @endforeach
    </tbody>
</x-app-data-table>
@if($toFill > 0)<p class="analysis-help"><span>Sans ces informations, les pré-ruptures, les surstocks et les commandes exceptionnelles ne peuvent pas être calculés. Le Projet les remplit dans la fiche de la FOSA.</span> @if($canEditFacility)<x-app-button variant="outline" icon="open_in_new" :href="route('modules.health-facilities')">Ouvrir les FOSA</x-app-button>@endif</p>@endif
</details>
@endif

{{-- 3. Les filtres. --}}
<x-app-filter-bar id="liste" action="{{ route('modules.analyses') }}" class="analysis-filters">
    @include('analyses.partials.filters')
    <label>État<select name="status" data-auto-submit><option value="">Tous les états</option>@foreach($statuses as $code => $label)<option value="{{ $code }}" @selected($code === $filters['status'])>{{ $label }}</option>@endforeach</select></label>
    <label>Produit ou code<input type="search" name="search" data-suggest="stock-products" value="{{ $filters['search'] }}" maxlength="100"></label>
    <x-slot:actions>
        <x-app-button type="submit" variant="primary" icon="search">Rechercher</x-app-button>
        @if(array_filter($filters))<x-app-button variant="outline" :href="route('modules.analyses')">Effacer</x-app-button>@endif
    </x-slot:actions>
</x-app-filter-bar>

<p class="analysis-help"><span>Moyenne calculée sur les mois finis :</span> <strong>{{ count($months) > 3 ? $monthName($months[0]).' – '.$monthName(end($months)) : collect($months)->map($monthName)->join(', ') }}</strong>. <span>Les jours de rupture sont comptés sur les mêmes mois.</span> <span>Le stock montré est celui d’aujourd’hui.</span>@if($filters['origin_id']) <span>Avec ce filtre, on compte seulement les boîtes de cette origine.</span> <span>Un produit peut donc être en rupture ici et rester disponible avec une autre origine.</span>@endif @if($filters['months']) <span>Les ruptures et les produits dormants gardent la règle des 3 mois.</span>@endif @if($stats['dormant'] > 0) <span>Part des dormants dans les produits en stock :</span> <strong>{{ \App\Support\Display::quantity($stats['dormant_share']) }} %</strong>.@endif</p>

{{-- 4. Le tableau : le plus urgent en haut. --}}
@if($rows->isEmpty())
    <x-app-empty-state icon="monitoring" :title="array_filter($filters) ? 'Aucun produit trouvé' : 'Aucun produit à analyser'" :description="array_filter($filters) ? 'Changez ou effacez les filtres.' : 'Les produits apparaîtront après la première entrée en stock.'" />
@else
<x-app-data-table label="Analyses par produit" min-width="960px">
    <thead><tr><th>Produit</th><th>État</th>@if($manySites)<th>FOSA</th>@endif<th class="num">Consommation moyenne par mois</th><th class="num">Stock utilisable</th><th class="num">Mois de stock</th><th class="num">Commande exceptionnelle</th><th class="num">Jours de rupture</th></tr></thead>
    <tbody>
    @foreach($rows as $row)
        <tr>
            <td><strong>{{ $row['product'] }}</strong><small>{{ $row['code'] }}</small></td>
            <td><x-app-badge :variant="$colors[$row['status']]" :icon="$row['status'] === 'low' ? 'warning' : null">{{ $statuses[$row['status']] }}</x-app-badge>@if($row['since'])<small><span>Depuis le</span> {{ \Carbon\CarbonImmutable::parse($row['since'])->format('d/m/Y') }}@if($row['since_days'] > 0) · {{ $row['since_days'] }} <span>{{ $row['since_days'] > 1 ? 'jours' : 'jour' }}</span>@endif</small>@endif</td>
            @if($manySites)<td>{{ $row['site'] }}</td>@endif
            <td class="num">@if($row['average'] === null)<span title="Il faut un mois entier">—</span>@else{{ \App\Support\Display::quantity(round($row['average'], $row['average'] < 10 ? 1 : 0)) }}@if($row['months'] < count($months))<small><span>Calculé sur</span> {{ $row['months'] }} <span>mois</span></small>@endif @endif</td>
            <td class="num">{{ \App\Support\Display::quantity($row['stock']) }}</td>
            <td class="num">{{ $row['coverage'] === null ? '—' : \App\Support\Display::quantity($row['coverage']) }}</td>
            <td class="num">{{ $row['exceptional_order'] === null ? '—' : \App\Support\Display::quantity($row['exceptional_order']) }}</td>
            <td class="num">{{ $row['stockout_days'] ?? '—' }}</td>
        </tr>
    @endforeach
    </tbody>
</x-app-data-table>
<div class="analysis-foot"><x-app-pagination :paginator="$rows" /></div>
@endif
</div>
@endsection
