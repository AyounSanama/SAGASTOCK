<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
/** Un patient. */
class Patient extends Model {
    use HasUuids, SoftDeletes;
    public $incrementing=false; protected $keyType='string';
    protected $fillable=['id','organization_id','health_facility_id','site_id','client_reference','code','first_name','last_name','date_of_birth','date_of_birth_estimated','sex','phone','external_identifier','address','allergies','clinical_notes','is_active'];
    /** Dit comment lire chaque champ : une date, un nombre, oui ou non… */
    protected function casts(): array{return ['date_of_birth'=>'date','date_of_birth_estimated'=>'boolean','is_active'=>'boolean'];}
    /** Vrai s'il manque le sexe ou l'âge (une ancienne fiche). */
    public function isIncomplete(): bool{return $this->date_of_birth===null||in_array($this->sex,[null,'','unknown'],true);}
    /** L'âge en mois jusqu'à 5 ans, puis en années. */
    public function ageText(): string
    {
        $today=\App\Support\LocalTime::today();
        $months=(int)$this->date_of_birth->diffInMonths($today);
        return $months<60?$months.' mois':(int)$this->date_of_birth->diffInYears($today).' ans';
    }
    /** Les ordonnances. */
    public function prescriptions(){return $this->hasMany(Prescription::class);}
    /** Les remises de médicaments. */
    public function dispensations(){return $this->hasMany(Dispensation::class);}
    /** La FOSA. */
    public function healthFacility(){return $this->belongsTo(HealthFacility::class);}
    /** Le site. */
    public function site(){return $this->belongsTo(Site::class);}
}
