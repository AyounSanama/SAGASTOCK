{{-- Les styles communs des tableaux de bord (Coordination et Admin Projet). --}}
@push('styles')<style>
.cd{width:100%;box-sizing:border-box;margin:0;padding:0;color:var(--pc-color-text)}
.cd-head h1{margin:0;font-size:24px}.cd-head p{margin:4px 0 0;color:var(--pc-color-text-muted)}
.cd-kpis{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:14px;margin:20px 0}.cd-kpi{background:var(--pc-color-surface);border:1px solid var(--pc-color-border);border-radius:14px;padding:16px 18px}.cd-kpi small{color:var(--pc-color-text-muted);font-size:13px}.cd-kpi strong{display:block;font-size:28px;margin:6px 0 4px}.cd-kpi span{color:var(--pc-color-text-muted);font-size:13px}.cd-alert{color:var(--pc-status-danger-text)}
a.cd-kpi{color:inherit;text-decoration:none}a.cd-kpi:hover,a.cd-kpi:focus-visible{border-color:var(--pc-color-primary)}
.cd-kpis.three{grid-template-columns:repeat(3,minmax(0,1fr));margin-bottom:0}
.cd-num{display:inline-block;min-width:32px;padding:4px 0;color:var(--pc-color-text);font-weight:700}.cd-table a.cd-num{text-decoration:underline!important;text-underline-offset:4px}.cd-num.cd-alert{color:var(--pc-status-danger-text)}
.cd-table td small{display:block;color:var(--pc-color-text-muted)}
.cd-grid{display:grid;grid-template-columns:minmax(0,1.7fr) minmax(0,1fr);gap:18px;align-items:start}.cd-col{display:grid;gap:18px}
.cd-card{background:var(--pc-color-surface);border:1px solid var(--pc-color-border);border-radius:14px;overflow:hidden}.cd-card>header{display:flex;justify-content:space-between;align-items:center;gap:10px;padding:16px 18px}.cd-card h2{margin:0;font-size:16px}.cd-card header span{color:var(--pc-color-text-muted);font-size:13px}
.cd-table{width:100%;border-collapse:collapse}.cd-table th{font-size:12px;text-align:left;color:var(--pc-color-text-muted);padding:10px 16px;background:var(--pc-color-surface-subtle);border-top:1px solid var(--pc-color-border);border-bottom:1px solid var(--pc-color-border)}.cd-table td{padding:13px 16px;border-bottom:1px solid var(--pc-color-border)}.cd-table tr:last-child td{border-bottom:0}.cd-na{color:var(--pc-color-text-muted)}
.cd-badge{display:inline-flex;white-space:nowrap;padding:3px 10px;border-radius:999px;font-size:13px;font-weight:600}.cd-badge.success{background:var(--pc-status-success-bg);color:var(--pc-status-success-text)}.cd-badge.info{background:var(--pc-status-info-bg);color:var(--pc-status-info-text)}.cd-badge.danger{background:var(--pc-status-danger-bg);color:var(--pc-status-danger-text)}.cd-badge.neutral{background:var(--pc-status-neutral-bg);color:var(--pc-status-neutral-text)}
.cd-todo{list-style:none;margin:0;padding:0 18px 8px}.cd-todo li{display:grid;grid-template-columns:10px 1fr auto;gap:12px;align-items:center;padding:12px 0;border-top:1px solid var(--pc-color-border)}.cd-dot{width:9px;height:9px;border-radius:50%}.cd-dot.info{background:var(--pc-status-info-solid)}.cd-dot.danger{background:var(--pc-status-danger-solid)}.cd-todo strong{display:block}.cd-todo small{color:var(--pc-color-text-muted)}
.cd-btn{display:inline-flex;align-items:center;min-height:32px;padding:5px 12px;border-radius:9px;border:1px solid var(--pc-color-border);background:var(--pc-color-surface);color:var(--pc-color-text);text-decoration:none;font-weight:700;font-size:13px}
.cd-later{padding:4px 18px 22px;color:var(--pc-color-text-muted)}.cd-empty{padding:4px 18px 18px;color:var(--pc-color-text-muted)}.cd-scroll{overflow-x:auto}
@media(max-width:1100px){.cd-kpis{grid-template-columns:repeat(2,1fr)}.cd-grid{grid-template-columns:1fr}}
@media(max-width:650px){.cd-kpis{grid-template-columns:1fr 1fr}.cd-kpis.three{grid-template-columns:1fr}.cd-kpi strong{font-size:24px}}
</style>@endpush
