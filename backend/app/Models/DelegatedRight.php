<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Un bouton de droit touché par un chef : allumé ou éteint, par qui et quand. */
class DelegatedRight extends Model
{
    public $timestamps = false;

    protected $fillable = ['scope_type', 'scope_id', 'right_key', 'enabled', 'changed_by', 'changed_at'];

    /** La personne qui a touché le bouton en dernier. */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by')->withTrashed();
    }

    /** Dit comment lire chaque champ. */
    protected function casts(): array
    {
        return ['enabled' => 'boolean', 'changed_at' => 'datetime'];
    }
}
