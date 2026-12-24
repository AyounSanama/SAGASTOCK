<?php

namespace App\Http\Controllers\Concerns;

use App\Models\Organization;
use Illuminate\Http\Request;

/** Vérifie la permission, l’organisation, et que le module Stocks est allumé. */
trait ChecksStockAccess
{
    /** Vérifie le droit, et que l’organisation est bien à la personne. */
    private function access(Request $request, Organization $organization, string $permission): void
    {
        abort_unless($request->user()->hasPermission($permission), 403);
        abort_unless($this->scopes->organizations($request->user())->whereKey($organization->id)->exists(), 404);
        abort_unless($this->modules->isEnabled('stocks', $organization->id), 403, 'Le module Stocks est désactivé.');
    }
}
