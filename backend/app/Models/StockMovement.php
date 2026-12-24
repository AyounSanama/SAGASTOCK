<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** Un mouvement : des boîtes entrent ou sortent. */
class StockMovement extends Model
{
    use HasUuids;

    /**
     * Ces mouvements ne se compensent pas : une dispensation a son « retour »,
     * et un écart d'inventaire a été validé par l'Admin Projet.
     */
    public const NOT_COMPENSABLE = ['dispensation', 'dispensation_return', 'inventory', 'stock_hold'];

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['organization_id', 'site_id', 'product_id', 'batch_id', 'movement_type', 'quantity', 'unit_cost', 'currency', 'reference_type', 'reference_id', 'client_reference', 'compensates_movement_id', 'reason', 'status', 'created_by', 'validated_by', 'validated_at'];

    /** Dit comment lire chaque champ : une date, un nombre, oui ou non… */
    protected function casts(): array
    {
        return ['quantity' => 'decimal:4', 'unit_cost' => 'decimal:4', 'validated_at' => 'datetime'];
    }

    /** Le site. */
    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    /** Le produit. */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** Le lot, même archivé : l’historique reste lisible. */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(Batch::class)->withTrashed();
    }

    /** Le mouvement contraire qui a déjà corrigé celui-ci, s'il existe. */
    public function compensation(): HasOne
    {
        return $this->hasOne(self::class, 'compensates_movement_id');
    }

    /** L’organisation. */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /** Un mouvement écrit ne se modifie plus et ne s’efface plus. */
    protected static function booted(): void
    {
        static::updating(fn () => throw new \LogicException('Un mouvement validé est immuable.'));
        static::deleting(fn () => throw new \LogicException('Un mouvement validé ne peut pas être supprimé.'));
    }
}
