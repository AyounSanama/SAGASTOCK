<?php

namespace App\Http\Controllers\Web;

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
use App\Services\StockLedgerService;
use App\Services\UserScopeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Pagination\LengthAwarePaginator;
use App\Services\StockOriginService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Illuminate\View\View;
use App\Support\FormFields;

/** Le stock : entrées, sorties, transferts et lots bloqués. */
class StockController extends Controller
{
    use ChecksStockAccess;
    use FindsUserSites;
    /** Le nom en français de chaque type de mouvement (aussi utilisé par le tableau de bord). */
    public const MOVEMENT_LABELS = [
        'opening' => 'Stock initial',
        'receipt' => 'Réception pharmaceutique',
        'entry' => 'Autre entrée',
        'issue' => 'Sortie de stock',
        'return_in' => 'Retour entrant',
        'return_out' => 'Retour sortant',
        'adjustment_in' => 'Ajustement positif',
        'adjustment_out' => 'Ajustement négatif',
        'loss' => 'Perte',
        'damage' => 'Détérioration',
        'expiry' => 'Péremption',
        'quarantine' => 'Mise en quarantaine',
        'quarantine_release' => 'Sortie de quarantaine',
        'destruction' => 'Destruction',
    ];

    /** Trouve l’organisation de la personne, puis montre le stock. */
    public function home(Request $request): RedirectResponse
    {
        $organization = $this->scopes->organizations($request->user())
            ->where('is_active', true)
            ->orderBy('name')
            ->first();
        abort_unless($organization, 404, 'Aucune organisation accessible pour ce compte.');

        return redirect()->route('organizations.stocks.index', $organization);
    }

    public function __construct(private StockLedgerService $ledger, private UserScopeService $scopes, private ModuleActivationService $modules, private AuditService $audit) {}

    /** Montre le stock. */
    public function index(Request $request, Organization $organization): View
    {
        $this->access($request, $organization, 'stocks.view');
        $siteIds = $this->siteIds($request, $organization);
        $sites = Site::with('healthFacility')->whereIn('id', $siteIds)->orderBy('name')->get();
        $balanceQuery = StockBalance::listed()->where('organization_id', $organization->id)->whereIn('site_id', $siteIds)
            ->when($request->input('site_id'), fn ($q, $id) => $q->where('site_id', $id))
            ->when($request->string('search')->toString(), fn ($q, $search) => $q->whereHas('product', fn ($p) => $p->whereContains(['name', 'code'], $search)))
            ->when($request->boolean('available_only'), fn ($q) => $q->whereRaw('(theoretical_quantity - reserved_quantity) > 0'))
            ->when($request->input('expiry'), function ($q, $expiry) {
                $q->whereHas('batch', fn ($batch) => match ($expiry) {
                    'expired' => $batch->whereDate('expires_on', '<', \App\Support\LocalTime::today()),
                    'soon' => $batch->whereBetween('expires_on', [\App\Support\LocalTime::today(), \App\Support\LocalTime::today()->addMonths(3)]),
                    default => $batch,
                });
            });
        $balances = (clone $balanceQuery)->with(['site', 'product', 'batch'])->orderByDesc('last_movement_at')->paginate(25)->withQueryString();
        $movements = StockMovement::with(['site', 'product', 'batch'])->withExists('compensation')->where('organization_id', $organization->id)->whereIn('site_id', $siteIds)
            ->when($request->input('site_id'), fn ($q, $id) => $q->where('site_id', $id))
            ->when($request->input('movement_type'), fn ($q, $type) => $q->where('movement_type', $type))
            ->latest('validated_at')->latest('id')->paginate(20, ['*'], 'mouvements')->withQueryString()->fragment('mouvements');
        $stats = [
            'lines' => (clone $balanceQuery)->count(),
            'quantity' => (float) (clone $balanceQuery)->sum('theoretical_quantity'),
            'expiring' => (clone $balanceQuery)->whereHas('batch', fn ($q) => $q->whereBetween('expires_on', [\App\Support\LocalTime::today(), \App\Support\LocalTime::today()->addMonths(3)]))->count(),
            'expired' => (clone $balanceQuery)->whereHas('batch', fn ($q) => $q->whereDate('expires_on', '<', \App\Support\LocalTime::today()))->count(),
        ];
        $fefoPriorities = StockBalance::with(['site', 'product', 'batch'])->where('stock_balances.organization_id', $organization->id)->whereIn('stock_balances.site_id', $siteIds)
            ->whereRaw('(stock_balances.theoretical_quantity - stock_balances.reserved_quantity) > 0')
            ->whereHas('batch', fn ($q) => $q->where('status', 'available')->whereDate('expires_on', '>=', \App\Support\LocalTime::today()))
            ->join('batches', 'batches.id', '=', 'stock_balances.batch_id')
            ->orderBy('batches.expires_on')->select('stock_balances.*')->limit(8)->get();
        // Seulement les médicaments de la Liste standard des sites (et ceux encore en stock).
        $movementProducts = app(\App\Services\SiteProductScope::class)->forMovements($organization, $siteIds)->with([
            'batches' => fn ($q) => $q->whereIn('status', ['available', 'quarantine'])->orderBy('expires_on'),
        ])->where('is_active', true)->orderBy('name')->get();
        $transfers = Transfer::with(['sourceSite', 'destinationSite', 'items.product', 'items.batch'])
            ->where('organization_id', $organization->id)
            ->where(fn ($query) => $query->whereIn('source_site_id', $siteIds)->orWhereIn('destination_site_id', $siteIds))
            ->latest()->limit(30)->get();
        $holds = StockHold::with(['site', 'batch.product'])
            ->where('organization_id', $organization->id)->whereIn('site_id', $siteIds)
            ->latest()->limit(30)->get();

        return view('stocks.index', compact('organization', 'sites', 'balances', 'movements', 'stats', 'fefoPriorities', 'movementProducts', 'transfers', 'holds') + ['origins' => app(\App\Services\StockOriginService::class)->choices($siteIds), 'movementLabels' => self::MOVEMENT_LABELS, 'batchForm' => $this->batchForm($request, $organization, $balances)]);
    }

