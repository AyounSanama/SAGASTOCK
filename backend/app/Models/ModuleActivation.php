<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
/** Dit si un module est allumé ou éteint, et où. */
class ModuleActivation extends Model {
    protected $fillable=['target_type','target_id','module_code','is_enabled','updated_by'];
    /** Dit comment lire chaque champ : une date, un nombre, oui ou non… */
    protected function casts():array{return ['is_enabled'=>'boolean'];}
}
