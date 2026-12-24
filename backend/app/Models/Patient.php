<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
/** Un patient. */
class Patient extends Model {
    use HasUuids, SoftDeletes;
    public $incrementing=false; protected $keyType='string';
    protected $fillable=['id','organization_id','health_facility_id','site_id','client_reference','code','first_name','last_name','date_of_birth','sex','phone','external_identifier','address','allergies','clinical_notes','is_active'];
    /** Dit comment lire chaque champ : une date, un nombre, oui ou non… */
    protected function casts(): array{return ['date_of_birth'=>'date','is_active'=>'boolean'];}
    /** Les ordonnances. */
    public function prescriptions(){return $this->hasMany(Prescription::class);}
    /** Les remises de médicaments. */
    public function dispensations(){return $this->hasMany(Dispensation::class);}
    /** La FOSA. */
    public function healthFacility(){return $this->belongsTo(HealthFacility::class);}
    /** Le site. */
    public function site(){return $this->belongsTo(Site::class);}
}
