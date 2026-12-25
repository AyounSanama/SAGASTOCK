<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Concerns\ReadsRefusalReason;
use App\Http\Controllers\Controller;
use App\Models\Organization;
use App\Models\Receipt;
use App\Models\Site;
use App\Services\SiteProductScope;
use App\Services\AuditService;
use App\Services\OperationalNotifier;
use App\Services\ModuleActivationService;
use App\Services\ReceiptRefusalService;
use App\Services\Reports\SingleReportService;
use App\Services\StockBatchResolver;
use App\Services\StockLedgerService;
use App\Services\StockOriginService;
use App\Services\UserScopeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use App\Support\FormFields;

/** Les réceptions : les produits qui arrivent. */
class ReceiptController extends Controller
{
    use ReadsRefusalReason;

    public function __construct(
        private StockLedgerService $ledger,
        private UserScopeService $scopes,
        private ModuleActivationService $modules,
        private AuditService $audit,
        private SingleReportService $reports,
    ) {}

    /** Trouve l’organisation de la personne, puis montre les réceptions. */
    public function home(Request $request): View
    {
        $organization = $this->scopes->organizations($request->user())
            ->where('is_active', true)
            ->when($request->filled('organization_id'), fn ($query) => $query->whereKey($request->input('organization_id')))
            ->orderBy('name')->firstOrFail();

        return $this->index($request, $organization);
    }

    /** Montre les réceptions. */
    public function index(Request $request, Organization $organization): View
    {
        $this->access($request, $organization, 'stocks.view');
        $siteIds = $this->siteIds($request, $organization);
        $receipts = Receipt::with(['site.healthFacility', 'supplier', 'items.product', 'items.batch.stockOrigin', 'refuser:id,name'])
            ->where('organization_id', $organization->id)
            ->whereIn('site_id', $siteIds)
            ->when($request->input('site_id'), fn ($query, $id) => $query->where('site_id', $id))
            ->when($request->input('status'), fn ($query, $status) => $query->where('status', $status))
            ->when($request->string('search')->toString(), function ($query, $search) {
                $query->where(fn ($nested) => $nested
                    ->whereContains(['reference', 'order_reference'], $search)
                    ->orWhereHas('supplier', fn ($supplier) => $supplier->whereContains(['name'], $search)));
            })
            ->latest('received_on')
            ->paginate(20)
            ->withQueryString();

        $allVisible = Receipt::where('organization_id', $organization->id)->whereIn('site_id', $siteIds);
        $stats = [
            'total' => (clone $allVisible)->count(),
            'draft' => (clone $allVisible)->where('status', 'draft')->count(),
            'validated' => (clone $allVisible)->where('status', 'validated')->count(),
            'received' => (float) \App\Models\ReceiptItem::whereHas('receipt', fn ($query) => $query
                ->where('organization_id', $organization->id)->whereIn('site_id', $siteIds))
                ->sum('quantity_received'),
        ];

        return view('receipts.index', [
            'organization' => $organization,
            'receipts' => $receipts,
            'stats' => $stats,
            'sites' => Site::with('healthFacility:id,name')->whereIn('id', $siteIds)->orderBy('name')->get(),
            'suppliers' => $organization->suppliers()->where('is_active', true)->orderBy('name')->get(),
            // Seulement les médicaments de la Liste standard (décision du porteur, 22/12/2026).
            'products' => app(SiteProductScope::class)->allowed($organization, $siteIds)->where('is_active', true)->orderBy('name')->get(),
            // Les origines (ONG/Bailleur) possibles de chaque site.
            'origins' => app(StockOriginService::class)->choices($siteIds),
            'canManage' => $request->user()->hasPermission('receipts.manage'),
        ]);
    }

