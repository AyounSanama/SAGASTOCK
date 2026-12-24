<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Un programme payé par un bailleur. */
class Program extends Model
{
    use HasUuids, SoftDeletes;

    public $incrementing = false;
    protected $keyType = 'string';
    protected $fillable = ['organization_id', 'donor_id', 'code', 'name', 'description', 'starts_on', 'ends_on', 'is_active'];

    /** Dit comment lire chaque champ : une date, un nombre, oui ou non… */
    protected function casts(): array
    {
        return ['starts_on' => 'date', 'ends_on' => 'date', 'is_active' => 'boolean'];
    }

    /** L’organisation. */
    public function organization(): BelongsTo { return $this->belongsTo(Organization::class); }
    /** Le bailleur. */
    public function donor(): BelongsTo { return $this->belongsTo(Donor::class); }
    /** Les projets. */
    public function projects(): BelongsToMany { return $this->belongsToMany(Project::class)->withTimestamps(); }
}
