<?php

namespace App\Http\Requests;

use App\Models\Project;
use App\Support\EnglishTexts;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/** Vérifie la configuration médicale d'un projet : mêmes règles pour le site et le téléphone. */
class SaveProjectMedicalConfigurationRequest extends FormRequest
{
    /** Dit si la personne a le droit d’envoyer ce formulaire. */
    public function authorize(): bool
    {
        $project = $this->route('project');
        abort_unless($project instanceof Project, 404);
        // Configuration structurante : Coordination uniquement (cahier des charges).
        Gate::forUser($this->user())->authorize('configure', $project);

        return true;
    }

    /** Range les informations avant de les vérifier. */
    protected function prepareForValidation(): void
    {
        // Le formulaire du site range les niveaux par identifiant : on ne garde que les niveaux cochés.
        $levels = $this->input('levels');
        if (is_array($levels) && ! array_is_list($levels)) {
            $this->merge(['levels' => collect($levels)
                ->filter(fn ($level) => is_array($level) && ! empty($level['selected']))
                ->map(fn (array $level, string $id) => [
                    'care_level_id' => $id,
                    'target_population_ids' => array_values((array) ($level['target_population_ids'] ?? [])),
                    'pathologies' => $this->pathologyRows($level['pathologies'] ?? []),
                ])->values()->all()]);
        }
        if ($this->has('pathologies')) {
            $this->merge(['pathologies' => $this->pathologyRows($this->input('pathologies'))]);
        }
    }

    /** [pathologie => populations] devient une liste de lignes. Une liste déjà faite ne change pas. */
    private function pathologyRows(mixed $pathologies): mixed
    {
        if (! is_array($pathologies) || array_is_list($pathologies)) {
            return $pathologies;
        }

        return collect($pathologies)
            ->map(fn ($populations, $id) => ['pathology_id' => $id, 'target_population_ids' => array_values((array) $populations)])
            ->filter(fn (array $row) => $row['target_population_ids'] !== [])->values()->all();
    }

    /** Les règles : ce qui est obligatoire, et ce qui est permis. */
    public function rules(): array
    {
        if ($this->has('levels')) {
            return [
                'levels' => ['required', 'array', 'min:1', 'max:50'],
                'levels.*.care_level_id' => ['required', 'uuid', 'distinct'],
                'levels.*.target_population_ids' => ['required', 'array', 'min:1'],
                'levels.*.target_population_ids.*' => ['uuid'],
                'levels.*.pathologies' => ['nullable', 'array'],
                'levels.*.pathologies.*.pathology_id' => ['required', 'uuid'],
                'levels.*.pathologies.*.target_population_ids' => ['required', 'array', 'min:1'],
                'levels.*.pathologies.*.target_population_ids.*' => ['uuid'],
            ];
        }

        // Un ancien téléphone envoie un seul choix pour tous les niveaux : on le comprend encore.
        return [
            'care_level_ids' => ['required', 'array', 'min:1'],
            'care_level_ids.*' => ['uuid'],
            'target_population_ids' => ['required', 'array', 'min:1'],
            'target_population_ids.*' => ['uuid'],
            'pathologies' => ['nullable', 'array'],
            'pathologies.*.pathology_id' => ['required', 'uuid'],
            'pathologies.*.target_population_ids' => ['required', 'array', 'min:1'],
            'pathologies.*.target_population_ids.*' => ['uuid'],
        ];
    }

    /** Les phrases montrées quand une règle n’est pas suivie. */
    public function messages(): array
    {
        return [
            'levels.required' => 'Cochez au moins un niveau de soins.',
            'levels.*.target_population_ids.required' => 'Cochez au moins une population cible pour chaque niveau de soins choisi.',
        ];
    }

    /** Le nom français de chaque champ. */
    public function attributes(): array
    {
        return EnglishTexts::translated([
            'care_level_ids' => 'niveaux de soins',
            'target_population_ids' => 'populations cibles',
            'pathologies' => 'pathologies',
        ]);
    }
}
