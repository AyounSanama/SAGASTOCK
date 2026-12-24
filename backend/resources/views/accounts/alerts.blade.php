{{-- Ce qui n'est pas normal dans les connexions des 7 derniers jours. --}}
@if($alerts->isEmpty())
    <x-app-empty-state title="Aucune activité suspecte" description="Rien d’anormal dans les connexions des 7 derniers jours." icon="verified_user" />
@else
<ul class="audit-list">
    @foreach($alerts as $alert)
        <li><span class="material-symbols-outlined {{ $alert['level'] === 'danger' ? 'is-danger' : '' }}" aria-hidden="true">{{ $alert['level'] === 'danger' ? 'gpp_maybe' : 'info' }}</span>
            <div><strong>{{ $alert['title'] }}</strong><small>@if($alert['user']){{ $alert['user']->name }} · {{ $alert['user']->email }}@else<span>Adresse IP</span> {{ $alert['ip'] }}@endif</small><small>{{ $alert['detail'] }} · {{ $alert['at']->local()->format('d/m/Y H:i') }}</small></div>
            @if($alert['user'] && auth()->user()->can('setActive', $alert['user']))<x-app-action-menu>@include('accounts.actions', ['account' => $alert['user']])</x-app-action-menu>@endif</li>
    @endforeach
</ul>
@endif
