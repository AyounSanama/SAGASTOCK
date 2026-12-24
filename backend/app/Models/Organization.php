<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Une organisation : une ONG. */
class Organization extends Model
{
    use HasUuids, SoftDeletes;

    public $incrementing = false;
    protected $keyType = 'string';
    protected $fillable = [
        'code', 'name', 'legal_name', 'organization_type', 'logo_path',
        'email', 'phone', 'country_code', 'geographic_access_type', 'default_language', 'additional_languages', 'address',
        'manager_name', 'manager_title', 'description', 'is_active',
    ];

    /** Dit comment lire chaque champ : une date, un nombre, oui ou non… */
    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'additional_languages' => 'array'];
    }

    /** S-01 : organisation désactivée ou archivée → jetons de ses comptes révoqués. */
    protected static function booted(): void
    {
        $revoke = fn (Organization $organization) => \Laravel\Sanctum\PersonalAccessToken::query()
            ->where('tokenable_type', User::class)
            ->whereIn('tokenable_id', $organization->users()->withTrashed()->pluck('id'))
            ->delete();
        static::updated(function (Organization $organization) use ($revoke): void {
            if ($organization->wasChanged('is_active') && ! $organization->is_active) {
                $revoke($organization);
            }
        });
        static::deleted($revoke);
    }

    /** Les coordinations. */
    public function missions(): HasMany
    {
        return $this->hasMany(Mission::class);
    }

    /** Les pays. */
    public function countries(): BelongsToMany
    {
        return $this->belongsToMany(Country::class)->withTimestamps();
    }

    /**
     * Tous les pays de l'organisation : ceux de sa fiche, plus ceux où une coordination travaille déjà.
     * Sans cela, une fiche incomplète afficherait « aucun pays » alors qu'une coordination existe.
     */
    public function coveredCountries(): \Illuminate\Support\Collection
    {
        $active = Country::whereIn('id', $this->missions()->where('is_active', true)->select('country_id'))->get();

        return $this->countries->concat($active)->unique('id')->sortBy('name')->values();
    }

    /** Les projets. */
    public function projects(): HasMany
    {
        return $this->hasMany(Project::class);
    }

    /** Les bailleurs. */
    public function donors(): HasMany
    {
        return $this->hasMany(Donor::class);
    }

    /** Les programmes. */
    public function programs(): HasMany
    {
        return $this->hasMany(Program::class);
    }

    /** Les FOSA. */
    public function healthFacilities(): HasMany
    {
        return $this->hasMany(HealthFacility::class);
    }
    /** Les sites. */
    public function sites(): HasMany { return $this->hasMany(Site::class); }
    /** Les comptes. */
    public function users(): HasMany { return $this->hasMany(User::class); }
    /** Les références. */
    public function catalogReferences(): HasMany { return $this->hasMany(CatalogReference::class); }
    /** Les fournisseurs. */
    public function suppliers(): HasMany { return $this->hasMany(Supplier::class); }
    /** Les produits. */
    public function products(): HasMany { return $this->hasMany(Product::class); }
    /** Les lots. */
    public function batches(): HasMany { return $this->hasMany(Batch::class); }
    /** Les kits. */
    public function kits(): HasMany { return $this->hasMany(Kit::class); }
    /** Les Listes Standard. */
    public function standardLists(): HasMany { return $this->hasMany(StandardList::class); }
    /** Les réglages en service. */
    public function effectiveConfigurations(): HasMany { return $this->hasMany(OrganizationEffectiveConfiguration::class); }
}
