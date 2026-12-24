<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Le oui ou le non donné à une commande. */
class SupplyOrderApproval extends Model
{
    use HasUuids;
    protected $fillable = ['supply_order_id','level','decision','comment','decided_by','decided_at'];
    /** Dit comment lire chaque champ : une date, un nombre, oui ou non… */
    protected function casts(): array { return ['decided_at'=>'datetime']; }
    /** La commande. */
    public function order(): BelongsTo { return $this->belongsTo(SupplyOrder::class, 'supply_order_id'); }
    /** La personne qui a décidé. */
    public function decisionMaker(): BelongsTo { return $this->belongsTo(User::class, 'decided_by'); }
}
