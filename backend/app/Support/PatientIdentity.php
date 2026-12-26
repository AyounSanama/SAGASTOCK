<?php

namespace App\Support;

use App\Models\Patient;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** L'âge et le sexe d'un patient : la même règle pour le site et le téléphone. */
class PatientIdentity
{
    /** Le message quand il manque la date et l'âge. */
    public const AGE_MESSAGE = 'Indiquez la date de naissance ou l’âge.';

    /** L'âge a été tapé : on calcule une date, marquée « environ ». Une vraie date passe toujours avant. */
    public static function prepare(Request $request): void
    {
        $age = $request->input('age');
        if ($request->filled('date_of_birth')) {
            return;
        }
        if (is_numeric($age) && (int) $age == $age && $age >= 0 && $age <= 120) {
            $today = LocalTime::today();
            $date = $request->input('age_unit') === 'months' ? $today->subMonthsNoOverflow((int) $age) : $today->subYearsNoOverflow((int) $age);
            $request->merge(['date_of_birth' => $date->toDateString(), 'date_of_birth_estimated' => true]);
        }
    }

    /**
     * Les règles. Un envoi qui attendait sur un téléphone peut venir d'une ancienne
     * version, sans âge ni sexe : on l'accepte, et la fiche sera à compléter.
     * Pour une fiche qui existe, on peut corriger le nom sans redonner l'âge, mais jamais l'effacer ($complete : tout est demandé).
     */
    public static function rules(Request $request, ?Patient $patient = null, bool $complete = false): array
    {
        $late = $patient === null && $request->hasHeader('X-Offline-Age');
        $presence = match (true) {
            $late => ['nullable'],
            $patient !== null && ! $complete => ['sometimes', 'required'],
            default => ['required'],
        };
        // « Autre » et « Inconnu » ne sont plus proposés, mais une ancienne fiche garde sa valeur.
        $sexes = array_filter(['female', 'male', $patient?->sex, ...($late ? ['other', 'unknown'] : [])]);

        return [
            'date_of_birth' => [...$presence, ...array_slice(FormFields::pastDate(from: '1900-01-01'), 1)],
            'date_of_birth_estimated' => ['nullable', 'boolean'],
            'sex' => [...$presence, Rule::in($sexes)],
            'age' => ['nullable', 'integer', 'min:0', $request->input('age_unit') === 'months' ? 'max:59' : 'max:120'],
            'age_unit' => ['nullable', Rule::in(['years', 'months'])],
        ];
    }

    /** Garde seulement ce qui va dans la fiche. */
    public static function clean(array $data): array
    {
        unset($data['age'], $data['age_unit']);
        if (array_key_exists('date_of_birth', $data)) {
            $data['date_of_birth_estimated'] = filled($data['date_of_birth']) && (bool) ($data['date_of_birth_estimated'] ?? false);
        }

        return $data;
    }
}
