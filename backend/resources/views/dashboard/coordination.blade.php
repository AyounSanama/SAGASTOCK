{{-- Le tableau de bord de la Coordination. --}}
@extends('layouts.portal')
@section('title', 'Tableau de bord · PharmaCare')
@section('page-title', 'Tableau de bord')
@php
    $stats = $board['stats'];
    $myCoordination = fn (array $query = []) => route('organizations.missions.show', [$mission->organization_id, $mission, ...$query]);
    $tone = ['ok' => 'success', 'late' => 'info', 'never' => 'neutral', 'failed' => 'danger', 'suspended' => 'danger', 'none' => 'neutral'];
    $generated = \Illuminate\Support\Carbon::parse($board['generated_at'])->local()->locale('fr');
@endphp
@include('dashboard.partials.styles')
@section('content')
<div class="cd">
    <header class="cd-head"><h1>Tableau de bord</h1><p>Situation au {{ $generated->translatedFormat('j F Y') }} à {{ $generated->format('H:i') }}</p></header>

    <section class="cd-kpis">
        @foreach(['Produits en rupture', 'Produits en pré-rupture', 'Lots à risque de péremption'] as $label)
            <article class="cd-kpi na"><small>{{ $label }}</small><strong>—</strong><span>Disponible avec les analyses de base</span></article>
        @endforeach
        <article class="cd-kpi"><small>FOSA validées</small><strong>{{ $stats['validated'] }} / {{ $stats['total'] }}</strong><span>{{ $stats['pending'] }} en attente de validation</span></article>
    </section>

    <div class="cd-grid">
        <div class="cd-col">
            <section class="cd-card">
                <header><h2>Situation par projet</h2><span>FOSA validées / total</span></header>
                <div class="cd-scroll"><table class="cd-table" style="min-width:620px">
                    <thead><tr><th>Projet</th><th>FOSA</th><th>Ruptures</th><th>Pré-ruptures</th><th>Péremption &lt; 2 mois</th><th>Synchronisation</th></tr></thead>
                    <tbody>
                    @forelse($board['projects'] as $project)
                        <tr>
                            <td><strong>{{ $project['code'] }}</strong></td>
                            <td>{{ $project['validated'] }} / {{ $project['total'] }}</td>
                            <td class="cd-na">—</td><td class="cd-na">—</td><td class="cd-na">—</td>
                            <td><span class="cd-badge {{ $tone[$project['sync_status']] ?? 'neutral' }}">{{ $project['sync_label'] }}</span></td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="cd-na">Aucun projet dans cette coordination.</td></tr>
                    @endforelse
                    </tbody>
                </table></div>
                <p class="cd-later" style="padding-top:12px;margin:0">Ruptures, pré-ruptures et péremption : disponibles avec les analyses de base.</p>
            </section>

            <section class="cd-card">
                <header><h2>Synchronisation des FOSA</h2><span>Dernier contact avec le serveur</span></header>
                <div class="cd-scroll"><table class="cd-table" style="min-width:560px">
                    <thead><tr><th>Formation sanitaire</th><th>Projet</th><th>Dernière synchro</th><th>Statut</th></tr></thead>
                    <tbody>
                    @forelse($board['facilities'] as $facility)
                        <tr>
                            <td><strong>{{ $facility['name'] }}</strong><div class="cd-na" style="font-size:13px">{{ $facility['code'] }}</div></td>
                            <td>{{ collect($facility['projects'])->join(', ') ?: '—' }}</td>
                            <td class="cd-na">{{ $facility['last_contact_at'] ? \Illuminate\Support\Carbon::parse($facility['last_contact_at'])->locale('fr')->diffForHumans() : 'jamais' }}</td>
                            <td><span class="cd-badge {{ $tone[$facility['sync_status']] ?? 'neutral' }}">{{ $facility['sync_label'] }}@if($facility['failed_operations']) · {{ $facility['failed_operations'] }} op.@endif</span></td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="cd-na">Aucune FOSA validée.</td></tr>
                    @endforelse
                    </tbody>
                </table></div>
            </section>

            <section class="cd-card">
                <header><h2>Ruptures et pré-ruptures à traiter</h2><span>CMM sur les 3 derniers mois</span></header>
                <p class="cd-later">Disponible avec les analyses de base.</p>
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
            <section class="cd-card">
                <header><h2>Ordonnances avec antipaludique</h2><span>5 dernières semaines</span></header>
                <p class="cd-later">Disponible avec les analyses de base.</p>
            </section>
        </div>
    </div>
</div>
@endsection
