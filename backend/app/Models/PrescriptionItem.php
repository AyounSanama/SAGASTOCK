<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
/** Une ligne d'ordonnance : quel produit, combien. */
class PrescriptionItem extends Model { use HasUuids; public $incrementing=false; protected $keyType='string'; protected $fillable=['prescription_id','product_id','quantity_prescribed','quantity_dispensed','dosage','frequency','duration','instructions','substitution_authorized']; protected function casts(): array{return ['quantity_prescribed'=>'decimal:4','quantity_dispensed'=>'decimal:4','substitution_authorized'=>'boolean'];} public function product(){return $this->belongsTo(Product::class);} }
