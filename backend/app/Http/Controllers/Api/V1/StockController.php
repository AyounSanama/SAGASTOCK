<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Concerns\ChecksStockAccess;
use App\Http\Controllers\Concerns\FindsUserSites;
use App\Http\Controllers\Controller;
use App\Models\Organization;
use App\Models\Site;
use App\Models\StockBalance;
use App\Models\StockHold;
use App\Models\StockMovement;
use App\Models\Transfer;
use App\Services\AuditService;
use App\Services\ModuleActivationService;
use App\Services\OperationalNotifier;
use App\Services\SiteProductScope;
use App\Services\StockBatchResolver;
use App\Services\StockLedgerService;
use App\Services\StockOriginService;
use App\Services\UserScopeService;
use App\Support\FormFields;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Le stock : entrées, sorties, transferts et lots bloqués. */
class StockController extends Controller
{
    use ChecksStockAccess;
    use FindsUserSites;

    public function __construct(
        private StockLedgerService $ledger,
        private UserScopeService $scopes,
        private ModuleActivationService $modules,
        private AuditService $audit,
    ) {
    }

    /**
     * Montre ce qu’il reste dans chaque site.
     *
     * Adresse : GET /organizations/{organization}/stocks/balances.
     * Qui : Admin FOSA et Agent FOSA (droit « stocks.view »).
     * Téléphone : page « Stocks ».
     * Site : page « Stocks ».
     * Change : rien, on lit seulement.
     * Protection : droit, organisation et module « Stocks » vérifiés. On ne voit que les sites de la personne.
     */
    public function balances(Request $request, Organization $organization): JsonResponse
    {
        $this->access($request, $organization, 'stocks.view');
        $query = StockBalance::with(['site.healthFacility', 'product', 'batch'])
            ->listed()
            ->where('organization_id', $organization->id)->whereIn('site_id', $this->siteIds($request, $organization))
            ->when($request->input('site_id'), fn ($q, $id) => $q->where('site_id', $id))
            ->when($request->input('product_id'), fn ($q, $id) => $q->where('product_id', $id))
            ->when(
                $request->boolean('available_only'),
                fn ($q) => $q->whereRaw('(theoretical_quantity - reserved_quantity) > 0'),
            )
            ->orderByDesc('last_movement_at');

        return response()->json($query->paginate(50));
    }

    /**
     * Montre les mouvements : les entrées et les sorties.
     *
     * Adresse : GET /organizations/{organization}/stocks/movements.
     * Qui : Admin FOSA et Agent FOSA (droit « stocks.view »).
     * Téléphone : page « Stocks », les mouvements.
     * Site : page « Stocks », les mouvements.
     * Change : rien, on lit seulement.
     * Protection : droit, organisation et module « Stocks » vérifiés. On ne voit que les sites de la personne.
     */
    public function movements(Request $request, Organization $organization): JsonResponse
    {
        $this->access($request, $organization, 'stocks.view');

        return response()->json(StockMovement::with(['site', 'product', 'batch'])->withExists('compensation')
            ->where('organization_id', $organization->id)->whereIn('site_id', $this->siteIds($request, $organization))
            ->when($request->input('site_id'), fn ($q, $id) => $q->where('site_id', $id))
            ->when($request->input('product_id'), fn ($q, $id) => $q->where('product_id', $id))
            ->when($request->input('movement_type'), fn ($q, $type) => $q->where('movement_type', $type))
            ->latest('validated_at')->paginate(50));
    }

    /**
     * Prépare les choix à proposer dans le formulaire.
     *
     * Adresse : GET /organizations/{organization}/stocks/options.
     * Qui : Admin FOSA (droit « stocks.manage »).
     * Téléphone : formulaire « Nouveau mouvement de stock ».
     * Site : même formulaire.
     * Change : rien, on lit seulement.
     * Protection : droit, organisation et module « Stocks » vérifiés. On ne voit que les sites de la personne.
     *   Seulement les médicaments de la Liste standard et ceux encore en stock.
     */
    public function options(Request $request, Organization $organization): JsonResponse
    {
        $this->access($request, $organization, 'stocks.manage');

        return response()->json([
            // Les origines (ONG/Bailleur) possibles de chaque site.
            'origins' => (object) app(StockOriginService::class)->choices($this->siteIds($request, $organization)),
            'sites' => Site::with('healthFacility:id,name')
                ->whereIn('id', $this->siteIds($request, $organization))
                ->orderBy('name')
                ->get(),
            'batches' => $organization->batches()->with('product:id,code,name')
                ->whereIn('status', ['available', 'quarantine'])->orderBy('expires_on')->get(),
            // Les médicaments de la Liste standard des sites (et ceux encore en stock).
            'products' => app(SiteProductScope::class)->forMovements(
                $organization,
                $this->siteIds($request, $organization),
            )
                ->where('is_active', true)->orderBy('name')->get(['id', 'code', 'name']),
        ]);
    }

