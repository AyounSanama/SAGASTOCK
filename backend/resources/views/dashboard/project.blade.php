{{-- Le tableau de bord de l'Admin Projet (maquette Admin Projet 01). --}}
@extends('layouts.portal')
@section('title', 'Tableau de bord · PharmaCare')
@section('page-title', 'Tableau de bord')
@php
    $stats = $board['stats'];
    $info = $board['project'];
    $tone = ['ok' => 'success', 'late' => 'info', 'never' => 'neutral', 'failed' => 'danger', 'suspended' => 'danger', 'none' => 'neutral'];
    $validationTone = ['validated' => 'success', 'pending' => 'info', 'refused' => 'danger', 'suspended' => 'danger'];
    $generated = \Illuminate\Support\Carbon::parse($board['generated_at'])->local()->locale('fr');
    $months = fn ($value) => $value === null ? '—' : rtrim(rtrim(number_format((float) $value, 2, ',', ''), '0'), ',').' mois';
@endphp
@include('dashboard.partials.styles')
@push('styles')<style>.cd-facts{display:grid;grid-template-columns:auto 1fr;gap:8px 16px;margin:0;padding:0 18px 18px}.cd-facts dt{color:var(--pc-color-text-muted)}.cd-facts dd{margin:0;font-weight:600}</style>@endpush
@section('content')
<div class="cd">
    <header class="cd-head"><h1>{{ $info['name'] }}</h1><p>{{ $info['code'] }} · situation au {{ $generated->translatedFormat('j F Y') }} à {{ $generated->format('H:i') }}</p></header>

    <section class="cd-kpis">
        <article class="cd-kpi"><small>FOSA validées</small><strong>{{ $stats['validated'] }} / {{ $stats['total'] }}</strong><span>{{ $stats['pending'] }} en attente de la Coordination</span></article>
        <article class="cd-kpi"><small>Synchronisation</small><strong>{{ $stats['sync_ok'] }} à jour</strong><span>{{ $stats['sync_problems'] }} à surveiller</span></article>
        <article class="cd-kpi"><small>Comptes actifs</small><strong>{{ $stats['accounts_active'] }}</strong><span>{{ $stats['accounts_to_activate'] }} jamais connecté(s)</span></article>
        <article class="cd-kpi"><small>Liste standard</small><strong>{{ $board['standard_list']['products'] }}</strong><span>{{ $board['standard_list']['status'] === 'published' ? 'produits, version '.$board['standard_list']['version'] : 'Pas encore publiée' }}</span></article>
    </section>

    <div class="cd-grid">
        <div class="cd-col">
            <section class="cd-card">
                <header><h2>Formations sanitaires</h2><a class="cd-btn" href="{{ route('modules.health-facilities') }}">Gérer les FOSA</a></header>
                <div class="cd-scroll"><table class="cd-table" style="min-width:620px">
                    <thead><tr><th>Formation sanitaire</th><th>Niveaux de soins</th><th>Validation</th><th>Dernière synchro</th><th>Synchronisation</th></tr></thead>
                    <tbody>
                    @forelse($board['facilities'] as $facility)
                        <tr>
                            <td><strong>{{ $facility['name'] }}</strong><div class="cd-na" style="font-size:13px">{{ $facility['code'] }}</div></td>
                            <td>{{ $facility['care_levels'] ?? '—' }}</td>
                            <td><span class="cd-badge {{ $validationTone[$facility['validation_status']] ?? 'neutral' }}">{{ $facility['validation_label'] }}</span></td>
                            <td class="cd-na">{{ $facility['last_contact_at'] ? \Illuminate\Support\Carbon::parse($facility['last_contact_at'])->locale('fr')->diffForHumans() : '—' }}</td>
                            <td>@if($facility['sync_status'] !== 'none')<span class="cd-badge {{ $tone[$facility['sync_status']] ?? 'neutral' }}">{{ $facility['sync_label'] }}</span>@else<span class="cd-na">—</span>@endif</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="cd-na">Aucune FOSA déclarée. <a href="{{ route('modules.health-facilities') }}">Déclarer la première</a></td></tr>
                    @endforelse
                    </tbody>
                </table></div>
            </section>
            <section class="cd-card">
                <header><h2>Ruptures et péremptions</h2></header>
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
                                @if($item['action'] === 'facility')<a class="cd-btn" href="{{ route('modules.health-facilities', ['search' => collect($board['facilities'])->firstWhere('id', $item['facility_id'])['name'] ?? '']) }}">Voir</a>
                                @elseif($item['action'] === 'accounts')<a class="cd-btn" href="{{ route('users.index') }}">Voir</a>@else<span></span>@endif
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
            <section class="cd-card">
                <header><h2>Approvisionnement</h2><span>Valeurs du projet</span></header>
                <dl class="cd-facts">
                    <dt>Période de commande</dt><dd>{{ $months($info['order_period_months']) }}</dd>
                    <dt>Délai de livraison</dt><dd>{{ $months($info['delivery_lead_time_months']) }}</dd>
                    <dt>Stock de sécurité</dt><dd>{{ $months($info['safety_stock_months']) }}</dd>
                </dl>
            </section>
            <section class="cd-card">
                <header><h2>Projet</h2><a class="cd-btn" href="{{ route('modules.projects') }}">Voir la fiche</a></header>
                <dl class="cd-facts">
                    <dt>Statut</dt><dd>{{ $info['status_label'] }}</dd>
                    <dt>Bailleurs</dt><dd>{{ collect($info['donors'])->join(', ') ?: '—' }}</dd>
                    <dt>Programmes</dt><dd>{{ collect($info['programs'])->join(', ') ?: '—' }}</dd>
                    <dt>Responsable</dt><dd>{{ $info['responsible_name'] ?: '—' }}</dd>
                </dl>
            </section>
        </div>
    </div>
</div>
@endsection
