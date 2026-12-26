{{-- LES COMPTES BLOQUÉS : l'interrupteur est allumé tant que le compte est bloqué. L'éteindre le débloque. --}}
<section class="settings-card" id="comptes-bloques">
    <header><span class="material-symbols-outlined" aria-hidden="true">lock</span><div><h2>Comptes bloqués</h2><p>Après 5 erreurs de connexion, un compte reste bloqué. Désactivez le blocage pour que la personne puisse se reconnecter.</p></div></header>
    @if($blockedAccounts->isEmpty())
        <p class="settings-help">Aucun compte bloqué.</p>
    @else
    <ul class="rights-list">
        @foreach($blockedAccounts as $account)
        <li>
            <div><strong data-no-i18n>{{ $account->name }}</strong>
                <small><span>{{ $account->roles->first()?->name ?? 'Sans rôle' }}</span> · <span data-no-i18n>{{ $account->username }}</span></small>
                @if($account->locked_since)<small class="rights-blocked"><span>Bloqué depuis le {{ $account->locked_since->local()->format('d/m/Y H:i') }}</span></small>@endif</div>
            {{-- La lecture seule voit la liste, sans interrupteur. --}}
            @can('setActive', $account)<form method="post" action="{{ route('coordination.accounts.unlock', $account) }}" data-confirm="Débloquer ce compte ? Vérifiez d’abord que c’est bien cette personne qui le demande.">@csrf
                <button class="rights-btn-switch" type="submit" role="switch" aria-checked="true" aria-label="Blocage de {{ $account->name }}" title="Débloquer"><span aria-hidden="true"></span></button></form>@endcan
        </li>
        @endforeach
    </ul>
    @endif
</section>
