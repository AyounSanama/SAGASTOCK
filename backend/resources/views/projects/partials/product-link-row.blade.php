{{-- Une ligne : un niveau de soins, une population, une pathologie. --}}
<div class="pf-row" data-link-row>
 <label>Niveau de soins *<select name="links[{{ $index }}][care_level_id]" required><option value="">Choisir…</option>@foreach($choices['care_level'] as $choice)<option value="{{ $choice->id }}" @selected(($row['care_level_id'] ?? null) === $choice->id)>{{ $choice->name }}</option>@endforeach</select></label>
 <label>Population<select name="links[{{ $index }}][target_population_id]"><option value="">Toutes</option>@foreach($choices['target_population'] ?? [] as $choice)<option value="{{ $choice->id }}" @selected(($row['target_population_id'] ?? null) === $choice->id)>{{ $choice->name }}</option>@endforeach</select></label>
 <label>Pathologie<select name="links[{{ $index }}][pathology_id]"><option value="">Toutes</option>@foreach($choices['pathology'] ?? [] as $choice)<option value="{{ $choice->id }}" @selected(($row['pathology_id'] ?? null) === $choice->id)>{{ $choice->name }}</option>@endforeach</select></label>
 <button type="button" class="app-icon-button danger" data-link-remove title="Retirer cette ligne" aria-label="Retirer cette ligne"><span class="material-symbols-outlined">delete</span></button>
</div>
