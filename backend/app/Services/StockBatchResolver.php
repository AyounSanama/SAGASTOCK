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
    /** Les mouvements qui font entrer du stock : eux seuls peuvent créer un lot. */
    public const ENTRY_TYPES = ['opening', 'receipt', 'entry', 'return_in', 'adjustment_in'];

    /** Les règles de validation communes. */
    public static function rules(): array
    {
        return [
            'product_id' => ['nullable', 'required_if:batch_id,new', 'uuid'],
            'batch_id' => ['required', 'string'],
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

            return $batch;
        }
        if (! in_array($data['movement_type'], self::ENTRY_TYPES, true)) {
            throw ValidationException::withMessages(['batch_id' => 'Un nouveau lot ne peut qu’entrer en stock : choisissez un lot existant pour une sortie.']);
        }
        $this->checkList($organization, $data, $product->id);
        $number = trim($data['new_batch_number']);
        $existing = $organization->batches()->where('product_id', $product->id)->where('batch_number', $number)->first();
        if ($existing) {
            // Le même lot déjà connu : on le reprend, s'il a bien la même expiration.
            if ($existing->expires_on?->toDateString() !== Carbon::parse($data['new_batch_expires_on'])->toDateString()) {
                throw ValidationException::withMessages(['new_batch_expires_on' => 'Ce lot existe déjà avec une autre date d’expiration : choisissez-le dans la liste.']);
            }

            return $existing;
        }

        // Le même lot dort aux archives : on le dit, on n'en crée pas un double.
        if ($organization->batches()->onlyTrashed()->where('product_id', $product->id)->where('batch_number', $number)->exists()) {
            throw ValidationException::withMessages(['new_batch_number' => 'Ce lot est aux archives : restaurez-le d’abord dans « Gérer les lots ».']);
        }

        return $organization->batches()->create([
            'product_id' => $product->id, 'batch_number' => $number,
            'expires_on' => $data['new_batch_expires_on'], 'status' => 'available', 'origin' => 'stock_movement',
        ]);
    }
}
