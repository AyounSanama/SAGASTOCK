<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AuditTrailService;
use App\Services\LoginGuardService;
use App\Services\SuspiciousActivityService;
use App\Services\UserScopeService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** La page « Journal d'audit » : toutes les actions, les activités suspectes et les comptes bloqués. */
class AuditTrailController extends Controller
{
    /** Montre le journal, avec ses filtres. */
    public function index(Request $request, AuditTrailService $trail, SuspiciousActivityService $suspicious, UserScopeService $scopes): View
    {
        // On vérifie ce que la personne a tapé dans les filtres.
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:120'],
            'family' => ['nullable', Rule::in(array_keys(AuditTrailService::FAMILIES))],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'tab' => ['nullable', Rule::in(['all', 'suspicious', 'blocked'])],
        ]);
        $tab = $filters['tab'] ?? 'all';
        unset($filters['tab']);
        // Les comptes que cette personne peut voir et dont la porte est fermée, ou qui sont désactivés.
        $blocked = LoginGuardService::withLockTime(LoginGuardService::lockedOrDisabledCoordination($scopes->users($request->user(), User::query()))->select('users.*'))->with('roles', 'organization:id,name')->orderBy('name')->get();
        $alerts = $suspicious->alerts($request->user());

        return view('security.audit', [
            // 25 lignes par page.
            'logs' => $trail->query($request->user(), [...$filters, 'suspicious' => $tab === 'suspicious'])->paginate(25)->withQueryString(),
            'families' => AuditTrailService::FAMILIES,
            'filters' => $filters,
            'trail' => $trail,
            'tab' => $tab,
            'alerts' => $alerts,
            'blocked' => $blocked,
        ]);
    }
}
