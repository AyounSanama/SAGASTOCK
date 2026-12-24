<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Concerns\FindsUserSites;
use App\Http\Controllers\Controller;
use App\Models\Batch;
use App\Models\Organization;
use App\Models\Receipt;
use App\Models\Site;
use App\Services\AuditService;
use App\Services\OperationalNotifier;
use App\Services\ModuleActivationService;
use App\Services\SiteProductScope;
use App\Services\StockLedgerService;
use App\Services\UserScopeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use App\Support\FormFields;

/** Les réceptions : les produits qui arrivent. */
class ReceiptController extends Controller
{
    use FindsUserSites;
    public function __construct(private StockLedgerService $ledger, private UserScopeService $scopes, private ModuleActivationService $modules, private AuditService $audit) {}

    /** Montre les réceptions. */
    public function index(Request $request, Organization $organization): JsonResponse
    {
        $this->access($request, $organization, 'stocks.view');

        return response()->json(Receipt::with(['site', 'supplier', 'items.product', 'items.batch'])->where('organization_id', $organization->id)->whereIn('site_id', $this->siteIds($request, $organization))->latest('received_on')->paginate(30));
    }

    /** Prépare les choix à proposer dans le formulaire. */
    public function options(Request $request, Organization $organization): JsonResponse
    {
        $this->access($request, $organization, 'receipts.manage');

        return response()->json([
            'sites' => Site::with('healthFacility:id,name')->whereIn('id', $this->siteIds($request, $organization))->orderBy('name')->get(),
            'suppliers' => $organization->suppliers()->where('is_active', true)->orderBy('name')->get(),
            // Seulement les médicaments de la Liste standard (décision du porteur, 22/12/2026).
            'products' => app(SiteProductScope::class)->allowed($organization, $this->siteIds($request, $organization))->where('is_active', true)->orderBy('name')->get(['id', 'code', 'name']),
        ]);
    }

