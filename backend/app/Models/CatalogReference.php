<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
/** Un mot des listes : un niveau de soins, une population, une pathologie… */
class CatalogReference extends Model {
 use HasUuids,SoftDeletes; public $incrementing=false; protected $keyType='string';
 protected $fillable=['organization_id','reference_type','parent_id','depth','code','name','description','metadata','version','is_active'];
 /** Dit comment lire chaque champ : une date, un nombre, oui ou non… */
 protected function casts():array{return ['metadata'=>'array','is_active'=>'boolean','depth'=>'integer'];}
 /** L’organisation. */
 public function organization():BelongsTo{return $this->belongsTo(Organization::class);}
 /** AM-111 — hiérarchie des niveaux de soins. */
 public function parent():BelongsTo{return $this->belongsTo(self::class,'parent_id');}
 /** Les références rangées dessous. */
 public function children():HasMany{return $this->hasMany(self::class,'parent_id');}
}
