<?php

namespace App\Http\Controllers\Concerns;

use App\Models\Organization;
use Illuminate\Http\Request;

/** Vérifie que l’utilisateur a le droit de voir cette organisation. */
trait ChecksOrganizationAccess
{
    /** Vérifie que l’organisation est bien à la personne ; sinon « introuvable ». */
    private function accessible(Request $request, Organization $organization): void
    {
        abort_unless($this->scopes->organizations($request->user())->whereKey($organization->id)->exists(), 404);
    }
}