    /** Ce qu'il faut à la fenêtre « Modifier le lot » (la même que dans « Gérer les lots »). Rien si la personne n'a pas le droit. */
    private function batchForm(Request $request, Organization $organization, LengthAwarePaginator $balances): ?array
    {
        if (! $request->user()->hasPermission('batches.manage')) {
            return null;
        }
        $origins = app(StockOriginService::class);

        return [
            'batches' => $balances->getCollection()->pluck('batch'),
            'productOptions' => $organization->products()->orderBy('name')->get(['id', 'name']),
            'suppliers' => $organization->suppliers()->orderBy('name')->get(),
            'origins' => $origins->asChoice($origins->forUser($request->user(), $organization)),
        ];
    }

    /** Ouvre la page pour créer un mouvement de stock. */
    public function createMovement(Request $request, Organization $organization): View
    {
        $this->access($request, $organization, 'stocks.manage');
        $siteIds = $this->siteIds($request, $organization);

        return view('stocks.create-movement', [
            'organization' => $organization,
            'sites' => Site::with('healthFacility')->whereIn('id', $siteIds)->orderBy('name')->get(),
            'products' => app(\App\Services\SiteProductScope::class)->forMovements($organization, $siteIds)->with(['batches' => fn ($q) => $q->whereIn('status', ['available', 'quarantine'])->orderBy('expires_on')])->where('is_active', true)->orderBy('name')->get(),
            // Les origines (ONG/Bailleur) possibles de chaque site.
            'origins' => app(\App\Services\StockOriginService::class)->choices($siteIds),
            'movementLabels' => self::MOVEMENT_LABELS,
        ]);
    }

