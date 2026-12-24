<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\DelegatedRight;
use App\Models\Mission;
use App\Models\Project;
use App\Models\Site;
use App\Models\User;
use App\Support\DelegableRights;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Les boutons de droits, du chef vers le niveau juste en dessous.
 * C'est ici, et seulement ici, qu'un bouton change ce qu'une personne peut faire.
 */
class DelegatedRightsService
{
    /** Comme la synchronisation du téléphone : au-delà, il est bloqué. */
    private const OFFLINE_DAYS = 30;

    /** Au journal : l'heure d'un bouton touché sans Internet. */
    private const MADE_OFFLINE = 'fait sans Internet le';

    /** Ce qu'on dit à la personne quand son chef a éteint le droit. */
    public const CUT_MESSAGE = 'Votre responsable a désactivé ce droit. Demandez-lui de le réactiver.';

    /** Ce qu'on dit à l'Admin FOSA quand l'Admin Projet a éteint le droit pour toute la FOSA (lot D5). */
    public const SITE_CUT_MESSAGE = 'L’Admin Projet a désactivé ce droit pour toute la FOSA.';

    public function __construct(
        private GovernanceService $governance,
        private UserScopeService $scopes,
        private AuditService $audit,
    ) {}

    /**
     * Les vrais droits de la personne : ceux de son rôle, plus ceux donnés à son compte,
     * moins ceux que son chef a éteints. Un seul bouton éteint suffit à couper.
     *
     * @return Collection<int, string>
     */
    public function permissions(User $user): Collection
    {
        return $this->granted($user)
            ->when($user->read_only, fn (Collection $all) => $all->filter(fn (string $code) => User::isReadPermission($code)))
            ->values();
    }

    /** Les mêmes droits, sans tenir compte de la « lecture seule » (vérifiée à part par hasPermission). */
    public function granted(User $user, ?CarbonInterface $madeAt = null): Collection
    {
        $roles = $user->roles()->with('permissions:id,code')->get();
        $codes = $roles->pluck('permissions')->flatten()->pluck('code')->merge($user->directPermissions()->pluck('code'));

        [$given, $cut] = $this->touched($user, $roles)->partition(
            // Coupé APRÈS que le travail a été fait hors ligne : à ce moment-là, le droit était encore allumé.
            fn (DelegatedRight $right) => $right->enabled || ($madeAt && $right->changed_at->gt($madeAt)),
        );
        // Seul un bouton d'Agent peut AJOUTER un droit. Ailleurs, « allumé » veut dire « comme son rôle ».
        $given = $given->where('scope_type', 'user');
        $codesOf = fn (Collection $rights) => $rights->flatMap(fn (DelegatedRight $right) => DelegableRights::codes($right->scope_type, $right->right_key));

        return $codes->merge($codesOf($given))->diff($codesOf($cut))->unique()->values();
    }

    /** Cette personne a-t-elle un de ces droits, maintenant ou au moment de son travail hors ligne ? */
    public function allows(User $user, Collection $codes): bool
    {
        // On retient le dernier « non » : si la page se ferme juste après, on saura dire pourquoi (refusalMessage).
        request()->attributes->set('refused_codes', null);
        if ($this->granted($user)->intersect($codes)->isNotEmpty()) {
            return true;
        }
        $madeAt = $this->madeOfflineAt($user);
        if (! $madeAt || $this->granted($user, $madeAt)->intersect($codes)->isEmpty()) {
            request()->attributes->set('refused_codes', $codes->all());

            return false;
        }
        // On le retient : si l'envoi réussit, il sera noté au journal (noteLateWork).
        request()->attributes->set('late_work_codes', $codes->all());

        return true;
    }

    /**
     * Quand ce travail a été fait sur le téléphone, sans Internet (lot D4).
     * Le téléphone envoie l'ÂGE de l'action en secondes : une horloge mal réglée ne gêne donc pas.
     * Seulement pour un envoi numéroté, de la personne connectée, et vieux de 30 jours au plus.
     */
    public function madeOfflineAt(User $user): ?CarbonInterface
    {
        $request = request();
        $age = (string) $request->header('X-Offline-Age');
        if ($request->isMethodSafe() || ! $request->hasHeader('Idempotency-Key') || ! $request->is('api/*')
            || $request->user()?->getKey() !== $user->getKey()
            || preg_match('/^\d{1,7}$/', $age) !== 1 || (int) $age > self::OFFLINE_DAYS * 86400) {
            return null;
        }

        return now()->subSeconds((int) $age);
    }