    /** Crée une réception, après avoir vérifié les informations. */
    public function store(Request $request, Organization $organization): RedirectResponse
    {
        $this->access($request, $organization, 'receipts.manage');
        $data = $request->validate([
            'site_id' => ['required', 'uuid'],
            'supplier_id' => ['nullable', 'uuid'],
            'origin_id' => ['nullable', 'uuid'],
            'reference' => ['required', 'alpha_dash', 'max:60', Rule::unique('receipts')->where('organization_id', $organization->id)],
            'order_reference' => FormFields::label(100, 'nullable'),
            'received_on' => FormFields::pastDate(),
            'notes' => ['nullable', 'string', 'max:2000'],
            'items' => ['required', 'array', 'min:1', 'max:200'],
            'items.*.product_id' => ['required', 'uuid'],
            'items.*.batch_number' => FormFields::label(100),
            'items.*.expires_on' => FormFields::expiry(future: true),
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

        $receipt = DB::transaction(function () use ($organization, $site, $data, $request) {
            $receipt = Receipt::create([
                ...collect($data)->except(['items', 'origin_id'])->all(),
                'organization_id' => $organization->id,
                'site_id' => $site->id,
                'created_by' => $request->user()->id,
            ]);
            foreach ($data['items'] as $index => $row) {
                $product = $organization->products()->where('is_active', true)->findOrFail($row['product_id']);
                // Une réception n'accepte que les médicaments de la Liste standard
                // de la FOSA (décision du porteur, 22/12/2026).
                if (! app(SiteProductScope::class)->canEnter($organization, $site->id, $product->id)) {
                    throw ValidationException::withMessages(["items.{$index}.product_id" => 'Ce médicament n’est pas dans la Liste standard de cette FOSA : ajoutez-le d’abord à la Liste standard.']);
                }
                $received = (float) $row['quantity_received'];
                $accepted = (float) $row['quantity_accepted'];
                $rejected = (float) ($row['quantity_rejected'] ?? 0);
                $ordered = (float) ($row['quantity_ordered'] ?? 0);
                if (abs(($accepted + $rejected) - $received) > 0.0001) {
                    throw ValidationException::withMessages(["items.{$index}.quantity_accepted" => 'La quantité acceptée et la quantité rejetée doivent correspondre à la quantité reçue.']);
                }
                if (($rejected > 0 || abs($ordered - $received) > 0.0001) && blank($row['discrepancy_reason'] ?? null)) {
                    throw ValidationException::withMessages(["items.{$index}.discrepancy_reason" => 'Une justification est obligatoire en cas d’écart ou de rejet.']);
                }
                $batch = app(StockBatchResolver::class)->forReceipt($organization, $site->id, $product->id, $row, $data['supplier_id'] ?? null, $data['origin_id'] ?? null)
                    ?? throw ValidationException::withMessages(["items.{$index}.expires_on" => 'Ce numéro de lot existe déjà avec une autre date de péremption.']);
                $receipt->items()->create([
                    'product_id' => $product->id,
                    'batch_id' => $batch->id,
                    'quantity_ordered' => $ordered,
                    'quantity_received' => $received,
                    'quantity_accepted' => $accepted,
                    'quantity_rejected' => $rejected,
                    'unit_cost' => $row['unit_cost'] ?? null,
                    'discrepancy_reason' => $row['discrepancy_reason'] ?? null,
                ]);
            }

            return $receipt;
        });
        $this->audit->record($request, 'receipt.created', $receipt);

        return redirect()->route('organizations.receipts.index', $organization)
            ->with('status', 'Réception enregistrée comme brouillon. Vérifiez le rapport avant validation.');
    }

    /** Dit oui à la réception : le stock monte. */
    public function validateReceipt(Request $request, Organization $organization, Receipt $receipt): RedirectResponse
    {
        $this->access($request, $organization, 'receipts.manage');
        $this->receiptAccess($request, $organization, $receipt);
        DB::transaction(function () use ($receipt, $request) {
            // D'abord la réponse, puis le stock : deux clics ne comptent jamais les boîtes deux fois.
            $receipt->leaveDraft([
                'status' => 'validated',
                'validated_by' => $request->user()->id,
                'validated_at' => now(),
            ]);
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

        return back()->with('status', 'Réception validée : les quantités acceptées ont été ajoutées au stock.');
    }

    /** Dit non à la réception, avec un motif : le stock ne bouge pas. */
    public function refuse(Request $request, Organization $organization, Receipt $receipt, ReceiptRefusalService $refusals): RedirectResponse
    {
        $this->access($request, $organization, 'receipts.manage');
        $this->receiptAccess($request, $organization, $receipt);
        $refusals->refuse($request, $receipt, $this->reason($request));

        return back()->with('status', 'Réception refusée. Le stock n’a pas changé.');
    }

    /** Montre une réception. */
    public function show(Request $request, Organization $organization, Receipt $receipt): View
    {
        $this->access($request, $organization, 'stocks.view');
        $this->receiptAccess($request, $organization, $receipt);
        $report = $this->reports->receipt($request->user(), $organization, $receipt);
        // « ?print=1 » : la feuille seule, prête à imprimer, comme pour les autres rapports.
        if ($request->boolean('print')) {
            return view('reports.print', ['report' => $report, 'filename' => 'PharmaCare-reception-'.$receipt->reference]);
        }

        return view('receipts.show', [
            'organization' => $organization,
            'receipt' => $receipt,
            'report' => $report,
        ]);
    }

    /** Vérifie le droit, et que l’organisation est bien à la personne. */
    private function access(Request $request, Organization $organization, string $permission): void
    {
        abort_unless($request->user()->hasPermission($permission), 403);
        abort_unless($this->scopes->organizations($request->user())->whereKey($organization->id)->exists(), 404);
        abort_unless($this->modules->isEnabled('receipts', $organization->id) && $this->modules->isEnabled('stocks', $organization->id), 403, 'Le module Réceptions est désactivé.');
    }

    /** Les identifiants des sites que la personne peut voir. */
    private function siteIds(Request $request, Organization $organization)
    {
        return $this->scopes->sites($request->user())
            ->whereHas('healthFacility', fn ($query) => $query->where('organization_id', $organization->id))
            ->pluck('id');
    }

    /** Retrouve un site, seulement si la personne peut le voir. */
    private function site(Request $request, Organization $organization, string $id): Site
    {
        return $this->scopes->sites($request->user())->whereKey($id)
            ->whereHas('healthFacility', fn ($query) => $query->where('organization_id', $organization->id))
            ->firstOrFail();
    }

    /** Vérifie que la réception est dans un site de la personne. */
    private function receiptAccess(Request $request, Organization $organization, Receipt $receipt): void
    {
        abort_unless($receipt->organization_id === $organization->id && $this->siteIds($request, $organization)->contains($receipt->site_id), 404);
    }
}
