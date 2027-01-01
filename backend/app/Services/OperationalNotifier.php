<?php

namespace App\Services;

use App\Models\Dispensation;
use App\Models\HealthFacility;
use App\Models\Inventory;
use App\Models\Receipt;
use App\Models\Site;
use App\Models\StockMovement;
use App\Models\User;
use App\Notifications\OperationalNotification;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Throwable;

/**
 * Envoie chaque message de la cloche à la bonne personne :
 * - une demande va à ceux qui peuvent dire oui ou non ;
 * - la réponse va à celui qui a fait la demande.
 *
 * Les messages ne parlent jamais d'un patient ni d'un médicament.
 */
class OperationalNotifier
{
    private const NEW_STOCK = 'Nouveau produit disponible';

    /** « Nouveau mouvement » : seules ces entrées apportent du nouveau (pas une correction, ni un retour). */
    private const ADDITIONS = ['opening', 'receipt', 'entry'];

    public function __construct(
        private readonly UserScopeService $scopes,
        private readonly GovernanceService $governance,
    ) {}

    /** Un inventaire est compté : ses Admins Projet doivent le vérifier. Si aucun ne le peut, c'est la Coordination. */
    public function inventorySubmitted(Inventory $inventory, User $actor): void
    {
        $this->safely(function () use ($inventory, $actor): void {
            $facility = $inventory->site->healthFacility?->name ?? $inventory->site->name;
            $people = $this->projectAdmins($inventory->site, 'inventories.validate');
            if ($people->isEmpty() && $inventory->site->healthFacility) {
                $people = $this->coordinators($inventory->site->healthFacility)
                    ->filter(fn (User $user) => $user->hasPermission('inventories.validate'));
            }
            $this->send($people->reject(fn (User $user) => $user->is($actor)), [
                'title' => 'Inventaire à valider',
                // Déjà refusé une fois : on dit que c'est une correction.
                'message' => $inventory->refusals()->exists()
                    ? "$facility a corrigé l’inventaire {$inventory->reference}. Il attend votre réponse."
                    : "$facility a envoyé l’inventaire {$inventory->reference}. Il attend votre réponse.",
                'category' => 'inventory',
                'action_path' => '/inventories',
                'subject_id' => $inventory->id,
            ]);
        });
    }

    /** L'Admin Projet a répondu : on prévient ceux qui ont fait l'inventaire. */
    public function inventoryDecided(Inventory $inventory): void
    {
        $this->safely(function () use ($inventory): void {
            $this->close('Inventaire à valider', $inventory->id);
            $approved = $inventory->status === 'validated';
            $this->send($this->people([$inventory->submitted_by, $inventory->created_by]), [
                'title' => $approved ? 'Inventaire validé' : 'Inventaire refusé',
                'message' => $approved
                    ? "L’inventaire {$inventory->reference} a été clôturé."
                    : "L’inventaire {$inventory->reference} a été refusé. Ouvrez-le pour lire le motif.",
                'category' => 'inventory',
                'action_path' => '/inventories',
                'subject_id' => $inventory->id,
            ]);
        });
    }

    /** Une réception est validée : on prévient celui qui l'a saisie et les Agents, puis le reste de la FOSA et son Admin Projet. */
    public function receiptValidated(Receipt $receipt): void
    {
        $this->safely(function () use ($receipt): void {
            $told = $this->receiptReaders($receipt, $receipt->validated_by);
            $this->send($told, [
                'title' => 'Réception validée',
                'message' => "La réception {$receipt->reference} a crédité le stock.",
                'category' => 'receipt',
                'action_path' => '/receipts',
                'subject_id' => $receipt->id,
            ]);
            // Une réception toute refusée n'apporte rien : pas de « nouveau produit ».
            $products = $receipt->items->where('quantity_accepted', '>', 0)->pluck('product_id')->unique()->count();
            if ($products === 0) {
                return;
            }
            $added = $products > 1 ? "$products produits" : 'un produit';
            foreach ($this->stockReaders($receipt->site, [...$told->pluck('id'), $receipt->created_by, $receipt->validated_by]) as $user) {
                $this->send(collect([$user]), [
                    'title' => self::NEW_STOCK,
                    'message' => "{$this->place($receipt->site)} : la réception {$receipt->reference} ajoute $added au stock.",
                    'category' => 'stock',
                    'action_path' => $this->stockPath($user),
                    'subject_id' => $receipt->id,
                ]);
            }
        });
    }

