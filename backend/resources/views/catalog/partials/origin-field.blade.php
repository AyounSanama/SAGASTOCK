{{--
    « Origine (ONG/Bailleur) » d'un lot. Un seul choix possible : il est déjà mis.
    Variables : $origins (les choix), $id (l'id du champ), $required (oui ou non).
--}}
<label for="{{ $id }}">Origine (ONG/Bailleur){{ $required ? ' *' : '' }}</label>
<select id="{{ $id }}" name="origin_id" @required($required) aria-describedby="{{ $id }}-help"><option value="">{{ $origins['origins'] ? 'Sélectionner une origine' : 'Aucune origine' }}</option>@foreach($origins['origins'] as $origin)<option value="{{ $origin['id'] }}" @selected($origin['id'] === $origins['default'])>{{ $origin['label'] }}</option>@endforeach</select>
@if($origins['problem'])<small class="muted" id="{{ $id }}-help">{{ $origins['problem'] }}</small>@endif
