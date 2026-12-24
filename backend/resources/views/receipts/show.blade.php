{{--
    Le rapport d'une réception, dessiné sur la même feuille que les autres
    rapports : logo, fiche (FOSA, fournisseur, état, auteur, date), chiffres
    et produits. « PDF / Imprimer » ouvre la feuille seule.
--}}
@extends('layouts.portal')
@section('title')
Rapport {{ $receipt->reference }} · PharmaCare
@endsection
@section('page-title')
Rapport de réception
@endsection
@section('content')
<div class="receipt-report">
<x-back-link :href="route('organizations.receipts.index', $organization)">Réceptions</x-back-link>
<x-app-page-header title="Réception" description="À lire ici, à imprimer ou à enregistrer en PDF."><x-slot:actions>
    <x-app-button variant="outline" icon="picture_as_pdf" :href="route('organizations.receipts.show', [$organization, $receipt, 'print' => 1, 'auto' => 1])" target="_blank" rel="noopener">PDF / Imprimer</x-app-button>
    @if(auth()->user()->hasPermission('receipts.manage') && $receipt->status === 'draft')
        <form method="post" action="{{ route('organizations.receipts.validate', [$organization, $receipt]) }}" data-confirm="Valider cette réception et créditer le stock ?">@csrf<button class="success">Valider la réception</button></form>
    @endif
</x-slot:actions></x-app-page-header>
@include('reports._document', ['report' => $report])
</div>
@endsection
