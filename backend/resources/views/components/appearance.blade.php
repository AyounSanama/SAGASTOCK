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
        locale: @json(app()->getLocale())
    };
</script>
{{-- L'anglais arrive dans un fichier à part, que le navigateur garde. --}}
@if(app()->getLocale() === 'en')
{{-- La page attend sa traduction, pour ne pas montrer le français un instant. Trois secondes au plus. --}}
<style>html.pc-translating body { visibility: hidden }</style>
<script nonce="{{ Vite::cspNonce() }}">
    document.documentElement.classList.add('pc-translating');
    setTimeout(() => document.documentElement.classList.remove('pc-translating'), 3000);
</script>
<script nonce="{{ Vite::cspNonce() }}" src="{{ route('language.en', ['v' => \App\Support\EnglishTexts::version()], false) }}"></script>
@endif