    /** Écrit au journal qu'un travail fait avant la coupure a été accepté après. */
    public function noteLateWork(Request $request): void
    {
        $codes = $request->attributes->get('late_work_codes');
        $madeAt = $codes ? $this->madeOfflineAt($request->user()) : null;
        if (! $madeAt) {
            return;
        }
        $right = $this->touched($request->user(), $request->user()->roles()->get())
            ->first(fn (DelegatedRight $right) => ! $right->enabled && array_intersect(DelegableRights::codes($right->scope_type, $right->right_key), $codes));
        if ($right) {
            $this->audit->record($request, 'delegated_right.late_work', $right, [], [
                'droit' => DelegableRights::labels($right->scope_type)[$right->right_key],
                'pour' => $this->placeName($right->scope_type, $right->scope_id),
                'fait le' => $madeAt->local()->format('d/m/Y H:i'),
                'coupé le' => $right->changed_at->local()->format('d/m/Y H:i'),
            ]);
        }
    }

    /** La phrase claire à montrer après un refus, ou rien si ce n'est pas le chef qui a coupé le droit. */
    public function refusalMessage(Request $request): ?string
    {
        $user = $request->user();
        $codes = $request->attributes->get('refused_codes');

        return $user && ! $user->read_only && $codes && $this->isCut($user, collect($codes)) ? self::CUT_MESSAGE : null;
    }

    /** Vrai si la personne aurait ce droit, mais que son chef l'a éteint. Sert à donner un message clair. */
    public function isCut(User $user, Collection $codes): bool
    {
        return $this->granted($user, now()->subCentury())->intersect($codes)->isNotEmpty()
            && $this->granted($user)->intersect($codes)->isEmpty();
    }

    /** Le bouton est-il allumé ? Pour un endroit jamais touché : oui. Pour un Agent : ce que dit son compte. */
    public function isOn(string $scopeType, string $scopeId, string $key): bool
    {
        abort_unless(DelegableRights::has($scopeType, $key), 404);
        $right = DelegatedRight::where(['scope_type' => $scopeType, 'scope_id' => $scopeId, 'right_key' => $key])->first();
        if ($right) {
            return $right->enabled;
        }

        return $scopeType !== 'user'
            || $this->permissions(User::findOrFail($scopeId))->intersect(DelegableRights::codes($scopeType, $key))->isNotEmpty();
    }

    /**
     * Ce que ce chef peut régler : les textes et ses endroits (identifiant => nom).
     * Le site et le téléphone lisent la même liste. Rien pour un Agent ou un compte en lecture seule.
     */
    public function panel(User $user): ?array
    {
        if ($user->read_only) {
            return null;
        }
        $panel = match ($this->governance->roleCode($user)) {
            GovernanceService::SAGO_ADMIN => [
                'type' => 'mission',
                'title' => 'Droits des Coordinations',
                'help' => 'Activez ou désactivez ce que chaque Coordination peut faire. Le changement est immédiat et noté au journal.',
                'choice' => 'Coordination',
                'empty' => 'Aucune Coordination pour le moment.',
                'places' => Mission::whereHas('organization')->with('organization:id,name')->get()
                    ->mapWithKeys(fn (Mission $mission) => [$mission->id => $mission->organization->name.' · '.$mission->name]),
            ],
            GovernanceService::COORDINATION_ADMIN => [
                'type' => 'project',
                'title' => 'Droits des Admin Projet',
                'help' => 'Activez ou désactivez ce que les Admin Projet de chaque projet peuvent faire. Le changement est immédiat et noté au journal.',
                'choice' => 'Projet',
                'empty' => 'Aucun projet pour le moment.',
                'places' => $this->scopes->projects($user)->get(['id', 'name', 'code'])
                    ->mapWithKeys(fn (Project $project) => [$project->id => $project->name.' ('.$project->code.')']),
            ],
            GovernanceService::PROJECT_ADMIN => [
                'type' => 'site',
                'title' => 'Droits des FOSA',
                'help' => 'Activez ou désactivez ce que chaque FOSA peut faire. Un droit désactivé l’est pour l’Admin FOSA et tous ses utilisateurs. Le changement est immédiat et noté au journal.',
                'choice' => 'FOSA',
                'empty' => 'Aucune FOSA pour le moment.',
                'places' => $this->scopes->sites($user)->with('healthFacility:id,name')->get()
                    ->mapWithKeys(fn (Site $site) => [$site->id => $site->placeLabel()]),
            ],
            GovernanceService::SITE_ADMIN => [
                'type' => 'user',
                'title' => 'Droits des Agents',
                'help' => 'Activez ou désactivez ce que chaque Agent peut faire. Le réglage vaut pour ce compte seulement. Le changement est immédiat et noté au journal.',
                'choice' => 'Agent',
                'empty' => 'Aucun Agent pour le moment.',
                // Avec l'identifiant : deux personnes peuvent porter le même nom.
                'places' => $this->scopes->users($user)->where('is_active', true)->with('roles:id,code')->get()
                    ->filter(fn (User $agent) => $this->canSet($user, 'user', (string) $agent->id))
                    ->mapWithKeys(fn (User $agent) => [$agent->id => $agent->name.' ('.($agent->username ?: $agent->email).')']),
            ],
            default => null,
        };

        return $panel === null ? null : [...$panel, 'places' => $panel['places']->sort()];
    }

