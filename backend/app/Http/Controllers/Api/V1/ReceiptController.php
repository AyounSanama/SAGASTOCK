<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Concerns\FindsUserSites;
use App\Http\Controllers\Concerns\ReadsRefusalReason;
use App\Http\Controllers\Controller;
use App\Models\Organization;
use App\Models\Receipt;
use App\Models\Site;
use App\Services\AuditService;
use App\Services\ModuleActivationService;
use App\Services\OperationalNotifier;
use App\Services\ReceiptRefusalService;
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
use Illuminate\Validation\ValidationException;

/** Les réceptions : les produits qui arrivent. */
class ReceiptController extends Controller
{
    use FindsUserSites;
    use ReadsRefusalReason;

    public function __construct(
        private StockLedgerService $ledger,
        private UserScopeService $scopes,
        private ModuleActivationService $modules,
        private AuditService $audit,
    ) {
    }

    /**
     * Montre les réceptions.
     *
     * Adresse : GET /organizations/{organization}/receipts.
     * Qui : Admin FOSA et Agent FOSA (droit « stocks.view »).
     * Téléphone : page « Entrées en stock ».
     * Site : page « Entrées en stock ».
     * Change : rien, on lit seulement.
     * Protection : droit, organisation et modules vérifiés. On ne voit que les sites de la personne.
     */
    public function index(Request $request, Organization $organization): JsonResponse
    {
        $this->access($request, $organization, 'stocks.view');

        return response()->json(
            Receipt::with(['site', 'supplier', 'items.product', 'items.batch', 'refuser:id,name'])
                ->where('organization_id', $organization->id)
                ->whereIn('site_id', $this->siteIds($request, $organization))
                ->latest('received_on')
                ->paginate(30),
        );
    }

    /**
     * Prépare les choix à proposer dans le formulaire.
     *
     * Adresse : GET /organizations/{organization}/receipts/options.
     * Qui : Admin FOSA (droit « receipts.manage »).
     * Téléphone : formulaire « Nouvelle réception ».
     * Site : même formulaire.
     * Change : rien, on lit seulement.
     * Protection : droit, organisation et modules vérifiés. On ne voit que les sites de la personne. Seulement les
     *   médicaments de la Liste standard.
     */
    public function options(Request $request, Organization $organization): JsonResponse
    {
        $this->access($request, $organization, 'receipts.manage');
        $siteIds = $this->siteIds($request, $organization);

        return response()->json([
            // Les origines (ONG/Bailleur) possibles de chaque site.
            'origins' => (object) app(StockOriginService::class)->choices($siteIds),
            'sites' => Site::with('healthFacility:id,name')
                ->whereIn('id', $this->siteIds($request, $organization))
                ->orderBy('name')
                ->get(),
            'suppliers' => $organization->suppliers()->where('is_active', true)->orderBy('name')->get(),
            // Seulement les médicaments de la Liste standard (décision du porteur, 22/12/2026).
            'products' => app(SiteProductScope::class)
                ->allowed($organization, $this->siteIds($request, $organization))
                ->where('is_active', true)
                ->orderBy('name')
                ->get(['id', 'code', 'name']),
        ]);
    }

