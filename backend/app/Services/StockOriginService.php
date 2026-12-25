<?php

namespace App\Services;

use App\Models\Batch;
use App\Models\Donor;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Site;
use App\Models\StockMovement;
use App\Models\StockOrigin;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Ramsey\Uuid\Uuid;

/**
 * L'origine « ONG / Bailleur » des boîtes (lot A6, règles acceptées le 25/12/2026).
 *
 * L'ONG est l'organisation de mise en œuvre du projet, sinon l'organisation.
 * Le bailleur est celui du projet. Un programme national sans bailleur prend
 * le Ministère de la Santé. Un projet sans bailleur ne peut rien recevoir.
 */
class StockOriginService
{
    /** Le choix « lots sans origine » du filtre des analyses. */
    public const NONE = 'none';

    /** Ce qu'on dit quand le projet n'a pas de bailleur. */
    public const MISSING_DONOR = 'Le bailleur du projet manque : demandez à la Coordination de le renseigner.';

    public function __construct(private readonly UserScopeService $scopes) {}

    /**
     * Les origines possibles de chaque site.
     *
     * « complete » est faux quand un des projets n'a pas de bailleur : dans ce
     * cas on ne choisit jamais à la place de la personne.
     *
     * @return Collection<string, array{origins: Collection<int, StockOrigin>, complete: bool}>
     */
    public function forSites(iterable $siteIds): Collection
    {
        return Site::with(['healthFacility.projects.donors', 'healthFacility.projects.organization'])
            ->whereIn('id', collect($siteIds))->get()
            ->mapWithKeys(fn (Site $site) => [$site->id => $this->fromProjects($site->healthFacility?->projects ?? collect())]);
    }

    /** Les origines de toutes les FOSA et de tous les projets de la personne (page « Gérer les lots »). */
    public function forUser(User $user, Organization $organization): array
    {
        $projects = Project::with(['donors', 'organization'])->where('organization_id', $organization->id)
            ->where(fn ($q) => $q->whereIn('id', $this->scopes->projectIds($user))
                ->orWhereHas('healthFacilities', fn ($f) => $f->whereIn('health_facilities.id', $this->scopes->facilityIds($user))))
            ->get();

        return $this->fromProjects($projects);
    }

    /** Les listes pour les formulaires : une liste d'origines par site. */
    public function choices(iterable $siteIds): array
    {
        return $this->forSites($siteIds)->map(fn (array $site) => $this->asChoice($site))->all();
    }

    /** Une liste d'origines, prête à montrer. Sans origine possible, elle dit pourquoi. */
    public function asChoice(array $found): array
    {
        return [
            'origins' => $found['origins']->map->toArray()->values()->all(),
            // Un seul choix possible : on le met tout de suite.
            'default' => $found['complete'] && $found['origins']->count() === 1 ? $found['origins']->first()->id : null,
            'problem' => $found['origins']->isEmpty() ? self::MISSING_DONOR : null,
        ];
    }

    /** L'origine d'une entrée dans ce site : celle choisie, ou la seule possible. */
    public function choose(string $siteId, ?string $originId): StockOrigin
    {
        return $this->pick($this->forSites([$siteId])[$siteId], $originId);
    }

    /** Prend l'origine choisie dans la liste et la garde. Sinon, explique pourquoi c'est refusé. */
    public function pick(array $found, ?string $originId): StockOrigin
    {
        if ($found['origins']->isEmpty()) {
            $this->refuse(self::MISSING_DONOR);
        }
        $default = $this->asChoice($found)['default'];
        if (blank($originId) && $default === null) {
            $this->refuse('Choisissez l’origine (ONG/Bailleur) de ces boîtes.');
        }
        $origin = $found['origins']->firstWhere('id', $originId ?: $default)
            ?? $this->refuse('Cette origine n’est pas celle d’un projet de cette FOSA : choisissez-en une autre.');

        // Même origine : même identifiant. Deux envois ne font donc jamais un double.
        return StockOrigin::firstOrCreate(['id' => $origin->id], $origin->only(['organization_id', 'ngo_name', 'donor_id', 'donor_name']));
    }

    /**
     * Un lot déjà connu entre dans ce site : son origine doit être possible ici.
     * Un ancien lot sans origine reçoit la sienne à ce moment.
     */
    public function acceptBatch(Batch $batch, string $siteId, ?string $originId = null): void
    {
        if ($batch->origin_id === null) {
            $origin = $this->choose($siteId, $originId);
            if (! $this->canGive($batch, $origin)) {
                $this->refuse('Ce lot sert déjà dans une autre FOSA, avec un autre bailleur : renseignez son origine dans « Gérer les lots ».', 'batch_id');
            }
            $batch->update(['origin_id' => $origin->id]);
            $batch->setRelation('stockOrigin', $origin);

            return;
        }
        if (filled($originId) && $originId !== $batch->origin_id) {
            $this->refuse('Ce lot vient d’une autre origine : choisissez « Nouveau lot » avec le même numéro.', 'batch_id');
        }
        // Le lot est déjà passé par ce site (un transfert, par exemple) : on l'accepte.
        if (StockMovement::where('batch_id', $batch->id)->where('site_id', $siteId)->exists()) {
            return;
        }
        if (! $this->forSites([$siteId])[$siteId]['origins']->contains('id', $batch->origin_id)) {
            $this->refuse('Ce lot vient d’un bailleur qui ne travaille pas avec cette FOSA : choisissez « Nouveau lot ».', 'batch_id');
        }
    }

