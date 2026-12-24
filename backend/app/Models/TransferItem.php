<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Une ligne de transfert : quel lot, combien. */
class TransferItem extends Model
{
    use HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['transfer_id', 'product_id', 'batch_id', 'quantity_sent', 'quantity_received', 'discrepancy_reason'];

    /** Dit comment lire chaque champ : une date, un nombre, oui ou non… */
    protected function casts(): array
    {
        return ['quantity_sent' => 'decimal:4', 'quantity_received' => 'decimal:4'];
    }

    /** Le transfert. */
    public function transfer(): BelongsTo
    {
        return $this->belongsTo(Transfer::class);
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