    /**
     * Crée un mouvement de stock, après avoir vérifié les informations.
     *
     * Adresse : POST /organizations/{organization}/stocks/movements.
     * Qui : Admin FOSA (droit « stocks.manage »).
     * Téléphone : page « Stocks », bouton « Nouveau mouvement ».
     * Site : page « Stocks », bouton « Valider le mouvement ».
     * Change : la quantité en stock. C’est noté au journal.
     * Protection : droit, organisation et module « Stocks » vérifiés. On ne voit que les sites de la personne. Le
     *   motif est obligatoire pour une perte, une casse ou une correction. Le même envoi reçu deux fois ne compte
     *   qu’une fois. Refusé (code 423) pendant un inventaire.
     */
    public function storeMovement(Request $request, Organization $organization): JsonResponse
    {
        $this->access($request, $organization, 'stocks.manage');
        // Une perte, une casse, une correction : il faut expliquer.
        $explained = in_array(
            $request->input('movement_type'),
            ['adjustment_in', 'adjustment_out', 'loss', 'damage', 'expiry', 'quarantine', 'destruction'],
            true,
        );
        $data = $request->validate([
            'site_id' => ['required', 'uuid'],
            ...StockBatchResolver::rules(),
            'movement_type' => [
                'required',
                Rule::in([
                    'opening',
                    'receipt',
                    'entry',
                    'issue',
                    'return_in',
                    'return_out',
                    'adjustment_in',
                    'adjustment_out',
                    'loss',
                    'damage',
                    'expiry',
                    'quarantine',
                    'quarantine_release',
                    'destruction',
                ]),
            ],
            'quantity' => FormFields::number(),
            'reason' => $explained ? FormFields::reason() : ['nullable', 'string', 'max:2000'],
            'client_reference' => ['nullable', 'uuid'],
        ]);
        if (! empty($data['client_reference'])) {
            // Le téléphone a déjà envoyé ce mouvement ? On rend l’ancien, on ne le refait pas.
            $existing = StockMovement::where('organization_id', $organization->id)
                ->where('client_reference', $data['client_reference'])
                ->first();
            if ($existing) {
                return response()->json([
                    'movement' => $existing->load(['site', 'product', 'batch']),
                    'duplicate' => true,
                ]);
            }
        }
        $site = $this->site($request, $organization, $data['site_id']);
        $batch = app(StockBatchResolver::class)->resolve($organization, $data);
        $movement = $this->ledger->recordFromForm(
            $organization,
            $site,
            $batch,
            $data['movement_type'],
            $data['quantity'],
            $request->user()->id,
            $data['reason'] ?? null,
            $data['client_reference'] ?? null,
        );
        $this->audit->record($request, 'stock.movement.validated', $movement, [], $movement->toArray());
        app(OperationalNotifier::class)->stockAdded($movement);

        return response()->json(['movement' => $movement], 201);
    }

