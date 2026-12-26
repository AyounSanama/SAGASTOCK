<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Concerns\ReadsRefusalReason;
use App\Http\Controllers\Controller;
use App\Models\HealthFacility;
use App\Models\Mission;
use App\Models\Site;
use App\Models\User;
use App\Services\CoordinationService;
use App\Services\HealthFacilityManagementService;
use App\Services\UserScopeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** AM-172 — « Ma Coordination » (API, pour le mobile). Mêmes règles que le Web. */
class CoordinationController extends Controller
{
    use ReadsRefusalReason;

    public function __construct(
        private readonly CoordinationService $coordination,
        private readonly UserScopeService $scopes,
    ) {
    }

    /**
     * Rend tout ce qu’il faut pour « Ma Coordination ».
     *
     * Adresse : GET /coordination/overview.
     * Qui : Coordination (lecture seule comprise) (droit « missions.view »).
     * Téléphone : page « Ma Coordination ».
     * Site : page « Ma Coordination ».
     * Change : rien, on lit seulement.
     * Protection : le service vérifie que c’est bien une coordination de la personne. « can_act » dit si on montre
     *   les boutons.
     */
    public function overview(Request $request): JsonResponse
    {
        $this->coordination->assertCoordinator($request->user());
        $missionIds = $this->scopes->coordinationMissionIds($request->user());
        $mission = Mission::with('country')->findOrFail($request->query('mission_id', $missionIds->first()));
        abort_unless($missionIds->contains($mission->id), 404);
        $data = $this->coordination->overview($request->user(), $mission);
        $facilities = $data['facilities']->load(['targetPopulations:id,name', 'pathologies:id,name']);
        $sites = Site::whereIn('health_facility_id', $facilities->pluck('id'))->pluck('health_facility_id', 'id');
        $accountsByFacility = $data['facility_accounts']->groupBy(fn (User $user) => $sites[$user->roles->first()?->pivot?->scope_id] ?? null);
        $declarers = User::whereIn('id', $facilities->pluck('declared_by')->filter()->unique())->pluck('name', 'id');
        $management = app(HealthFacilityManagementService::class);
        $projectCodes = $data['projects']->pluck('code', 'id');

        return response()->json([
            'mission' => $mission->only(['id', 'code', 'name']) + ['country' => $mission->country?->name],
            'can_act' => ! $request->user()->read_only,
            'stats' => $data['stats'],
            'projects' => $data['projects']->map(fn ($project) => $project->only([
                'id',
                'code',
                'name',
                'type',
                'type_label',
                'status',
                'status_label',
                'donor_name',
                'admin_name',
                'validated_facilities_count',
                'pending_facilities_count',
            ]))->values(),
            'facilities' => $facilities->map(fn ($facility) => [
                ...$facility->only([
                    'id',
                    'code',
                    'name',
                    'validation_status',
                    'validation_status_label',
                    'refusal_reason',
                    'suspension_reason',
                    'created_at',
                    'order_period_months',
                    'delivery_lead_time_months',
                    'safety_stock_months',
                    'region',
                    'district',
                    'locality',
                ]),
                'category' => $facility->facilityCategory?->name,
                'care_level' => $facility->careLevels->pluck('name')->join(', ') ?: null,
                'declared_by' => $declarers[$facility->declared_by] ?? null,
                'target_populations' => $facility->targetPopulations->pluck('name')->values(),
                'pathologies' => $facility->pathologies->pluck('name')->values(),
                // Coût de génération limité aux FOSA en attente (écran « À valider »).
                'standard_list_count' => $facility->validation_status === HealthFacility::STATUS_PENDING
                    ? $management->standardList($facility)
                        ->count() : null,
                'projects' => $facility->projects->map->only(['id', 'code', 'name'])->values(),
                'accounts' => ($accountsByFacility[$facility->id] ?? collect())->map(fn (User $user) => [
                    ...$user->only(['id', 'name', 'username', 'is_active']),
                    'role' => $user->roles->first()?->code === 'site_admin' ? 'Admin FOSA' : 'Agent FOSA',
                    'status' => CoordinationService::accountStatus($user)['label'],
                    'is_locked' => $user->locked_until?->isFuture() ?? false,
                    'last_login_at' => $user->last_login_at?->toIso8601String(),
                ])->values(),
            ])->values(),
            // Page « Paramètres » du téléphone : les comptes à débloquer.
            'blocked' => $this->coordination->blockedAccounts($request->user())->map(fn (User $user) => [
                ...$user->only(['id', 'name', 'username']),
                'role' => $user->roles->first()?->name,
                'locked_since' => $user->locked_since?->toIso8601String(),
                'can_act' => $request->user()->can('setActive', $user),
            ])->values(),
            'accounts' => $data['coordination_accounts']->map(function (User $user) use ($projectCodes) {
                $projectRole = $user->roles->firstWhere('code', 'project_admin');

                return [
                    ...$user->only(['id', 'name', 'username', 'email', 'is_active', 'read_only']),
                    'role' => $projectRole
                        ? 'Admin Projet, '.($projectCodes[$projectRole->pivot->scope_id] ?? '—')
                        : 'Coordination (lecture seule)',
                    'status' => CoordinationService::accountStatus($user)['label'],
                    'is_locked' => $user->locked_until?->isFuture() ?? false,
                ];
            })->values(),
        ]);
    }

