<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
/** Une ligne d'inventaire : ce qui est écrit et ce qui est compté. */
class InventoryLine extends Model {
    use HasUuids; public $incrementing=false; protected $keyType='string';
    protected $fillable=['inventory_id','product_id','batch_id','theoretical_quantity','physical_quantity','variance_quantity','unit_cost','variance_value','justification','counted_by','counted_at','needs_recount'];
    /** Dit comment lire chaque champ : une date, un nombre, oui ou non… */
    protected function casts():array{return ['theoretical_quantity'=>'decimal:4','physical_quantity'=>'decimal:4','variance_quantity'=>'decimal:4','unit_cost'=>'decimal:4','variance_value'=>'decimal:4','counted_at'=>'datetime','needs_recount'=>'boolean'];}
    /** L’inventaire. */
    public function inventory(){return $this->belongsTo(Inventory::class);} public function product(){return $this->belongsTo(Product::class);} public function batch(){return $this->belongsTo(Batch::class)->withTrashed();}
}
