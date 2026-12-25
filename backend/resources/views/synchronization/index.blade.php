{{-- La page Synchronisation d'une FOSA : ce que les téléphones ont envoyé, et ce qui a été refusé (lot V4). --}}
@extends('layouts.portal')
@section('title', 'Synchronisation · PharmaCare')
@section('page-title', 'Synchronisation')
@php
    $state = $board['state'];
    $tone = ['ok' => 'success', 'late' => 'info', 'never' => 'neutral', 'failed' => 'danger', 'suspended' => 'danger'];
    $refused = $board['refused']->count();
    // « il y a 2 heures ». Une personne qui travaille seulement sur le site n'a pas de téléphone relié.
    $ago = fn ($moment) => $moment ? $moment->locale(app()->getLocale())->diffForHumans() : 'aucun téléphone';
    $when = fn ($moment) => $moment->local()->format('d/m/Y à H:i');
@endphp
@include('dashboard.partials.styles')
@push('styles')<style>
.sync .cd-kpis{margin-top:0}.sync .cd-kpi .cd-badge{margin:10px 0 8px;font-size:15px}.sync .cd-kpi strong.sync-alert{color:var(--pc-status-danger-text)}.sync .cd-kpi strong.small{font-size:20px;line-height:34px}
.sync-stack{display:grid;gap:18px}.sync-list{list-style:none;margin:0;padding:0 18px 8px}.sync-list li{padding:14px 0;border-top:1px solid var(--pc-color-border)}.sync-list strong,.sync-list small{display:block}.sync-list small{color:var(--pc-color-text-muted);margin-top:2px}.sync-list p{margin:8px 0 0;color:var(--pc-status-danger-text);overflow-wrap:anywhere}
.sync-help{margin:0;padding:12px 18px;background:var(--pc-color-surface-subtle);border-top:1px solid var(--pc-color-border);color:var(--pc-color-text-muted);font-size:14px}
.sync .cd-table{min-width:0}@media(max-width:650px){.sync .cd-kpi .cd-badge{font-size:12px;padding:3px 8px}.sync .cd-kpi strong.small{font-size:16px;line-height:1.4}}.sync .cd-table td{overflow-wrap:anywhere}
</style>@endpush
@section('content')
<div class="cd sync">
    <x-app-page-header title="Synchronisation" :description="$board['team'] ? 'Les envois des téléphones de votre FOSA.' : 'Les envois de votre téléphone.'">
        <x-slot:actions><x-app-button :href="route('modules.synchronization')" variant="secondary" icon="refresh">Actualiser</x-app-button></x-slot:actions>
    </x-app-page-header>

    <section class="cd-kpis">
        <article class="cd-kpi"><small>État</small><div><span class="cd-badge {{ $tone[$state['sync_status'] ?? ''] ?? 'neutral' }}">{{ $state['sync_label'] ?? 'En attente de validation' }}</span></div></article>
        <article class="cd-kpi"><small>Dernier contact du téléphone</small><strong class="small">{{ ucfirst($ago($board['last_contact'])) }}</strong>@if($board['last_contact'])<span>{{ $when($board['last_contact']) }}</span>@endif</article>
        <article class="cd-kpi"><small>À corriger</small><strong @class(['sync-alert' => $refused])>{{ $refused }}</strong><span>{{ $board['days'] }} derniers jours</span></article>
        <article class="cd-kpi"><small>Envois reçus</small><strong>{{ $board['received_count'] }}</strong><span>{{ $board['days'] }} derniers jours</span></article>
    </section>

    <div class="sync-stack">
        <section class="cd-card">
            <header><h2>À corriger sur le téléphone</h2></header>
            @if($refused)
                <ul class="sync-list">
                    @foreach($board['refused'] as $row)
                        <li><strong>{{ $row['what'] }}@if($row['subject']) · {{ $row['subject'] }}@endif</strong><small>@if($board['team']){{ $row['who'] }} · @endif{{ $when($row['at']) }}</small>@foreach($row['reasons'] as $reason)<p>{{ $reason }}</p>@endforeach</li>
                    @endforeach
                </ul>
                <p class="sync-help">Sur le téléphone, ouvrez « Synchronisation », puis choisissez Corriger, Renvoyer ou Abandonner.</p>
            @else
                <p class="cd-empty">Aucun envoi refusé.</p>
            @endif
        </section>

        @if($board['team'])
            <section class="cd-card">
                <header><h2>Téléphones de l’équipe</h2></header>
                <div class="cd-scroll"><table class="cd-table">
                    <thead><tr><th>Compte</th><th>Dernier contact</th><th>À corriger</th></tr></thead>
                    <tbody>
                    @foreach($board['accounts'] as $account)
                        <tr>
                            <td><strong>{{ $account['name'] }}</strong><div class="cd-na" style="font-size:13px">{{ $account['role'] }}</div></td>
                            <td>{{ $ago($account['last_contact']) }}</td>
                            <td>@if($account['refused'])<span class="cd-badge danger">{{ $account['refused'] }}</span>@else 0 @endif</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table></div>
            </section>
        @endif

        <section class="cd-card">
            <header><h2>Derniers envois reçus</h2></header>
            @if($board['received']->isEmpty())
                <p class="cd-empty">Aucun envoi reçu ces {{ $board['days'] }} derniers jours.</p>
            @else
                <div class="cd-scroll"><table class="cd-table">
                    <thead><tr><th>Date</th><th>Envoi</th>@if($board['team'])<th>Par</th>@endif</tr></thead>
                    <tbody>
                    @foreach($board['received'] as $row)
                        <tr><td class="cd-na">{{ $when($row['at']) }}</td><td><strong>{{ $row['what'] }}</strong></td>@if($board['team'])<td>{{ $row['who'] }}</td>@endif</tr>
                    @endforeach
                    </tbody>
                </table></div>
            @endif
            <p class="sync-help">Un travail fait sans Internet reste sur le téléphone jusqu’au retour du réseau. Il n’apparaît ici qu’après son envoi.</p>
        </section>
    </div>
</div>
@endsection