    /**
     * Rend les chiffres du tableau de bord de la coordination.
     *
     * Adresse : GET /coordination/dashboard.
     * Qui : Coordination (lecture seule comprise) (droit « missions.view »).
     * Téléphone : tableau de bord de la Coordination.
     * Site : tableau de bord de la Coordination.
     * Change : rien, on lit seulement.
     * Protection : le service vérifie que c’est bien une coordination de la personne.
     */
    public function dashboard(Request $request): JsonResponse
    {
        $this->coordination->assertCoordinator($request->user());
        $missionIds = $this->scopes->coordinationMissionIds($request->user());
        $mission = Mission::with('country')->findOrFail($request->query('mission_id', $missionIds->first()));
        abort_unless($missionIds->contains($mission->id), 404);

        return response()->json([
            'mission' => $mission->only(['id', 'code', 'name']) + ['country' => $mission->country?->name],
            ...$this->coordination->dashboard($request->user(), $mission),
        ]);
    }

    /**
     * Rend le journal de la coordination.
     *
     * Adresse : GET /coordination/journal.
     * Qui : Coordination (lecture seule comprise) (droit « missions.view »).
     * Téléphone : aucun bouton aujourd’hui.
     * Site : « Ma Coordination », le journal.
     * Change : rien, on lit seulement.
     * Protection : le service vérifie que c’est bien une coordination de la personne.
     */
    public function journal(Request $request): JsonResponse
    {
        $this->coordination->assertCoordinator($request->user());

        return response()->json(['data' => $this->coordination->journal(
            $request->user(),
            $request->integer('days') ?: null,
        )]);
    }

    /**
     * Dit oui à une FOSA qui attend.
     *
     * Adresse : POST /coordination/facilities/{facility}/validate.
     * Qui : Coordination (droit « missions.view »).
     * Téléphone : « Ma Coordination », valider une FOSA.
     * Site : « Ma Coordination », valider une FOSA.
     * Change : la FOSA peut commencer à travailler. C’est noté au journal.
     * Protection : la FOSA doit être dans ses projets, sinon « introuvable ». La lecture seule ne peut rien
     *   changer.
     */
    public function validateFacility(Request $request, string $facility): JsonResponse
    {
        $model = $this->coordination->facility($request->user(), $facility);
        $this->coordination->validate($request, $model);

        return response()->json(['facility' => $model->fresh()]);
    }

    /**
     * Dit non à une FOSA, avec un motif.
     *
     * Adresse : POST /coordination/facilities/{facility}/refuse.
     * Qui : Coordination (droit « missions.view »).
     * Téléphone : « Ma Coordination », bouton « Refuser ».
     * Site : « Ma Coordination », « Refuser avec un motif ».
     * Change : la FOSA est refusée et le motif est gardé. C’est noté au journal.
     * Protection : la FOSA doit être dans ses projets, sinon « introuvable ». La lecture seule ne peut rien
     *   changer. Le motif est obligatoire.
     */
    public function refuseFacility(Request $request, string $facility): JsonResponse
    {
        $model = $this->coordination->facility($request->user(), $facility);
        $this->coordination->refuse($request, $model, $this->reason($request));

        return response()->json(['facility' => $model->fresh()]);
    }