    /** Tous les boutons d'un endroit, prêts à être montrés : nom, état, et dernier changement. */
    public function buttons(string $scopeType, string $scopeId): array
    {
        $touched = DelegatedRight::with('author:id,name')->where(['scope_type' => $scopeType, 'scope_id' => $scopeId])->get()->keyBy('right_key');
        $siteCuts = $scopeType === 'user' ? $this->siteCuts($scopeId) : collect();

        return collect(DelegableRights::labels($scopeType))->map(fn (string $label, string $key): array => [
            'key' => $key,
            'label' => $label,
            'warning' => DelegableRights::warning($scopeType, $key),
            // Coupé pour toute la FOSA : l'Agent ne l'a pas, et son chef ne peut pas le lui rendre.
            'blocked' => $blocked = $siteCuts->intersect(DelegableRights::codes($scopeType, $key))->isNotEmpty(),
            'on' => ! $blocked && ($touched->get($key)?->enabled ?? $this->isOn($scopeType, $scopeId, $key)),
            'changed_at' => $touched->get($key)?->changed_at,
            'changed_by' => $touched->get($key)?->author?->name,
        ])->values()->all();
    }

    /** Les droits techniques que l'Admin Projet a éteints pour la FOSA de cet Agent. */
    private function siteCuts(string $userId): Collection
    {
        $sites = User::findOrFail($userId)->roles()->wherePivot('scope_type', 'site')->pluck('role_user.scope_id');

        return DelegatedRight::where(['scope_type' => 'site', 'enabled' => false])->whereIn('scope_id', $sites)->get()
            ->flatMap(fn (DelegatedRight $right) => DelegableRights::codes('site', $right->right_key));
    }

    /** Le nom de l'endroit réglé, pour le journal. */
    private function placeName(string $scopeType, string $scopeId): string
    {
        return (string) match ($scopeType) {
            'mission' => Mission::whereKey($scopeId)->value('name'),
            'project' => Project::whereKey($scopeId)->value('name'),
            'site' => Site::with('healthFacility:id,name')->find($scopeId)?->placeLabel(),
            'user' => User::whereKey($scopeId)->value('name'),
        };
    }

