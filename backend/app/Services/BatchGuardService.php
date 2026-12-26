<?php

namespace App\Services;

use App\Models\Batch;
use App\Models\StockBalance;
use App\Models\StockHold;
use App\Models\StockMovement;
use App\Models\User;
use App\Support\Display;
use Illuminate\Validation\ValidationException;

/**
 * Protège les lots. Un lot est partagé par toute l'organisation :
 * une FOSA ne doit pas changer un lot qu'une autre FOSA utilise aussi.
 */
class BatchGuardService
{
    public function __construct(private UserScopeService $scopes) {}

    /** Refuse si le lot a déjà bougé dans une FOSA que la personne ne gère pas. */
    public function checkOwn(User $user, Batch $batch): void
    {
        $elsewhere = StockMovement::where('batch_id', $batch->id)
            ->whereNotIn('site_id', $this->scopes->siteIds($user))->exists();
        if ($elsewhere) {
            $this->refuse('Ce lot est aussi utilisé par une autre FOSA : vous ne pouvez pas le modifier.');
        }
    }

    /** Un lot déjà utilisé garde son médicament, sinon le stock serait faux. */
    public function checkProduct(Batch $batch, string $productId): void
    {
        if ($productId !== $batch->product_id && StockMovement::where('batch_id', $batch->id)->exists()) {
            $this->refuse('Ce lot a déjà des mouvements : son médicament ne peut plus changer.', 'product_id');
        }
    }

    /** Un lot avec des boîtes, ou en quarantaine, ne va pas aux archives. */
    public function checkEmpty(Batch $batch): void
    {
        $left = (float) StockBalance::where('batch_id', $batch->id)->sum('theoretical_quantity');
        if ($left > 0) {
            $this->refuse('Il reste '.Display::quantity($left).' en stock dans ce lot. Sortez d’abord les boîtes, ou corrigez la quantité.');
        }
        if (StockHold::where('batch_id', $batch->id)->where('status', 'active')->exists()) {
            $this->refuse('Ce lot a une quarantaine en cours : libérez-la d’abord.');
        }
    }

    /** Dit non, avec une phrase simple. */
    private function refuse(string $message, string $field = 'batch'): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
