<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Un comptage refusé, gardé tel quel : le motif, et ce qui avait été compté. */
class InventoryRefusal extends Model
{
    use HasUuids;

    protected $fillable = ['inventory_id', 'reason', 'refused_by', 'refused_at', 'lines'];

    /** Dit comment lire chaque champ : une date, une liste… */
    protected function casts(): array
    {
        return ['refused_at' => 'datetime', 'lines' => 'array'];
    }

    /** La personne qui a refusé. */
    public function refuser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'refused_by');
    }
}
