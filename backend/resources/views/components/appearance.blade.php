{{-- L'APPARENCE : décidée avant de dessiner la page, pour ne jamais voir un éclair blanc en mode sombre. --}}
@php($appearance = config('pharmacare_v1.features.dark_mode') ? app(\App\Services\AppSettingsService::class)->themeFor(auth()->user()) : 'light')
<script nonce="{{ Vite::cspNonce() }}">
    // Le choix de la personne : clair, sombre ou comme l'appareil.
    window.PC_THEME = @json($appearance);
    // « Comme l'appareil » : on demande à l'ordinateur s'il est en sombre.
    window.pcApplyTheme = theme => document.documentElement.dataset.theme =
        theme === 'dark' || (theme === 'system' && matchMedia('(prefers-color-scheme: dark)').matches) ? 'dark' : 'light';
    window.pcApplyTheme(window.PC_THEME);
    // La langue de la page et les textes traduits.
    window.PC_I18N = {
        locale: @json(app()->getLocale()),
        texts: @json(app()->getLocale() === 'en' ? __('ui.texts') : [])
    };
</script>
