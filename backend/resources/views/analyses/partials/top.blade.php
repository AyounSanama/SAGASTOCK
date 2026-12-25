{{-- Le style et les deux onglets des pages « Analyses ». « $tab » : l'onglet ouvert. --}}
@push('styles')<style>
.analysis-page .analysis-filters label{display:grid;gap:4px;font-size:13px;font-weight:600;color:var(--pc-color-text-muted)}
.analysis-page .analysis-filters :is(select,input){min-width:200px}
#liste{scroll-margin-top:96px}
.analysis-page .analysis-help{margin:16px 0;color:var(--pc-color-text-muted)}
.analysis-page td small{display:block;color:var(--pc-color-text-muted)}
.analysis-page :is(th,td).num{text-align:right;font-variant-numeric:tabular-nums}
.analysis-page .analysis-foot{display:flex;justify-content:flex-end;margin-top:12px}
.analysis-page .analysis-deliveries{margin:16px 0}
.analysis-page .analysis-deliveries summary{cursor:pointer;padding:12px 0;font-weight:700}
.analysis-page .analysis-missing{display:flex;flex-wrap:wrap;gap:4px 12px}
@media(max-width:680px){.analysis-page .analysis-filters :is(label,select,input){width:100%;min-width:0}}
</style>@endpush
<nav class="project-admin-tabs" aria-label="Analyses">
    <a class="{{ $tab === 'stock' ? 'active' : '' }}" href="{{ route('modules.analyses', array_filter(collect($filters)->only(['project_id', 'site_id', 'months'])->all())) }}" @if($tab === 'stock') aria-current="page" @endif><span class="material-symbols-outlined" aria-hidden="true">inventory_2</span><span>Stock et livraisons</span></a>
    <a class="{{ $tab === 'expiries' ? 'active' : '' }}" href="{{ route('modules.analyses.expiries', array_filter(collect($filters)->only(['project_id', 'site_id', 'months'])->all())) }}" @if($tab === 'expiries') aria-current="page" @endif><span class="material-symbols-outlined" aria-hidden="true">event_busy</span><span>Péremptions</span></a>
</nav>
