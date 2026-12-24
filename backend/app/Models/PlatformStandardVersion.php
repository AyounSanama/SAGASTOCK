<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Une version d'un modèle de réglages. */
class PlatformStandardVersion extends Model
{
    use HasUuids;

    public $incrementing = false;
    protected $keyType = 'string';
    protected $fillable = ['platform_standard_id', 'version_number', 'status', 'snapshot', 'change_notes', 'created_by', 'published_by', 'published_at', 'archived_at'];

    /** Dit comment lire chaque champ : une date, un nombre, oui ou non… */
    protected function casts(): array
    {
        return ['snapshot' => 'array', 'published_at' => 'datetime', 'archived_at' => 'datetime'];
    }

    /** Le modèle de réglages. */
    public function standard(): BelongsTo
    {
        return $this->belongsTo(PlatformStandard::class, 'platform_standard_id');
    }

    /** La personne qui a publié. */
    public function publisher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'published_by');
    }

    /** Le nom affiché. */
    public function getLabelAttribute(): string
    {
        return 'v'.$this->version_number.'.0';
    }
}
