{{-- Les erreurs, dans la fenêtre d'où vient l'envoi : écrites seulement sur la page, la fenêtre les cache. --}}
@if($errors->any() && old('form_context') === $sheet)<div class="project-alert error" role="alert"><strong>Le formulaire contient des erreurs.</strong><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
