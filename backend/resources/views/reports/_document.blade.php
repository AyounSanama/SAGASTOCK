{{--
    Le rapport dessiné comme une feuille, selon le modèle donné par le porteur
    (22/12/2026) : logo et nom en haut, titre et période à gauche, fiche
    d'identité à droite, panneaux de chiffres clés, tableaux. Sert à
    l'écran (page Rapports, fiche d'une réception) et à l'impression / PDF.
--}}
@php($exporter = \App\Services\Reports\ReportFileExporter::class)
@php($fmt = fn ($value, $type) => $exporter::text($value, $type))
@php($isNumber = fn ($column) => $exporter::isNumber($column))
@once
<style>
/* La feuille reste blanche même en mode sombre : ses couleurs sont fixées. */
.pc-report{--r-blue:#4872C9;--r-forest:#3F6A40;--r-orange:#A46224;--r-ink:#1F2937;--r-grey:#6B7280;--r-line:#E5E7EB;--r-panel:#F2F5FA;background:#fff;color:var(--r-ink);border:1px solid var(--r-line);border-radius:12px;box-shadow:0 10px 30px rgba(31,41,55,.06);padding:32px 40px 24px;font-family:Inter,system-ui,sans-serif;font-size:14px}
/* Largeur choisie par le porteur (23/12/2026) : une feuille étroite (≈ A4 debout),
   au centre de la page, pour que les chiffres restent près de leurs noms. */
.pc-report{max-width:920px;margin-left:auto;margin-right:auto}
.pc-report__brand{display:flex;align-items:center;gap:10px;font-family:Inter,sans-serif;font-weight:800;font-size:20px;letter-spacing:-.02em}
/* Le nom comme sur la page de connexion : « Pharma » orange, « Care » vert. */
.pc-report__brand span{color:#A46224!important}.pc-report__brand strong{color:#2E7D32!important;font-weight:800}
/* 40 px = 30 points : la même taille que dans Word, Excel et le PDF du téléphone. */
.pc-report__brand img{width:40px;height:40px}
.pc-report__top{display:flex;justify-content:space-between;align-items:flex-start;gap:24px;margin:28px 0 24px;flex-wrap:wrap}
.pc-report .pc-report__title{font-family:Poppins,Inter,sans-serif;font-size:24px;font-weight:600;line-height:1.2;margin:0;color:var(--r-ink)!important}
.pc-report .pc-report__period{font-family:Poppins,Inter,sans-serif;font-size:16px;font-weight:600;margin:2px 0 0;color:var(--r-orange)!important}
.pc-report__facts{display:grid;grid-template-columns:auto auto;column-gap:32px;row-gap:4px;font-size:13px;margin:0}
.pc-report__facts dt{color:var(--r-grey)!important;margin:0}
.pc-report__facts dd{margin:0;font-weight:600;color:var(--r-ink)!important}
.pc-report__panels{display:flex;gap:16px;margin-bottom:8px;flex-wrap:wrap}
.pc-report__panel{background:var(--r-panel)!important;border-radius:4px;padding:12px 8px 14px;min-width:220px}
.pc-report .pc-report__panel h3{margin:0 0 6px;text-align:center;font-size:16px;font-weight:600;color:var(--r-blue)!important}
.pc-report__panel-items{display:flex}
.pc-report__panel-items div{flex:1;text-align:center;padding:0 6px}
.pc-report__panel-items strong{display:block;font-size:20px;font-weight:600;color:var(--r-ink)!important;font-variant-numeric:tabular-nums}
.pc-report__panel-items span{display:block;font-size:12px;color:var(--r-grey)!important}
.pc-report h4{font-size:18px;font-weight:600;margin:24px 0 10px;color:var(--r-forest)!important}
.pc-report .pc-report__empty{background:var(--r-panel);color:var(--r-grey)!important;padding:10px 14px;margin:0}
.pc-report__table{width:100%;overflow-x:auto}
.pc-report table{width:100%;border-collapse:collapse;font-size:13px}
.pc-report table th{background:var(--r-blue)!important;color:#fff!important;font-weight:600;font-size:13px;text-align:left;padding:8px 14px;white-space:nowrap;border:0!important}
.pc-report table td{padding:8px 14px;border-bottom:1px solid var(--r-line);background:#fff!important;color:var(--r-ink)!important;vertical-align:top}
.pc-report table .num{text-align:right;font-variant-numeric:tabular-nums;white-space:nowrap}
.pc-report table .nowrap{white-space:nowrap}
.pc-report table tfoot td{font-weight:600;background:var(--r-panel)!important;border-bottom:0}
.pc-report .pc-report__notes{margin:0;white-space:pre-line;color:var(--r-ink)!important}
@media screen and (max-width:1000px){.pc-report__panel-items{flex-wrap:wrap;row-gap:10px}.pc-report__panel-items div{flex:1 1 40%}}
@media (max-width:700px){.pc-report__panel-items{flex-wrap:wrap;row-gap:10px}.pc-report__panel-items div{flex:1 1 40%}.pc-report{padding:20px 16px}.pc-report .pc-report__title{font-size:20px}}
</style>
@endonce
<article class="pc-report" aria-label="{{ $report['title'] }}">
    <header class="pc-report__brand"><img src="{{ asset('images/pharmacare-logo-rapport.png') }}" alt="Logo PharmaCare"><b class="pc-report__name"><span>Pharma</span><strong>Care</strong></b></header>

    <div class="pc-report__top">
        <div>
            <h2 class="pc-report__title">{{ $report['title'] }}</h2>
            <p class="pc-report__period">{{ $report['period']['label'] }}</p>
        </div>
        <dl class="pc-report__facts">
            @foreach($exporter::facts($report) as $label => $value)<dt>{{ $label }}</dt><dd>{{ $value }}</dd>@endforeach
        </dl>
    </div>

    {{-- Les panneaux de chiffres clés : le nombre en grand, son nom dessous. --}}
    <section class="pc-report__panels" aria-label="Chiffres clés">
        @foreach($exporter::summaryGroups($report) as $group)
            <div class="pc-report__panel" style="flex:{{ count($group['items']) }}">
                <h3>{{ $group['title'] }}</h3>
                <div class="pc-report__panel-items">
                    @foreach($group['items'] as $item)
                        <div><strong>{{ $exporter::panelValue($item) }}</strong><span>{{ $item['label'] }}</span></div>
                    @endforeach
                </div>
            </div>
        @endforeach
    </section>

    @foreach($report['sections'] as $section)
        <h4>{{ $section['title'] }}</h4>
        @if($section['rows'] === [])
            <p class="pc-report__empty">{{ $section['empty'] }}</p>
        @else
            <div class="pc-report__table">
                <table data-all-rows>
                    <thead><tr>@foreach($section['columns'] as $column)<th @class(['num' => $isNumber($column)])>{{ $column['label'] }}</th>@endforeach</tr></thead>
                    <tbody>
                        @foreach($section['rows'] as $row)
                            <tr>@foreach($section['columns'] as $column)<td @class(['num' => $isNumber($column), 'nowrap' => $column['type'] === 'date' || in_array($column['key'], ['reference', 'batch'], true)])>{{ $fmt($row[$column['key']] ?? null, $column['type']) }}</td>@endforeach</tr>
                        @endforeach
                    </tbody>
                    @if($section['totals'])
                        <tfoot><tr>@foreach($section['columns'] as $column)@php($total = $section['totals'][$column['key']] ?? null)<td @class(['num' => $isNumber($column)])>{{ $total === null ? '' : (is_string($total) ? $total : $fmt($total, $column['type'])) }}</td>@endforeach</tr></tfoot>
                    @endif
                </table>
            </div>
        @endif
    @endforeach

    @if(filled($report['notes'] ?? null))
        <h4>Observations</h4>
        <p class="pc-report__notes">{{ $report['notes'] }}</p>
    @endif
    {{-- Pas de pied à l'écran : tout est déjà en haut. À l'impression, il porte le numéro de page (voir print.blade.php). --}}
</article>
