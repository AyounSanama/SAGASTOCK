{{-- Les erreurs du serveur, montrées dans la fenêtre d'où venait l'envoi ($sheet). --}}
@if($errors->any() && old('form_context') === $sheet)
<div class="message error full" role="alert"><strong>L'enregistrement a été refusé :</strong><ul>@foreach($errors->all() as $message)<li>{{ $message }}</li>@endforeach</ul></div>
@endif
