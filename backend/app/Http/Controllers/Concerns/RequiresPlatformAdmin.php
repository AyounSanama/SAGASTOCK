<?php

namespace App\Http\Controllers\Concerns;

use App\Services\GovernanceService;
use Illuminate\Http\Request;

/** Laisse passer seulement l’Admin Sago. */
trait RequiresPlatformAdmin
{
    /** Laisse passer seulement l’Admin Sago. */
    private function platformAdmin(Request $request): void
    {
        abort_unless(
            app(GovernanceService::class)->roleCode($request->user()) === GovernanceService::SAGO_ADMIN
                && $this->scopes->isPlatform($request->user()),
            403,
        );
    }
}
