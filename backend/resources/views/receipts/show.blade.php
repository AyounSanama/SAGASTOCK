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
        <x-app-button variant="danger" data-sheet-open="receipt-refuse" data-reason-url="{{ route('organizations.receipts.refuse', [$organization, $receipt]) }}" data-reason-subject="{{ $receipt->reference }} · {{ $receipt->site?->name }}">Refuser</x-app-button>
        <form method="post" action="{{ route('organizations.receipts.validate', [$organization, $receipt]) }}" data-confirm="Valider cette réception et créditer le stock ?">@csrf<button class="success">Valider la réception</button></form>
    @endif
</x-slot:actions></x-app-page-header>
@if(auth()->user()->hasPermission('receipts.manage') && $receipt->status === 'draft')<x-reason-sheet id="receipt-refuse" title="Refuser la réception" description="Le stock ne changera pas. La personne qui l’a saisie sera prévenue." submit="Refuser la réception" label="Motif du refus" />@endif
@if(session('status'))<p class="message" style="margin-bottom:16px">{{ session('status') }}</p>@endif
{{-- Pourquoi « Valider » ou « Refuser » n'a pas marché. --}}
@if($errors->any())<p class="message error" role="alert" style="margin-bottom:16px">{{ $errors->first() }}</p>@endif
@include('reports._document', ['report' => $report])
</div>
@endsection