    /**
     * Corrige une erreur avec un mouvement contraire. On n’efface jamais.
     *
     * Adresse : POST /organizations/{organization}/stocks/movements/{movement}/compensate.
     * Qui : Admin FOSA (droit « stocks.adjust »).
     * Téléphone : page « Stocks », bouton « Compenser ».
     * Site : page « Stocks », bouton « Compenser ».
     * Change : un mouvement contraire est ajouté. L’ancien reste visible. C’est noté au journal.
     * Protection : droit, organisation et module « Stocks » vérifiés. On ne voit que les sites de la personne. Le
     *   motif est obligatoire. Un mouvement ne se compense qu’une fois, et jamais un écart d’inventaire validé.
     *   Refusé (code 423) pendant un inventaire.
     */
    public function compensate(Request $request, Organization $organization, StockMovement $movement): JsonResponse
    {
        $this->access($request, $organization, 'stocks.adjust');
        abort_unless(
            $movement->organization_id === $organization->id
                && $this->siteIds($request, $organization)->contains($movement->site_id),
            404,
        );
        $data = $request->validate(['reason' => FormFields::reason()]);
        $compensation = $this->ledger->compensate($movement, $data['reason'], $request->user()->id);
        $this->audit->record(
            $request,
            'stock.movement.compensated',
            $compensation,
            [],
            ['original_id' => $movement->id, 'reason' => $data['reason']],
        );

        return response()->json(['movement' => $compensation], 201);
    }

    /**
     * Propose les lots qui périment en premier.
     *
     * Adresse : GET /organizations/{organization}/stocks/fefo.
     * Qui : Admin FOSA et Agent FOSA (droit « stocks.view »).
     * Téléphone : aucun bouton aujourd’hui.
     * Site : aucun bouton aujourd’hui.
     * Change : rien, on lit seulement.
     * Protection : droit, organisation et module « Stocks » vérifiés. On ne voit que les sites de la personne.
     */
    public function fefo(Request $request, Organization $organization): JsonResponse
    {
        $this->access($request, $organization, 'stocks.view');
        $data = $request->validate([
            'site_id' => ['required', 'uuid'],
            'product_id' => ['required', 'uuid'],
            'quantity' => FormFields::number(),
        ]);
        $site = $this->site($request, $organization, $data['site_id']);
        abort_unless($organization->products()->whereKey($data['product_id'])->exists(), 422);
        $suggestions = $this->ledger->fefo($organization, $site, $data['product_id'], (float) $data['quantity']);

        return response()->json([
            'requested_quantity' => (float) $data['quantity'],
            'suggested_quantity' => $suggestions->sum('suggested_quantity'),
            'allocations' => $suggestions,
        ]);
    }

    /**
     * Montre les transferts.
     *
     * Adresse : GET /organizations/{organization}/stocks/transfers.
     * Qui : Admin FOSA et Agent FOSA (droit « stocks.view »).
     * Téléphone : aucun bouton aujourd’hui.
     * Site : page « Stocks », les transferts.
     * Change : rien, on lit seulement.
     * Protection : droit, organisation et module « Stocks » vérifiés. On ne voit que les sites de la personne.
     */
    public function transfers(Request $request, Organization $organization): JsonResponse
    {
        $this->access($request, $organization, 'stocks.view');

        return response()->json(Transfer::with(['sourceSite', 'destinationSite', 'items.product', 'items.batch'])
            ->where('organization_id', $organization->id)
            ->where(fn ($q) => $q->whereIn(
                'source_site_id',
                $this->siteIds($request, $organization),
            )->orWhereIn('destination_site_id', $this->siteIds($request, $organization)))
            ->latest()->paginate(30));
    }

