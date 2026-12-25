<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Un bailleur : celui qui finance. */
class Donor extends Model
{
    use HasUuids, SoftDeletes;

    public $incrementing = false;
    protected $keyType = 'string';
    protected $fillable = ['organization_id', 'code', 'name', 'email', 'phone', 'is_active'];

    /** Dit comment lire chaque champ : une date, un nombre, oui ou non… */
    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    /** Un bailleur change de nom : le nom montré sur ses boîtes change aussi. */
    protected static function booted(): void
    {
        static::updated(function (Donor $donor): void {
            if ($donor->wasChanged('name')) {
                StockOrigin::where('donor_id', $donor->id)->update(['donor_name' => $donor->name]);
            }
        });
    }

    /** L’organisation. */
    public function organization(): BelongsTo { return $this->belongsTo(Organization::class); }
    /** Les programmes. */
    public function programs(): HasMany { return $this->hasMany(Program::class); }
    /** Les projets. */
    public function projects(): BelongsToMany
    {
        return $this->belongsToMany(Project::class, 'project_donors')
            ->withPivot(['funding_amount', 'currency', 'agreement_reference'])->withTimestamps();
    }
}
