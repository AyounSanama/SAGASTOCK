<?php

namespace App\Services;

use App\Models\Batch;
use App\Models\Inventory;
use App\Models\Organization;
use App\Models\Site;
use App\Models\StockBalance;
use App\Models\StockHold;
use App\Models\StockMovement;
use App\Models\Transfer;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Le grand cahier du stock : la seule porte pour changer une quantité. */
class StockLedgerService
{
    private const POSITIVE = ['opening', 'receipt', 'entry', 'return_in', 'transfer_in', 'adjustment_in', 'quarantine_release'];

    private const NEGATIVE = ['issue', 'return_out', 'transfer_out', 'adjustment_out', 'loss', 'damage', 'expiry', 'quarantine', 'destruction'];

    /** Écrit une entrée ou une sortie et met la quantité à jour. */
    public function record(Organization $organization, Site $site, Batch $batch, string $type, float|string $quantity, ?int $userId, array $context = []): StockMovement
    {
        abort_unless(in_array($type, [...self::POSITIVE, ...self::NEGATIVE], true), 422, 'Type de mouvement invalide.');
        abort_unless($site->healthFacility()->where('organization_id', $organization->id)->exists(), 422, 'Site hors organisation.');
        abort_unless($batch->organization_id === $organization->id, 422, 'Lot hors organisation.');
        if (! ($context['bypass_inventory_freeze'] ?? false)) {
            $this->refuseDuringInventory($site);
        }
        $absolute = abs((float) $quantity);
        if ($absolute <= 0) {
            throw ValidationException::withMessages(['quantity' => 'La quantité doit être supérieure à zéro.']);
        }
        $signed = in_array($type, self::NEGATIVE, true) ? -$absolute : $absolute;

        return DB::transaction(function () use ($organization, $site, $batch, $type, $signed, $userId, $context) {
            $balance = StockBalance::where('site_id', $site->id)->where('batch_id', $batch->id)->lockForUpdate()->first();
            $balance ??= new StockBalance([
                'organization_id' => $organization->id,
                'site_id' => $site->id,
                'product_id' => $batch->product_id,
                'batch_id' => $batch->id,
                'theoretical_quantity' => 0,
                'reserved_quantity' => 0,
            ]);
            $newQuantity = (float) $balance->theoretical_quantity + $signed;
            if ($newQuantity < 0) {
                throw ValidationException::withMessages(['quantity' => 'Stock insuffisant sur ce site et ce lot.']);
            }
            $movement = StockMovement::create([
                'organization_id' => $organization->id,
                'site_id' => $site->id,
                'product_id' => $batch->product_id,
                'batch_id' => $batch->id,
                'movement_type' => $type,
                'quantity' => $signed,
                'unit_cost' => $context['unit_cost'] ?? $batch->unit_cost,
                'currency' => strtoupper($context['currency'] ?? $batch->currency ?? ''),
                'reference_type' => $context['reference_type'] ?? null,
                'reference_id' => $context['reference_id'] ?? null,
                'client_reference' => $context['client_reference'] ?? null,
                'compensates_movement_id' => $context['compensates_movement_id'] ?? null,
                'reason' => $context['reason'] ?? null,
                'status' => 'validated',
                'created_by' => $userId,
                'validated_by' => $userId,
                'validated_at' => now(),
            ]);
            $balance->theoretical_quantity = $newQuantity;
            $balance->last_movement_at = $movement->validated_at;
            $balance->save();

            return $movement->load(['site', 'product', 'batch']);
        }, 3);
    }

    /**
     * Pendant un inventaire, aucune boîte n'entre ni ne sort : le comptage serait faux.
     * On refuse (code 423) et on dit quel inventaire bloque, et qui peut débloquer.
     */
    private function refuseDuringInventory(Site $site): void
    {
        $inventory = Inventory::where('site_id', $site->id)->whereIn('status', ['counting', 'submitted'])->first();
        if (! $inventory) {
            return;
        }
        $whatToDo = $inventory->status === 'counting'
            ? 'est en cours de comptage. Terminez le comptage et envoyez-le.'
            : 'attend une réponse. L’Admin Projet ou la Coordination doit le valider ou le refuser.';

        abort(423, "Stock bloqué : l’inventaire {$inventory->reference} de « {$site->name} » {$whatToDo} Rien n’a été enregistré.");
    }