    /**
     * Le lot qui porte ce numéro pour cette origine, archives comprises.
     * Un ancien lot sans origine est repris s'il peut venir de là.
     */
    public function findBatch(Organization $organization, string $productId, string $number, StockOrigin $origin): ?Batch
    {
        $same = Batch::withTrashed()->where('organization_id', $organization->id)
            ->where('product_id', $productId)->where('batch_number', $number)
            ->where(fn ($q) => $q->where('origin_id', $origin->id)->orWhereNull('origin_id'))->get();
        $old = $same->firstWhere('origin_id', null);

        return $same->firstWhere('origin_id', $origin->id) ?? ($old && $this->canGive($old, $origin) ? $old : null);
    }

    /** Cet ancien lot peut-il venir de là ? Oui si c'est possible dans tous les sites où il a servi. */
    private function canGive(Batch $batch, StockOrigin $origin): bool
    {
        return $this->forSites($this->sitesOf($batch))->every(fn (array $site) => $site['origins']->contains('id', $origin->id));
    }

    /** Les sites où ce lot est passé, ou attend dans une réception. */
    private function sitesOf(Batch $batch): Collection
    {
        return StockMovement::where('batch_id', $batch->id)->distinct()->pluck('site_id')
            ->merge(DB::table('receipt_items as i')->join('receipts as r', 'r.id', '=', 'i.receipt_id')->where('i.batch_id', $batch->id)->pluck('r.site_id'))
            ->unique()->values();
    }

    /**
     * Donne leur origine aux anciens lots, quand il n'y a qu'une réponse possible.
     *
     * @return array{filled: int, left: Collection<int, Batch>}
     */
    public function fillOldBatches(): array
    {
        $filled = 0;
        $left = collect();
        foreach (Batch::withTrashed()->with(['product:id,name', 'organization:id,name'])->whereNull('origin_id')->get() as $batch) {
            $answers = $this->forSites($this->sitesOf($batch))->map(fn (array $site) => $this->asChoice($site)['default'])->unique();
            if ($answers->count() !== 1 || $answers->first() === null) {
                $left->push($batch);

                continue;
            }
            $batch->forceFill(['origin_id' => $this->choose($this->sitesOf($batch)->first(), $answers->first())->id]);
            // On ne change pas la date de modification : la fiche reste la même.
            $batch->timestamps = false;
            $batch->saveQuietly();
            $filled++;
        }

        return ['filled' => $filled, 'left' => $left];
    }

    /**
     * Les origines des boîtes passées par ces sites, pour le filtre des analyses.
     *
     * @return Collection<int, array{id: string, label: string}>
     */
    public function used(Collection $siteIds): Collection
    {
        $ids = DB::table('stock_movements as m')->join('batches as b', 'b.id', '=', 'm.batch_id')
            ->whereIn('m.site_id', $siteIds)->distinct()->pluck('b.origin_id');
        $origins = StockOrigin::whereIn('id', $ids->filter())->get()->sortBy('label', SORT_NATURAL | SORT_FLAG_CASE)
            ->map(fn (StockOrigin $origin) => $origin->toArray())->values();

        return $ids->contains(null) ? $origins->push(['id' => self::NONE, 'label' => 'Origine non renseignée']) : $origins;
    }

    /**
     * Les couples ONG / Bailleur de ces projets, sans double.
     *
     * @return array{origins: Collection<int, StockOrigin>, complete: bool}
     */
    private function fromProjects(Collection $projects): array
    {
        // Un projet arrêté ne livre plus. S'ils le sont tous, on les garde quand même.
        $active = $projects->where('is_active', true);
        $origins = ($active->isEmpty() ? $projects : $active)->map(fn (Project $project) => $this->fromProject($project));

        return [
            'origins' => $origins->filter()->unique('id')->sortBy('label', SORT_NATURAL | SORT_FLAG_CASE)->values(),
            'complete' => $origins->isNotEmpty() && ! $origins->contains(null),
        ];
    }

    /** L'origine d'un projet, ou rien s'il lui manque son bailleur. */
    private function fromProject(Project $project): ?StockOrigin
    {
        $donor = $project->donors->first();
        $national = Project::NATIONAL_PROGRAM_DEFAULT_DONOR;
        if ($donor === null && $project->type === 'national_program') {
            // Le Ministère est peut-être déjà dans la liste des bailleurs : c'est le même.
            $donor = Donor::where('organization_id', $project->organization_id)->get()
                ->first(fn (Donor $d) => $this->plain($d->name) === $this->plain($national))
                ?? new Donor(['name' => $national]);
        }
        if ($donor === null) {
            return null;
        }
        $ngo = Str::squish((string) $project->implementing_partner) ?: $project->organization->name;

        return new StockOrigin([
            // Le même couple donne toujours le même identifiant.
            'id' => Uuid::uuid5(Uuid::NAMESPACE_URL, implode('|', [$project->organization_id, $this->plain($ngo), $donor->id ?? $this->plain($national)]))->toString(),
            'organization_id' => $project->organization_id,
            'ngo_name' => $ngo,
            'donor_id' => $donor->id,
            'donor_name' => $donor->name,
        ]);
    }

    /** Un nom sans accents ni majuscules, pour comparer. */
    private function plain(string $name): string
    {
        return Str::lower(Str::ascii(Str::squish($name)));
    }

    /** Dit non, avec une phrase simple. */
    private function refuse(string $message, string $field = 'origin_id'): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
