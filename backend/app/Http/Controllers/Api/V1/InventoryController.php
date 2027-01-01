<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Inventory;
use App\Models\Organization;
use App\Models\Site;
use App\Models\StockBalance;
use App\Services\AuditService;
use App\Services\InventoryCorrectionService;
use App\Services\OperationalNotifier;
use App\Services\StockLedgerService;
use App\Services\UserScopeService;
use App\Support\FormFields;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Les inventaires : compter ce qu'il y a vraiment sur les étagères. */
class InventoryController extends Controller
{
    public function __construct(
        private UserScopeService $scopes,
        private StockLedgerService $ledger,
        private AuditService $audit,
        private OperationalNotifier $notifier,
    ) {
    }

    /**
     * Montre les inventaires.
     *
     * Adresse : GET /organizations/{organization}/inventories.
     * Qui : Coordination (lecture seule comprise), Admin Projet, Admin FOSA et Agent FOSA (droit «
     *   inventories.view »).
     * Téléphone : page « Inventaires ».
     * Site : page « Inventaires ».
     * Change : rien, on lit seulement.
     * Protection : on ne voit que les inventaires de ses sites.
     */
    public function index(Request $request, Organization $organization, InventoryCorrectionService $corrections): JsonResponse
    {
        $this->access($request, $organization, 'inventories.view');
        return response()->json(Inventory::with([
            'site.healthFacility',
            'lines.product',
            'lines.batch',
            // Les comptages refusés, et qui a refusé.
            'refusals.refuser:id,name',
        ])->where('organization_id', $organization->id)
            ->whereIn(
                'site_id',
                $this->siteIds($request, $organization),
            )->when(
                $request->input('status'),
                fn ($q, $v) => $q->where('status', $v),
            )->latest('period_date')->paginate(30)
            // « can_correct » dit au téléphone s'il montre le bouton « Corriger ».
            ->through(fn (Inventory $inventory) => $inventory->setAttribute('can_correct', $corrections->canCorrect($inventory))));
    }

    /**
     * Prépare les choix à proposer dans le formulaire.
     *
     * Adresse : GET /organizations/{organization}/inventories/options.
     * Qui : Admin FOSA (droit « inventories.manage »).
     * Téléphone : bouton « Nouvel inventaire », choix du site.
     * Site : même formulaire.
     * Change : rien, on lit seulement.
     * Protection : seulement les sites de la personne.
     */
    public function options(Request $request, Organization $organization): JsonResponse
    {
        $this->access($request, $organization, 'inventories.manage');
        return response()->json([
            'sites' => Site::with('healthFacility:id,name')
                ->whereIn('id', $this->siteIds($request, $organization))
                ->orderBy('name')
                ->get(),
        ]);
    }

