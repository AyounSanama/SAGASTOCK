@php($actor = $actor ?? auth()->user())
@php($context = $actor ? app(\App\Services\ApplicationNavigationService::class)->context($actor) : [])
@php($trail = array_values(array_filter([$context['organization'] ?? null, $context['coordination'] ?? null, $context['project'] ?? null, $context['facility'] ?? null])))
@php($nameParts = preg_split('/\s+/', trim((string) $actor?->name)) ?: [])
@php($initials = mb_strtoupper(mb_substr($nameParts[0] ?? 'U', 0, 1).(count($nameParts) > 1 ? mb_substr(end($nameParts), 0, 1) : '')))
<header class="app-shell-topbar">
    <button class="sidebar-toggle material-symbols-outlined secondary" type="button" aria-label="Ouvrir ou fermer le menu" aria-expanded="true" aria-controls="pharmacare-sidebar">menu</button>
    <div class="topbar-heading">
        <strong class="topbar-context">@yield('page-title', 'PharmaCare')</strong>
        @if($trail)<nav class="topbar-breadcrumb" aria-label="{{ __('Périmètre') }}">@foreach($trail as $crumb)<span>{{ $crumb }}</span>@endforeach</nav>@endif
    </div>
    <span class="topbar-spacer"></span>
    @if($actor?->read_only)<span class="app-badge app-badge--info" title="Vous consultez les informations sans pouvoir les modifier."><span class="material-symbols-outlined" aria-hidden="true">visibility</span>Lecture seule</span>@endif
    <div class="topbar-tools" aria-label="Préférences d’affichage">
        {{-- La liste des langues : on choisit, et la page change tout de suite. --}}
        <form class="topbar-locale" method="post" action="{{ route('profile.locale') }}" data-no-i18n>
            @csrf
            <select name="locale" aria-label="{{ __('ui.language') }}" data-auto-submit>
                @foreach(config('pharmacare_languages.translated_locales', ['fr']) as $locale)
                    <option value="{{ $locale }}" @selected(app()->getLocale() === $locale)>{{ strtoupper($locale) }}</option>
                @endforeach
            </select>
            {{-- Pour un navigateur sans JavaScript, un bouton remplace le changement automatique. --}}
            <noscript><button class="secondary" type="submit">OK</button></noscript>
        </form>
        @if(config('pharmacare_v1.features.dark_mode'))
        <button class="topbar-theme-toggle" type="button" data-theme-toggle data-url="{{ route('settings.theme') }}" data-token="{{ csrf_token() }}" aria-label="{{ __('ui.enable_dark_mode') }}" title="{{ __('ui.enable_dark_mode') }}">
            <span class="material-symbols-outlined" data-theme-icon aria-hidden="true">dark_mode</span>
        </button>
        @endif
    </div>
    @include('components.notification-center')
    <details class="profile-menu">
        <summary class="topbar-profile" aria-label="Menu utilisateur">
            <span class="profile-avatar">{{ $initials }}</span>
            <span class="topbar-profile-copy"><strong>{{ $actor?->name }}</strong><small>{{ $actor?->email }}</small></span>
        </summary>
        <div class="profile-menu-panel">
            {{-- Les pages de la personne connectée. --}}
            <a href="{{ route('profile.show') }}"><span class="material-symbols-outlined" aria-hidden="true">person</span><span>{{ __('Mon profil') }}</span></a>
            <a href="{{ route('settings.show') }}"><span class="material-symbols-outlined" aria-hidden="true">settings</span><span>{{ __('Paramètres') }}</span></a>
            <form method="post" action="{{ route('logout') }}">@csrf<button class="secondary" type="submit">{{ __('Déconnexion') }}</button></form>
        </div>
    </details>
</header>
