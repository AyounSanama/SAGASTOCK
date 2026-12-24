<?php

namespace App\Services;

use App\Models\HealthFacility;
use App\Models\Inventory;
use App\Models\Receipt;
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
    public function __construct(
        private readonly UserScopeService $scopes,
        private readonly GovernanceService $governance,
    ) {}

    /** Un inventaire est compté : ses Admins Projet doivent le vérifier. */
    public function inventorySubmitted(Inventory $inventory, User $actor): void
    {
        $this->safely(function () use ($inventory, $actor): void {
            $facility = $inventory->site->healthFacility?->name ?? $inventory->site->name;
            $this->send($this->projectAdmins($inventory)->reject(fn (User $user) => $user->is($actor)), [
                'title' => 'Inventaire à valider',
                'message' => "$facility a envoyé l’inventaire {$inventory->reference}. Il attend votre réponse.",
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

    /** Une réception est validée : on prévient celui qui l'a saisie. */
    public function receiptValidated(Receipt $receipt): void
    {
        $this->safely(fn () => $this->send($this->people([$receipt->created_by]), [
            'title' => 'Réception validée',
            'message' => "La réception {$receipt->reference} a crédité le stock.",
            'category' => 'receipt',
            'action_path' => '/receipts',
            'subject_id' => $receipt->id,
        ]));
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

    /** Les Admins Projet de cette FOSA qui ont le droit de valider. */
    private function projectAdmins(Inventory $inventory): Collection
    {
        $projectIds = $inventory->site->healthFacility?->projects()->pluck('projects.id') ?? collect();

        return $this->candidates('project', $projectIds)->filter(
            fn (User $user) => $this->governance->roleCode($user) === GovernanceService::PROJECT_ADMIN
                && $user->hasPermission('inventories.validate')
                && $this->scopes->siteIds($user)->contains($inventory->site_id),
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
