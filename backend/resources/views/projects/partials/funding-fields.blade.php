{{-- Lot E2 — Les cases du bailleur et des programmes, les mêmes à la création et à la modification.
     Longues, elles défilent. Cocher une case choisit aussi son code plus haut (voir funding-link).
     Un bailleur mis en pause reste affiché sur le projet qui l'a déjà : sinon il serait perdu en enregistrant. --}}
@php
    $current = $project ?? null;
    $donorIds = $current ? $current->donors->pluck('id')->all() : (array) old('donor_ids', []);
    $programIds = $current ? $current->programs->pluck('id')->all() : (array) old('program_ids', []);
@endphp
{{-- Dit au serveur que les cases étaient bien là, même si aucune n'est cochée. --}}
<input type="hidden" name="donor_ids" value=""><input type="hidden" name="program_ids" value="">
<fieldset class="funding-picker"><legend>Bailleur <small>(un projet par code bailleur)</small></legend><div class="funding-options">@forelse($donors->merge($current?->donors ?? [])->unique('id') as $donor)<label><input type="radio" name="donor_ids[]" value="{{ $donor->id }}" data-code="{{ $donor->code }}" @checked(in_array($donor->id, $donorIds, true))><span>{{ $donor->name }} <small>{{ $donor->code }}</small></span></label>@empty<p>Aucun bailleur disponible. <a href="{{ route('modules.funding') }}">Ajouter un bailleur</a></p>@endforelse</div></fieldset>
<fieldset class="funding-picker"><legend>Programme(s)</legend><div class="funding-options">@forelse($programs->merge($current?->programs ?? [])->unique('id') as $program)<label><input type="checkbox" name="program_ids[]" value="{{ $program->id }}" data-code="{{ $program->code }}" @checked(in_array($program->id, $programIds, true))><span>{{ $program->name }} <small>{{ $program->code }}</small></span></label>@empty<p>Aucun programme disponible. <a href="{{ route('modules.funding') }}">Ajouter un programme</a></p>@endforelse</div></fieldset>