    /**
     * Crée une réception, après avoir vérifié les informations.
     *
     * Adresse : POST /organizations/{organization}/receipts.
     * Qui : Admin FOSA (droit « receipts.manage »).
     * Téléphone : bouton « Enregistrer la réception ».
     * Site : page « Entrées en stock », bouton « Enregistrer le brouillon ».
     * Change : un brouillon. Le stock ne bouge pas encore. C’est noté au journal.
     * Protection : droit, organisation et modules vérifiés. On ne voit que les sites de la personne. Accepté +
     *   rejeté doit faire le reçu. Un écart doit être expliqué. Seule la Liste standard entre. Tout est
     *   enregistré, ou rien.
     */
    public function store(Request $request, Organization $organization): JsonResponse
    {
        $this->access($request, $organization, 'receipts.manage');
        $data = $request->validate([
            'site_id' => ['required', 'uuid'],
            'supplier_id' => ['nullable', 'uuid'],
            'origin_id' => ['nullable', 'uuid'],
            'reference' => [
                'required',
                'alpha_dash',
                'max:60',
                Rule::unique('receipts')->where('organization_id', $organization->id),
            ],
            'order_reference' => FormFields::label(100, 'nullable'),
            'received_on' => FormFields::pastDate(),
            'notes' => ['nullable', 'string', 'max:2000'],
            'items' => ['required', 'array', 'min:1', 'max:200'],
            'items.*.batch_id' => ['nullable', 'uuid', 'required_without:items.*.product_id'],
            'items.*.product_id' => ['nullable', 'uuid', 'required_without:items.*.batch_id'],
            'items.*.batch_number' => [...FormFields::label(100, 'nullable'), 'required_with:items.*.product_id'],
            'items.*.expires_on' => [
                ...FormFields::expiry('nullable', future: true),
                'required_with:items.*.product_id',
            ],
            'items.*.quantity_ordered' => FormFields::number('nullable', zero: true),
            'items.*.quantity_received' => FormFields::number(),
            'items.*.quantity_accepted' => FormFields::number(zero: true),
            'items.*.quantity_rejected' => FormFields::number('nullable', zero: true),
            'items.*.unit_cost' => FormFields::number('nullable', zero: true),
            'items.*.discrepancy_reason' => ['nullable', 'string', 'max:1000'],
        ]);
        $site = $this->site($request, $organization, $data['site_id']);
        if (filled($data['supplier_id'] ?? null)) {
            abort_unless($organization->suppliers()->whereKey($data['supplier_id'])->exists(), 422);
        }
        // Le brouillon et toutes ses lignes : tout, ou rien.
        $receipt = DB::transaction(function () use ($organization, $site, $data, $request) {
            $receipt = Receipt::create([
                ...collect($data)->except(['items', 'origin_id'])->all(),
                'organization_id' => $organization->id,
                'site_id' => $site->id,
                'created_by' => $request->user()->id,
            ]);
            foreach ($data['items'] as $row) {
                if (filled($row['batch_id'] ?? null)) {
                    $batch = $organization->batches()->findOrFail($row['batch_id']);
                    app(StockOriginService::class)->acceptBatch($batch, $site->id, $data['origin_id'] ?? null);
                } else {
                    $product = $organization->products()->where('is_active', true)->findOrFail($row['product_id']);
                    $batch = app(StockBatchResolver::class)->forReceipt(
                        $organization,
                        $site->id,
                        $product->id,
                        $row,
                        $data['supplier_id'] ?? null,
                        $data['origin_id'] ?? null,
                    )
                        ?? throw ValidationException::withMessages(['items' => 'Ce numéro de lot existe déjà avec une autre date de péremption.']);
                }
                // Une réception n'accepte que les médicaments de la Liste standard
                // de la FOSA (décision du porteur, 22/12/2026).
                if (! app(SiteProductScope::class)->canEnter($organization, $site->id, $batch->product_id)) {
                    throw ValidationException::withMessages(['items' => 'Ce médicament n’est pas dans la Liste standard de cette FOSA : ajoutez-le d’abord à la Liste standard.']);
                }
                // On vérifie les comptes : accepté + rejeté = reçu.
                $received = (float) $row['quantity_received'];
                $accepted = (float) $row['quantity_accepted'];
                $rejected = (float) ($row['quantity_rejected'] ?? 0);
                if (abs(($accepted + $rejected) - $received) > 0.0001) {
                    throw ValidationException::withMessages(['items' => 'La quantité acceptée plus la quantité rejetée doit égaler la quantité reçue.']);
                }
                if (
                    ($rejected > 0 || abs((float) ($row['quantity_ordered'] ?? 0) - $received) > 0.0001)
                    && blank($row['discrepancy_reason'] ?? null)
                ) {
                    throw ValidationException::withMessages(['items' => 'Une justification est requise en cas d’écart ou de rejet.']);
                }
                $receipt->items()->create([
                    ...collect($row)->only([
                        'quantity_ordered',
                        'quantity_received',
                        'quantity_accepted',
                        'unit_cost',
                        'discrepancy_reason',
                    ])->all(),
                    'batch_id' => $batch->id,
                    'product_id' => $batch->product_id,
                    'quantity_rejected' => $rejected,
                ]);
            }

            return $receipt;
        });
        $this->audit->record($request, 'receipt.created', $receipt);

        return response()->json(['receipt' => $receipt->fresh('items')], 201);
    }

