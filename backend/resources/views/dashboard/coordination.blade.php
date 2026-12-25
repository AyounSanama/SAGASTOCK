{{-- Le tableau de bord de la Coordination. --}}
@extends('layouts.portal')
@section('title', 'Tableau de bord · PharmaCare')
@section('page-title', 'Tableau de bord')
@php
    $stats = $board['stats'];
    $myCoordination = fn (array $query = []) => route('organizations.missions.show', [$mission->organization_id, $mission, ...$query]);
    $tone = ['ok' => 'success', 'late' => 'info', 'never' => 'neutral', 'failed' => 'danger', 'suspended' => 'danger', 'none' => 'neutral'];
    $generated = \Illuminate\Support\Carbon::parse($board['generated_at'])->local()->locale(app()->getLocale());
@endphp
@php
    // L'adresse de la page « Analyses », avec les bons filtres. « #liste » : on arrive droit sur la liste.
    $analyses = fn (array $where = []) => fn (string $route, array $query) => route($route, $query + $where).'#liste';
@endphp
@include('dashboard.partials.styles')
@section('content')
<div class="cd">
    <header class="cd-head"><h1>Tableau de bord</h1><p>Situation au {{ $generated->translatedFormat('j F Y') }} à {{ $generated->format('H:i') }}</p></header>

    <section class="cd-kpis">
        @if($stock)@include('dashboard.partials.stock-kpis', ['figures' => $stock['total'], 'link' => $analyses()])@endif
        <article class="cd-kpi"><small>FOSA validées</small><strong>{{ $stats['validated'] }} / {{ $stats['total'] }}</strong><span>{{ $stats['pending'] }} en attente de validation</span></article>
    </section>

    <div class="cd-grid">
        <div class="cd-col">
            <section class="cd-card">
                <header><h2>Situation par projet</h2><span>FOSA validées / total</span></header>
                <div class="cd-scroll"><table class="cd-table" style="min-width:{{ $stock ? 700 : 420 }}px">
                    <thead><tr><th>Projet</th><th>FOSA</th>@if($stock)<th>Ruptures</th><th>Pré-ruptures</th><th>Lots à risque</th><th>Péremption &lt; 90 jours</th>@endif<th>Synchronisation</th></tr></thead>
                    <tbody>
                    @forelse($board['projects'] as $project)
                        <tr>
                            <td><strong>{{ $project['code'] }}</strong>@if(($stock['projects'][$project['id']]['waiting'] ?? 0) > 0)<small><span>Moyenne pas encore connue :</span> {{ $stock['projects'][$project['id']]['waiting'] }}</small>@endif</td>
                            <td>{{ $project['validated'] }} / {{ $project['total'] }}</td>
                            @if($stock)@include('dashboard.partials.stock-cells', ['figures' => $stock['projects'][$project['id']], 'link' => $analyses(['project_id' => $project['id']])])@endif
                            <td><span class="cd-badge {{ $tone[$project['sync_status']] ?? 'neutral' }}">{{ $project['sync_label'] }}</span></td>
                        </tr>
                    @empty
                        <tr><td colspan="{{ $stock ? 7 : 3 }}" class="cd-na">Aucun projet dans cette coordination.</td></tr>
                    @endforelse
                    </tbody>
                </table></div>
            </section>

            <section class="cd-card">
                <header><h2>Synchronisation des FOSA</h2><span>Dernier contact avec le serveur</span></header>
                <div class="cd-scroll"><table class="cd-table" style="min-width:560px">
                    <thead><tr><th>Formation sanitaire</th><th>Projet</th><th>Dernière synchro</th><th>Statut</th></tr></thead>
                    <tbody>
                    @forelse($board['facilities'] as $facility)
                        <tr>
                            <td><strong>{{ $facility['name'] }}</strong><div class="cd-na" style="font-size:13px">{{ $facility['code'] }}</div></td>
                            <td>{{ collect($facility['projects'])->join(', ') ?: '0' }}</td>
                            <td class="cd-na">{{ $facility['last_contact_at'] ? \Illuminate\Support\Carbon::parse($facility['last_contact_at'])->locale(app()->getLocale())->diffForHumans() : 'jamais' }}</td>
                            <td><span class="cd-badge {{ $tone[$facility['sync_status']] ?? 'neutral' }}">{{ $facility['sync_label'] }}@if($facility['failed_operations']) · {{ $facility['failed_operations'] }} op.@endif</span></td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="cd-na">Aucune FOSA validée.</td></tr>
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
                                @if($item['action'] === 'validate')<a class="cd-btn" href="{{ $myCoordination(['tab' => 'pending']) }}">Valider</a>
                                @else<a class="cd-btn" href="{{ $myCoordination(['tab' => 'facilities', 'search' => collect($board['facilities'])->firstWhere('id', $item['facility_id'])['name'] ?? '']) }}">Voir</a>@endif
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        </div>
    </div>
</div>
@endsection
