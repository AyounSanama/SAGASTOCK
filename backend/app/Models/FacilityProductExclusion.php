<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Un article de la Liste standard retiré pour une seule FOSA, avec le motif. */
class FacilityProductExclusion extends Model
{
    use HasUuids;

    protected $fillable = ['health_facility_id', 'product_id', 'reason', 'excluded_by'];

    /** Le médicament retiré, même archivé : le motif reste lisible. */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }
}
