{{-- LA PAGE DE CONNEXION : la porte d'entrée du site. Ces textes d'explication ne sont pas envoyés au visiteur. --}}
<!doctype html>
{{-- On dit au navigateur la langue de la page. --}}
<html lang="{{ app()->getLocale() }}" translate="no" class="notranslate">
<head>
    {{-- On accepte tous les caractères, comme é, à et ç. --}}
    <meta charset="utf-8"><x-no-browser-translation /><x-app-icon />
    {{-- La page s'adapte à la taille de l'écran, même sur un téléphone. --}}
    <meta name="viewport" content="width=device-width,initial-scale=1">
    {{-- Le nom écrit sur l'onglet du navigateur. --}}
    <title>{{ __('ui.auth.page_title') }} · PharmaCare</title>
    {{-- Les couleurs et les formes des pages de connexion. --}}
    @include('components.auth-styles')
    {{-- Les couleurs et les outils communs à tout le site. --}}
    @include('components.assets')
    {{-- Microsoft Edge ajoute tout seul un "œil" qui montre le mot de passe : on le cache. --}}
    <style>#password::-ms-reveal{display:none}</style>
    {{-- Le message est déjà écrit en haut de la carte : on ne le répète pas sous la case. --}}
    <style>#login-error{display:none}</style>
</head>
<body class="auth-page">
{{-- La carte blanche au milieu de l'écran. --}}
<main class="auth-card" aria-labelledby="login-title">
    {{-- Le haut de la carte : le logo, le nom et la petite phrase. --}}
    <header class="auth-brand">
        {{-- Le dessin du logo. --}}
        <img class="auth-logo" src="{{ asset('images/pharmacare-logo.png') }}" alt="Logo PharmaCare">
        {{-- Le nom de l'application. --}}
        <h1 id="login-title" class="auth-wordmark"><span>Pharma</span><strong>Care</strong></h1>
        {{-- La petite phrase sous le nom. --}}
        <p>{{ __('ui.tagline') }}</p>
    </header>

    {{-- S'il y a une bonne nouvelle à dire, on l'affiche en vert. --}}
    @if(session('status'))
        <div class="auth-alert auth-alert--success" role="status"><span class="material-symbols-outlined" aria-hidden="true">check_circle</span><span>{{ session('status') }}</span></div>
    @endif
    {{-- S'il y a une erreur, on l'affiche en rouge. --}}
    @if($errors->any())
        <div class="auth-alert auth-alert--error" role="alert"><span class="material-symbols-outlined" aria-hidden="true">error</span><span>{{ $errors->first() }}</span></div>
    @endif

    {{-- Le formulaire. "post" = les réponses voyagent cachées, jamais dans l'adresse de la page. --}}
    <form class="auth-form" method="post" action="{{ route('login.store') }}">
        {{-- Un ticket secret : il prouve que la demande vient bien de notre page. --}}
        @csrf
        {{-- La case pour l'adresse e-mail ou l'identifiant. --}}
        <x-app-input name="login" :label="__('ui.auth.login')" icon="mail" :value="old('login')" required autofocus autocomplete="username" />

        {{-- La case du mot de passe. --}}
        <label class="app-field {{ $errors->has('password') ? 'is-error' : '' }}" for="password">
            {{-- Le titre de la case. L'étoile veut dire "obligatoire". --}}
            <span class="app-field__label">{{ __('ui.auth.password') }} <span class="app-field__required" aria-hidden="true">*</span></span>
            <span class="app-field__control app-field__control--icon">
                {{-- Le dessin du cadenas. --}}
                <span class="material-symbols-outlined" aria-hidden="true">lock</span>
                {{-- type="password" = on voit des points. Un bouton « œil » (ajouté par le script commun) permet de les montrer. --}}
                <input class="app-field__input" id="password" name="password" type="password" required autocomplete="current-password">
            </span>
        </label>

        {{-- La ligne sous le mot de passe. --}}
        <div class="auth-options">
            {{-- Une case à cocher pour rester connecté. --}}
            <label class="auth-remember"><input type="checkbox" name="remember"> <span>{{ __('ui.auth.remember') }}</span></label>
            {{-- Le lien pour ceux qui ont oublié leur mot de passe. --}}
            <a href="{{ route('password.request') }}">{{ __('ui.auth.forgot') }}</a>
        </div>
        {{-- Le bouton qui envoie le formulaire. --}}
        <x-app-button type="submit" icon="login" expanded>{{ __('ui.auth.submit') }}</x-app-button>
    </form>
</main>
</body>
</html>