    /**
     * Isole ou détruit des boîtes : le mouvement et sa ligne dans la liste
     * « Quarantaines et destructions » sont écrits ensemble, ou pas du tout.
     *
     * @return array{0: StockMovement, 1: StockHold}
     */
    public function hold(Organization $organization, Site $site, Batch $batch, string $type, float|string $quantity, int $userId, string $reason, ?string $clientReference = null): array
    {
        return DB::transaction(function () use ($organization, $site, $batch, $type, $quantity, $userId, $reason, $clientReference) {
            $movement = $this->record($organization, $site, $batch, $type, $quantity, $userId, [
                'reason' => $reason,
                'reference_type' => $type === 'quarantine' ? 'stock_hold' : null,
                'client_reference' => $clientReference,
            ]);
            $hold = StockHold::create([
                'organization_id' => $organization->id, 'site_id' => $site->id, 'batch_id' => $batch->id,
                'hold_type' => $type, 'quantity' => $quantity, 'reason' => $reason, 'created_by' => $userId,
                'status' => $type === 'destruction' ? 'completed' : 'active',
            ]);

            return [$movement, $hold];
        });
    }

    /** « Nouveau mouvement » : une quarantaine entre aussi dans la liste, pour pouvoir la libérer. */
    public function recordFromForm(Organization $organization, Site $site, Batch $batch, string $type, float|string $quantity, int $userId, ?string $reason, ?string $clientReference = null): StockMovement
    {
        if ($type === 'quarantine') {
            return $this->hold($organization, $site, $batch, $type, $quantity, $userId, (string) $reason, $clientReference)[0];
        }
        // Une quarantaine en cours se termine par « Libérer ». Sinon les boîtes reviendraient deux fois.
        if ($type === 'quarantine_release' && StockHold::where('site_id', $site->id)->where('batch_id', $batch->id)
            ->where('hold_type', 'quarantine')->where('status', 'active')->exists()) {
            throw ValidationException::withMessages(['movement_type' => 'Ce lot a une quarantaine en cours : utilisez « Libérer » dans la liste des quarantaines.']);
        }

        return $this->record($organization, $site, $batch, $type, $quantity, $userId, ['reason' => $reason, 'client_reference' => $clientReference]);
    }

    /**
     * Corrige la quantité d'un lot : on écrit un mouvement pour la différence, l'ancien reste.
     * « $seen » : la quantité que la personne voyait. Si elle a changé depuis, on ne corrige pas à l'aveugle.
     */
    public function correctTo(StockBalance $balance, float|string $target, float|string $seen, string $reason, int $userId): StockMovement
    {
        return DB::transaction(function () use ($balance, $target, $seen, $reason, $userId): StockMovement {
            $current = StockBalance::whereKey($balance->id)->lockForUpdate()->firstOrFail();
            $refuse = fn (string $message) => throw ValidationException::withMessages(['quantity' => $message]);
            // On compare et on soustrait avec 4 chiffres après la virgule, comme dans la base.
            $gap = round((float) $target - (float) $current->theoretical_quantity, 4);
            if (abs((float) $seen - (float) $current->theoretical_quantity) >= 0.0001) {
                $refuse('La quantité a changé entre-temps. Regardez le nouveau stock, puis recommencez.');
            }
            if ($gap == 0.0) {
                $refuse('C’est déjà la quantité en stock.');
            }
            if ((float) $target < (float) $current->reserved_quantity) {
                $refuse('Des boîtes de ce lot sont réservées : la quantité ne peut pas descendre en dessous.');
            }

            return $this->record($current->organization, $current->site, $current->batch, $gap > 0 ? 'adjustment_in' : 'adjustment_out', abs($gap), $userId, ['reason' => $reason]);
        });
    }

    /** Corrige une erreur avec un mouvement contraire. */
    public function compensate(StockMovement $movement, string $reason, int $userId): StockMovement
    {
        abort_unless($movement->status === 'validated', 422);
        abort_if(StockMovement::where('compensates_movement_id', $movement->id)->exists(), 422, 'Ce mouvement a déjà été compensé.');
        // Un écart validé par l'Admin Projet reste tel quel (décision du porteur, 24/12/2026).
        if ($movement->reference_type === 'inventory') {
            throw ValidationException::withMessages(['movement' => 'Cet écart d’inventaire a été validé par l’Admin Projet : refaites un inventaire pour le corriger.']);
        }
        // Une quarantaine se termine par « Libérer ». Sinon les boîtes reviendraient deux fois.
        if ($this->belongsToHold($movement)) {
            throw ValidationException::withMessages(['movement' => 'Ce mouvement vient d’une quarantaine : utilisez « Libérer » dans la liste des quarantaines.']);
        }
        // Une remise au patient s'annule par son « retour ». Sinon les boîtes seraient comptées deux fois.
        if (in_array($movement->reference_type, StockMovement::NOT_COMPENSABLE, true)) {
            throw ValidationException::withMessages(['movement' => 'Ce mouvement vient d’une dispensation : utilisez le retour de la dispensation.']);
        }
        $type = (float) $movement->quantity >= 0 ? 'adjustment_out' : 'adjustment_in';

        return $this->record($movement->organization, $movement->site, $movement->batch, $type, abs((float) $movement->quantity), $userId, [
            'reason' => $reason,
            'compensates_movement_id' => $movement->id,
            'unit_cost' => $movement->unit_cost,
            'currency' => $movement->currency,
        ]);
    }

