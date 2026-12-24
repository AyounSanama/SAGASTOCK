<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
/** Un site : l'endroit où l'on garde ou remet les produits. */
class Site extends Model {
    use HasUuids, SoftDeletes;
    public $incrementing=false; protected $keyType='string';
    protected $fillable=['organization_id','health_facility_id','department_id','pharmacy_id','code','name','site_type','location','is_active','is_primary'];
    /** Dit comment lire chaque champ : une date, un nombre, oui ou non… */
    protected function casts():array{return ['is_active'=>'boolean'];}
    /** La FOSA. */
    public function healthFacility():BelongsTo{return $this->belongsTo(HealthFacility::class);}
    /** Le nom de la FOSA et de son site. Exemple : « CSI Nord · Pharmacie principale ». */
    public function placeLabel():string{return collect([$this->healthFacility?->name,$this->name])->filter()->unique()->join(' · ');}
    /** L’organisation. */
    public function organization():BelongsTo{return $this->belongsTo(Organization::class);}
    /** Le service. */
    public function department():BelongsTo{return $this->belongsTo(Department::class);}
    /** La pharmacie. */
    public function pharmacy():BelongsTo{return $this->belongsTo(Pharmacy::class);}
}
