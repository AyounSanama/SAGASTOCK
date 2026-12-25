<?php

namespace App\Http\Controllers\Concerns;

use App\Models\Batch;
use App\Models\Organization;
use App\Models\StandardList;
use App\Services\BatchGuardService;
use App\Services\StockOriginService;
use App\Support\FormFields;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Les règles communes du catalogue : accès, propriétaire et fiche d’un lot. */
trait HandlesCatalogAccess
{
    /** Vérifie les informations d’un lot. */
    private function batchData(Request $r, Organization $o, ?Batch $m = null): array
    {
        $r->validate(['origin_id' => ['nullable', 'uuid']]);
        $origin = $this->batchOrigin($r, $o, $m);
        $d = $r->validate([
            'product_id' => ['required', 'uuid', 'exists:products,id'],
            'supplier_id' => ['nullable', 'uuid', 'exists:suppliers,id'],
            'batch_number' => [
                ...FormFields::label(100),
                Rule::unique('batches')->where(
                    fn ($q) => $q
                        ->where('organization_id', $o->id)
                        ->where('product_id', $r->input('product_id'))
                        ->where('origin_id', $origin),
                )->ignore($m?->id),
            ],
            'manufactured_on' => ['nullable', 'date'],
            'expires_on' => [...FormFields::expiry(), 'after:manufactured_on'],
            'unit_cost' => FormFields::number('nullable', zero: true),
            'currency' => ['nullable', 'string', 'size:3'],
            'origin' => ['nullable', 'string', 'max:190'],
            'status' => ['required', Rule::in(['available', 'quarantine', 'expired', 'destroyed'])],
        ]);
        // Un médicament ou un fournisseur déjà sur le lot reste accepté, même archivé depuis.
        abort_unless($d['product_id'] === $m?->product_id || $o->products()->whereKey($d['product_id'])->exists(), 422);
        if ($m) {
            app(BatchGuardService::class)->checkProduct($m, $d['product_id']);
        }
        if (! empty($d['supplier_id']) && $d['supplier_id'] !== $m?->supplier_id) {
            abort_unless($o->suppliers()->whereKey($d['supplier_id'])->exists(), 422);
        }
        if (isset($d['currency'])) {
            $d['currency'] = strtoupper($d['currency']);
        }

        return ['origin_id' => $origin, ...$d];
    }

    /**
     * L'origine (ONG/Bailleur) du lot. Obligatoire pour un nouveau lot.
     * Sur un ancien lot, sans nouveau choix, elle ne change pas.
     */
    private function batchOrigin(Request $r, Organization $o, ?Batch $m): ?string
    {
        $asked = $r->input('origin_id');
        if ($m && (blank($asked) || $asked === $m->origin_id)) {
            return $m->origin_id;
        }
        $origins = app(StockOriginService::class);

        return $origins->pick($origins->forUser($r->user(), $o), $asked)->id;
    }

    /** Vérifie le droit, et que l’organisation est bien à la personne. */
    private function access(Request $r, Organization $o): void
    {
        abort_unless($this->scopes->organizations($r->user())->whereKey($o->id)->exists(), 404);
        abort_unless(
            $this->modules->isEnabled('references', $o->id),
            403,
            'Le module Référentiels est désactivé pour cette organisation.',
        );
    }

    /** Vérifie que le lot est à cette organisation, et pas utilisé par une autre FOSA. */
    private function ownBatch(Request $r, Organization $o, Batch $m): void
    {
        $this->owned($r, $o, $m);
        app(BatchGuardService::class)->checkOwn($r->user(), $m);
    }

    /** Vérifie que l’élément est bien à cette organisation. */
    private function owned(Request $r, Organization $o, Model $m): void
    {
        $this->access($r, $o);
        abort_unless($m->organization_id === $o->id, 404);
        // Une liste standard d'un autre projet : on répond « introuvable ».
        abort_if(
            $m instanceof StandardList && ! $this->scopes->ownsStandardList($r->user(), $m->scope_type, $m->scope_id),
            404,
        );
    }
}
