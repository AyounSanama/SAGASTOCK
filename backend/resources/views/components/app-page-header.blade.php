{{-- Le titre de la page et ses boutons. --}}
{{-- « quiet » : le titre reste pour les lecteurs d'écran, mais ne se voit pas (l'onglet le dit déjà). --}}
@props(['title', 'description' => null, 'quiet' => false])
<header {{ $attributes->class('app-page-header') }}>
    <div class="app-page-header__copy">
        <h1 @class(['app-page-header__title', 'sr-only' => $quiet])>{{ $title }}</h1>
        @if($description)<p class="app-page-header__description">{{ $description }}</p>@endif
    </div>
    @isset($actions)<div class="app-page-header__actions">{{ $actions }}</div>@endisset
</header>
