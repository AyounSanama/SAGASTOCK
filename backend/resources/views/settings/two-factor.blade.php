{{-- LA DOUBLE AUTHENTIFICATION : l'allumer, garder ses codes de secours, l'éteindre. --}}
<section class="settings-card" id="securite">
    <header><span class="material-symbols-outlined" aria-hidden="true">shield_lock</span><div><h2>Double authentification</h2><p>En plus du mot de passe, un code à 6 chiffres affiché sur votre téléphone est demandé à la connexion.</p></div></header>
    <p><span class="app-badge {{ $user->hasTwoFactor() ? 'app-badge--success' : 'app-badge--info' }}">{{ $user->hasTwoFactor() ? 'Activée' : 'Désactivée' }}</span></p>

    @if($recoveryCodes)
        {{-- Montrés une seule fois. Ils servent si le téléphone est perdu. --}}
        <div class="settings-block" role="status">
            <h3>Vos codes de secours</h3>
            <p class="settings-help">Notez-les maintenant dans un endroit sûr : ils ne seront plus affichés. Chaque code sert une seule fois, si vous perdez votre téléphone.</p>
            <ul class="settings-codes" data-no-i18n>@foreach($recoveryCodes as $code)<li>{{ $code }}</li>@endforeach</ul>
        </div>
    @endif

    @if($pending)
        {{-- Étape 2 : photographier le dessin, puis écrire le premier code. --}}
        <div class="settings-block">
            <p>1. Ouvrez une application de codes sur votre téléphone (Google Authenticator, Microsoft Authenticator…).</p>
            <p>2. Photographiez ce dessin avec cette application, ou recopiez la clé.</p>
            <div class="settings-qr" role="img" aria-label="QR code de la double authentification">{!! $qrCode !!}</div>
            <p class="settings-key" data-no-i18n>{{ trim(chunk_split($user->two_factor_secret, 4, ' ')) }}</p>
            <p>3. Écrivez le code à 6 chiffres affiché par l’application.</p>
            <form class="settings-row" method="post" action="{{ route('settings.two-factor.confirm') }}">
                @csrf
                <x-app-input name="code" label="Code à 6 chiffres" icon="pin" required inputmode="numeric" autocomplete="one-time-code" maxlength="7" />
                <x-app-button type="submit" icon="check">Activer</x-app-button>
            </form>
            <form method="post" action="{{ route('settings.two-factor.disable') }}">@csrf @method('DELETE')<x-app-button type="submit" variant="secondary">Annuler</x-app-button></form>
        </div>
    @elseif(! $user->hasTwoFactor())
        {{-- Étape 1 : prouver que c'est bien nous. --}}
        <form class="settings-row settings-block" method="post" action="{{ route('settings.two-factor.start') }}">
            @csrf
            <x-app-input name="current_password" id="start-password" type="password" label="Mot de passe actuel" icon="lock" required autocomplete="current-password" />
            <x-app-button type="submit" icon="shield_lock">Activer la double authentification</x-app-button>
        </form>
    @else
        {{-- Déjà active : refaire des codes de secours, ou l'éteindre. --}}
        <form class="settings-row settings-block" method="post" action="{{ route('settings.two-factor.recovery') }}">
            @csrf
            <x-app-input name="current_password" id="recovery-password" type="password" label="Mot de passe actuel" icon="lock" required autocomplete="current-password" />
            <x-app-button type="submit" variant="secondary" icon="refresh">Créer de nouveaux codes de secours</x-app-button>
        </form>
        @if($application['two_factor_required'] === '1')
            <p class="settings-help settings-block">La double authentification est obligatoire pour toute l’application.</p>
        @else
        <form class="settings-row settings-block" method="post" action="{{ route('settings.two-factor.disable') }}">
            @csrf @method('DELETE')
            <x-app-input name="current_password" id="disable-password" type="password" label="Mot de passe actuel" icon="lock" required autocomplete="current-password" />
            <x-app-input name="code" id="disable-code" label="Code à 6 chiffres" icon="pin" required autocomplete="one-time-code" maxlength="20" />
            <x-app-button type="submit" variant="danger">Désactiver</x-app-button>
        </form>
        @endif
    @endif
</section>
