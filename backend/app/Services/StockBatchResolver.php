<?php

namespace App\Services;

use App\Models\Batch;
use App\Models\Organization;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use App\Support\FormFields;

/**
 * Trouve le lot d'un mouvement de stock (site et téléphone).
 * Un lot existant du médicament choisi, ou un nouveau lot (numéro et date
 * d'expiration) quand du stock entre : premier stock, nouvelle livraison…
 */
class StockBatchResolver
{
    public function __construct(private readonly StockOriginService $origins) {}

    /** Les mouvements qui font entrer du stock : eux seuls peuvent créer un lot. */
    public const ENTRY_TYPES = ['opening', 'receipt', 'entry', 'return_in', 'adjustment_in'];

    /** Les règles de validation communes. */
    public static function rules(): array
    {
        return [
            'product_id' => ['nullable', 'required_if:batch_id,new', 'uuid'],
            'batch_id' => ['required', 'string'],
            // L'origine (ONG/Bailleur) des boîtes qui entrent.
            'origin_id' => ['nullable', 'uuid'],
            'new_batch_number' => ['required_if:batch_id,new', ...FormFields::label(100, 'nullable')],
            'new_batch_expires_on' => ['required_if:batch_id,new', ...FormFields::expiry('nullable')],
        ];
    }

    /** Une entrée de stock n'accepte que les médicaments de la Liste standard du site. */
    private function checkList(Organization $organization, array $data, string $productId): void
    {
        if (in_array($data['movement_type'], self::ENTRY_TYPES, true)
            && ! app(SiteProductScope::class)->canEnter($organization, $data['site_id'], $productId)) {
            throw ValidationException::withMessages(['product_id' => 'Ce médicament n’est pas dans la Liste standard de cette FOSA.']);
        }
    }

    /** Rend le lot à utiliser, ou explique pourquoi le choix est refusé. */
    public function resolve(Organization $organization, array $data): Batch
    {
        $product = filled($data['product_id'] ?? null)
            ? $organization->products()->findOrFail($data['product_id'])
            : null;
        if ($data['batch_id'] !== 'new') {
            $batch = Str::isUuid($data['batch_id']) ? $organization->batches()->find($data['batch_id']) : null;
            if (! $batch || ($product && $batch->product_id !== $product->id)) {
                throw ValidationException::withMessages(['batch_id' => 'Choisissez un lot de ce médicament.']);
            }

            $this->checkList($organization, $data, $batch->product_id);
            if (in_array($data['movement_type'], self::ENTRY_TYPES, true)) {
                $this->origins->acceptBatch($batch, $data['site_id'], $data['origin_id'] ?? null);
            }

            return $batch;
        }
        if (! in_array($data['movement_type'], self::ENTRY_TYPES, true)) {
            throw ValidationException::withMessages(['batch_id' => 'Un nouveau lot ne peut qu’entrer en stock : choisissez un lot existant pour une sortie.']);
        }
        $this->checkList($organization, $data, $product->id);
        $number = trim($data['new_batch_number']);
        $origin = $this->origins->choose($data['site_id'], $data['origin_id'] ?? null);
        $existing = $this->origins->findBatch($organization, $product->id, $number, $origin);
        if ($existing && ! $existing->trashed()) {
            // Le même lot déjà connu : on le reprend, s'il a bien la même expiration.
            if ($existing->expires_on?->toDateString() !== Carbon::parse($data['new_batch_expires_on'])->toDateString()) {
                throw ValidationException::withMessages(['new_batch_expires_on' => 'Ce lot existe déjà avec une autre date d’expiration : choisissez-le dans la liste.']);
            }

            $this->origins->acceptBatch($existing, $data['site_id'], $origin->id);

            return $existing;
        }

        // Le même lot dort aux archives : on le dit, on n'en crée pas un double.
        if ($existing) {
            throw ValidationException::withMessages(['new_batch_number' => 'Ce lot est aux archives : restaurez-le d’abord dans « Gérer les lots ».']);
        }

        return $organization->batches()->create([
            'product_id' => $product->id, 'batch_number' => $number,
            'expires_on' => $data['new_batch_expires_on'], 'status' => 'available', 'origin' => 'stock_movement', 'origin_id' => $origin->id,
        ]);
    }

    /**
     * Le lot d'une ligne de réception, avec son origine (ONG / Bailleur).
     * Rend null si ce numéro existe déjà avec une autre date de péremption.
     */
    public function forReceipt(Organization $organization, string $siteId, string $productId, array $row, ?string $supplierId, ?string $originId): ?Batch
    {
        $number = trim($row['batch_number']);
        $origin = $this->origins->choose($siteId, $originId);
        $batch = $this->origins->findBatch($organization, $productId, $number, $origin)
            ?? new Batch(['organization_id' => $organization->id, 'product_id' => $productId, 'batch_number' => $number]);
        if ($batch->exists && $batch->expires_on && $batch->expires_on->toDateString() !== $row['expires_on']) {
            return null;
        }
        if ($batch->trashed()) {
            $batch->restore();
        }
        $batch->fill([
            'supplier_id' => $supplierId,
            'expires_on' => $row['expires_on'],
            'unit_cost' => $row['unit_cost'] ?? null,
            'status' => 'available',
            'origin_id' => $origin->id,
        ])->save();

        return $batch;
    }
}
