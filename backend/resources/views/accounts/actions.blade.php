{{-- Débloquer, désactiver ou réactiver un compte. Visible seulement si on en a le droit (UserPolicy::setActive). --}}
@can('setActive', $account)
    @php($prefix = app(\App\Services\UserScopeService::class)->isPlatform(auth()->user()) ? 'sago.accounts.' : 'coordination.accounts.')
    @if($account->locked_until?->isFuture())
        <form method="post" action="{{ route($prefix.'unlock', $account) }}" data-confirm="Débloquer ce compte ? Vérifiez d’abord que c’est bien cette personne qui le demande.">@csrf<button><span class="material-symbols-outlined" aria-hidden="true">lock_open</span><span>Débloquer</span></button></form>
    @endif
    @if($account->is_active)
        <form method="post" action="{{ route($prefix.'suspend', $account) }}" data-confirm="Désactiver ce compte ? La personne ne pourra plus se connecter.">@csrf<button class="danger"><span class="material-symbols-outlined" aria-hidden="true">block</span><span>Désactiver</span></button></form>
    @else
        <form method="post" action="{{ route($prefix.'reactivate', $account) }}" data-confirm="Réactiver ce compte ?">@csrf<button><span class="material-symbols-outlined" aria-hidden="true">check_circle</span><span>Réactiver</span></button></form>
    @endif
@endcan
