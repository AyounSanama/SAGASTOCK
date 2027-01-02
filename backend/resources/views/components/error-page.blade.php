{{-- Une page d'erreur : un titre, une phrase et un bouton.
     « alone » : la page s'affiche même si la base de données est en panne (elle ne lui demande rien). --}}
@props(['title', 'text', 'button' => 'Retour au tableau de bord', 'address' => url('/dashboard'), 'alone' => false])
@php
    \App\Support\ErrorPage::useRememberedLanguage(request());
    $t = \App\Support\EnglishTexts::phrase(...);
    // Une adresse fausse pendant une panne : la page se passe aussi de la base.
    $alone = $alone || ! \App\Support\ErrorPage::settingsAnswer();
@endphp
<!doctype html>
<html lang="{{ app()->getLocale() }}" translate="no" class="notranslate">

<head>
    <meta charset="utf-8"><x-no-browser-translation /><x-app-icon />
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $t($title) }} · PharmaCare</title>
    @if($alone)
    {{-- Les mêmes couleurs que le site, écrites ici : claires ou sombres, comme l'appareil. --}}
    <style>
        :root { color-scheme: light dark; --pc-color-background: #F7F8F5; --pc-color-surface: #FFFFFF; --pc-color-border: #E5E7EB; --pc-color-text: #1F2937; --pc-color-text-muted: #6B7280; --pc-color-primary-strong: #A46224; --pc-color-primary-text: #A46224; --pc-color-success: #2E7D32 }
        @media (prefers-color-scheme: dark) { :root { --pc-color-background: #111827; --pc-color-surface: #1F2937; --pc-color-border: #374151; --pc-color-text: #F3F4F6; --pc-color-text-muted: #A3ACB9; --pc-color-primary-text: #E8A868; --pc-color-success: #8FD694 } }
    </style>
    @else
    {{-- Les couleurs communes à tout le site : sans elles, le bouton est invisible. --}}
    @include('components.assets')
    @endif
    <style>
        body { box-sizing: border-box; margin: 0; min-height: 100vh; padding: 24px; display: grid; place-items: center; font-family: Inter, system-ui, sans-serif; background: var(--pc-color-background); color: var(--pc-color-text) }
        .card { box-sizing: border-box; width: 100%; max-width: 520px; padding: 32px; background: var(--pc-color-surface); border: 1px solid var(--pc-color-border); border-radius: 20px; box-shadow: 0 16px 40px rgba(20, 39, 74, .08) }
        .brand { margin: 0 0 18px; font-size: 16px; font-weight: 700; color: var(--pc-color-primary-text) }
        .brand span { color: var(--pc-color-success) }
        h1 { margin: 0 0 10px; font-size: 22px; font-weight: 600 }
        .text { margin: 0 0 16px; line-height: 1.6; color: var(--pc-color-text-muted) }
        .card a { display: inline-flex; align-items: center; justify-content: center; min-height: 44px; box-sizing: border-box; padding: 11px 16px; border-radius: 12px; background: var(--pc-color-primary-strong); color: #fff; text-decoration: none; font-weight: 700 }
        .card a:focus-visible { outline: 3px solid var(--pc-color-text); outline-offset: 2px }
    </style>
</head>

<body>
    <main class="card">
        <p class="brand">Pharma<span>Care</span></p>
        <h1>{{ $t($title) }}</h1>
        <p class="text">{{ $t($text) }}</p>
        <a href="{{ $address }}">{{ $t($button) }}</a>
    </main>
</body>

</html>
