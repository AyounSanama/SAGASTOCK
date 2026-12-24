<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Une coordination : le bureau d'une ONG dans un pays. */
class Mission extends Model
{
    use HasUuids, SoftDeletes;

    public $incrementing = false;
    protected $keyType = 'string';
    protected $fillable = [
        'organization_id',
        'country_id',
        'code',
        'name',
        'starts_on',
        'ends_on',
        'address',
        'manager_name',
        'phone',
        'email',
        'description',
        'is_active',
    ];

    /** Dit comment lire chaque champ : une date, un nombre, oui ou non… */
    protected function casts(): array
    {
        return ['starts_on' => 'date', 'ends_on' => 'date', 'is_active' => 'boolean'];
    }

    /** L’organisation. */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /** Le pays. */
    public function country(): BelongsTo
    {
        return $this->belongsTo(Country::class);
    }

    /** Les projets. */
    public function projects(): HasMany
    {
        return $this->hasMany(Project::class);
    }
}
