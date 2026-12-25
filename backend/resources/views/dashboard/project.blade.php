{{-- Le tableau de bord de l'Admin Projet (maquette Admin Projet 01). --}}
@extends('layouts.portal')
@section('title', 'Tableau de bord · PharmaCare')
@section('page-title', 'Tableau de bord')
@php
    $stats = $board['stats'];
    $info = $board['project'];
    $tone = ['ok' => 'success', 'late' => 'info', 'never' => 'neutral', 'failed' => 'danger', 'suspended' => 'danger', 'none' => 'neutral'];
    $validationTone = ['validated' => 'success', 'pending' => 'info', 'refused' => 'danger', 'suspended' => 'danger'];
    $generated = \Illuminate\Support\Carbon::parse($board['generated_at'])->local()->locale(app()->getLocale());
@endphp
@php
    // L'adresse de la page « Analyses », avec les bons filtres. « #liste » : on arrive droit sur la liste.
    $analyses = fn (array $where = []) => fn (string $route, array $query) => route($route, $query + $where).'#liste';
    $stockSites = $stock['sites'][$project->id] ?? collect();
@endphp
@include('dashboard.partials.styles')
@section('content')
<div class="cd">
    <header class="cd-head"><h1>{{ $info['name'] }}</h1><p>{{ $info['code'] }} · situation au {{ $generated->translatedFormat('j F Y') }} à {{ $generated->format('H:i') }}</p></header>

    @if($stock)<section class="cd-kpis three">
        @include('dashboard.partials.stock-kpis', ['figures' => $stock['projects'][$project->id], 'link' => $analyses(['project_id' => $project->id])])
    </section>@endif

    <section class="cd-kpis">
        <article class="cd-kpi"><small>FOSA validées</small><strong>{{ $stats['validated'] }} / {{ $stats['total'] }}</strong><span>{{ $stats['pending'] }} en attente de la Coordination</span></article>
        <article class="cd-kpi"><small>Synchronisation</small><strong>{{ $stats['sync_ok'] }} à jour</strong><span>{{ $stats['sync_problems'] }} à surveiller</span></article>
        <article class="cd-kpi"><small>Comptes actifs</small><strong>{{ $stats['accounts_active'] }}</strong><span>{{ $stats['accounts_to_activate'] }} jamais connecté(s)</span></article>
        <article class="cd-kpi"><small>Liste standard</small><strong>{{ $board['standard_list']['products'] }}</strong><span>{{ $board['standard_list']['status'] === 'published' ? 'produits, version '.$board['standard_list']['version'] : 'Pas encore publiée' }}</span></article>
    </section>

    <div class="cd-grid">
        <div class="cd-col">
            @if($stock && $stockSites->isNotEmpty())
            <section class="cd-card">
                <header><h2>Stock par FOSA</h2><a class="cd-btn" href="{{ route('modules.analyses', ['project_id' => $project->id]) }}">Voir les analyses</a></header>
                <div class="cd-scroll"><table class="cd-table" style="min-width:620px">
                    <thead><tr><th>Formation sanitaire</th><th>Ruptures</th><th>Pré-ruptures</th><th>Lots à risque</th><th>Péremption &lt; 90 jours</th></tr></thead>
                    <tbody>
                    @foreach($stockSites as $row)
                        <tr>
                            <td><strong>{{ $row['site'] }}</strong>@if($row['waiting'] > 0)<small><span>Moyenne pas encore connue :</span> {{ $row['waiting'] }}</small>@endif</td>
                            @include('dashboard.partials.stock-cells', ['figures' => $row, 'link' => $analyses(['project_id' => $project->id, 'site_id' => $row['site_id']])])
                        </tr>
                    @endforeach
                    </tbody>
                </table></div>
            </section>
            @endif
            <section class="cd-card">
                <header><h2>Formations sanitaires</h2><a class="cd-btn" href="{{ route('modules.health-facilities') }}">{{ auth()->user()->hasPermission('health_facilities.manage') ? 'Gérer les FOSA' : 'Voir les FOSA' }}</a></header>
                <div class="cd-scroll"><table class="cd-table" style="min-width:620px">
                    <thead><tr><th>Formation sanitaire</th><th>Niveaux de soins</th><th>Validation</th><th>Dernière synchro</th><th>Synchronisation</th></tr></thead>
                    <tbody>
                    @forelse($board['facilities'] as $facility)
                        <tr>
                            <td><strong>{{ $facility['name'] }}</strong><div class="cd-na" style="font-size:13px">{{ $facility['code'] }}</div></td>
                            <td>{{ $facility['care_levels'] ?? '—' }}</td>
                            <td><span class="cd-badge {{ $validationTone[$facility['validation_status']] ?? 'neutral' }}">{{ $facility['validation_label'] }}</span></td>
                            <td class="cd-na">{{ $facility['last_contact_at'] ? \Illuminate\Support\Carbon::parse($facility['last_contact_at'])->locale(app()->getLocale())->diffForHumans() : '—' }}</td>
                            <td>@if($facility['sync_status'] !== 'none')<span class="cd-badge {{ $tone[$facility['sync_status']] ?? 'neutral' }}">{{ $facility['sync_label'] }}</span>@else<span class="cd-na">—</span>@endif</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="cd-na">Aucune FOSA déclarée. <a href="{{ route('modules.health-facilities') }}">Déclarer la première</a></td></tr>
                    @endforelse
                    </tbody>
                </table></div>
            </section>
        </div>

        <div class="cd-col">
            <section class="cd-card">
                <header><h2>À traiter</h2></header>
                @if($board['todo']->isEmpty())
                    <p class="cd-empty">Rien à traiter pour le moment.</p>
                @else
                    <ul class="cd-todo">
                        @foreach($board['todo'] as $item)
                            <li><span class="cd-dot {{ $item['tone'] }}"></span><div><strong>{{ $item['title'] }}</strong><small>{{ $item['detail'] }}</small></div>
                                @if($item['action'] === 'facility')<a class="cd-btn" href="{{ route('modules.health-facilities', ['search' => collect($board['facilities'])->firstWhere('id', $item['facility_id'])['name'] ?? '']) }}">Voir</a>
                                @elseif($item['action'] === 'accounts')<a class="cd-btn" href="{{ route('users.index') }}">Voir</a>@else<span></span>@endif
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        </div>
    </div>
</div>
@endsection
