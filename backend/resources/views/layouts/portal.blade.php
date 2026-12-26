{{-- Le cadre de toutes les pages : menu, barre du haut, contenu. --}}
<!doctype html>
<html lang="{{ app()->getLocale() }}" translate="no" class="notranslate">

<head>
    <meta charset="utf-8"><x-no-browser-translation /><x-app-icon />
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'PharmaCare')</title>

    @stack('styles')
@include('components.assets')
</head>

<body class="pc-app portal-body">
    <div class="portal-shell">
        @include('components.navigation.sidebar')
        <div class="portal-workspace">
            <main class="portal-content">
                <x-app-page-layout>
                    @unless(trim($__env->yieldContent('hide-breadcrumb')) === '1')
                        @include('components.navigation.breadcrumb')
                    @endunless
                    @yield('content')
                </x-app-page-layout>
            </main>
        </div>
    </div>

    @stack('scripts')
</body>

</html>