    /** Une réception est refusée : on prévient celui qui l'a saisie et les Agents. Le motif se lit sur la réception. */
    public function receiptRefused(Receipt $receipt): void
    {
        $this->safely(fn () => $this->send($this->receiptReaders($receipt, $receipt->refused_by), [
            'title' => 'Réception refusée',
            'message' => "La réception {$receipt->reference} a été refusée. Ouvrez-la pour lire le motif.",
            'category' => 'receipt',
            'action_path' => '/receipts',
            'subject_id' => $receipt->id,
        ]));
    }

    /** La Coordination a changé la liste d'une FOSA : son Responsable et l'Admin Projet le savent. */
    public function facilityListChanged(HealthFacility $facility, User $actor, int $removed, int $restored, string $reason): void
    {
        $this->safely(function () use ($facility, $actor, $removed, $restored, $reason): void {
            $people = $this->candidates('site', $facility->sites()->pluck('id'))
                ->filter(fn (User $user) => $this->governance->roleCode($user) === GovernanceService::SITE_ADMIN);
            foreach ($facility->sites as $site) {
                $people = $people->merge($this->projectAdmins($site, 'standard_lists.view'));
            }
            $this->send($people->unique('id')->reject(fn (User $user) => $user->id === $actor->id), [
                'title' => 'Liste standard d’une FOSA modifiée',
                'message' => "{$facility->name} : {$removed} article(s) retiré(s), {$restored} remis. Motif : {$reason}",
                'category' => 'standard_list',
                'action_path' => '/standard-lists',
                'subject_id' => $facility->id,
            ]);
        });
    }

    /** Des boîtes rendues sont douteuses : le Responsable décide si elles peuvent resservir. */
    public function returnIsolated(Dispensation $dispensation, User $actor): void
    {
        $this->safely(function () use ($dispensation, $actor): void {
            $chiefs = $this->candidates('site', collect([$dispensation->site_id]))
                ->filter(fn (User $user) => $user->id !== $actor->id && $user->hasPermission('stocks.adjust'));
            $this->send($chiefs, [
                'title' => 'Boîtes rendues en quarantaine',
                'message' => "{$this->place($dispensation->site)} : des boîtes rendues sont en quarantaine. Regardez si elles peuvent resservir.",
                'category' => 'stock',
                'action_path' => '/stocks',
                'subject_id' => $dispensation->id,
            ]);
        });
    }

    /**
     * Du stock est ajouté à la main (« Nouveau mouvement »).
     *
     * Dix ajouts à la suite ne font pas dix messages : tant que le message du
     * jour n'est pas lu, on change seulement son nombre.
     */
    public function stockAdded(StockMovement $movement): void
    {
        if (! in_array($movement->movement_type, self::ADDITIONS, true)) {
            return;
        }
        $this->safely(function () use ($movement): void {
            foreach ($this->stockReaders($movement->site, [$movement->created_by]) as $user) {
                $waiting = $user->unreadNotifications()->where('data->title', self::NEW_STOCK)
                    ->where('data->subject_id', $movement->site_id)->where('created_at', '>=', today())->first();
                $count = (int) ($waiting?->data['count'] ?? 0) + 1;
                $payload = [
                    'title' => self::NEW_STOCK,
                    'message' => $this->place($movement->site).' : '.($count > 1 ? "$count ajouts au stock aujourd’hui." : 'un produit a été ajouté au stock.'),
                    'category' => 'stock',
                    'action_path' => $this->stockPath($user),
                    'subject_id' => $movement->site_id,
                    'count' => $count,
                ];
                $waiting
                    ? $waiting->forceFill(['data' => $payload, 'created_at' => now()])->save()
                    : $this->send(collect([$user]), $payload);
            }
        });
    }

    /** Une FOSA est déclarée ou corrigée : la Coordination doit la vérifier. */
    public function facilityAwaitingValidation(HealthFacility $facility, User $actor): void
    {
        $this->safely(function () use ($facility, $actor): void {
            $this->send($this->coordinators($facility)->reject(fn (User $user) => $user->is($actor)), [
                'title' => 'FOSA à valider',
                'message' => "{$facility->name} attend votre validation.",
                'category' => 'facility',
                'action_path' => '/missions?tab=pending',
                'subject_id' => $facility->id,
            ]);
        });
    }

