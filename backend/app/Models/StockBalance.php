<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Combien il reste d'un lot dans un site. */
class StockBalance extends Model
{
    use HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['organization_id', 'site_id', 'product_id', 'batch_id', 'theoretical_quantity', 'physical_quantity', 'reserved_quantity', 'last_movement_at'];

    protected $appends = ['available_quantity'];

    /** Dit comment lire chaque champ : une date, un nombre, oui ou non… */
    protected function casts(): array
    {
        return ['theoretical_quantity' => 'decimal:4', 'physical_quantity' => 'decimal:4', 'reserved_quantity' => 'decimal:4', 'last_movement_at' => 'datetime'];
    }

    /** Les lignes à montrer : un lot vide rangé aux archives n'est plus dans la liste. */
    public function scopeListed(Builder $query): Builder
    {
        return $query->where(fn (Builder $line) => $line->where('theoretical_quantity', '!=', 0)
            ->orWhereHas('batch', fn (Builder $batch) => $batch->whereNull('batches.deleted_at')));
    }

    /** Ce qu’on peut vraiment utiliser : le stock moins ce qui est bloqué. */
    public function getAvailableQuantityAttribute(): string
    {
        return bcsub((string) $this->theoretical_quantity, (string) $this->reserved_quantity, 4);
    }

    /** L’organisation. */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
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
}
