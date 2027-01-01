<?php

namespace App\Services;

use App\Models\Inventory;
use App\Models\InventoryLine;
use App\Models\StockBalance;
use Illuminate\Support\Facades\DB;

/** Corriger un inventaire refusé, sans tout recompter. */
class InventoryCorrectionService
{
    /**
     * Rouvre le comptage. Le stock est de nouveau gelé.
     * Ce qui a été compté reste, sauf les lots dont le stock a bougé depuis : ils sont à recompter.
     */
    public function reopen(Inventory $inventory): void
    {
        DB::transaction(function () use ($inventory): void {
            // Deux clics au même instant : un seul rouvre.
            $inventory = Inventory::whereKey($inventory->id)->lockForUpdate()->firstOrFail();
            abort_unless($inventory->status === 'rejected', 422, 'Seul un inventaire refusé peut être corrigé.');
            abort_if(Inventory::where('site_id', $inventory->site_id)->whereIn('status', ['draft', 'counting', 'submitted'])->exists(), 422, 'Un inventaire est déjà ouvert sur ce site.');
            // Un vieux comptage ne remplace pas un comptage plus récent.
            abort_unless($this->isLatest($inventory), 422, 'Il y a un inventaire plus récent sur ce site. Celui-ci ne se corrige plus.');
            $this->keepRefusal($inventory);
            $this->refreshLines($inventory);
            $inventory->update(['status' => 'counting', 'frozen_at' => now(), 'submitted_by' => null, 'submitted_at' => null, 'validated_by' => null, 'validated_at' => null]);
        });
    }

    /** Vrai si le bouton « Corriger » a un sens : refusé, et le dernier de son site. */
    public function canCorrect(Inventory $inventory): bool
    {
        return $inventory->status === 'rejected' && $this->isLatest($inventory);
    }

    /** Vrai si aucun inventaire n'a été créé après lui sur ce site. */
    private function isLatest(Inventory $inventory): bool
    {
        return ! Inventory::where('site_id', $inventory->site_id)->where('created_at', '>', $inventory->created_at)->exists();
    }

    /** Garde le comptage refusé tel qu'il était, avec son motif. */
    private function keepRefusal(Inventory $inventory): void
    {
        $inventory->refusals()->create([
            'reason' => $inventory->rejection_reason,
            'refused_by' => $inventory->validated_by,
            'refused_at' => $inventory->validated_at,
            'lines' => $inventory->lines()->with(['product', 'batch.stockOrigin'])->get()->map(fn (InventoryLine $line) => [
                'product' => $line->product?->name,
                'batch' => $line->batch?->fullName(),
                'theoretical' => $line->theoretical_quantity,
                'physical' => $line->physical_quantity,
                'variance' => $line->variance_quantity,
                'justification' => $line->justification,
            ])->all(),
        ]);
    }

    /** Compare chaque ligne au stock d'aujourd'hui. */
    private function refreshLines(Inventory $inventory): void
    {
        $balances = StockBalance::listed()->with('batch')->where('site_id', $inventory->site_id)->get()->keyBy('batch_id');
        abort_if($balances->isEmpty(), 422, 'Aucune ligne de stock à inventorier sur ce site.');
        $lines = $inventory->lines()->get()->keyBy('batch_id');
        // Un lot vide rangé aux archives depuis : il n'y a plus rien à compter.
        $inventory->lines()->whereNotIn('batch_id', $balances->keys())->delete();
        foreach ($balances as $batchId => $balance) {
            $line = $lines->get($batchId);
            if ($line && abs((float) $line->theoretical_quantity - (float) $balance->theoretical_quantity) < .0001) {
                continue;
            }
            // Le stock a bougé, ou le lot est nouveau : l'ancien chiffre ne vaut plus rien.
            $inventory->lines()->updateOrCreate(['batch_id' => $batchId], [
                'product_id' => $balance->product_id,
                'theoretical_quantity' => $balance->theoretical_quantity,
                'unit_cost' => $balance->batch?->unit_cost,
                'physical_quantity' => null, 'variance_quantity' => null, 'variance_value' => null,
                'justification' => null, 'counted_by' => null, 'counted_at' => null,
                'needs_recount' => true,
            ]);
        }
    }
}
