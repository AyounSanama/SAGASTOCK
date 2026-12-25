<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Concerns\HasUuids;use Illuminate\Database\Eloquent\Model;use Illuminate\Database\Eloquent\Relations\BelongsTo;use Illuminate\Database\Eloquent\SoftDeletes;
/** Un lot : des boîtes fabriquées ensemble, avec la même date de péremption. */
class Batch extends Model {use HasUuids,SoftDeletes;public $incrementing=false;protected $keyType='string';protected $fillable=['organization_id','product_id','supplier_id','batch_number','manufactured_on','expires_on','unit_cost','currency','origin','origin_id','status'];protected function casts():array{return ['manufactured_on'=>'date','expires_on'=>'date','unit_cost'=>'decimal:4'];}
    /** Le nom de l'origine (ONG / Bailleur) suit toujours le lot, sur le site et sur le téléphone. */
    protected $with = ['stockOrigin'];

    /** L'origine du lot : l'ONG et le bailleur. */
    public function stockOrigin(): BelongsTo
    {
        return $this->belongsTo(StockOrigin::class, 'origin_id');
    }

    /** Le numéro et l'origine : deux bailleurs peuvent donner le même numéro. */
    public function fullName(): string
    {
        return $this->batch_number.($this->stockOrigin ? ' ('.$this->stockOrigin->label.')' : '');
    }

    /** Les valeurs à remettre dans la fenêtre « Modifier le lot » du site. */
    public function formValues(): array
    {
        return [
            '_batch' => $this->id, 'product_id' => $this->product_id, 'supplier_id' => $this->supplier_id,
            'batch_number' => $this->batch_number, 'status' => $this->status,
            'manufactured_on' => $this->manufactured_on?->toDateString(), 'expires_on' => $this->expires_on?->toDateString(),
            // « 12.5000 » devient « 12.5 ».
            'unit_cost' => $this->unit_cost === null ? null : (string) (float) $this->unit_cost,
            'currency' => $this->currency, 'origin' => $this->origin, 'origin_id' => $this->origin_id,
        ];
    }

    /** À qui est ce lot : son organisation, son produit et son fournisseur. */
    public function organization():BelongsTo{return $this->belongsTo(Organization::class);}public function product():BelongsTo{return $this->belongsTo(Product::class);}public function supplier():BelongsTo{return $this->belongsTo(Supplier::class);}}