    /** Dit si le mouvement vient d’une quarantaine suivie (les anciennes n’ont pas de marque : on les cherche). */
    private function belongsToHold(StockMovement $movement): bool
    {
        if ($movement->reference_type === 'stock_hold') {
            return true;
        }

        return in_array($movement->movement_type, ['quarantine', 'quarantine_release'], true)
            && StockHold::where('site_id', $movement->site_id)->where('batch_id', $movement->batch_id)
                ->where('hold_type', 'quarantine')->where('quantity', abs((float) $movement->quantity))->exists();
    }

    /** Choisit les lots qui périment en premier. */
    public function fefo(Organization $organization, Site $site, string $productId, float $requested): Collection
    {
        $remaining = $requested;

        return StockBalance::query()->with('batch')->where('stock_balances.organization_id', $organization->id)
            ->where('stock_balances.site_id', $site->id)->where('stock_balances.product_id', $productId)
            ->whereRaw('(stock_balances.theoretical_quantity - stock_balances.reserved_quantity) > 0')
            ->whereHas('batch', fn ($q) => $q->where('status', 'available')->whereDate('expires_on', '>=', \App\Support\LocalTime::today()))
            ->join('batches', 'batches.id', '=', 'stock_balances.batch_id')
            ->orderBy('batches.expires_on')->orderBy('batches.batch_number')
            ->select('stock_balances.*')->get()->map(function (StockBalance $balance) use (&$remaining) {
                $available = (float) $balance->available_quantity;
                $suggested = min($available, max(0, $remaining));
                $remaining -= $suggested;

                return ['batch' => $balance->batch, 'available_quantity' => $available, 'suggested_quantity' => $suggested];
            })->filter(fn ($row) => $row['suggested_quantity'] > 0)->values();
    }

    /** Fait partir les boîtes du site de départ. */
    public function dispatchTransfer(Transfer $transfer, int $userId): Transfer
    {
        abort_unless($transfer->status === 'draft' && $transfer->items()->exists(), 422);
        DB::transaction(function () use ($transfer, $userId) {
            foreach ($transfer->items as $item) {
                $this->record($transfer->organization, $transfer->sourceSite, $item->batch, 'transfer_out', $item->quantity_sent, $userId, [
                    'reference_type' => 'transfer', 'reference_id' => $transfer->id, 'reason' => 'Expédition '.$transfer->reference,
                ]);
            }
            $transfer->update(['status' => 'in_transit', 'dispatched_by' => $userId, 'dispatched_at' => now()]);
        });

        return $transfer->fresh('items');
    }

    /** Fait arriver les boîtes au site d’arrivée. */
    public function receiveTransfer(Transfer $transfer, array $received, int $userId): Transfer
    {
        abort_unless($transfer->status === 'in_transit', 422);
        DB::transaction(function () use ($transfer, $received, $userId) {
            foreach ($transfer->items as $item) {
                $quantity = (float) ($received[$item->id]['quantity_received'] ?? $item->quantity_sent);
                abort_unless($quantity >= 0 && $quantity <= (float) $item->quantity_sent, 422, 'Quantité reçue invalide.');
                $item->update(['quantity_received' => $quantity, 'discrepancy_reason' => $received[$item->id]['discrepancy_reason'] ?? null]);
                if ($quantity > 0) {
                    $this->record($transfer->organization, $transfer->destinationSite, $item->batch, 'transfer_in', $quantity, $userId, [
                        'reference_type' => 'transfer', 'reference_id' => $transfer->id, 'reason' => 'Réception '.$transfer->reference,
                    ]);
                }
            }
            $transfer->update(['status' => 'received', 'received_by' => $userId, 'received_at' => now()]);
        });

        return $transfer->fresh('items');
    }
}
