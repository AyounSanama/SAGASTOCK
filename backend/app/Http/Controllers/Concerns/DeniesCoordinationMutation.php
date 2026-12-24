<?php

namespace App\Http\Controllers\Concerns;

use App\Services\GovernanceService;
use Illuminate\Http\Request;

/** Empêche la Coordination de modifier une mission. */
trait DeniesCoordinationMutation
{
    /** Refuse si la personne est de la Coordination. */
    private function denyCoordinationMutation(Request $request): void
    {
        abort_if(
            app(GovernanceService::class)->roleCode($request->user()) === GovernanceService::COORDINATION_ADMIN,
            403,
        );
    }
}
