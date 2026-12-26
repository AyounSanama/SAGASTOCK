<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AuditTrailService;
use App\Services\CoordinationService;
use App\Services\LoginGuardService;
use App\Services\SuspiciousActivityService;
use App\Services\UserScopeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Le journal d'audit pour le téléphone : mêmes règles que la page du site. */
class AuditController extends Controller
{
    /**
     * Montre le journal.
     *
     * Adresse : GET /security/audits.
     * Qui : Admin Sago (droit « audit.view »).
     * Téléphone : page « Journal d’audit ».
     * Site : page « Journal d’audit ».
     * Change : rien, on lit seulement.
     * Protection : 50 lignes à la fois. Le journal ne se modifie pas d’ici.
     */
    public function index(Request $request, AuditTrailService $trail): JsonResponse
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:120'],
            'family' => ['nullable', 'string', 'max:60'],
            'event' => ['nullable', 'string', 'max:80'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'suspicious' => ['nullable', 'boolean'],
        ]);

        // À chaque ligne on ajoute son nom simple et si elle mérite l'attention.
        return response()->json($trail->query($request->user(), $filters)->paginate(50)->through(fn ($log) => [
            ...$log->toArray(),
            'label' => $trail->label($log->event),
            'sensitive' => $trail->isSensitive($log->event),
        ]));
    }

    /**
     * Les activités suspectes et les comptes bloqués ou désactivés.
     *
     * Adresse : GET /security/alerts.
     * Qui : Admin Sago (droit « audit.view »).
     * Téléphone : page « Journal d’audit », les alertes et les comptes bloqués.
     * Site : page « Journal d’audit ».
     * Change : rien, on lit seulement.
     * Protection : « can_act » dit au téléphone s’il peut montrer les boutons. Le serveur revérifie à chaque
     *   geste.
     */
    public function alerts(
        Request $request,
        SuspiciousActivityService $suspicious,
        UserScopeService $scopes,
    ): JsonResponse {
        $actor = $request->user();
        $blocked = LoginGuardService::withLockTime(LoginGuardService::lockedOrDisabledCoordination($scopes->users($actor, User::query()))->select('users.*'))
            ->with('roles')
            ->orderBy('name')
            ->get();

        return response()->json([
            'alerts' => $suspicious->alerts($actor)->map(fn (array $alert) => [
                ...collect($alert)->except(['user', 'at']), 'at' => $alert['at']->toIso8601String(),
                'account' => $alert['user'] ? $this->account($actor, $alert['user']) : null,
            ]),
            'blocked' => $blocked->map(fn (User $user) => $this->account($actor, $user)),
        ]);
    }

    /** Une fiche courte du compte, avec le droit d'agir dessus ou non. */
    private function account(User $actor, User $user): array
    {
        return [
            ...$user->only(['id', 'name', 'username', 'is_active']),
            'role' => $user->roles->first()?->name,
            'is_locked' => $user->locked_until?->isFuture() ?? false,
            // Le blocage n'a plus de fin : on donne le moment où il a commencé.
            'locked_since' => $user->locked_since?->toIso8601String(),
            'status' => CoordinationService::accountStatus($user)['label'],
            'can_act' => $actor->can('setActive', $user),
        ];
    }
}
