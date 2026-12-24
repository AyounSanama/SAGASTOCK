{{-- Les erreurs du serveur, montrées DANS la fenêtre FOSA.
     data-error-fields donne les champs en erreur : le script ouvre l'étape où se trouve le premier. --}}
<div class="notice error" role="alert" data-form-errors data-error-fields="{{ collect($errors->keys())->map(fn ($key) => explode('.', $key)[0])->unique()->implode(',') }}">
    <strong>La formation sanitaire n'a pas été enregistrée :</strong>
    <ul>@foreach($errors->all() as $message)<li>{{ $message }}</li>@endforeach</ul>
</div>
