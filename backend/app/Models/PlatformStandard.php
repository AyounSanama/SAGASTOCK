<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Un modèle de réglages préparé par l'Admin Sago. */
class PlatformStandard extends Model
{
    use HasUuids, SoftDeletes;

    public const CATEGORIES = [
        'general_reference' => 'Référentiels généraux',
        'organization_template' => 'Modèles d’organisation',
        'access_profile' => 'Profils standards d’accès',
        'technical_standard' => 'Standards techniques',
    ];

    public $incrementing = false;
    protected $keyType = 'string';
    protected $fillable = ['category', 'code', 'name', 'description', 'definition', 'status', 'is_active', 'created_by', 'updated_by'];

    /** Dit comment lire chaque champ : une date, un nombre, oui ou non… */
    protected function casts(): array
    {
        return ['definition' => 'array', 'is_active' => 'boolean'];
    }

    /** Toutes les versions. */
    public function versions(): HasMany
    {
        return $this->hasMany(PlatformStandardVersion::class);
    }

    /** La dernière version. */
    public function latestVersion()
    {
        return $this->hasOne(PlatformStandardVersion::class)->latestOfMany('version_number');
    }

    /** Les organisations qui ont reçu ce modèle. */
    public function assignments(): HasMany
    {
        return $this->hasMany(PlatformStandardAssignment::class);
    }
}