    /** Crée un mouvement de stock, après avoir vérifié les informations. */
    public function storeMovement(Request $request, Organization $organization): RedirectResponse
    {
        $this->access($request, $organization, 'stocks.manage');
        $data = $request->validate(['site_id' => ['required', 'uuid'], ...\App\Services\StockBatchResolver::rules(), 'movement_type' => ['required', 'in:opening,receipt,entry,issue,return_in,return_out,adjustment_in,adjustment_out,loss,damage,expiry,quarantine,quarantine_release,destruction'], 'quantity' => FormFields::number(), 'reason' => ['nullable', 'string', 'max:2000']]);
        if (in_array($data['movement_type'], ['adjustment_in', 'adjustment_out', 'loss', 'damage', 'expiry', 'quarantine', 'destruction'], true)) {
            $request->validate(['reason' => FormFields::reason()]);
        }
        $site = $this->site($request, $organization, $data['site_id']);
        $batch = app(\App\Services\StockBatchResolver::class)->resolve($organization, $data);
        $movement = $this->explain(fn () => $this->ledger->recordFromForm($organization, $site, $batch, $data['movement_type'], $data['quantity'], $request->user()->id, $data['reason'] ?? null));
        $this->audit->record($request, 'stock.movement.validated', $movement);
        app(\App\Services\OperationalNotifier::class)->stockAdded($movement);

        return redirect()->route('organizations.stocks.index', $organization)
            ->with('status', 'Mouvement validé et solde du stock recalculé avec succès.');
    }

    /** Corrige la quantité d'une ligne de stock : un mouvement de correction s'ajoute, rien n'est effacé. */
    public function correct(Request $request, Organization $organization, StockBalance $balance): RedirectResponse
    {
        $this->access($request, $organization, 'stocks.manage');
        $this->access($request, $organization, 'stocks.adjust');
        abort_unless($balance->organization_id === $organization->id && $this->siteIds($request, $organization)->contains($balance->site_id), 404);
        $data = $request->validate(['quantity' => FormFields::number(zero: true), 'seen' => ['required', 'numeric'], 'reason' => FormFields::reason()]);
        $movement = $this->explain(fn () => $this->ledger->correctTo($balance, $data['quantity'], $data['seen'], $data['reason'], $request->user()->id));
        $this->audit->record($request, 'stock.movement.validated', $movement);

        return back()->with('status', 'Quantité corrigée. L’ancien mouvement reste visible dans le registre.');
    }

    /** Un refus du stock (déjà compensé, inventaire en cours…) devient une phrase sur la page. */
    private function explain(\Closure $action): mixed
    {
        try {
            return $action();
        } catch (HttpException $refusal) {
            throw_unless(in_array($refusal->getStatusCode(), [422, 423], true) && $refusal->getMessage() !== '', $refusal);
            throw ValidationException::withMessages(['movement' => $refusal->getMessage()]);
        }
    }

    /** Corrige une erreur avec un mouvement contraire. On n’efface jamais. */
    public function compensate(Request $request, Organization $organization, StockMovement $movement): RedirectResponse
    {
        $this->access($request, $organization, 'stocks.adjust');
        abort_unless($movement->organization_id === $organization->id && $this->siteIds($request, $organization)->contains($movement->site_id), 404);
        $data = $request->validate(['reason' => FormFields::reason()]);
        $correction = $this->explain(fn () => $this->ledger->compensate($movement, $data['reason'], $request->user()->id));
        $this->audit->record($request, 'stock.movement.compensated', $correction, [], ['original_id' => $movement->id]);

        return back()->with('status', 'Mouvement compensatoire créé ; le registre original est conservé.');
    }

