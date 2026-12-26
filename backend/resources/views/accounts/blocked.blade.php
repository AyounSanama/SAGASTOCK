{{-- Les comptes dont la porte est fermée en ce moment (5 erreurs de connexion). --}}
@if($blocked->isEmpty())
    <x-app-empty-state title="Aucun compte bloqué" description="Un compte se bloque après 5 erreurs de connexion." icon="lock_open" />
@else
<ul class="audit-list">
    @foreach($blocked as $account)
        <li><span class="material-symbols-outlined is-danger" aria-hidden="true">lock</span>
            <div><strong>{{ $account->name }}</strong><small>{{ $account->roles->first()?->name ?? 'Sans rôle' }} · {{ $account->email }}</small>@if($account->locked_until?->isFuture())<small>@if($account->locked_since)<span>Bloqué depuis le {{ $account->locked_since->local()->format('d/m/Y H:i') }}</span>@else<span>Bloqué</span>@endif</small>@endif @unless($account->is_active)<small>Désactivé</small>@endunless</div>
            @can('setActive', $account)<x-app-action-menu>@include('accounts.actions')</x-app-action-menu>@endcan</li>
    @endforeach
</ul>
@endif
