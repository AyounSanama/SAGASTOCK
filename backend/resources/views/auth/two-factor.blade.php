{{-- LA DEUXIÈME PORTE : le mot de passe est bon, on demande le code du téléphone. --}}
<!doctype html>
<html lang="{{ app()->getLocale() }}" translate="no" class="notranslate">
<head>
    <meta charset="utf-8"><x-no-browser-translation /><x-app-icon />
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>{{ __('ui.auth.code_title') }} · PharmaCare</title>
    @include('components.auth-styles')
    @include('components.assets')
</head>
<body class="auth-page">
<main class="auth-card" aria-labelledby="code-title">
    <header class="auth-brand">
        <img class="auth-logo" src="{{ asset('images/pharmacare-logo.png') }}" alt="Logo PharmaCare">
        <h1 id="code-title" class="auth-wordmark"><span>Pharma</span><strong>Care</strong></h1>
        <p>{{ __('ui.auth.code_help') }}</p>
    </header>
    <form class="auth-form" method="post" action="{{ route('two-factor.verify') }}">
        @csrf
        {{-- one-time-code : le navigateur propose le code reçu, sans l'enregistrer. --}}
        <x-app-input name="code" :label="__('ui.auth.code')" icon="shield_lock" required autofocus autocomplete="one-time-code" maxlength="20" />
        <x-app-button type="submit" icon="login" expanded>{{ __('ui.auth.submit') }}</x-app-button>
    </form>
    {{-- Revenir à la première porte. --}}
    <div class="auth-options" style="margin-top:14px"><a href="{{ route('login') }}">{{ __('ui.auth.back') }}</a></div>
</main>
</body>
</html>
