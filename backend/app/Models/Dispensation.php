<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
/** Une remise de médicaments à un patient. */
class Dispensation extends Model { use HasUuids; public $incrementing=false; protected $keyType='string'; protected $fillable=['organization_id','patient_id','prescription_id','prescription_attachment_path','prescription_attachment_original_name','prescription_attachment_mime_type','prescription_attachment_size','prescription_attachment_captured_at','site_id','destination_type','destination_name','offline_uuid','reference','dispensed_at','status','notes','dispensed_by']; protected $hidden=['prescription_attachment_path','prescription_attachment_original_name']; protected function casts(): array{return ['dispensed_at'=>'datetime','prescription_attachment_captured_at'=>'datetime','prescription_attachment_size'=>'integer'];} public function patient(){return $this->belongsTo(Patient::class);} public function prescription(){return $this->belongsTo(Prescription::class);} public function site(){return $this->belongsTo(Site::class);} public function items(){return $this->hasMany(DispensationItem::class);} }
