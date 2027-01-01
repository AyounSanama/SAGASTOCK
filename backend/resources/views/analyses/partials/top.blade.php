{{-- Le style et les deux onglets des pages « Analyses ». « $tab » : l'onglet ouvert. --}}
@push('styles')<style>
/* Les cases de recherche : mêmes largeurs, même hauteur, boutons sur la même ligne. */
.pc-app .analysis-page .analysis-filters{align-items:flex-end}
.pc-app .analysis-page .analysis-filters .app-filter-bar__fields{display:grid;grid-template-columns:repeat(auto-fill,minmax(min(100%,240px),1fr));align-items:end}
.analysis-page .analysis-filters label{display:grid;gap:6px;min-width:0;font-size:13px;font-weight:600;color:var(--pc-color-text-muted)}
.pc-app .analysis-page .analysis-filters label :is(input,select:not(.pc-combo-select)){width:100%;min-width:0;height:44px;min-height:44px;margin:0;padding-block:8px;padding-left:12px;border:1px solid var(--pc-color-border);font-size:14px;font-weight:500;color:var(--pc-color-text)}
.pc-app .analysis-page .analysis-filters label select:not(.pc-combo-select){padding-left:8px}
.pc-app .analysis-page .analysis-filters .pc-combo > input::placeholder{color:var(--pc-color-text);opacity:1}
.pc-app .analysis-page .analysis-filters .app-button{height:44px;min-height:44px;margin:0}
#liste{scroll-margin-top:96px}
.analysis-page .analysis-help{margin:16px 0;color:var(--pc-color-text-muted)}
.analysis-page td small{display:block;color:var(--pc-color-text-muted)}
.analysis-page :is(th,td).num{text-align:right;font-variant-numeric:tabular-nums}
.analysis-page .analysis-foot{display:flex;justify-content:flex-end;margin-top:12px}
.analysis-page .analysis-deliveries{margin:16px 0}
.analysis-page .analysis-deliveries summary{cursor:pointer;padding:12px 0;font-weight:700}
.analysis-page .analysis-missing{display:flex;flex-wrap:wrap;gap:4px 12px}
@media(max-width:780px){.pc-app .analysis-page .analysis-filters{align-items:stretch}.pc-app .analysis-page .analysis-filters .app-filter-bar__fields{grid-template-columns:minmax(0,1fr)}}
</style>@endpush
<nav class="project-admin-tabs" aria-label="Analyses">
    <a class="{{ $tab === 'stock' ? 'active' : '' }}" href="{{ route('modules.analyses', array_filter(collect($filters)->only(['project_id', 'site_id', 'months'])->all())) }}" @if($tab === 'stock') aria-current="page" @endif><span class="material-symbols-outlined" aria-hidden="true">inventory_2</span><span>Stock et livraisons</span></a>
    <a class="{{ $tab === 'expiries' ? 'active' : '' }}" href="{{ route('modules.analyses.expiries', array_filter(collect($filters)->only(['project_id', 'site_id', 'months'])->all())) }}" @if($tab === 'expiries') aria-current="page" @endif><span class="material-symbols-outlined" aria-hidden="true">event_busy</span><span>Péremptions</span></a>
</nav>
