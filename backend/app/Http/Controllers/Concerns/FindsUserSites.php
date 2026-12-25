<?php

namespace App\Http\Controllers\Concerns;

use App\Models\Organization;
use App\Models\Site;
use Illuminate\Http\Request;

/** Trouve les sites que l’utilisateur a le droit d’utiliser. */
trait FindsUserSites
{
    /** Les identifiants des sites que la personne peut voir. */
    private function siteIds(Request $request, Organization $organization)
    {
        return $this->scopes->sites($request->user())
            ->whereHas('healthFacility', fn ($q) => $q->where('organization_id', $organization->id))
            ->pluck('id');
    }

    /** Retrouve un site, seulement si la personne peut le voir. */
    private function site(Request $request, Organization $organization, string $id): Site
    {
        return $this->scopes->sites($request->user())
            ->whereKey($id)
            ->whereHas('healthFacility', fn ($q) => $q->where('organization_id', $organization->id))
            ->firstOrFail();
    }
}