    /** Le chef allume ou éteint un bouton. Le serveur vérifie tout, puis l'écrit au journal. */
    public function set(Request $request, string $scopeType, string $scopeId, string $key, bool $enabled): void
    {
        $actor = $request->user();
        abort_unless(DelegableRights::has($scopeType, $key), 404);
        abort_unless($actor && $this->canSet($actor, $scopeType, $scopeId), 403, 'Vous ne pouvez pas régler les droits de ce niveau.');
        // On ne donne pas à un Agent un droit que sa FOSA n'a plus.
        abort_if($scopeType === 'user' && $this->siteCuts($scopeId)->intersect(DelegableRights::codes($scopeType, $key))->isNotEmpty(), 403, self::SITE_CUT_MESSAGE);

        DB::transaction(function () use ($request, $actor, $scopeType, $scopeId, $key, $enabled): void {
            $before = $this->isOn($scopeType, $scopeId, $key);
            if ($before === $enabled) {
                return;
            }
            $madeAt = $this->madeOfflineAt($actor);
            $this->refuseIfOutdated($scopeType, $scopeId, $key, $madeAt);
            $right = DelegatedRight::updateOrCreate(
                ['scope_type' => $scopeType, 'scope_id' => $scopeId, 'right_key' => $key],
                ['enabled' => $enabled, 'changed_by' => $actor->id, 'changed_at' => now()],
            );
            // Des mots simples : le journal se lit tel quel.
            $what = ['droit' => DelegableRights::labels($scopeType)[$key], 'pour' => $this->placeName($scopeType, $scopeId)];
            $state = fn (bool $on): array => [...$what, 'état' => $on ? 'Activé' : 'Désactivé'];
            $this->audit->record($request, $enabled ? 'delegated_right.enabled' : 'delegated_right.disabled', $right, $state($before), [
                ...$state($enabled),
                // Touché sans Internet : on garde aussi l'heure du geste.
                ...($madeAt ? [self::MADE_OFFLINE => $madeAt->local()->format('d/m/Y H:i')] : []),
            ]);
        });
    }

    /**
     * Lot D6 : un bouton touché sans Internet n'écrase pas un changement plus récent.
     * Exception : le même chef a touché ce bouton plusieurs fois sans Internet. Ses gestes arrivent dans l'ordre.
     */
    private function refuseIfOutdated(string $scopeType, string $scopeId, string $key, ?CarbonInterface $madeAt): void
    {
        $right = $madeAt ? DelegatedRight::with('author:id,name')->where(['scope_type' => $scopeType, 'scope_id' => $scopeId, 'right_key' => $key])->first() : null;
        if (! $right || $right->changed_at->lte($madeAt)) {
            return;
        }
        $last = AuditLog::where(['auditable_type' => DelegatedRight::class, 'auditable_id' => (string) $right->id])->latest('id')->first();
        $sameChain = $last?->user_id === request()->user()?->id && isset($last?->new_values[self::MADE_OFFLINE]);
        abort_unless($sameChain, 409, 'Ce droit a été changé depuis par '.($right->author?->name ?? 'une autre personne').'. Votre choix fait sans Internet n’a pas été appliqué.');
    }

    /** Vrai si cette personne est le chef direct de cet endroit, et que l'endroit est bien à elle. */
    public function canSet(User $actor, string $scopeType, string $scopeId): bool
    {
        if ($actor->read_only || $this->governance->roleCode($actor) !== DelegableRights::manager($scopeType)) {
            return false;
        }
        if ($scopeType === 'user') {
            $agent = User::find($scopeId);

            return $agent && $this->governance->roleCode($agent) === DelegableRights::target('user')
                && $this->governance->canManageUser($actor, $agent);
        }
        $exists = match ($scopeType) {
            'mission' => Mission::whereKey($scopeId)->exists(),
            'project' => Project::whereKey($scopeId)->exists(),
            'site' => Site::whereKey($scopeId)->exists(),
        };

        return $exists && $this->scopes->allowsScope($actor, $scopeType, $scopeId);
    }

    /**
     * Les boutons déjà touchés qui concernent cette personne : ceux de son endroit, et le sien.
     * Un droit coupé pour une FOSA l'est donc aussi pour ses Agents.
     */
    private function touched(User $user, Collection $roles): Collection
    {
        $places = $roles->map(fn ($role) => [$role->pivot->scope_type, $role->pivot->scope_id])
            ->push(['user', (string) $user->getKey()])
            ->filter(fn (array $place) => $place[1] !== null);

        return DelegatedRight::where(fn ($query) => $places->each(
            fn (array $place) => $query->orWhere(fn ($one) => $one->where('scope_type', $place[0])->where('scope_id', $place[1])),
        ))->get();
    }
}
