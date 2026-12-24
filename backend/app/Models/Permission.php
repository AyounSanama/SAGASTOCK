<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
/** Un droit : « voir les produits », « modifier un projet »… */
class Permission extends Model {
    protected $fillable = ['code', 'name'];
    /** Les rôles. */
    public function roles(): BelongsToMany { return $this->belongsToMany(Role::class); }
}