    /**
     * Crée un inventaire, après avoir vérifié les informations.
     *
     * Adresse : POST /organizations/{organization}/inventories.
     * Qui : Admin FOSA (droit « inventories.manage »).
     * Téléphone : page « Inventaires », bouton « Nouvel inventaire ».
     * Site : page « Inventaires », bouton « Créer l’inventaire ».
     * Change : un inventaire vide est ouvert. C’est noté au journal.
     * Protection : un seul inventaire ouvert par site. Le même envoi reçu deux fois ne compte qu’une fois.
     */
    public function store(Request $request, Organization $organization): JsonResponse
    {
        $this->access($request, $organization, 'inventories.manage');
        if (
            $request->filled('offline_uuid')
            && ($existing = Inventory::where('offline_uuid', $request->input('offline_uuid'))->first())
        ) {
            abort_unless(
                $existing->organization_id === $organization->id
                    && $this->siteIds($request, $organization)->contains($existing->site_id),
                404,
            );
            return response()->json(['inventory' => $existing->load(['site', 'lines.product', 'lines.batch'])]);
        }
        $data = $request->validate([
            'offline_uuid' => ['nullable', 'uuid', 'unique:inventories,offline_uuid'],
            'site_id' => ['required', 'uuid'],
            'reference' => [
                ...FormFields::label(80),
                Rule::unique('inventories')->where('organization_id', $organization->id),
            ],
            'inventory_type' => ['required', Rule::in(['monthly', 'exceptional'])],
            'period_date' => FormFields::pastDate(),
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);
        $site = $this->site($request, $organization, $data['site_id']);
        abort_if(
            Inventory::where('site_id', $site->id)->whereIn('status', ['draft', 'counting', 'submitted'])->exists(),
            422,
            'Un inventaire est déjà ouvert sur ce site.',
        );
        $inventory = Inventory::create([
            ...$data,
            'organization_id' => $organization->id,
            'site_id' => $site->id,
            'created_by' => $request->user()->id,
        ]);
        $this->audit->record($request, 'inventory.created', $inventory);
        return response()->json(['inventory' => $inventory->load('site')], 201);
    }

    /**
     * Commence le comptage et gèle le stock.
     *
     * Adresse : POST /organizations/{organization}/inventories/{inventory}/start.
     * Qui : Admin FOSA (droit « inventories.manage »).
     * Téléphone : page « Inventaires », bouton « Démarrer et geler le stock ».
     * Site : page « Inventaires », bouton « Démarrer le comptage ».
     * Change : le stock du site est gelé : plus rien n’entre ni ne sort. C’est noté au journal.
     * Protection : l’inventaire doit être sur un site de la personne, sinon « introuvable ». Refusé si le site n’a
     *   aucun stock.
     */
    public function start(Request $request, Organization $organization, Inventory $inventory): JsonResponse
    {
        $this->manage($request, $organization, $inventory);
        abort_unless($inventory->status === 'draft', 422, 'Cet inventaire ne peut plus être démarré.');
        DB::transaction(function () use ($inventory, $request) {
            // On photographie le stock : une ligne à compter pour chaque lot.
            $balances = StockBalance::listed()->with('batch')
                ->where('organization_id', $inventory->organization_id)
                ->where('site_id', $inventory->site_id)
                ->get();
            abort_if($balances->isEmpty(), 422, 'Aucune ligne de stock à inventorier sur ce site.');
            foreach ($balances as $balance) {
                $inventory->lines()->create([
                    'product_id' => $balance->product_id,
                    'batch_id' => $balance->batch_id,
                    'theoretical_quantity' => $balance->theoretical_quantity,
                    'unit_cost' => $balance->batch?->unit_cost,
                ]);
            }
            $inventory->update(['status' => 'counting', 'frozen_at' => now()]);
        });
        $this->audit->record($request, 'inventory.started', $inventory, [], ['lines' => $inventory->lines()->count()]);
        return response()->json(['inventory' => $inventory->fresh(['site', 'lines.product', 'lines.batch'])]);
    }

    /**
     * Rouvre un inventaire refusé, pour le corriger sans tout recompter.
     *
     * Adresse : POST /organizations/{organization}/inventories/{inventory}/reopen.
     * Qui : Admin FOSA (droit « inventories.manage »).
     * Téléphone : page « Inventaires », bouton « Corriger ».
     * Site : page « Inventaires », bouton « Corriger ».
     * Change : le comptage se rouvre avec les quantités déjà écrites, et le stock est de nouveau gelé. Le comptage
     *   refusé et son motif restent dans l’historique. C’est noté au journal.
     * Protection : seulement un inventaire refusé d’un site de la personne, s’il n’y en a pas un autre ouvert ou
     *   plus récent. Un lot dont le stock a bougé est à recompter.
     */
    public function reopen(Request $request, Organization $organization, Inventory $inventory, InventoryCorrectionService $corrections): JsonResponse
    {
        $this->manage($request, $organization, $inventory);
        $corrections->reopen($inventory);
        $inventory = $inventory->fresh(['site', 'lines.product', 'lines.batch', 'refusals.refuser:id,name']);
        $this->audit->record($request, 'inventory.reopened', $inventory, [], ['to_recount' => $inventory->lines->where('needs_recount', true)->count()]);

        return response()->json(['inventory' => $inventory]);
    }

    /**
     * Enregistre les quantités comptées.
     *
     * Adresse : PUT /organizations/{organization}/inventories/{inventory}/count.
     * Qui : Admin FOSA (droit « inventories.manage »).
     * Téléphone : page « Inventaires », bouton « Enregistrer brouillon ».
     * Site : page « Inventaires », bouton « Enregistrer le comptage ».
     * Change : les quantités comptées et les écarts. Le stock ne change pas encore.
     * Protection : l’inventaire doit être sur un site de la personne, sinon « introuvable ». Chaque écart doit
     *   être expliqué.
     */
    public function count(Request $request, Organization $organization, Inventory $inventory): JsonResponse
    {
        $this->manage($request, $organization, $inventory);
        abort_unless($inventory->status === 'counting', 422, 'Le comptage n’est pas ouvert.');
        $data = $request->validate([
            'lines' => ['required', 'array', 'min:1', 'max:5000'],
            'lines.*.id' => ['required', 'uuid'],
            'lines.*.physical_quantity' => FormFields::number(zero: true),
            'lines.*.justification' => ['nullable', 'string', 'max:2000'],
            // La quantité que la personne voyait en comptant (téléphone, sans Internet).
            'lines.*.theoretical_seen' => ['nullable', 'numeric'],
        ]);
        DB::transaction(function () use ($data, $inventory, $request) {
            foreach ($data['lines'] as $row) {
                $line = $inventory->lines()->findOrFail($row['id']);
                // Le stock a bougé entre-temps : ce chiffre n'est plus juste, le lot reste à recompter.
                if (isset($row['theoretical_seen']) && abs((float) $row['theoretical_seen'] - (float) $line->theoretical_quantity) > .0001) {
                    continue;
                }
                // L’écart = ce qu’on a compté moins ce que PharmaCare croyait.
                $physical = (float) $row['physical_quantity'];
                $variance = $physical - (float) $line->theoretical_quantity;
                if (abs($variance) > .0001 && mb_strlen(trim((string) ($row['justification'] ?? ''))) < 5) {
                    throw ValidationException::withMessages(['lines' => 'Une justification précise est obligatoire pour chaque écart.']);
                }
                $line->update([
                    'physical_quantity' => $physical,
                    'variance_quantity' => $variance,
                    'variance_value' => $variance * (float) ($line->unit_cost ?? 0),
                    'justification' => $row['justification'] ?? null,
                    'counted_by' => $request->user()->id,
                    'counted_at' => now(),
                    'needs_recount' => false,
                ]);
            }
        });
        return response()->json(['inventory' => $inventory->fresh(['lines.product', 'lines.batch'])]);
    }

    /**
     * Envoie l’inventaire pour validation.
     *
     * Adresse : POST /organizations/{organization}/inventories/{inventory}/submit.
     * Qui : Admin FOSA (droit « inventories.manage »).
     * Téléphone : page « Inventaires », bouton « Soumettre ».
     * Site : page « Inventaires », bouton « Soumettre ».
     * Change : le comptage est fermé et attend une réponse. Les chefs sont prévenus. C’est noté au journal.
     * Protection : l’inventaire doit être sur un site de la personne, sinon « introuvable ». Toutes les lignes
     *   doivent être comptées.
     */
    public function submit(Request $request, Organization $organization, Inventory $inventory): JsonResponse
    {
        $this->manage($request, $organization, $inventory);
        abort_unless($inventory->status === 'counting', 422);
        abort_if(
            $inventory->lines()->whereNull('physical_quantity')->exists(),
            422,
            'Toutes les lignes doivent être comptées.',
        );
        // On calcule les totaux en argent, pour le rapport.
        $totals = $inventory->lines()
            ->selectRaw('SUM(theoretical_quantity * COALESCE(unit_cost,0)) theoretical_value, SUM(physical_quantity * COALESCE(unit_cost,0)) physical_value, SUM(variance_quantity * COALESCE(unit_cost,0)) variance_value')
            ->first();
        $inventory->update([
            'status' => 'submitted',
            'submitted_by' => $request->user()->id,
            'submitted_at' => now(),
            // Le motif de l'ancien refus reste dans l'historique.
            'rejection_reason' => null,
            'theoretical_value' => $totals->theoretical_value ?? 0,
            'physical_value' => $totals->physical_value ?? 0,
            'variance_value' => $totals->variance_value ?? 0,
        ]);
        $this->audit->record($request, 'inventory.submitted', $inventory);
        $this->notifier->inventorySubmitted($inventory, $request->user());
        return response()->json(['inventory' => $inventory->fresh(['lines.product', 'lines.batch'])]);
    }

    /**
     * Dit oui ou non à l’inventaire compté.
     *
     * Adresse : POST /organizations/{organization}/inventories/{inventory}/validate.
     * Qui : Coordination et Admin Projet (droit « inventories.validate »).
     * Téléphone : page « Inventaires », boutons « Valider » et « Refuser ».
     * Site : page « Inventaires », boutons « Valider et rapprocher » et « Refuser ».
     * Change : oui : le stock prend les quantités comptées. Non : le stock ne change pas. La FOSA est prévenue.
     *   C’est noté au journal.
     * Protection : l’inventaire doit être sur un site de la personne, sinon « introuvable ». Celui qui compte ne
     *   valide pas. Un refus demande un motif. Tout est enregistré, ou rien.
     */
    public function validateInventory(Request $request, Organization $organization, Inventory $inventory): JsonResponse
    {
        $this->access($request, $organization, 'inventories.validate');
        abort_unless(
            $inventory->organization_id === $organization->id
                && $this->siteIds($request, $organization)->contains($inventory->site_id),
            404,
        );
        abort_unless($inventory->status === 'submitted', 422, 'Cet inventaire n’est pas en attente de validation.');
        $data = $request->validate([
            'decision' => ['required', Rule::in(['approve', 'reject'])],
            'rejection_reason' => [
                Rule::requiredIf($request->input('decision') === 'reject'),
                ...FormFields::reason('nullable'),
            ],
        ]);
        // Non : on garde le motif, et le stock ne bouge pas.
        if ($data['decision'] === 'reject') {
            $inventory->update([
                'status' => 'rejected',
                'rejection_reason' => $data['rejection_reason'],
                'validated_by' => $request->user()->id,
                'validated_at' => now(),
            ]);
            $this->audit->record($request, 'inventory.rejected', $inventory, [], $data);
            $this->notifier->inventoryDecided($inventory);
            return response()->json(['inventory' => $inventory]);
        }
        DB::transaction(function () use ($inventory, $request) {
            // Oui : chaque écart devient un mouvement, et le stock prend la quantité comptée.
            foreach ($inventory->lines()->with('batch')->get() as $line) {
                $variance = (float) $line->variance_quantity;
                if (abs($variance) > .0001) {
                    $this->ledger->record(
                        $inventory->organization,
                        $inventory->site,
                        $line->batch,
                        $variance > 0 ? 'adjustment_in' : 'adjustment_out',
                        abs($variance),
                        $request->user()->id,
                        [
                            'reference_type' => 'inventory',
                            'reference_id' => $inventory->id,
                            'reason' => $line->justification,
                            'bypass_inventory_freeze' => true,
                        ],
                    );
                }
                StockBalance::where('site_id', $inventory->site_id)
                    ->where('batch_id', $line->batch_id)
                    ->update(['physical_quantity' => $line->physical_quantity]);
            }
            $inventory->update([
                'status' => 'validated',
                'validated_by' => $request->user()->id,
                'validated_at' => now(),
            ]);
        });
        $this->audit->record(
            $request,
            'inventory.validated',
            $inventory,
            [],
            ['variance_value' => $inventory->variance_value],
        );
        $this->notifier->inventoryDecided($inventory);
        return response()->json(['inventory' => $inventory->fresh(['site', 'lines.product', 'lines.batch'])]);
    }

    /** Vérifie le droit, et que l’organisation est bien à la personne. */
    private function access(Request $r, Organization $o, string $p): void
    {
        abort_unless($r->user()->hasPermission($p), 403);
        abort_unless($this->scopes->organizations($r->user())->whereKey($o->id)->exists(), 404);
    }

    /** Les identifiants des sites que la personne peut voir. */
    private function siteIds(Request $r, Organization $o)
    {
        return $this->scopes->sites($r->user())->where('organization_id', $o->id)->pluck('id');
    }

    /** Retrouve un site, seulement si la personne peut le voir. */
    private function site(Request $r, Organization $o, string $id): Site
    {
        return $this->scopes->sites($r->user())->where('organization_id', $o->id)->findOrFail($id);
    }

    /** Vérifie que la personne a le droit de modifier. */
    private function manage(Request $r, Organization $o, Inventory $i): void
    {
        $this->access($r, $o, 'inventories.manage');
        abort_unless($i->organization_id === $o->id && $this->siteIds($r, $o)->contains($i->site_id), 404);
    }
}
