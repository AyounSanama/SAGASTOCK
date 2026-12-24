<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Une ligne de réception : quel lot, combien. */
class ReceiptItem extends Model
{
    use HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['receipt_id', 'product_id', 'batch_id', 'quantity_ordered', 'quantity_received', 'quantity_accepted', 'quantity_rejected', 'unit_cost', 'discrepancy_reason'];

    /** Dit comment lire chaque champ : une date, un nombre, oui ou non… */
    protected function casts(): array
    {
        return ['quantity_ordered' => 'decimal:4', 'quantity_received' => 'decimal:4', 'quantity_accepted' => 'decimal:4', 'quantity_rejected' => 'decimal:4', 'unit_cost' => 'decimal:4'];
    }

    /** La réception. */
    public function receipt(): BelongsTo
    {
        return $this->belongsTo(Receipt::class);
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
