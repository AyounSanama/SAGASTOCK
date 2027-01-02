{{-- « Voir l'ordonnance ». $paper : l'ordonnance ou la remise qui porte la photo, ou rien. --}}
@if($paper)
@php($isPrescription = $paper instanceof \App\Models\Prescription)
@php($photoField = $isPrescription ? 'attachment_' : 'prescription_attachment_')
<button type="button" class="btn outline app-button--secondary" style="white-space:nowrap" data-sheet-open="photo-view"
    data-photo-url="{{ route($isPrescription ? 'organizations.prescriptions.photo' : 'organizations.dispensations.photo', [$organization, $paper->id]) }}"
    data-photo-reference="{{ $paper->reference }}"
    data-photo-info="{{ trim($paper->patient?->last_name.' '.$paper->patient?->first_name) }} · {{ $paper->{$photoField.'captured_at'}?->local()->format('d/m/Y H:i') }}"
    data-photo-pdf="{{ $paper->{$photoField.'mime_type'} === 'application/pdf' ? 1 : 0 }}"><span class="material-symbols-outlined" aria-hidden="true">visibility</span>Voir l’ordonnance</button>
@else
<span class="muted">Sans photo</span>
@endif
