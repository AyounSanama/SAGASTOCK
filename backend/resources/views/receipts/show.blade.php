{{-- La fiche d'une réception. --}}
@extends('layouts.portal')
@section('title')
Rapport {{ $receipt->reference }} · PharmaCare
@endsection
@section('page-title')
Rapport de réception
@endsection
{{-- Les styles de la page restent rangés sous « receipt-report ». --}}
@push('styles')<style>.receipt-report{.report-head{display:flex;justify-content:space-between;gap:20px;align-items:flex-start;margin-bottom:20px}.report-head h1{margin:0}.report-head p{color:var(--pc-muted)}.report-meta{display:grid;grid-template-columns:repeat(4,1fr);gap:12px;margin-bottom:18px}.meta-box{padding:15px;background:var(--pc-color-surface);border:1px solid var(--pc-border);border-radius:14px}.meta-box span{display:block;color:var(--pc-muted);font-size:12px}.meta-box strong{display:block;margin-top:6px;font-size:14px}.report-stats{display:grid;grid-template-columns:repeat(5,1fr);gap:12px;margin-bottom:18px}.report-stat{padding:16px;border-radius:14px;background:var(--pc-color-surface);border:1px solid var(--pc-border)}.report-stat span{display:block;color:var(--pc-muted);font-size:12px}.report-stat strong{display:block;margin-top:6px;font-size:22px}.rate{color:var(--pc-green)}.status{padding:7px 11px;border-radius:999px;font-size:12px;font-weight:800;background:var(--pc-status-info-bg);color:var(--pc-status-info-text)}.status.validated{background:var(--pc-status-success-bg);color:var(--pc-green)}.table-wrap{overflow:auto}.report-table{min-width:900px}.report-table .positive{color:var(--pc-green);font-weight:800}.report-table .negative{color:var(--pc-red);font-weight:800}.report-notes{margin-top:18px;padding:16px;background:var(--pc-color-surface-subtle);border-radius:13px}.report-notes strong{display:block;margin-bottom:6px}@media print{.app-sidebar,.app-shell-topbar,.no-print{display:none!important}.card{box-shadow:none!important}}@media(max-width:850px){.report-meta,.report-stats{grid-template-columns:1fr 1fr}.report-head{display:block}.report-head .actions{margin-top:12px}}}</style>@endpush
@section('content')
<div class="receipt-report">
<x-app-page-header title="Rapport de réception" description="{{ $receipt->reference }}"><x-slot:actions><div class="actions no-print"><span class="status {{ $receipt->status }}">{{ $receipt->status === 'validated' ? 'Validée' : 'Brouillon' }}</span><button class="secondary" type="button" data-print>Imprimer / PDF</button>@if(auth()->user()->hasPermission('receipts.manage') && $receipt->status==='draft')<form method="post" action="{{ route('organizations.receipts.validate',[$organization,$receipt]) }}" data-confirm="Valider cette réception et créditer le stock ?">@csrf<button class="success">Valider la réception</button></form>@endif</div></x-slot:actions></x-app-page-header>
<section class="report-meta">
<div class="meta-box"><span>Date de réception</span><strong>{{ $receipt->received_on?->format('d/m/Y') }}</strong></div>
<div class="meta-box"><span>Site destinataire</span><strong>{{ $receipt->site?->name }}</strong></div>
<div class="meta-box"><span>Formation sanitaire</span><strong>{{ $receipt->site?->healthFacility?->name }}</strong></div>
<div class="meta-box"><span>Fournisseur / origine</span><strong>{{ $receipt->supplier?->name ?? 'Non renseigné' }}</strong></div>
</section>
<section class="report-stats">
<div class="report-stat"><span>Quantité commandée</span><strong>{{ \App\Support\Display::quantity($totals['ordered']) }}</strong></div>
<div class="report-stat"><span>Quantité reçue</span><strong>{{ \App\Support\Display::quantity($totals['received']) }}</strong></div>
<div class="report-stat"><span>Quantité acceptée</span><strong>{{ \App\Support\Display::quantity($totals['accepted']) }}</strong></div>
<div class="report-stat"><span>Quantité rejetée</span><strong>{{ \App\Support\Display::quantity($totals['rejected']) }}</strong></div>
<div class="report-stat"><span>Taux de réception</span><strong class="rate">{{ $totals['rate'] === null ? '—' : number_format($totals['rate'],2,',',\App\Support\Display::THOUSANDS).' %' }}</strong></div>
</section>
<section class="card"><div class="table-wrap"><table class="report-table"><thead><tr><th>Produit</th><th>Lot</th><th>Péremption</th><th>Commandé</th><th>Reçu</th><th>Accepté</th><th>Rejeté</th><th>Taux</th><th>Écart / justification</th></tr></thead><tbody>
@foreach($receipt->items as $item)
@php $ordered=(float)$item->quantity_ordered;$received=(float)$item->quantity_received;$rate=$ordered>0?($received/$ordered)*100:null;$difference=$received-$ordered; @endphp
<tr><td><strong>{{ $item->product?->name }}</strong><br><small>{{ $item->product?->code }}</small></td><td>{{ $item->batch?->batch_number }}</td><td>{{ $item->batch?->expires_on?->format('d/m/Y') }}</td><td>{{ \App\Support\Display::quantity($ordered) }}</td><td>{{ \App\Support\Display::quantity($received) }}</td><td class="positive">{{ \App\Support\Display::quantity($item->quantity_accepted) }}</td><td class="{{ (float)$item->quantity_rejected>0?'negative':'' }}">{{ \App\Support\Display::quantity($item->quantity_rejected) }}</td><td>{{ $rate===null?'—':number_format($rate,2,',',\App\Support\Display::THOUSANDS).' %' }}</td><td class="{{ abs($difference)>0.0001?'negative':'' }}">{{ $difference>=0?'+':'' }}{{ \App\Support\Display::quantity($difference) }}<br><small>{{ $item->discrepancy_reason }}</small></td></tr>
@endforeach
</tbody></table></div>@if($receipt->notes)<div class="report-notes"><strong>Observations</strong>{{ $receipt->notes }}</div>@endif</section>
</div>
@endsection