    /**
     * Dit oui à la réception : le stock monte.
     *
     * Adresse : POST /organizations/{organization}/receipts/{receipt}/validate.
     * Qui : Admin FOSA (droit « receipts.manage »).
     * Téléphone : page « Entrées en stock », bouton « Valider et créditer le stock ».
     * Site : page « Entrées en stock », bouton « Valider ».
     * Change : les quantités acceptées entrent en stock. C’est noté au journal.
     * Protection : droit, organisation et modules vérifiés. On ne voit que les sites de la personne. Une réception
     *   ne se valide qu’une fois. Tout est enregistré, ou rien. Refusé (code 423) pendant un inventaire.
     */
    public function validateReceipt(Request $request, Organization $organization, Receipt $receipt): JsonResponse
    {
        $this->access($request, $organization, 'receipts.manage');
        abort_unless(
            $receipt->organization_id === $organization->id
                && $this->siteIds($request, $organization)->contains($receipt->site_id),
            404,
        );
        DB::transaction(function () use ($receipt, $request) {
            // D'abord la réponse, puis le stock : deux clics ne comptent jamais les boîtes deux fois.
            $receipt->leaveDraft([
                'status' => 'validated',
                'validated_by' => $request->user()->id,
                'validated_at' => now(),
            ]);
            // Seules les boîtes acceptées entrent dans le stock.
            foreach ($receipt->items as $item) {
                if ((float) $item->quantity_accepted > 0) {
                    // Un vieux brouillon : son lot reçoit son origine maintenant.
                    app(StockOriginService::class)->acceptBatch($item->batch, $receipt->site_id);
                    $this->ledger->record(
                        $receipt->organization,
                        $receipt->site,
                        $item->batch,
                        'receipt',
                        $item->quantity_accepted,
                        $request->user()->id,
                        [
                            'reference_type' => 'receipt',
                            'reference_id' => $receipt->id,
                            'unit_cost' => $item->unit_cost,
                            'reason' => 'Réception '.$receipt->reference,
                        ],
                    );
                }
            }
        });
        $this->audit->record($request, 'receipt.validated', $receipt);
        app(OperationalNotifier::class)->receiptValidated($receipt);

        return response()->json(['receipt' => $receipt->fresh(['items', 'site', 'supplier'])]);
    }

    /**
     * Dit non à la réception, avec un motif : le stock ne bouge pas.
     *
     * Adresse : POST /organizations/{organization}/receipts/{receipt}/refuse.
     * Qui : Admin FOSA (droit « receipts.manage »).
     * Téléphone : page « Entrées en stock », bouton « Refuser ».
     * Site : page « Entrées en stock », bouton « Refuser ».
     * Change : la réception reste visible, marquée « Refusée », avec le nom, la date et le motif. La personne qui
     *   l’a saisie est prévenue. C’est noté au journal.
     * Protection : droit, organisation et modules vérifiés. On ne voit que les sites de la personne. Seulement un
     *   brouillon. Le motif est obligatoire. Permis pendant un inventaire, car aucune boîte ne bouge.
     */
    public function refuse(
        Request $request,
        Organization $organization,
        Receipt $receipt,
        ReceiptRefusalService $refusals,
    ): JsonResponse {
        $this->access($request, $organization, 'receipts.manage');
        abort_unless(
            $receipt->organization_id === $organization->id
                && $this->siteIds($request, $organization)->contains($receipt->site_id),
            404,
        );
        $refusals->refuse($request, $receipt, $this->reason($request));

        return response()->json(['receipt' => $receipt->fresh(['items', 'site', 'supplier', 'refuser:id,name'])]);
    }

    /** Vérifie le droit, et que l’organisation est bien à la personne. */
    private function access(Request $request, Organization $organization, string $permission): void
    {
        abort_unless($request->user()->hasPermission($permission), 403);
        abort_unless($this->scopes->organizations($request->user())->whereKey($organization->id)->exists(), 404);
        abort_unless(
            $this->modules->isEnabled('receipts', $organization->id)
                && $this->modules->isEnabled('stocks', $organization->id),
            403,
        );
    }
}
