{{--
    LA FENÊTRE DU MOTIF : on clique sur « Refuser » (ou « Retour », « Compenser »…),
    elle s'ouvre au milieu et demande pourquoi. Une seule fenêtre par page suffit :
    le bouton lui dit quoi envoyer (data-reason-…, voir page-actions.js).
--}}
@props(['id', 'title', 'submit', 'description' => null, 'label' => 'Motif', 'field' => 'reason', 'variant' => 'danger', 'max' => 1000])
<x-form-sheet :id="$id" :title="$title" :description="$description" width="520px">
    <form method="post" data-single-submit>@csrf
        {{-- De quoi on parle : le produit, le lot, la référence. --}}
        <p class="reason-subject" data-reason-subject></p>
        {{ $slot }}
        <label class="reason-field">{{ $label }} *<textarea name="{{ $field }}" rows="4" required minlength="5" maxlength="{{ $max }}"></textarea></label>
        <div class="form-sheet-actions">
            <x-app-button variant="secondary" data-sheet-close="{{ $id }}">Annuler</x-app-button>
            <x-app-button type="submit" :variant="$variant">{{ $submit }}</x-app-button>
        </div>
    </form>
</x-form-sheet>
