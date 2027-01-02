{{--
    La page Rapports : on choisit le rapport et la période (jour, semaine,
    mois, année), on le voit comme une feuille, puis on le télécharge en Excel,
    Word, CSV, ou on l'imprime en PDF. Mêmes chiffres que le téléphone.
--}}
@extends('layouts.portal')
@section('title')
Rapports · PharmaCare
@endsection
@section('page-title')
Rapports
@endsection
@push('styles')<style>
.reports-page .period-nav{display:flex;align-items:center;gap:8px;flex-wrap:wrap}
.reports-page .period-nav>a,.reports-page .period-nav>span.disabled{display:inline-flex;align-items:center;justify-content:center;width:36px;height:36px;border:1px solid var(--pc-color-border);border-radius:8px;color:var(--pc-color-text);text-decoration:none;background:var(--pc-color-surface)}
.reports-page .period-nav>span.disabled{opacity:.4}
.reports-page .period-date{position:relative}
.reports-page .period-label{display:inline-flex;align-items:center;justify-content:center;gap:8px;min-width:240px;height:36px;padding:0 12px;border:0!important;border-radius:8px;background:transparent!important;box-shadow:none!important;font:inherit;font-size:15px;font-weight:700;color:var(--pc-color-primary-text)!important;cursor:pointer}
.reports-page .period-label:hover{background:var(--pc-color-surface)!important}
.reports-page .period-label .material-symbols-outlined{font-size:20px}
/* La vraie case date reste cachée sous le bouton : le calendrier s'ouvre à cet endroit. */
.reports-page .period-date input[type=date]{position:absolute;left:50%;bottom:0;width:1px!important;min-width:0!important;height:1px;opacity:0;border:0;padding:0;pointer-events:none}
.reports-page .report-toolbar{display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;margin:16px 0}
.reports-page .downloads{display:flex;gap:8px;flex-wrap:wrap}
.reports-page .report-picker{display:flex;flex-wrap:wrap;gap:12px;align-items:flex-end}
.reports-page .report-picker label{display:grid;gap:4px;font-size:13px;font-weight:600;color:var(--pc-color-text-muted)}
.reports-page .report-picker select{min-width:220px}
/* Petit écran : les cases prennent toute la ligne, la date se serre entre les flèches. */
@media(max-width:1000px){.reports-page .report-picker{align-items:stretch}.reports-page .report-picker .app-filter-bar__fields{display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));width:100%}.reports-page .report-picker label{min-width:0}.reports-page .report-picker select{width:100%;min-width:0}}
@media(max-width:600px){.reports-page .period-nav{flex-wrap:nowrap;width:100%}.reports-page .period-date{flex:1;min-width:0}.reports-page .period-label{width:100%;min-width:0}}
</style>@endpush
@section('content')
@php($link = fn (array $change) => route('modules.reports', array_filter([...$choice, ...$change], fn ($v) => $v !== null && $v !== '')))
@php($fileLink = fn (string $route, array $extra = []) => route($route, array_filter([...$choice, ...$extra], fn ($v) => $v !== null && $v !== '')))
<div class="reports-page">
<x-app-page-header title="Rapports" description="Rapports journaliers, hebdomadaires, mensuels et annuels de vos sites : à lire ici ou à télécharger en Excel, Word, CSV ou PDF." />

{{-- 1. Le choix : quel rapport, quelle période, quel site, quelle organisation. --}}
<x-app-filter-bar action="{{ route('modules.reports') }}" class="report-picker">
    <input type="hidden" name="date" value="{{ $choice['date'] }}">
    @if($organizations->count() > 1)
        <label>Organisation<select name="organization_id" data-auto-submit>@foreach($organizations as $item)<option value="{{ $item->id }}" @selected($item->id === $organization->id)>{{ $item->name }}</option>@endforeach</select></label>
    @endif
    <label>Rapport<select name="type" data-auto-submit>@foreach($types as $code => $label)<option value="{{ $code }}" @selected($code === $choice['type'])>{{ $label }}</option>@endforeach</select></label>
    {{-- La période dans une liste déroulante (demande du porteur), juste après le rapport. --}}
    <label>Période<select name="period" data-auto-submit>@foreach($periods as $code => $label)<option value="{{ $code }}" @selected($code === $choice['period'])>{{ $label }}</option>@endforeach</select></label>
    @if($sites->count() > 1)
        <label>FOSA<select name="site_id" data-auto-submit><option value="">Toutes mes FOSA</option>@foreach($sites as $site)<option value="{{ $site->id }}" @selected($site->id === $choice['site_id'])>{{ $site->name }}</option>@endforeach</select></label>
    @endif
    <noscript><button class="app-button app-button--primary">Afficher</button></noscript>
</x-app-filter-bar>

{{-- 2. Les flèches, le calendrier, puis les téléchargements. --}}
<div class="report-toolbar">
    <div class="period-nav">
        <a href="{{ $link(['date' => $previous['date']]) }}" aria-label="Période précédente" title="Période précédente"><span class="material-symbols-outlined" aria-hidden="true">chevron_left</span></a>
        {{-- Une seule date : la période, avec l’icône du calendrier (« btn-plain » : sans le style orange des boutons). Un clic ouvre
             le calendrier ; on choisit un jour, le rapport prend sa semaine, son mois
             ou son année (comme sur le téléphone). --}}
        <form method="get" action="{{ route('modules.reports') }}" class="period-date">
            @foreach(['organization_id', 'type', 'period', 'site_id'] as $key)
                @if(filled($choice[$key]))<input type="hidden" name="{{ $key }}" value="{{ $choice[$key] }}">@endif
            @endforeach
            <button type="button" class="period-label btn-plain" aria-label="Choisir une date : {{ $report['period']['label'] }}" title="Choisir une date"
                    data-pick-date="date">
                <span class="material-symbols-outlined" aria-hidden="true">calendar_month</span>{{ $report['period']['label'] }}
            </button>
            <input type="date" name="date" value="{{ $choice['date'] }}" max="{{ \App\Support\LocalTime::today()->toDateString() }}" data-auto-submit="filled" aria-label="Choisir une date" tabindex="-1">
            <noscript><button class="app-button app-button--outline">Voir</button></noscript>
        </form>
        @if($isFuture)
            <span class="disabled" aria-hidden="true"><span class="material-symbols-outlined">chevron_right</span></span>
        @else
            <a href="{{ $link(['date' => $next['date']]) }}" aria-label="Période suivante" title="Période suivante"><span class="material-symbols-outlined" aria-hidden="true">chevron_right</span></a>
        @endif
    </div>
    @if($canExport)
        <div class="downloads" aria-label="Télécharger le rapport">
            <x-app-button variant="primary" icon="table_view" :href="$fileLink('modules.reports.export', ['format' => 'xlsx'])">Excel</x-app-button>
            <x-app-button variant="outline" icon="description" :href="$fileLink('modules.reports.export', ['format' => 'docx'])">Word</x-app-button>
            <x-app-button variant="outline" icon="csv" :href="$fileLink('modules.reports.export', ['format' => 'csv'])">CSV</x-app-button>
            <x-app-button variant="outline" icon="picture_as_pdf" :href="$fileLink('modules.reports.print', ['auto' => 1])" target="_blank" rel="noopener">PDF / Imprimer</x-app-button>
        </div>
    @endif
</div>

{{-- 3. Le rapport, dessiné comme la feuille qu'on télécharge. --}}
@include('reports._document', ['report' => $report])
</div>
@endsection
