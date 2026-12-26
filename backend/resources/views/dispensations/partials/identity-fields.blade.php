{{-- Le sexe et l'âge d'un patient. $sheet : la fenêtre où ils sont. --}}
<label class="field">Sexe *<select name="sex" required><option value="">Choisir…</option>@foreach(['female' => 'Féminin', 'male' => 'Masculin'] as $value => $label)<option value="{{ $value }}" @selected($o($sheet, 'sex') === $value)>{{ $label }}</option>@endforeach</select></label>
<label class="field">Date de naissance<input type="date" name="date_of_birth" value="{{ $o($sheet, 'date_of_birth') }}" min="1900-01-01" max="{{ \App\Support\LocalTime::today()->toDateString() }}"></label>
<label class="field">Ou l’âge, si la date n’est pas connue<input type="number" name="age" min="0" max="120" step="1" value="{{ $o($sheet, 'age') }}"></label>
<label class="field">Âge en<select name="age_unit"><option value="years" @selected($o($sheet, 'age_unit') !== 'months')>Années</option><option value="months" @selected($o($sheet, 'age_unit') === 'months')>Mois (moins de 5 ans)</option></select></label>
