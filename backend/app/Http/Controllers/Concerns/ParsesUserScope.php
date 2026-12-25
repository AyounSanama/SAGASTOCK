<?php

namespace App\Http\Controllers\Concerns;

use App\Models\HealthFacility;
use App\Models\Mission;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Site;

/** Lit le périmètre choisi pour un compte, par exemple « site:123 ». */
trait ParsesUserScope
{
    /** Lit l’endroit choisi, écrit « type:identifiant ». */
    private function parseScope(string $scope): array
    {
        if ($scope === 'platform') {
            return ['platform', null];
        }
        [$type, $id] = array_pad(explode(':', $scope, 2), 2, null);
        abort_unless(
            $id && in_array($type, ['organization', 'mission', 'project', 'facility', 'site'], true),
            422,
            'Périmètre invalide.',
        );
        $exists = match ($type) {
            'organization' => Organization::whereKey($id)->exists(),
            'mission' => Mission::whereKey($id)->exists(),
            'project' => Project::whereKey($id)->exists(),
            'facility' => HealthFacility::whereKey($id)->exists(),
            'site' => Site::whereKey($id)->exists(),
        };
        abort_unless($exists, 422, 'Périmètre introuvable.');

        return [$type, $id];
    }
}
