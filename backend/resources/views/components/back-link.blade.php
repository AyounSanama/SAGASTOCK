{{-- Le lien « ← Retour » en haut d'une fiche : il dit où l'on retourne. --}}
@props(['href'])
<p class="page-back"><a href="{{ $href }}"><span class="material-symbols-outlined" aria-hidden="true">arrow_back</span>{{ $slot }}</a></p>
