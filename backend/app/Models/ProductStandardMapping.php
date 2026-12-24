<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Un lien : ce produit sert à ce niveau, pour cette population et cette pathologie. Vide = pour toutes. */
class ProductStandardMapping extends Model
{
    use HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    /** Le niveau de soins. */
    public function careLevel(): BelongsTo
    {
        return $this->belongsTo(CatalogReference::class, 'care_level_id');
    }

    /** La population. */
    public function targetPopulation(): BelongsTo
    {
        return $this->belongsTo(CatalogReference::class, 'target_population_id');
    }

    /** La pathologie. */
    public function pathology(): BelongsTo
    {
        return $this->belongsTo(CatalogReference::class, 'pathology_id');
    }
}
