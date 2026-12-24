<?php

namespace App\Http\Controllers\Concerns;

use App\Models\Organization;
use App\Models\Project;

/** Vérifie que le projet est bien dans cette organisation. */
trait ChecksProjectOwner
{
    /** Vérifie que le projet est à cette organisation et à la personne. */
    private function projectIn(Organization $organization, Project $project): void
    {
        abort_unless($project->organization_id === $organization->id, 404);
        abort_unless($this->scopes->projects(request()->user())->whereKey($project->id)->exists(), 404);
    }
}