    /** Crée un transfert, après avoir vérifié les informations. */
    public function storeTransfer(Request $request, Organization $organization): RedirectResponse
    {
        $this->access($request, $organization, 'transfers.manage');
        $data = $request->validate([
            'reference' => ['required', 'alpha_dash', 'max:60', Rule::unique('transfers')->where('organization_id', $organization->id)],
            'source_site_id' => ['required', 'uuid', 'different:destination_site_id'],
            'destination_site_id' => ['required', 'uuid'],
            'batch_id' => ['required', 'uuid'],
            'quantity' => FormFields::number(),
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);
        $source = $this->site($request, $organization, $data['source_site_id']);
        $destination = $this->site($request, $organization, $data['destination_site_id']);
        $batch = $organization->batches()->findOrFail($data['batch_id']);
        $transfer = DB::transaction(function () use ($organization, $source, $destination, $batch, $data, $request) {
            $model = Transfer::create([
                'organization_id' => $organization->id, 'reference' => $data['reference'],
                'source_site_id' => $source->id, 'destination_site_id' => $destination->id,
                'notes' => $data['notes'] ?? null, 'created_by' => $request->user()->id,
            ]);
            $model->items()->create([
                'product_id' => $batch->product_id, 'batch_id' => $batch->id,
                'quantity_sent' => $data['quantity'],
            ]);

            return $model;
        });
        $this->audit->record($request, 'transfer.created', $transfer);

        return back()->with('status', 'Transfert créé en brouillon.');
    }

    /** Fait partir le transfert : le stock baisse au départ. */
    public function dispatchTransfer(Request $request, Organization $organization, Transfer $transfer): RedirectResponse
    {
        $this->access($request, $organization, 'transfers.manage');
        abort_unless($transfer->organization_id === $organization->id && $this->siteIds($request, $organization)->contains($transfer->source_site_id), 404);
        $transfer = $this->ledger->dispatchTransfer($transfer, $request->user()->id);
        $this->audit->record($request, 'transfer.dispatched', $transfer);

        return back()->with('status', 'Transfert expédié et stock source débité.');
    }

    /** Reçoit le transfert : le stock monte à l’arrivée. */
    public function receiveTransfer(Request $request, Organization $organization, Transfer $transfer): RedirectResponse
    {
        $this->access($request, $organization, 'transfers.manage');
        abort_unless($transfer->organization_id === $organization->id && $this->siteIds($request, $organization)->contains($transfer->destination_site_id), 404);
        $received = $transfer->items->mapWithKeys(fn ($item) => [$item->id => ['quantity_received' => (float) $item->quantity_sent]])->all();
        $transfer = $this->ledger->receiveTransfer($transfer, $received, $request->user()->id);
        $this->audit->record($request, 'transfer.received', $transfer);

        return back()->with('status', 'Transfert réceptionné et stock destination crédité.');
    }

    /** Bloque des boîtes : personne ne peut les utiliser. */
    public function storeHold(Request $request, Organization $organization): RedirectResponse
    {
        $this->access($request, $organization, 'stocks.adjust');
        $data = $request->validate([
            'site_id' => ['required', 'uuid'], 'batch_id' => ['required', 'uuid'],
            'hold_type' => ['required', Rule::in(['quarantine', 'destruction'])],
            'quantity' => FormFields::number(),
            'reason' => FormFields::reason(),
        ]);
        $site = $this->site($request, $organization, $data['site_id']);
        $batch = $organization->batches()->findOrFail($data['batch_id']);
        [$movement, $hold] = $this->explain(fn () => $this->ledger->hold($organization, $site, $batch, $data['hold_type'], $data['quantity'], $request->user()->id, $data['reason']));
        $this->audit->record($request, 'stock.hold.created', $hold, [], ['movement_id' => $movement->id]);

        return back()->with('status', $data['hold_type'] === 'destruction' ? 'Destruction enregistrée.' : 'Lot placé en quarantaine.');
    }

    /** Débloque des boîtes. */
    public function releaseHold(Request $request, Organization $organization, StockHold $hold): RedirectResponse
    {
        $this->access($request, $organization, 'stocks.adjust');
        abort_unless($hold->organization_id === $organization->id && $this->siteIds($request, $organization)->contains($hold->site_id), 404);
        abort_unless($hold->hold_type === 'quarantine' && $hold->status === 'active', 422, 'Seule une quarantaine active peut être libérée.');
        $data = $request->validate(['reason' => FormFields::reason()]);
        $movement = $this->explain(fn () => $this->ledger->record($organization, $hold->site, $hold->batch, 'quarantine_release', $hold->quantity, $request->user()->id, ['reason' => $data['reason'], 'reference_type' => 'stock_hold', 'reference_id' => $hold->id]));
        $hold->update(['status' => 'released', 'released_by' => $request->user()->id, 'released_at' => now()]);
        $this->audit->record($request, 'stock.hold.released', $hold, [], ['movement_id' => $movement->id, 'reason' => $data['reason']]);

        return back()->with('status', 'Quarantaine libérée et quantité réintégrée au stock.');
    }
}