    /** La Coordination a répondu : on prévient l'Admin Projet qui a déclaré la FOSA. */
    public function facilityDecided(HealthFacility $facility): void
    {
        $this->safely(function () use ($facility): void {
            $this->close('FOSA à valider', $facility->id);
            $approved = $facility->validation_status === HealthFacility::STATUS_VALIDATED;
            $this->send($this->people([$facility->declared_by]), [
                'title' => $approved ? 'FOSA validée' : 'FOSA refusée',
                'message' => $approved
                    ? "{$facility->name} est validée. Vous pouvez créer ses comptes."
                    : "{$facility->name} a été refusée. Motif : {$facility->refusal_reason}. Corrigez sa fiche pour la renvoyer.",
                'category' => 'facility',
                'action_path' => '/health-facilities',
                'subject_id' => $facility->id,
            ]);
        });
    }

    /** Ceux que le stock de cette FOSA concerne : son Admin, ses Agents et son Admin Projet, sauf $except. */
    private function stockReaders(Site $site, array $except): Collection
    {
        return $this->candidates('site', collect([$site->id]))
            ->filter(fn (User $user) => $user->hasPermission('stocks.view'))
            ->merge($this->projectAdmins($site, 'stocks.view'))
            ->unique('id')->whereNotIn('id', array_filter($except))->values();
    }

    /** Celui qui a saisi la réception et tous les Agents de la FOSA qui la voient, sauf celui qui vient de répondre. */
    private function receiptReaders(Receipt $receipt, int|string|null $decider): Collection
    {
        $agents = $this->candidates('site', collect([$receipt->site_id]))
            ->filter(fn (User $user) => $this->governance->roleCode($user) === GovernanceService::SITE_USER && $user->hasPermission('receipts.view') && $user->id !== $decider);

        return $this->people([$receipt->created_by])->merge($agents)->unique('id')->values();
    }

    /** La page qui montre ce stock : l'Admin Projet n'a pas la page Stock, il lit ses rapports. */
    private function stockPath(User $user): string
    {
        if ($this->governance->roleCode($user) !== GovernanceService::PROJECT_ADMIN) {
            return '/stocks';
        }

        return $user->hasPermission('reports.view') ? '/reports' : '/dashboard';
    }

    /** Le nom de la FOSA, sinon celui de sa pharmacie. */
    private function place(Site $site): string
    {
        return $site->healthFacility?->name ?? $site->name;
    }

    /** Les Admins Projet de cette FOSA qui ont ce droit. */
    private function projectAdmins(Site $site, string $permission): Collection
    {
        $projectIds = $site->healthFacility?->projects()->pluck('projects.id') ?? collect();

        return $this->candidates('project', $projectIds)->filter(
            fn (User $user) => $this->governance->roleCode($user) === GovernanceService::PROJECT_ADMIN
                && $user->hasPermission($permission)
                && $this->scopes->siteIds($user)->contains($site->id),
        )->values();
    }

    /** Les Admins Coordination de cette FOSA (jamais ceux en lecture seule). */
    private function coordinators(HealthFacility $facility): Collection
    {
        $missionIds = $facility->projects()->pluck('mission_id')->push($facility->mission_id)->filter()->unique();

        // La même règle que le bouton « Valider » décide qui est prévenu.
        return $this->candidates('mission', $missionIds)
            ->filter(fn (User $user) => Gate::forUser($user)->allows('coordinate', $facility))->values();
    }

    /** Les comptes actifs rattachés à ces projets ou à ces coordinations. */
    private function candidates(string $scopeType, Collection $scopeIds): Collection
    {
        return User::where('is_active', true)
            ->whereHas('roles', fn (Builder $query) => $query
                ->where('role_user.scope_type', $scopeType)->whereIn('role_user.scope_id', $scopeIds))
            ->get();
    }

    /** Ces personnes, une seule fois chacune, si leur compte est actif. */
    private function people(array $ids): Collection
    {
        return User::whereIn('id', array_unique(array_filter($ids)))->where('is_active', true)->get();
    }

    /** Dépose le même message dans la cloche de chaque personne. */
    private function send(Collection $people, array $payload): void
    {
        $people->each(fn (User $user) => $user->notify(new OperationalNotification($payload)));
    }

    /** La réponse est donnée : la demande n'est plus « à lire » chez les autres. */
    private function close(string $title, string $subjectId): void
    {
        DatabaseNotification::whereNull('read_at')->where('data->subject_id', $subjectId)
            ->where('data->title', $title)->update(['read_at' => now()]);
    }

    /**
     * Un message raté ne doit jamais annuler le travail déjà enregistré :
     * on note l'erreur, et on continue.
     */
    private function safely(callable $work): void
    {
        try {
            DB::transaction($work);
        } catch (Throwable $error) {
            report($error);
        }
    }
}
