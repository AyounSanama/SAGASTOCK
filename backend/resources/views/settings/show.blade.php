{{-- LA PAGE PARAMÈTRES : apparence, langue, double authentification et réglages de toute l'application. --}}
@extends('layouts.portal')
@section('title', 'Paramètres · PharmaCare')
@section('page-title', __('Paramètres'))
@section('content')
@php($themes = ['light' => ['Clair', 'light_mode'], 'dark' => ['Sombre', 'dark_mode'], 'system' => ['Comme l’appareil', 'devices']])
@include('settings.switch-styles')
<div class="settings-page">
    <x-app-page-header title="Paramètres" description="Choisissez l’apparence, la langue et la sécurité de votre compte." />

    {{-- Les messages : en vert si c'est bon, en rouge s'il y a une erreur. --}}
    @if(session('status'))<div class="settings-alert" role="status"><span class="material-symbols-outlined" aria-hidden="true">check_circle</span><span>{{ session('status') }}</span></div>@endif
    @if($errors->any())<div class="settings-alert settings-alert--error" role="alert"><span class="material-symbols-outlined" aria-hidden="true">error</span><span>{{ $errors->first() }}</span></div>@endif

    {{-- 1. L'apparence. --}}
    @if(config('pharmacare_v1.features.dark_mode'))
    <section class="settings-card" id="apparence">
        <header><span class="material-symbols-outlined" aria-hidden="true">palette</span><div><h2>Apparence</h2><p>Votre choix est gardé sur le site et sur le téléphone.</p></div></header>
        <form method="post" action="{{ route('settings.theme') }}">
            @csrf
            <fieldset class="settings-choices" aria-label="Apparence">
                @foreach($themes as $value => [$label, $icon])
                    {{-- Un clic suffit : le choix est enregistré tout seul. --}}
                    <label class="settings-choice"><input type="radio" name="theme" value="{{ $value }}" @checked($theme === $value) data-auto-submit><span class="material-symbols-outlined" aria-hidden="true">{{ $icon }}</span><span>{{ $label }}</span></label>
                @endforeach
            </fieldset>
            <noscript><x-app-button type="submit" icon="save">Enregistrer</x-app-button></noscript>
        </form>
    </section>
    @endif

    {{-- 2. La langue. --}}
    <section class="settings-card" id="langue">
        <header><span class="material-symbols-outlined" aria-hidden="true">translate</span><div><h2>Langue</h2><p>La langue des menus et des boutons.</p></div></header>
        <form class="settings-row" method="post" action="{{ route('profile.locale') }}">
            @csrf
            <label class="app-field" for="settings-locale"><span class="app-field__label">Langue de l’interface</span>
                <span class="app-field__control"><select class="app-field__input" id="settings-locale" name="locale" data-auto-submit>@foreach($languages as $code => $label)<option value="{{ $code }}" @selected(app()->getLocale() === $code)>{{ $label }}</option>@endforeach</select></span>
            </label>
            <noscript><x-app-button type="submit" icon="save">Enregistrer</x-app-button></noscript>
        </form>
    </section>

    {{-- 3. La double authentification. --}}
    @include('settings.two-factor')

    {{-- La Coordination débloque ici les comptes fermés après 5 erreurs. --}}
    @if($blockedAccounts !== null) @include('settings.blocked') @endif

    {{-- 4. Les droits du niveau juste en dessous (D2 : Sago règle les Coordinations ; D3 : la Coordination règle ses Admin Projet ; D4 : l'Admin Projet règle ses FOSA ; D5 : l'Admin FOSA règle ses Agents). --}}
    @if($rights) @include('settings.rights') @endif

    {{-- 5. Les réglages de toute l'application : seulement pour l'Admin Sago. --}}
    @if($isSago)
    <section class="settings-card" id="application">
        <header><span class="material-symbols-outlined" aria-hidden="true">tune</span><div><h2>Toute l’application</h2><p>Ces réglages concernent tous les utilisateurs. Réservé à l’administrateur.</p></div></header>
        <form method="post" action="{{ route('settings.application') }}">
            @csrf @method('PUT')
            <div class="settings-row">
                <label class="app-field" for="default_locale"><span class="app-field__label">Langue de départ des nouveaux comptes</span>
                    <span class="app-field__control"><select class="app-field__input" id="default_locale" name="default_locale">@foreach($languages as $code => $label)<option value="{{ $code }}" @selected($application['default_locale'] === $code)>{{ $label }}</option>@endforeach</select></span>
                </label>
                <label class="app-field" for="default_theme"><span class="app-field__label">Apparence de départ</span>
                    <span class="app-field__control"><select class="app-field__input" id="default_theme" name="default_theme">@foreach($themes as $value => [$label])<option value="{{ $value }}" @selected($application['default_theme'] === $value)>{{ $label }}</option>@endforeach</select></span>
                </label>
            </div>
            <div class="settings-block">
                <label class="settings-check"><input type="checkbox" name="two_factor_required" value="1" @checked($application['two_factor_required'] === '1')><span>Rendre la double authentification obligatoire pour tous</span></label>
                <p class="settings-help">Chaque personne devra l’activer avant de continuer, sur le site et sur le téléphone. Activez-la d’abord sur votre propre compte.</p>
            </div>
            <div class="settings-row" style="margin-top:16px">
                <x-app-button type="submit" icon="save">Enregistrer</x-app-button>
                <x-app-button :href="route('sago.audit')" variant="secondary" icon="history">Ouvrir le journal d’audit</x-app-button>
            </div>
        </form>
    </section>
    @endif
</div>
@endsection