    /**
     * Crée un transfert, après avoir vérifié les informations.
     *
     * Adresse : POST /organizations/{organization}/stocks/transfers.
     * Qui : aucun rôle aujourd’hui (droit « transfers.manage »).
     * Téléphone : aucun bouton aujourd’hui.
     * Site : page « Stocks », bouton « Créer le transfert ».
     * Change : un transfert est préparé. Le stock ne bouge pas encore. C’est noté au journal.
     * Protection : personne n’a ce droit aujourd’hui : les transferts sont prêts dans le code, mais pas ouverts.
     */
    public function storeTransfer(Request $request, Organization $organization): JsonResponse
    {
        $this->access($request, $organization, 'transfers.manage');
        $data = $request->validate([
            'reference' => [
                'required',
                'alpha_dash',
                'max:60',
                Rule::unique('transfers')->where('organization_id', $organization->id),
            ],
            'source_site_id' => ['required', 'uuid', 'different:destination_site_id'],
            'destination_site_id' => ['required', 'uuid'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'items' => ['required', 'array', 'min:1', 'max:500'],
            'items.*.batch_id' => ['required', 'uuid'],
            'items.*.quantity' => FormFields::number(),
        ]);
        // Le départ doit être un site de la personne. L’arrivée, un site de la même organisation.
        $source = $this->site($request, $organization, $data['source_site_id']);
        $destination = $this->organizationSite($organization, $data['destination_site_id']);
        $transfer = DB::transaction(function () use ($data, $organization, $source, $destination, $request) {
            $transfer = Transfer::create([
                'organization_id' => $organization->id,
                'reference' => $data['reference'],
                'source_site_id' => $source->id,
                'destination_site_id' => $destination->id,
                'notes' => $data['notes'] ?? null,
                'created_by' => $request->user()->id,
            ]);
            foreach ($data['items'] as $row) {
                $batch = $organization->batches()->findOrFail($row['batch_id']);
                $transfer->items()->create([
                    'product_id' => $batch->product_id,
                    'batch_id' => $batch->id,
                    'quantity_sent' => $row['quantity'],
                ]);
            }

            return $transfer;
        });
        $this->audit->record($request, 'transfer.created', $transfer);

        return response()->json(['transfer' => $transfer->load('items')], 201);
    }

    /**
     * Fait partir le transfert : le stock baisse au départ.
     *
     * Adresse : POST /organizations/{organization}/stocks/transfers/{transfer}/dispatch.
     * Qui : aucun rôle aujourd’hui (droit « transfers.manage »).
     * Téléphone : aucun bouton aujourd’hui.
     * Site : page « Stocks », bouton « Expédier ».
     * Change : le stock baisse au départ. C’est noté au journal.
     * Protection : personne n’a ce droit aujourd’hui : les transferts sont prêts dans le code, mais pas ouverts.
     */
    public function dispatch(Request $request, Organization $organization, Transfer $transfer): JsonResponse
    {
        $this->transferAccess($request, $organization, $transfer);
        $transfer = $this->ledger->dispatchTransfer($transfer, $request->user()->id);
        $this->audit->record($request, 'transfer.dispatched', $transfer);

        return response()->json(['transfer' => $transfer]);
    }

    /**
     * Reçoit le transfert : le stock monte à l’arrivée.
     *
     * Adresse : POST /organizations/{organization}/stocks/transfers/{transfer}/receive.
     * Qui : aucun rôle aujourd’hui (droit « transfers.manage »).
     * Téléphone : aucun bouton aujourd’hui.
     * Site : page « Stocks », bouton « Réceptionner ».
     * Change : le stock monte à l’arrivée. C’est noté au journal.
     * Protection : personne n’a ce droit aujourd’hui : les transferts sont prêts dans le code, mais pas ouverts.
     */
    public function receive(Request $request, Organization $organization, Transfer $transfer): JsonResponse
    {
        $this->transferAccess($request, $organization, $transfer);
        $data = $request->validate([
            'items' => ['nullable', 'array'],
            'items.*.id' => ['required', 'uuid'],
            'items.*.quantity_received' => FormFields::number(zero: true),
            'items.*.discrepancy_reason' => ['nullable', 'string', 'max:1000'],
        ]);
        $received = collect($data['items'] ?? [])->keyBy('id')->all();
        $transfer = $this->ledger->receiveTransfer($transfer, $received, $request->user()->id);
        $this->audit->record($request, 'transfer.received', $transfer);

        return response()->json(['transfer' => $transfer]);
    }

    /**
     * Montre les lots bloqués.
     *
     * Adresse : GET /organizations/{organization}/stocks/holds.
     * Qui : Admin FOSA et Agent FOSA (droit « stocks.view »).
     * Téléphone : page « Stocks », les quarantaines.
     * Site : page « Stocks », les quarantaines.
     * Change : rien, on lit seulement.
     * Protection : droit, organisation et module « Stocks » vérifiés. On ne voit que les sites de la personne.
     */
    public function holds(Request $request, Organization $organization): JsonResponse
    {
        $this->access($request, $organization, 'stocks.view');

        return response()->json(
            StockHold::with(['site', 'batch.product'])
                ->where('organization_id', $organization->id)
                ->whereIn('site_id', $this->siteIds($request, $organization))
                ->latest()
                ->orderBy('id')
                ->paginate(30),
        );
    }

    /**
     * Bloque des boîtes : personne ne peut les utiliser.
     *
     * Adresse : POST /organizations/{organization}/stocks/holds.
     * Qui : Admin FOSA (droit « stocks.adjust »).
     * Téléphone : page « Stocks », bouton « Mettre en quarantaine ».
     * Site : page « Stocks », la quarantaine.
     * Change : les boîtes quittent le stock utilisable. C’est noté au journal.
     * Protection : droit, organisation et module « Stocks » vérifiés. On ne voit que les sites de la personne. Le
     *   motif est obligatoire. Tout est enregistré, ou rien. Refusé (code 423) pendant un inventaire.
     */
    public function storeHold(Request $request, Organization $organization): JsonResponse
    {
        $this->access($request, $organization, 'stocks.adjust');
        $data = $request->validate([
            'site_id' => ['required', 'uuid'],
            'batch_id' => ['required', 'uuid'],
            'hold_type' => ['required', Rule::in(['quarantine', 'destruction'])],
            'quantity' => FormFields::number(),
            'reason' => FormFields::reason(),
        ]);
        $site = $this->site($request, $organization, $data['site_id']);
        $batch = $organization->batches()->findOrFail($data['batch_id']);
        [$movement, $hold] = $this->ledger->hold(
            $organization,
            $site,
            $batch,
            $data['hold_type'],
            $data['quantity'],
            $request->user()->id,
            $data['reason'],
        );
        $this->audit->record($request, 'stock.hold.created', $hold, [], ['movement_id' => $movement->id]);

        return response()->json(['hold' => $hold, 'movement' => $movement], 201);
    }

    /**
     * Débloque des boîtes.
     *
     * Adresse : POST /organizations/{organization}/stocks/holds/{hold}/release.
     * Qui : Admin FOSA (droit « stocks.adjust »).
     * Téléphone : page « Stocks », bouton « Libérer ».
     * Site : page « Stocks », bouton « Libérer ».
     * Change : les boîtes reviennent dans le stock utilisable. C’est noté au journal.
     * Protection : droit, organisation et module « Stocks » vérifiés. On ne voit que les sites de la personne. Le
     *   motif est obligatoire. Une quarantaine ne se libère qu’une fois. Refusé (code 423) pendant un inventaire.
     */
    public function releaseHold(Request $request, Organization $organization, StockHold $hold): JsonResponse
    {
        $this->access($request, $organization, 'stocks.adjust');
        abort_unless(
            $hold->organization_id === $organization->id
                && $this->siteIds($request, $organization)->contains($hold->site_id),
            404,
        );
        abort_unless(
            $hold->hold_type === 'quarantine' && $hold->status === 'active',
            422,
            'Seule une quarantaine active peut être libérée.',
        );
        $data = $request->validate(['reason' => FormFields::reason()]);
        $movement = $this->ledger->record(
            $organization,
            $hold->site,
            $hold->batch,
            'quarantine_release',
            $hold->quantity,
            $request->user()->id,
            ['reason' => $data['reason'], 'reference_type' => 'stock_hold', 'reference_id' => $hold->id],
        );
        $hold->update(['status' => 'released', 'released_by' => $request->user()->id, 'released_at' => now()]);
        $this->audit->record(
            $request,
            'stock.hold.released',
            $hold,
            [],
            ['movement_id' => $movement->id, 'reason' => $data['reason']],
        );

        return response()->json(['hold' => $hold->fresh(), 'movement' => $movement]);
    }

    /** Vérifie que le site est à cette organisation. */
    private function organizationSite(Organization $organization, string $id): Site
    {
        return Site::whereKey($id)->whereHas(
            'healthFacility',
            fn ($q) => $q->where('organization_id', $organization->id),
        )->firstOrFail();
    }

    /** Vérifie que la personne peut agir sur ce transfert. */
    private function transferAccess(Request $request, Organization $organization, Transfer $transfer): void
    {
        $this->access($request, $organization, 'transfers.manage');
        abort_unless($transfer->organization_id === $organization->id, 404);
        abort_unless(
            $this->siteIds($request, $organization)->contains($transfer->source_site_id)
                || $this->siteIds($request, $organization)->contains($transfer->destination_site_id),
            404,
        );
    }
}
