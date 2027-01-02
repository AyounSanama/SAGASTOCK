{{-- La page « vous n'avez pas le droit ». Si c'est le chef qui a coupé le droit, on le dit. --}}
@php
    $cut = [\App\Services\DelegatedRightsService::CUT_MESSAGE, \App\Services\DelegatedRightsService::SITE_CUT_MESSAGE];
    $reason = $message ?? (isset($exception) && in_array($exception->getMessage(), $cut, true) ? $exception->getMessage() : 'Vous n’êtes pas autorisé à accéder à cette page.');
@endphp
<x-error-page title="Accès refusé" :text="$reason" />