    /**
     * Met une FOSA en pause, avec un motif.
     *
     * Adresse : POST /coordination/facilities/{facility}/suspend.
     * Qui : Coordination (droit « missions.view »).
     * Téléphone : « Ma Coordination », suspendre une FOSA.
     * Site : « Ma Coordination », bouton « Suspendre ».
     * Change : la FOSA est en pause et le motif est gardé. C’est noté au journal.
     * Protection : la FOSA doit être dans ses projets, sinon « introuvable ». La lecture seule ne peut rien
     *   changer. Le motif est obligatoire.
     */
    public function suspendFacility(Request $request, string $facility): JsonResponse
    {
        $model = $this->coordination->facility($request->user(), $facility);
        $this->coordination->suspend($request, $model, $this->reason($request));

        return response()->json(['facility' => $model->fresh()]);
    }

    /**
     * Remet une FOSA en service.
     *
     * Adresse : POST /coordination/facilities/{facility}/reactivate.
     * Qui : Coordination (droit « missions.view »).
     * Téléphone : « Ma Coordination », réactiver une FOSA.
     * Site : « Ma Coordination », bouton « Réactiver ».
     * Change : la FOSA revient en service. C’est noté au journal.
     * Protection : la FOSA doit être dans ses projets, sinon « introuvable ». La lecture seule ne peut rien
     *   changer.
     */
    public function reactivateFacility(Request $request, string $facility): JsonResponse
    {
        $model = $this->coordination->facility($request->user(), $facility);
        $this->coordination->reactivate($request, $model);

        return response()->json(['facility' => $model->fresh()]);
    }

    /**
     * Éteint un compte.
     *
     * Adresse : POST /coordination/accounts/{user}/suspend et POST /security/accounts/{user}/suspend.
     * Qui : Admin Sago et Coordination (droit « missions.view » ou « audit.view »).
     * Téléphone : « Ma Coordination » et page « Journal d’audit » (Sago).
     * Site : les mêmes pages.
     * Change : la personne ne peut plus entrer. C’est noté au journal.
     * Protection : seulement les comptes que la personne commande (UserPolicy). Jamais le sien. La lecture seule
     *   ne peut rien changer.
     */
    public function suspendAccount(Request $request, User $user): JsonResponse
    {
        $this->coordination->setAccountActive($request, $user, false);

        return response()->json(['user' => $user->fresh()->only(['id', 'username', 'is_active'])]);
    }

    /**
     * Débloque un compte fermé après trop d’essais.
     *
     * Adresse : POST /coordination/accounts/{user}/unlock et POST /security/accounts/{user}/unlock.
     * Qui : Admin Sago et Coordination (droit « missions.view » ou « audit.view »).
     * Téléphone : « Ma Coordination » et page « Journal d’audit » (Sago).
     * Site : les mêmes pages.
     * Change : la personne peut essayer à nouveau d’entrer. C’est noté au journal.
     * Protection : seulement les comptes que la personne commande (UserPolicy). Jamais le sien. La lecture seule
     *   ne peut rien changer.
     */
    public function unlockAccount(Request $request, User $user): JsonResponse
    {
        $this->coordination->unlockAccount($request, $user);

        return response()->json(['user' => $user->fresh()->only(['id', 'username', 'is_active'])]);
    }

    /**
     * Rallume un compte.
     *
     * Adresse : POST /coordination/accounts/{user}/reactivate et POST /security/accounts/{user}/reactivate.
     * Qui : Admin Sago et Coordination (droit « missions.view » ou « audit.view »).
     * Téléphone : « Ma Coordination » et page « Journal d’audit » (Sago).
     * Site : les mêmes pages.
     * Change : la personne peut de nouveau entrer. C’est noté au journal.
     * Protection : seulement les comptes que la personne commande (UserPolicy). Jamais le sien. La lecture seule
     *   ne peut rien changer.
     */
    public function reactivateAccount(Request $request, User $user): JsonResponse
    {
        $this->coordination->setAccountActive($request, $user, true);

        return response()->json(['user' => $user->fresh()->only(['id', 'username', 'is_active'])]);
    }
}
