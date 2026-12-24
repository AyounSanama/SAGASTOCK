{{-- « Mon projet » : la fiche du projet de l'Admin Projet, en lecture. --}}
@extends('layouts.portal')
@section('title', $project->name.' · PharmaCare')
@section('page-title', 'Mon projet')
@php
    $stats = $board['stats'];
    $months = fn ($value) => $value === null ? '—' : rtrim(rtrim(number_format((float) $value, 2, ',', ''), '0'), ',').' mois';
    $date = fn ($value) => $value ? \Illuminate\Support\Carbon::parse($value)->format('d/m/Y') : '—';
@endphp
@push('styles')<style>
.mp-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:18px;align-items:start}
.mp-card{background:var(--pc-color-surface);border:1px solid var(--pc-color-border);border-radius:14px;padding:18px}
.mp-card h2{margin:0 0 12px;font-size:16px}
.mp-facts{display:grid;grid-template-columns:minmax(140px,auto) 1fr;gap:9px 16px;margin:0}.mp-facts dt{color:var(--pc-color-text-muted)}.mp-facts dd{margin:0;font-weight:600}
.mp-chips{display:flex;flex-wrap:wrap;gap:6px}.mp-chip{padding:4px 10px;border-radius:999px;background:var(--pc-color-surface-subtle);border:1px solid var(--pc-color-border);font-size:13px}
.mp-level{padding:10px 0;border-top:1px solid var(--pc-color-border)}.mp-level:first-of-type{border-top:0}.mp-level strong{display:block;margin-bottom:6px}
.mp-note{color:var(--pc-color-text-muted);font-size:13px;margin:12px 0 0}
@media(max-width:900px){.mp-grid{grid-template-columns:1fr}}
</style>@endpush
@section('content')
@include('projects.partials.project-admin-tabs', ['activeTab' => 'project'])
<x-app-page-header :title="$project->name" :description="$project->code.' · '.$project->status_label" />

<div class="mp-grid">
    <section class="mp-card">
        <h2>Informations</h2>
        <dl class="mp-facts">
            <dt>Type</dt><dd>{{ $project->type_label }}</dd>
            <dt>Dates</dt><dd>{{ $date($project->starts_on) }} → {{ $date($project->ends_on) }}</dd>
            <dt>Responsable</dt><dd>{{ $project->responsible_name ?: '—' }}</dd>
            <dt>Contact</dt><dd>{{ $project->responsible_contact ?: '—' }}</dd>
            <dt>Mise en œuvre</dt><dd>{{ $project->implementing_partner ?: '—' }}</dd>
        </dl>
    </section>

    <section class="mp-card">
        <h2>Bailleurs et programmes</h2>
        <dl class="mp-facts">
            <dt>Bailleurs</dt><dd>@forelse($project->donors as $donor)<span class="mp-chip">{{ $donor->name }}</span> @empty — @endforelse</dd>
            <dt>Programmes</dt><dd>@forelse($project->programs as $program)<span class="mp-chip">{{ $program->name }}</span> @empty — @endforelse</dd>
            <dt>Code bailleur</dt><dd>{{ $project->donor_reference_code ?: '—' }}</dd>
            <dt>Code Ministère</dt><dd>{{ $project->moh_program_code ?: '—' }}</dd>
        </dl>
    </section>

    <section class="mp-card">
        <h2>Approvisionnement</h2>
        <dl class="mp-facts">
            <dt>Période de commande</dt><dd>{{ $months($project->order_period_months) }}</dd>
            <dt>Délai de livraison</dt><dd>{{ $months($project->delivery_lead_time_months) }}</dd>
            <dt>Stock de sécurité</dt><dd>{{ $months($project->safety_stock_months) }}</dd>
        </dl>
        <p class="mp-note">Valeurs proposées par défaut à chaque nouvelle FOSA du projet.</p>
    </section>

    <section class="mp-card">
        <h2>Formations sanitaires</h2>
        <dl class="mp-facts">
            <dt>Validées</dt><dd>{{ $stats['validated'] }} / {{ $stats['total'] }}</dd>
            <dt>En attente</dt><dd>{{ $stats['pending'] }}</dd>
            <dt>Refusées</dt><dd>{{ $stats['refused'] }}</dd>
            <dt>Comptes actifs</dt><dd>{{ $stats['accounts_active'] }}</dd>
        </dl>
        <p class="mp-note"><a href="{{ route('modules.health-facilities') }}">Voir les FOSA</a> · <a href="{{ route('users.index') }}">Voir les comptes</a></p>
    </section>

    <section class="mp-card" style="grid-column:1/-1">
        <h2>Configuration médicale</h2>
        @if(! $medical['is_configured'])
            <p class="mp-note" style="margin:0">La Coordination n’a pas encore choisi les niveaux de soins, populations et pathologies du projet.</p>
        @else
            @foreach($medical['levels'] as $level)
                <div class="mp-level">
                    <strong>{{ $level['name'] }}</strong>
                    <div class="mp-chips">
                        @foreach($medical['target_populations']->whereIn('id', $level['target_population_ids']) as $population)<span class="mp-chip">{{ $population->name }}</span>@endforeach
                    </div>
                    <div class="mp-chips" style="margin-top:6px">
                        @foreach($level['pathologies'] as $row)<span class="mp-chip">{{ collect($medical['pathologies'])->firstWhere('id', $row['pathology_id'])['name'] ?? '' }}</span>@endforeach
                    </div>
                </div>
            @endforeach
            <p class="mp-note">Choisie par la Coordination ; elle sert à préparer la Liste standard.</p>
        @endif
    </section>
</div>
@endsection
