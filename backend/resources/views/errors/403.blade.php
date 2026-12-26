{{-- La page « vous n'avez pas le droit ». --}}
<!doctype html>
@php($t = \App\Support\EnglishTexts::phrase(...))
<html lang="{{ app()->getLocale() }}" translate="no" class="notranslate">

<head>
    <meta charset="utf-8"><x-no-browser-translation /><x-app-icon />
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>{{ $t('Accès refusé') }} · PharmaCare</title>
    <style>
        body {
            box-sizing: border-box;
            margin: 0;
            font-family: Inter, system-ui, sans-serif;
            background: var(--pc-color-background);
            color: var(--pc-color-text);
            display: grid;
            place-items: center;
            min-height: 100vh;
            padding: 24px
        }

        .card {
            max-width: 520px;
            background: var(--pc-color-surface);
            border: 1px solid var(--pc-color-border);
            border-radius: 20px;
            padding: 32px;
            box-shadow: 0 16px 40px rgba(20, 39, 74, .08)
        }

        h1 {
            margin: 0 0 10px;
            font-size: 22px;
            font-weight: 600
        }

        p {
            margin: 0 0 16px;
            line-height: 1.6;
            color: var(--pc-color-text-muted)
        }

        a {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 11px 16px;
            border-radius: 12px;
            background: var(--pc-color-primary-strong);
            color: #fff;
            text-decoration: none;
            font-weight: 700
        }
    </style>
</head>

<body>
    <div class="card">
        <h1>{{ $t('Accès refusé') }}</h1>
        <p>{{ $t($message ?? (isset($exception) && in_array($exception->getMessage(), [\App\Services\DelegatedRightsService::CUT_MESSAGE, \App\Services\DelegatedRightsService::SITE_CUT_MESSAGE], true) ? $exception->getMessage() : 'Vous n’êtes pas autorisé à accéder à cette page.')) }}</p>
        <a href="{{ route('dashboard') }}">{{ $t('Retour au tableau de bord') }}</a>
    </div>
</body>

</html>