    /** Crée une réception, après avoir vérifié les informations. */
    public function store(Request $request, Organization $organization): JsonResponse
    {
        $this->access($request, $organization, 'receipts.manage');
        $data = $request->validate([
            'site_id' => ['required', 'uuid'], 'supplier_id' => ['nullable', 'uuid'],
            'reference' => ['required', 'alpha_dash', 'max:60', Rule::unique('receipts')->where('organization_id', $organization->id)],
            'order_reference' => FormFields::label(100, 'nullable'), 'received_on' => FormFields::pastDate(),
            'notes' => ['nullable', 'string', 'max:2000'], 'items' => ['required', 'array', 'min:1', 'max:200'],
            'items.*.batch_id' => ['nullable', 'uuid', 'required_without:items.*.product_id'],
            'items.*.product_id' => ['nullable', 'uuid', 'required_without:items.*.batch_id'],
            'items.*.batch_number' => [...FormFields::label(100, 'nullable'), 'required_with:items.*.product_id'],
            'items.*.expires_on' => [...FormFields::expiry('nullable', future: true), 'required_with:items.*.product_id'],
            'items.*.quantity_ordered' => FormFields::number('nullable', zero: true),
            'items.*.quantity_received' => FormFields::number(), 'items.*.quantity_accepted' => FormFields::number(zero: true),
            'items.*.quantity_rejected' => FormFields::number('nullable', zero: true), 'items.*.unit_cost' => FormFields::number('nullable', zero: true),
            'items.*.discrepancy_reason' => ['nullable', 'string', 'max:1000'],
        ]);
        $site = $this->site($request, $organization, $data['site_id']);
        if (filled($data['supplier_id'] ?? null)) {
            abort_unless($organization->suppliers()->whereKey($data['supplier_id'])->exists(), 422);
        }
        $receipt = DB::transaction(function () use ($organization, $site, $data, $request) {
            $receipt = Receipt::create([...collect($data)->except('items')->all(), 'organization_id' => $organization->id, 'site_id' => $site->id, 'created_by' => $request->user()->id]);
            foreach ($data['items'] as $row) {
                if (filled($row['batch_id'] ?? null)) {
                    $batch = $organization->batches()->findOrFail($row['batch_id']);
                } else {
                    $product = $organization->products()->where('is_active', true)->findOrFail($row['product_id']);
                    $batch = Batch::withTrashed()->firstOrNew([
                        'organization_id' => $organization->id,
                        'product_id' => $product->id,
                        'batch_number' => trim($row['batch_number']),
                    ]);
                    if ($batch->exists && $batch->trashed()) {
                        $batch->restore();
                    }
                    if ($batch->exists && $batch->expires_on && $batch->expires_on->toDateString() !== $row['expires_on']) {
                        throw ValidationException::withMessages(['items' => 'Ce numéro de lot existe déjà avec une autre date de péremption.']);
                    }
                    $batch->fill([
                        'supplier_id' => $data['supplier_id'] ?? null,
                        'expires_on' => $row['expires_on'],
                        'unit_cost' => $row['unit_cost'] ?? null,
                        'status' => 'available',
                    ])->save();
                }
                // Une réception n'accepte que les médicaments de la Liste standard
                // de la FOSA (décision du porteur, 22/12/2026).
                if (! app(SiteProductScope::class)->canEnter($organization, $site->id, $batch->product_id)) {
                    throw ValidationException::withMessages(['items' => 'Ce médicament n’est pas dans la Liste standard de cette FOSA : ajoutez-le d’abord à la Liste standard.']);
                }
                $received = (float) $row['quantity_received'];
                $accepted = (float) $row['quantity_accepted'];
                $rejected = (float) ($row['quantity_rejected'] ?? 0);
                if (abs(($accepted + $rejected) - $received) > 0.0001) {
                    throw ValidationException::withMessages(['items' => 'La quantité acceptée plus la quantité rejetée doit égaler la quantité reçue.']);
                }
                if (($rejected > 0 || abs((float) ($row['quantity_ordered'] ?? 0) - $received) > 0.0001) && blank($row['discrepancy_reason'] ?? null)) {
                    throw ValidationException::withMessages(['items' => 'Une justification est requise en cas d’écart ou de rejet.']);
                }
                $receipt->items()->create([
                    ...collect($row)->only(['quantity_ordered', 'quantity_received', 'quantity_accepted', 'unit_cost', 'discrepancy_reason'])->all(),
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

    /** Dit oui à la réception : le stock monte. */
    public function validateReceipt(Request $request, Organization $organization, Receipt $receipt): JsonResponse
    {
        $this->access($request, $organization, 'receipts.manage');
        abort_unless($receipt->organization_id === $organization->id && $this->siteIds($request, $organization)->contains($receipt->site_id), 404);
        abort_unless($receipt->status === 'draft', 422, 'Réception déjà validée.');
        DB::transaction(function () use ($receipt, $request) {
            foreach ($receipt->items as $item) {
                if ((float) $item->quantity_accepted > 0) {
                    $this->ledger->record($receipt->organization, $receipt->site, $item->batch, 'receipt', $item->quantity_accepted, $request->user()->id, ['reference_type' => 'receipt', 'reference_id' => $receipt->id, 'unit_cost' => $item->unit_cost, 'reason' => 'Réception '.$receipt->reference]);
                }
            }
            $receipt->update(['status' => 'validated', 'validated_by' => $request->user()->id, 'validated_at' => now()]);
        });
        $this->audit->record($request, 'receipt.validated', $receipt);
        app(OperationalNotifier::class)->receiptValidated($receipt);

        return response()->json(['receipt' => $receipt->fresh(['items', 'site', 'supplier'])]);
    }

    /** Vérifie le droit, et que l’organisation est bien à la personne. */
    private function access(Request $request, Organization $organization, string $permission): void
    {
        abort_unless($request->user()->hasPermission($permission), 403);
        abort_unless($this->scopes->organizations($request->user())->whereKey($organization->id)->exists(), 404);
        abort_unless($this->modules->isEnabled('receipts', $organization->id) && $this->modules->isEnabled('stocks', $organization->id), 403);
    }
}
