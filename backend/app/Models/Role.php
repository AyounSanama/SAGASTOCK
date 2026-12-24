<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
/** Un rôle : un paquet de droits. */
class Role extends Model {
    protected $fillable = ['code', 'name', 'description', 'is_system', 'is_active', 'scope_type', 'scope_id'];
    /** Dit comment lire chaque champ : une date, un nombre, oui ou non… */
    protected function casts(): array { return ['is_system' => 'boolean', 'is_active' => 'boolean']; }
    /** Les comptes. */
    public function users(): BelongsToMany { return $this->belongsToMany(User::class)->withPivot(['scope_type', 'scope_id'])->withTimestamps(); }
    /** Les droits. */
    public function permissions(): BelongsToMany { return $this->belongsToMany(Permission::class); }
}
